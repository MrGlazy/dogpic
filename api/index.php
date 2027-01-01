<?php
// DogPic API. Every request is  api/index.php?r=<route>
declare(strict_types=1);
require __DIR__ . '/lib.php';
require __DIR__ . '/notify.php';
require __DIR__ . '/extras.php';
require __DIR__ . '/analytics.php';
require __DIR__ . '/indexnow.php';
require __DIR__ . '/dogs.php';

set_exception_handler(function (Throwable $e) {
    error_log('DogPic API: ' . $e);
    fail(500, 'Something went wrong on our side. Please try again.');
});

$route = (string) ($_GET['r'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isPost = $method === 'POST';

// After each answer is sent, email waiting notifications (at most once a minute; see notify.php).
if (is_file(__DIR__ . '/config.php') && $route !== 'ping') {
    register_shutdown_function('run_notification_emails');
    register_shutdown_function('run_award_job');
}

const USERNAME_RE = '/^[a-z0-9_]{3,20}$/';
const OFFICIAL = 'dogpic';
const GOOGLE_CLIENT_ID = '977324025669-m8o7mbe7798fu76l8mvsanbm2q501bch.apps.googleusercontent.com'; // from Google Cloud → Credentials → OAuth client ID (Web)
const RESERVED = ['admin', 'administrator', 'dogpic', 'support', 'moderator', 'mod', 'staff', 'official', 'help', 'root', 'system'];

const POST_SELECT = 'SELECT p.*, u.username, u.avatar_path, u.plus_until, ct.title AS contest_title FROM posts p JOIN users u ON u.id = p.user_id LEFT JOIN contests ct ON ct.id = p.contest_id';

// Money, contest and follow routes live in extras.php.
extras_route("$method $route");
analytics_route("$method $route");
dogs_route("$method $route");
invites_route("$method $route");
growth_route("$method $route");

switch ("$method $route") {

    case 'GET ping':
        db();
        json_out(['ok' => true]);

    // ---------- Sign up, log in, verify email, forgot password ----------

    case 'GET session':
        $u = current_user();
        json_out(['user' => $u ? user_out($u) : null, 'googleClientId' => google_client_id(),
                  'unread' => $u && $u['username'] ? unread_count((int) $u['id']) : 0, 'money' => money_public()]);

    case 'POST auth/signup':
        $name = strtolower(ltrim(text_in(body(), 'username', 21, 'Username'), '@'));
        if (!preg_match(USERNAME_RE, $name)) {
            fail(400, 'Usernames are 3–20 characters: letters, numbers and _ only.');
        }
        $email = email_in();
        $password = password_in();
        rate_limit('signup-ip:' . client_ip(), 15, 3600);
        if (in_array($name, RESERVED, true)) {
            fail(409, 'That username is taken. Try another!');
        }
        $existing = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if ($existing && $existing['email_verified']) {
            fail(409, 'There is already an account with this email. Log in instead, or tap “Forgot password?”.');
        }
        // Free usernames held by sign-ups that were never verified within a day.
        q('DELETE FROM users WHERE username = ? AND email_verified = 0 AND created_at < ?', [$name, gmdate('Y-m-d H:i:s', time() - 86400)]);
        $owner = q('SELECT email FROM users WHERE username = ?', [$name])->fetchColumn();
        if ($owner !== false && $owner !== $email) {
            fail(409, 'That username is taken. Try another!');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($existing) {
            q('UPDATE users SET username = ?, password_hash = ? WHERE id = ?', [$name, $hash, $existing['id']]);
        } else {
            q('INSERT INTO users (email, username, password_hash, email_verified, referred_by, created_at) VALUES (?, ?, ?, 0, ?, ?)', [$email, $name, $hash, referrer_id($name), now()]);
        }
        send_code($email, 'verify');
        json_out(['needsVerification' => true, 'email' => $email]);

    case 'POST auth/verify':
        $email = email_in();
        $user = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if (!$user) {
            fail(400, 'That code has expired. Please sign up again.');
        }
        use_code($email, 'verify');
        q('UPDATE users SET email_verified = 1 WHERE id = ?', [$user['id']]);
        start_session($user);

    case 'POST auth/resend':
        $email = email_in();
        $user = q('SELECT email_verified FROM users WHERE email = ?', [$email])->fetch();
        if ($user && !$user['email_verified']) {
            send_code($email, 'verify');
        }
        json_out(['sent' => true]);

    case 'POST auth/google':
        // "Sign in with Google": the browser gets a signed token from Google; we ask Google to confirm it.
        $clientId = google_client_id();
        if ($clientId === '') {
            fail(400, 'Google sign-in isn\'t set up yet.');
        }
        rate_limit('google-ip:' . client_ip(), 30, 900, 'Too many attempts. Please wait a few minutes and try again.');
        $info = google_token_info((string) (body()['credential'] ?? ''));
        $ok = $info
            && ($info['aud'] ?? '') === $clientId
            && in_array($info['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
            && (int) ($info['exp'] ?? 0) > time()
            && in_array($info['email_verified'] ?? '', [true, 'true'], true)
            && filter_var($info['email'] ?? '', FILTER_VALIDATE_EMAIL);
        if (!$ok) {
            fail(400, 'Google sign-in didn\'t work. Please try again.');
        }
        $email = strtolower((string) $info['email']);
        $user = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if ($user) {
            // Google has confirmed this email belongs to them.
            if (!$user['email_verified']) {
                // An unfinished email sign-up: its password was never confirmed, so it can't be trusted.
                q('UPDATE users SET email_verified = 1, password_hash = NULL WHERE id = ?', [$user['id']]);
                $user['email_verified'] = 1;
                $user['password_hash'] = null;
            }
        } else {
            // New here: they pick a username next.
            q('INSERT INTO users (email, email_verified, referred_by, created_at) VALUES (?, 1, ?, ?)', [$email, referrer_id(null), now()]);
            $user = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        }
        start_session($user);

    case 'POST auth/login':
        $login = strtolower(ltrim(text_in(body(), 'login', 190, 'Email or username'), '@'));
        $password = (string) (body()['password'] ?? '');
        rate_limit('login-ip:' . client_ip(), 30, 900, 'Too many login attempts. Please wait 15 minutes and try again.');
        rate_limit('login-acct:' . $login, 10, 900, 'Too many login attempts for this account. Please wait 15 minutes, or tap “Forgot password?”.');
        $user = q('SELECT * FROM users WHERE ' . (strpos($login, '@') !== false ? 'email' : 'username') . ' = ?', [$login])->fetch();
        if ($user && !$user['password_hash']) {
            fail(400, 'This account doesn\'t have a password yet. Tap “Forgot password?” to set one.');
        }
        if (!$user || !password_verify($password, $user['password_hash'])) {
            fail(400, 'That email/username or password is wrong.');
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        if ($user['is_banned']) {
            fail(403, 'This account has been suspended.');
        }
        if (!$user['email_verified']) {
            send_code($user['email'], 'verify');
            json_out(['needsVerification' => true, 'email' => $user['email']]);
        }
        start_session($user);

    case 'POST auth/forgot':
        $email = email_in();
        $user = q('SELECT is_banned FROM users WHERE email = ?', [$email])->fetch();
        if ($user && !$user['is_banned']) {
            send_code($email, 'reset');
        } else {
            rate_limit('code-ip:' . client_ip(), 20, 3600); // same limit either way, so this can't be used to probe for accounts
        }
        json_out(['sent' => true]);

    case 'POST auth/reset':
        $email = email_in();
        $password = password_in();
        $user = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if (!$user) {
            fail(400, 'That code has expired. Tap “Send a new code”.');
        }
        use_code($email, 'reset');
        // A new password logs out every other device, and proves the email belongs to them.
        q('UPDATE users SET password_hash = ?, email_verified = 1 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        q('DELETE FROM sessions WHERE user_id = ?', [$user['id']]);
        start_session($user);

    case 'POST auth/logout':
        $token = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
        if ($token !== '') {
            q('DELETE FROM sessions WHERE token_hash = ?', [hash('sha256', $token)]);
        }
        json_out(['ok' => true]);

    case 'POST username':
        $u = require_user(false);
        if ($u['username']) {
            fail(400, 'You already have a username.');
        }
        $name = strtolower(ltrim(text_in(body(), 'username', 21, 'Username'), '@'));
        if (!preg_match(USERNAME_RE, $name)) {
            fail(400, 'Usernames are 3–20 characters: letters, numbers and _ only.');
        }
        if (in_array($name, RESERVED, true)) {
            fail(409, 'That username is taken. Try another!');
        }
        try {
            q('UPDATE users SET username = ? WHERE id = ? AND username IS NULL', [$name, $u['id']]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                fail(409, 'That username is taken. Try another!');
            }
            throw $e;
        }
        $u['username'] = $name;
        json_out(['user' => user_out($u)]);

    case 'POST account/delete':
        $u = require_user(false);
        delete_user((int) $u['id']);
        json_out(['ok' => true]);

    // ---------- Settings (your own account) ----------

    // ---------- Contact page ----------

    // The site's own mailbox (the one it sends sign-up codes from), shown on the contact page.
    case 'GET contact-info':
        json_out(['email' => contact_email()]);

    case 'POST contact':
        $b = body();
        if (trim((string) ($b['website'] ?? '')) !== '') {
            json_out(['ok' => true]); // filled-in hidden field: a spam bot
        }
        $name = text_in($b, 'name', 80, 'Name', false);
        $from = strtolower(text_in($b, 'email', 190, 'Email'));
        if (!filter_var($from, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/', $from)) {
            fail(400, 'Please enter a valid email address so we can reply.');
        }
        $topic = text_in($b, 'topic', 40, 'Subject', false) ?: 'Question';
        $msg = text_in($b, 'message', 3000, 'Message');
        if (mb_strlen($msg) < 10) {
            fail(400, 'Please write a little more so we can help.');
        }
        rate_limit('contact-ip:' . client_ip(), 5, 3600, "You've sent several messages already. Please try again later.");
        rate_limit('contact-all', 100, 86400, 'Please email us directly instead.');
        $u = current_user();
        $who = ($name !== '' ? $name : 'Someone') . " <$from>" . ($u && $u['username'] ? " (@{$u['username']})" : '');
        $text = "New message from the DogPic contact page\n\nFrom: $who\nSubject: $topic\n\n$msg\n\n(Reply to this email to answer them.)";
        $h = fn ($s) => nl2br(htmlspecialchars($s, ENT_QUOTES, 'UTF-8'));
        $html = '<div style="font-family:Arial,sans-serif;max-width:560px;padding:16px;color:#2b2118"><h2>📬 DogPic contact form</h2>'
            . '<p><strong>From:</strong> ' . $h($who) . '<br><strong>Subject:</strong> ' . $h($topic) . '</p>'
            . '<p style="background:#fff3e8;border-radius:10px;padding:14px">' . $h($msg) . '</p>'
            . '<p style="color:#7a6a5c;font-size:13px">Reply to this email to answer them.</p></div>';
        try {
            send_mail(contact_email(), "DogPic contact: $topic", $text, $html, ['Reply-To: ' . $from]);
        } catch (Throwable $e) {
            error_log('DogPic contact: ' . $e->getMessage());
            fail(502, "We couldn't send your message right now. Please email us directly.");
        }
        json_out(['ok' => true]);

    case 'GET me':
        $u = require_user();
        $row = q('SELECT * FROM users WHERE id = ?', [$u['id']])->fetch();
        json_out(['me' => [
            'id' => (string) $row['id'],
            'username' => $row['username'],
            'email' => $row['email'],
            'displayName' => $row['display_name'] ?? '',
            'bio' => $row['bio'] ?? '',
            'location' => $row['location'] ?? '',
            'avatar' => avatar_url($row['avatar_path']),
            'hasPassword' => (bool) $row['password_hash'],
            'notifyEmail' => (bool) $row['notify_email'],
            'digestEmail' => (bool) ($row['digest_email'] ?? 1),
            'featureOk' => (bool) ($row['feature_ok'] ?? 0),
            'createdAt' => iso($row['created_at']),
            'isOfficial' => $row['username'] === OFFICIAL,
            'plus' => is_plus($row),
            'plusUntil' => is_plus($row) ? iso($row['plus_until']) : null,
            'counts' => [
                'posts' => (int) q('SELECT COUNT(*) FROM posts WHERE user_id = ?', [$u['id']])->fetchColumn(),
                'likesGiven' => (int) q('SELECT COUNT(*) FROM likes WHERE user_id = ?', [$u['id']])->fetchColumn(),
                'comments' => (int) q('SELECT COUNT(*) FROM comments WHERE user_id = ?', [$u['id']])->fetchColumn(),
                'devices' => (int) q('SELECT COUNT(*) FROM sessions WHERE user_id = ? AND expires_at > UTC_TIMESTAMP()', [$u['id']])->fetchColumn(),
            ],
        ]]);

    case 'POST me/profile':
        $u = require_user();
        $b = body();
        $name = text_in($b, 'displayName', 40, 'Display name', false);
        $bio = text_in($b, 'bio', 300, 'Bio', false);
        $loc = text_in($b, 'location', 60, 'Location', false);
        $bio = preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $bio));
        rate_limit('profile:' . $u['id'], 60, 3600);
        q('UPDATE users SET display_name = ?, bio = ?, location = ? WHERE id = ?',
            [$name === '' ? null : $name, $bio === '' ? null : $bio, $loc === '' ? null : $loc, $u['id']]);
        json_out(['ok' => true]);

    case 'POST me/notify':
        $u = require_user();
        if (array_key_exists('email', body())) {
            q('UPDATE users SET notify_email = ? WHERE id = ?', [empty(body()['email']) ? 0 : 1, $u['id']]);
        }
        if (array_key_exists('feature', body())) {
            q('UPDATE users SET feature_ok = ? WHERE id = ?', [empty(body()['feature']) ? 0 : 1, $u['id']]);
        }
        if (array_key_exists('digest', body())) {
            q('UPDATE users SET digest_email = ? WHERE id = ?', [empty(body()['digest']) ? 0 : 1, $u['id']]);
        }
        json_out(['ok' => true]);

    // ---------- Notifications (🔔) ----------

    case 'GET notifications':
        $u = require_user();
        json_out(['notifications' => notifications_for((int) $u['id'], (int) ($_GET['offset'] ?? 0))]);

    case 'GET notifications/unread':
        $u = current_user();
        json_out(['unread' => $u && $u['username'] ? unread_count((int) $u['id']) : 0]);

    case 'POST notifications/read':
        $u = require_user();
        q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $u['id']]);
        json_out(['ok' => true]);

    // One-click unsubscribe link from notification emails (works without logging in).
    case 'GET unsubscribe':
    case 'POST unsubscribe':
        $uid = (int) ($_GET['u'] ?? 0);
        $ok = $uid > 0 && hash_equals(unsubscribe_token($uid), (string) ($_GET['t'] ?? ''));
        $digest = ($_GET['what'] ?? '') === 'digest';
        if ($ok) {
            q('UPDATE users SET ' . ($digest ? 'digest_email' : 'notify_email') . ' = 0 WHERE id = ?', [$uid]);
        }
        if ($isPost) {
            json_out(['ok' => $ok], $ok ? 200 : 400);
        }
        http_response_code($ok ? 200 : 400);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        $site = htmlspecialchars(rtrim((string) cfg('site_url', 'https://dogpic.net'), '/'));
        echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>DogPic emails</title>'
            . '<div style="font-family:Arial,sans-serif;max-width:460px;margin:60px auto;padding:24px;text-align:center;color:#2b2118">'
            . '<p style="font-size:48px;margin:0">🐶</p>'
            . ($ok ? '<h1>You\'re unsubscribed</h1><p>' . ($digest ? 'We won\'t send you the weekly top dogs email or reminders any more.' : 'We won\'t email you about likes and comments any more.') . ' You can turn it back on in Settings.</p>'
                   : '<h1>That link didn\'t work</h1><p>You can turn notification emails off in Settings.</p>')
            . '<p><a href="' . $site . '/#/settings" style="color:#a93d0c">Open Settings</a> · <a href="' . $site . '/" style="color:#a93d0c">Back to DogPic</a></p></div>';
        exit;

    case 'POST me/avatar':
        $u = require_user();
        rate_limit('avatar:' . $u['id'], 20, 3600);
        $path = save_upload($_FILES['photo'] ?? [], true, 400);
        $old = q('SELECT avatar_path FROM users WHERE id = ?', [$u['id']])->fetchColumn();
        q('UPDATE users SET avatar_path = ? WHERE id = ?', [$path, $u['id']]);
        if ($old) {
            delete_image($old);
        }
        json_out(['avatar' => avatar_url($path)]);

    case 'POST me/avatar/delete':
        $u = require_user();
        $old = q('SELECT avatar_path FROM users WHERE id = ?', [$u['id']])->fetchColumn();
        q('UPDATE users SET avatar_path = NULL WHERE id = ?', [$u['id']]);
        if ($old) {
            delete_image($old);
        }
        json_out(['ok' => true]);

    case 'POST me/username':
        $u = require_user();
        if ($u['username'] === OFFICIAL) {
            fail(400, "The official account's username can't be changed.");
        }
        $name = strtolower(ltrim(text_in(body(), 'username', 21, 'Username'), '@'));
        if (!preg_match(USERNAME_RE, $name)) {
            fail(400, 'Usernames are 3–20 characters: letters, numbers and _ only.');
        }
        if ($name === $u['username']) {
            json_out(['user' => user_out($u)]);
        }
        if (in_array($name, RESERVED, true)) {
            fail(409, 'That username is taken. Try another!');
        }
        rate_limit('rename:' . $u['id'], 3, 86400, 'You can change your username 3 times a day. Try again tomorrow.');
        try {
            q('UPDATE users SET username = ? WHERE id = ?', [$name, $u['id']]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                fail(409, 'That username is taken. Try another!');
            }
            throw $e;
        }
        $u['username'] = $name;
        json_out(['user' => user_out($u)]);

    case 'POST me/password':
        $u = require_user();
        rate_limit('chpass:' . $u['id'], 10, 3600, 'Too many tries. Please wait an hour and try again.');
        $hash = q('SELECT password_hash FROM users WHERE id = ?', [$u['id']])->fetchColumn();
        if ($hash && !password_verify((string) (body()['current'] ?? ''), $hash)) {
            fail(400, 'Your current password is wrong.');
        }
        $new = password_in('password');
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        // Log out everywhere else: someone who knew the old password loses access.
        q('DELETE FROM sessions WHERE user_id = ? AND token_hash <> ?', [$u['id'], hash('sha256', (string) $_SERVER['HTTP_X_AUTH_TOKEN'])]);
        json_out(['ok' => true]);

    case 'POST me/logout-others':
        $u = require_user(false);
        $n = q('DELETE FROM sessions WHERE user_id = ? AND token_hash <> ?', [$u['id'], hash('sha256', (string) $_SERVER['HTTP_X_AUTH_TOKEN'])])->rowCount();
        json_out(['loggedOut' => $n]);

    case 'GET me/liked':
        $u = require_user();
        $rows = q(POST_SELECT . ' JOIN likes l ON l.post_id = p.id WHERE l.user_id = ? AND p.is_hidden = 0 ORDER BY l.created_at DESC LIMIT 60', [$u['id']])->fetchAll();
        json_out(['posts' => array_map('post_out', $rows)]);

    case 'GET me/export':
        $u = require_user(false);
        rate_limit('export:' . $u['id'], 10, 3600);
        $row = q('SELECT email, username, display_name, bio, location, email_verified, created_at FROM users WHERE id = ?', [$u['id']])->fetch();
        $site = rtrim((string) cfg('site_url', 'https://dogpic.net'), '/');
        json_out(['export' => [
            'exportedAt' => iso(now()),
            'account' => $row,
            'posts' => array_map(fn ($p) => [
                'id' => $p['id'], 'dogName' => $p['dog_name'], 'breed' => $p['breed'], 'caption' => $p['caption'],
                'photo' => $site . '/uploads/' . $p['image_path'], 'likes' => (int) $p['like_count'],
                'comments' => (int) $p['comment_count'], 'createdAt' => iso($p['created_at']),
            ], q('SELECT * FROM posts WHERE user_id = ? ORDER BY id', [$u['id']])->fetchAll()),
            'comments' => q('SELECT post_id, body, created_at FROM comments WHERE user_id = ? ORDER BY id', [$u['id']])->fetchAll(),
            'likes' => q('SELECT post_id, created_at FROM likes WHERE user_id = ? ORDER BY created_at', [$u['id']])->fetchAll(),
        ]]);

    // ---------- Posts ----------

    case 'GET posts':
        try {
            post_starter_photos(true); // posts any new photo from starter/dogs.json as @dogpic
        } catch (Throwable $e) {
            error_log('DogPic starter photos: ' . $e->getMessage()); // never break the feed over this
        }
        $where = ['p.is_hidden = 0'];
        $args = [];
        if (($b = trim((string) ($_GET['breed'] ?? ''))) !== '') {
            $where[] = 'p.breed = ?';
            $args[] = mb_substr($b, 0, 60);
        }
        if (($uid = (string) ($_GET['userId'] ?? '')) !== '') {
            $where[] = 'p.user_id = ?';
            $args[] = int_in($uid);
        }
        if (($cid = (string) ($_GET['contestId'] ?? '')) !== '') {
            $where[] = 'p.contest_id = ?';
            $args[] = int_in($cid);
        }
        if (!empty($_GET['following'])) {
            // "Following" tab: photos from people you follow.
            $me = require_user();
            $where[] = 'p.user_id IN (SELECT followee_id FROM follows WHERE follower_id = ?)';
            $args[] = $me['id'];
        }
        if (($cd = (string) ($_GET['challengeDate'] ?? '')) !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cd)) {
                fail(400, 'Invalid date.');
            }
            $where[] = 'p.challenge_date = ?';
            $args[] = $cd;
        }
        foreach (['since' => '>=', 'until' => '<'] as $k => $op) {
            if (($v = (string) ($_GET[$k] ?? '')) !== '') {
                $t = strtotime($v);
                if ($t === false) {
                    fail(400, 'Invalid date.');
                }
                $where[] = "p.created_at $op ?";
                $args[] = gmdate('Y-m-d H:i:s', $t);
            }
        }
        if (($term = trim((string) ($_GET['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes(mb_substr($term, 0, 60), '%_\\') . '%';
            $where[] = '(p.dog_name LIKE ? OR p.breed LIKE ? OR p.caption LIKE ? OR u.username LIKE ?)';
            array_push($args, $like, $like, $like, $like);
        }
        $order = ($_GET['sort'] ?? '') === 'top' ? 'p.like_count DESC, p.id DESC' : 'p.id DESC';
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 12)));
        $offset = max(0, min(100000, (int) ($_GET['offset'] ?? 0)));
        $rows = q(POST_SELECT . ' WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT $limit OFFSET $offset", $args)->fetchAll();
        // Which of these the viewer has liked, so the app can show the hearts without a second request.
        $liked = [];
        if ($rows && ($viewer = current_user())) {
            $ids = implode(',', array_map(fn ($r) => (int) $r['id'], $rows));
            $liked = array_map('strval', q("SELECT post_id FROM likes WHERE user_id = ? AND post_id IN ($ids)", [$viewer['id']])->fetchAll(PDO::FETCH_COLUMN));
        }
        json_out(['posts' => array_map('post_out', $rows), 'liked' => $liked]);

    case 'GET posts/pick':
        // The sidebar's "Dog of the Day": yesterday's most-liked photo, else this week's, else the most-liked ever.
        $pick = null;
        foreach ([[gmdate('Y-m-d 00:00:00', time() - 86400), gmdate('Y-m-d 00:00:00')], [gmdate('Y-m-d 00:00:00', time() - 7 * 86400), null], [null, null]] as [$since, $until]) {
            $pick = q(POST_SELECT . ' WHERE p.is_hidden = 0' . ($since ? ' AND p.created_at >= ?' : '') . ($until ? ' AND p.created_at < ?' : '')
                . ' ORDER BY p.like_count DESC, p.id DESC LIMIT 1', array_values(array_filter([$since, $until])))->fetch();
            if ($pick) {
                break;
            }
        }
        json_out(['post' => $pick ? post_out($pick) : null]);

    case 'GET posts/random':
        // 🎲 "Random pup": any visible photo.
        $n = (int) q('SELECT COUNT(*) FROM posts WHERE is_hidden = 0')->fetchColumn();
        $id = $n ? q('SELECT id FROM posts WHERE is_hidden = 0 ORDER BY id LIMIT 1 OFFSET ' . random_int(0, $n - 1))->fetchColumn() : null;
        json_out(['id' => $id ? (string) $id : null]);

    case 'GET post':
        $id = int_in($_GET['id'] ?? '');
        $row = q(POST_SELECT . ' WHERE p.id = ?', [$id])->fetch();
        $u = current_user();
        if (!$row || ($row['is_hidden'] && !is_admin($u) && (!$u || $u['id'] != $row['user_id']))) {
            json_out(['post' => null]);
        }
        json_out(['post' => post_out($row)]);

    case 'POST posts':
        $u = require_user();
        rate_limit('post:' . $u['id'], 30, 86400, "You've posted a lot today! Please come back tomorrow.");
        $src = $_POST;
        $dogName = text_in($src, 'dogName', 40, "Your dog's name");
        $breed = text_in($src, 'breed', 60, 'Breed');
        $caption = text_in($src, 'caption', 300, 'Caption', false);
        $challenge = !empty($src['challenge']) && $src['challenge'] !== 'false' ? gmdate('Y-m-d') : null;
        $contest = contest_for_new_post($src['contestId'] ?? null);
        $path = save_upload($_FILES['photo'] ?? []);
        $dogId = dog_for((int) $u['id'], $dogName, $breed);
        // Use the dog's name as first written (so "rex" and "Rex" stay one dog with one spelling).
        $dogName = (string) q('SELECT name FROM dogs WHERE id = ?', [$dogId])->fetchColumn() ?: $dogName;
        q('INSERT INTO posts (user_id, image_path, dog_name, breed, caption, challenge_date, contest_id, dog_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$u['id'], $path, $dogName, $breed, $caption, $challenge, $contest, $dogId, now()]);
        $row = q(POST_SELECT . ' WHERE p.id = ?', [db()->lastInsertId()])->fetch();
        indexnow_post($row);
        claim_founder_spot($u);
        // A member someone invited just shared their first dog: tell the person who invited them (once).
        $inv = q('SELECT referred_by FROM users WHERE id = ? AND referred_by IS NOT NULL AND invite_notified = 0', [$u['id']])->fetchColumn();
        if ($inv && q('UPDATE users SET invite_notified = 1 WHERE id = ? AND invite_notified = 0', [$u['id']])->rowCount()) {
            notify((int) $inv, (int) $u['id'], 'invite', (int) $row['id']);
        }
        json_out(['post' => post_out($row)]);

    case 'POST post/delete':
        $u = require_user();
        $id = int_in(body()['id'] ?? '');
        $row = q('SELECT user_id, image_path FROM posts WHERE id = ?', [$id])->fetch();
        if (!$row) {
            json_out(['ok' => true]);
        }
        if ($row['user_id'] != $u['id'] && !is_admin($u)) {
            fail(403, 'You can only delete your own posts.');
        }
        q('DELETE FROM posts WHERE id = ?', [$id]);
        delete_image($row['image_path']);
        json_out(['ok' => true]);

    // ---------- Likes ----------

    case 'GET liked':
        $u = current_user();
        $ids = array_slice(array_filter(explode(',', (string) ($_GET['ids'] ?? '')), 'ctype_digit'), 0, 200);
        if (!$u || !$ids) {
            json_out(['ids' => []]);
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = q("SELECT post_id FROM likes WHERE user_id = ? AND post_id IN ($marks)", array_merge([$u['id']], array_map('intval', $ids)))
            ->fetchAll(PDO::FETCH_COLUMN);
        json_out(['ids' => array_map('strval', $rows)]);

    case 'POST like':
        $u = require_user();
        $id = int_in(body()['postId'] ?? '');
        rate_limit('like:' . $u['id'], 600, 3600);
        $pdo = db();
        $pdo->beginTransaction();
        if (!empty(body()['like'])) {
            $owner = q('SELECT user_id FROM posts WHERE id = ?', [$id])->fetchColumn();
            if (!$owner) {
                $pdo->rollBack();
                fail(404, 'That post no longer exists.');
            }
            if (q('INSERT IGNORE INTO likes (post_id, user_id, created_at) VALUES (?, ?, ?)', [$id, $u['id'], now()])->rowCount()) {
                q('UPDATE posts SET like_count = like_count + 1 WHERE id = ?', [$id]);
                notify((int) $owner, (int) $u['id'], 'like', $id);
            }
        } elseif (q('DELETE FROM likes WHERE post_id = ? AND user_id = ?', [$id, $u['id']])->rowCount()) {
            q('UPDATE posts SET like_count = GREATEST(CAST(like_count AS SIGNED) - 1, 0) WHERE id = ?', [$id]);
            // An unseen "loved your photo" goes away again if they change their mind.
            q("DELETE FROM notifications WHERE type = 'like' AND actor_id = ? AND post_id = ? AND read_at IS NULL", [$u['id'], $id]);
        }
        $pdo->commit();
        $n = q('SELECT like_count FROM posts WHERE id = ?', [$id])->fetchColumn();
        json_out(['likes' => (int) $n]);

    // ---------- Comments ----------

    case 'GET comments':
        $id = int_in($_GET['postId'] ?? '');
        $rows = q('SELECT c.id, c.post_id, c.user_id, c.body, c.created_at, u.username, u.avatar_path
                   FROM comments c JOIN users u ON u.id = c.user_id
                   WHERE c.post_id = ? ORDER BY c.id LIMIT 300', [$id])->fetchAll();
        json_out(['comments' => array_map(fn ($c) => [
            'id' => (string) $c['id'], 'postId' => (string) $c['post_id'], 'userId' => (string) $c['user_id'],
            'username' => $c['username'], 'avatar' => avatar_url($c['avatar_path']),
            'body' => $c['body'], 'createdAt' => iso($c['created_at']),
        ], $rows)]);

    case 'POST comment':
        $u = require_user();
        $id = int_in(body()['postId'] ?? '');
        $text = text_in(body(), 'body', 500, 'Comment');
        rate_limit('comment:' . $u['id'], 60, 3600, "You're commenting very fast. Take a short break and try again.");
        $owner = q('SELECT user_id FROM posts WHERE id = ? AND is_hidden = 0', [$id])->fetchColumn();
        if (!$owner) {
            fail(404, 'That post no longer exists.');
        }
        q('INSERT INTO comments (post_id, user_id, body, created_at) VALUES (?, ?, ?, ?)', [$id, $u['id'], $text, now()]);
        $cid = db()->lastInsertId();
        q('UPDATE posts SET comment_count = comment_count + 1 WHERE id = ?', [$id]);
        notify((int) $owner, (int) $u['id'], 'comment', $id, (int) $cid);
        notify_mentions($text, (int) $u['id'], $id, (int) $cid, [(int) $owner, (int) $u['id']]);
        json_out(['comment' => [
            'id' => (string) $cid, 'postId' => (string) $id, 'userId' => (string) $u['id'],
            'username' => $u['username'], 'avatar' => avatar_url($u['avatar_path'] ?? null),
            'body' => $text, 'createdAt' => iso(now()),
        ]]);

    case 'POST comment/delete':
        $u = require_user();
        $id = int_in(body()['id'] ?? '');
        $c = q('SELECT c.user_id, c.post_id, p.user_id AS post_owner FROM comments c JOIN posts p ON p.id = c.post_id WHERE c.id = ?', [$id])->fetch();
        if (!$c) {
            json_out(['ok' => true]);
        }
        if ($c['user_id'] != $u['id'] && $c['post_owner'] != $u['id'] && !is_admin($u)) {
            fail(403, "You can't delete that comment.");
        }
        if (q('DELETE FROM comments WHERE id = ?', [$id])->rowCount()) {
            q('UPDATE posts SET comment_count = GREATEST(CAST(comment_count AS SIGNED) - 1, 0) WHERE id = ?', [$c['post_id']]);
        }
        json_out(['ok' => true]);

    // ---------- Profiles ----------

    case 'GET profile':
        $name = strtolower((string) ($_GET['username'] ?? ''));
        if (!preg_match(USERNAME_RE, $name)) {
            json_out(['profile' => null]);
        }
        $user = q('SELECT id, username, display_name, bio, location, avatar_path, created_at, plus_until, founder_no FROM users WHERE username = ? AND is_banned = 0', [$name])->fetch();
        if (!$user) {
            json_out(['profile' => null]);
        }
        $posts = q('SELECT created_at, like_count, challenge_date, breed FROM posts WHERE user_id = ? AND is_hidden = 0', [$user['id']])->fetchAll();
        $comments = (int) q('SELECT COUNT(*) FROM comments WHERE user_id = ?', [$user['id']])->fetchColumn();
        $viewer = current_user();
        json_out(['profile' => [
            'followers' => (int) q('SELECT COUNT(*) FROM follows f JOIN users u ON u.id = f.follower_id AND u.is_banned = 0 WHERE f.followee_id = ?', [$user['id']])->fetchColumn(),
            'following' => (int) q('SELECT COUNT(*) FROM follows f JOIN users u ON u.id = f.followee_id AND u.is_banned = 0 WHERE f.follower_id = ?', [$user['id']])->fetchColumn(),
            'isFollowing' => $viewer && (bool) q('SELECT 1 FROM follows WHERE follower_id = ? AND followee_id = ?', [$viewer['id'], $user['id']])->fetch(),
            'user' => [
                'id' => (string) $user['id'], 'username' => $user['username'], 'createdAt' => iso($user['created_at']),
                'displayName' => $user['display_name'] ?? '', 'bio' => $user['bio'] ?? '', 'location' => $user['location'] ?? '',
                'avatar' => avatar_url($user['avatar_path']),
                'plus' => is_plus($user),
                'founderNo' => $user['founder_no'] ? (int) $user['founder_no'] : null,
            ],
            'posts' => array_map(fn ($p) => [
                'createdAt' => iso($p['created_at']), 'likes' => (int) $p['like_count'],
                'challengeDate' => $p['challenge_date'], 'breed' => $p['breed'],
            ], $posts),
            'commentCount' => $comments,
            'invites' => invite_count((int) $user['id']),
        ]]);

    // ---------- Reports & moderation ----------

    case 'POST report':
        $u = require_user();
        $id = int_in(body()['postId'] ?? '');
        $reason = text_in(body(), 'reason', 200, 'Reason');
        rate_limit('report:' . $u['id'], 30, 86400);
        if (q('INSERT IGNORE INTO reports (post_id, user_id, reason, created_at) VALUES (?, ?, ?, ?)', [$id, $u['id'], $reason, now()])->rowCount()) {
            // is_hidden is set first: MySQL applies SET assignments left to right.
            q('UPDATE posts SET is_hidden = IF(report_count + 1 >= ?, 1, is_hidden),
                 report_count = report_count + 1 WHERE id = ?', [(int) cfg('auto_hide_reports', 3), $id]);
        }
        json_out(['ok' => true]);


    // ---------- Admin dashboard (dogpic.net/adminaccess/1) ----------

    case 'GET admin/stats':
        require_admin();
        $one = fn (string $sql, array $a = []) => (int) q($sql, $a)->fetchColumn();
        $ago = fn (int $s) => gmdate('Y-m-d H:i:s', time() - $s);
        $days = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', time() - $i * 86400);
            $days[$d] = ['date' => $d, 'users' => 0, 'posts' => 0, 'comments' => 0, 'likes' => 0];
        }
        $since = array_key_first($days) . ' 00:00:00';
        foreach (['users' => 'users', 'posts' => 'posts', 'comments' => 'comments', 'likes' => 'likes'] as $k => $table) {
            foreach (q("SELECT DATE(created_at) d, COUNT(*) n FROM $table WHERE created_at >= ? GROUP BY d", [$since])->fetchAll() as $r) {
                if (isset($days[$r['d']])) {
                    $days[$r['d']][$k] = (int) $r['n'];
                }
            }
        }
        json_out(['stats' => [
            'users' => $one('SELECT COUNT(*) FROM users'),
            'usersVerified' => $one('SELECT COUNT(*) FROM users WHERE email_verified = 1 AND username IS NOT NULL'),
            'usersBanned' => $one('SELECT COUNT(*) FROM users WHERE is_banned = 1'),
            'usersToday' => $one('SELECT COUNT(*) FROM users WHERE created_at >= ?', [gmdate('Y-m-d 00:00:00')]),
            'users7d' => $one('SELECT COUNT(*) FROM users WHERE created_at >= ?', [$ago(7 * 86400)]),
            'onlineNow' => $one('SELECT COUNT(*) FROM users WHERE last_seen_at >= ?', [$ago(15 * 60)]),
            'active24h' => $one('SELECT COUNT(*) FROM users WHERE last_seen_at >= ?', [$ago(86400)]),
            'active7d' => $one('SELECT COUNT(*) FROM users WHERE last_seen_at >= ?', [$ago(7 * 86400)]),
            'posts' => $one('SELECT COUNT(*) FROM posts'),
            'postsHidden' => $one('SELECT COUNT(*) FROM posts WHERE is_hidden = 1'),
            'postsReported' => $one('SELECT COUNT(*) FROM posts WHERE report_count > 0'),
            'postsToday' => $one('SELECT COUNT(*) FROM posts WHERE created_at >= ?', [gmdate('Y-m-d 00:00:00')]),
            'comments' => $one('SELECT COUNT(*) FROM comments'),
            'likes' => $one('SELECT COUNT(*) FROM likes'),
            'days' => array_values($days),
            'topBreeds' => q('SELECT breed, COUNT(*) n FROM posts GROUP BY breed ORDER BY n DESC LIMIT 8')->fetchAll(),
            'topUsers' => q('SELECT u.username, COUNT(p.id) posts, COALESCE(SUM(p.like_count), 0) likes FROM users u JOIN posts p ON p.user_id = u.id
                             GROUP BY u.id ORDER BY likes DESC, posts DESC LIMIT 8')->fetchAll(),
        ]]);

    case 'GET admin/users':
        require_admin();
        $where = ['1=1'];
        $args = [];
        if (($term = trim((string) ($_GET['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes(mb_substr($term, 0, 100), '%_\\') . '%';
            $where[] = '(u.email LIKE ? OR u.username LIKE ? OR u.display_name LIKE ?)';
            array_push($args, $like, $like, $like);
        }
        $filter = (string) ($_GET['filter'] ?? '');
        if ($filter === 'banned') {
            $where[] = 'u.is_banned = 1';
        } elseif ($filter === 'unverified') {
            $where[] = '(u.email_verified = 0 OR u.username IS NULL)';
        } elseif ($filter === 'online') {
            $where[] = 'u.last_seen_at >= ?';
            $args[] = gmdate('Y-m-d H:i:s', time() - 15 * 60);
        }
        $offset = max(0, min(100000, (int) ($_GET['offset'] ?? 0)));
        $rows = q('SELECT u.*,
                     (SELECT COUNT(*) FROM posts WHERE user_id = u.id) posts,
                     (SELECT COUNT(*) FROM comments WHERE user_id = u.id) comments,
                     (SELECT COUNT(*) FROM likes WHERE user_id = u.id) likes_given
                   FROM users u WHERE ' . implode(' AND ', $where) . " ORDER BY u.id DESC LIMIT 50 OFFSET $offset", $args)->fetchAll();
        json_out(['users' => array_map(fn ($r) => [
            'id' => (string) $r['id'], 'email' => $r['email'], 'username' => $r['username'],
            'displayName' => $r['display_name'] ?? '', 'avatar' => avatar_url($r['avatar_path']),
            'verified' => (bool) $r['email_verified'], 'hasPassword' => (bool) $r['password_hash'],
            'banned' => (bool) $r['is_banned'], 'isAdmin' => is_admin($r), 'isOfficial' => $r['username'] === OFFICIAL,
            'createdAt' => iso($r['created_at']), 'lastSeen' => iso($r['last_seen_at']),
            'posts' => (int) $r['posts'], 'comments' => (int) $r['comments'], 'likesGiven' => (int) $r['likes_given'],
            'plus' => is_plus($r), 'plusUntil' => is_plus($r) ? iso($r['plus_until']) : null, 'plusPaid' => !empty($r['stripe_customer']),
        ], $rows)]);

    case 'POST admin/user':
        $admin = require_admin();
        $id = int_in(body()['id'] ?? '');
        $action = (string) (body()['action'] ?? '');
        $target = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
        if (!$target) {
            fail(404, 'That user no longer exists.');
        }
        if ($action === 'unban') {
            q('UPDATE users SET is_banned = 0 WHERE id = ?', [$id]);
        } elseif ($action === 'verify') {
            q('UPDATE users SET email_verified = 1 WHERE id = ?', [$id]);
        } elseif ($action === 'ban' || $action === 'delete') {
            if ($target['id'] == $admin['id'] || is_admin($target) || $target['username'] === OFFICIAL) {
                fail(400, "You can't do that to an admin or the official account.");
            }
            $action === 'ban' ? ban_user($id, $admin) : delete_user($id);
        } else {
            fail(400, 'Unknown action.');
        }
        json_out(['ok' => true]);

    case 'GET admin/posts':
        require_admin();
        $where = ['1=1'];
        $args = [];
        if (($term = trim((string) ($_GET['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes(mb_substr($term, 0, 60), '%_\\') . '%';
            $where[] = '(p.dog_name LIKE ? OR p.breed LIKE ? OR p.caption LIKE ? OR u.username LIKE ?)';
            array_push($args, $like, $like, $like, $like);
        }
        $filter = (string) ($_GET['filter'] ?? '');
        if ($filter === 'hidden') {
            $where[] = 'p.is_hidden = 1';
        } elseif ($filter === 'reported') {
            $where[] = 'p.report_count > 0';
        }
        $offset = max(0, min(100000, (int) ($_GET['offset'] ?? 0)));
        $rows = q(POST_SELECT . ' WHERE ' . implode(' AND ', $where) . " ORDER BY p.id DESC LIMIT 48 OFFSET $offset", $args)->fetchAll();
        json_out(['posts' => array_map(fn ($r) => post_out($r) + ['hidden' => (bool) $r['is_hidden'], 'reports' => (int) $r['report_count']], $rows)]);

    case 'GET admin/comments':
        require_admin();
        $where = ['1=1'];
        $args = [];
        if (($term = trim((string) ($_GET['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes(mb_substr($term, 0, 60), '%_\\') . '%';
            $where[] = '(c.body LIKE ? OR u.username LIKE ?)';
            array_push($args, $like, $like);
        }
        $offset = max(0, min(100000, (int) ($_GET['offset'] ?? 0)));
        $rows = q('SELECT c.id, c.post_id, c.body, c.created_at, u.username, u.avatar_path, p.dog_name, p.image_path
                   FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
                   WHERE ' . implode(' AND ', $where) . " ORDER BY c.id DESC LIMIT 50 OFFSET $offset", $args)->fetchAll();
        json_out(['comments' => array_map(fn ($c) => [
            'id' => (string) $c['id'], 'postId' => (string) $c['post_id'], 'body' => $c['body'],
            'username' => $c['username'], 'avatar' => avatar_url($c['avatar_path']),
            'dogName' => $c['dog_name'], 'image' => image_url($c['image_path']), 'createdAt' => iso($c['created_at']),
        ], $rows)]);

    case 'GET admin/reports':
        require_admin();
        $rows = q(POST_SELECT . ' WHERE p.report_count > 0 OR p.is_hidden = 1 ORDER BY p.is_hidden DESC, p.report_count DESC, p.id DESC LIMIT 100')->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $reasons = q('SELECT reason, COUNT(*) n FROM reports WHERE post_id = ? GROUP BY reason ORDER BY n DESC', [$r['id']])->fetchAll();
            $out[] = post_out($r) + [
                'hidden' => (bool) $r['is_hidden'],
                'reports' => (int) $r['report_count'],
                'reasons' => array_map(fn ($x) => $x['reason'] . ' ×' . $x['n'], $reasons),
            ];
        }
        json_out(['posts' => $out]);

    case 'POST admin/starter':
        require_admin();
        $added = post_starter_photos();
        if ($added === 0) {
            fail(409, 'All the starter photos are already on the site.');
        }
        json_out(['added' => $added]);

    case 'POST admin/post':
        $admin = require_admin();
        $id = int_in(body()['id'] ?? '');
        $action = (string) (body()['action'] ?? '');
        $row = q('SELECT user_id, image_path FROM posts WHERE id = ?', [$id])->fetch();
        if (!$row) {
            json_out(['ok' => true]);
        }
        if ($action === 'hide') {
            q('UPDATE posts SET is_hidden = 1 WHERE id = ?', [$id]);
        } elseif ($action === 'approve' || $action === 'unhide') {
            q('DELETE FROM reports WHERE post_id = ?', [$id]);
            q('UPDATE posts SET is_hidden = 0, report_count = 0 WHERE id = ?', [$id]);
        } elseif ($action === 'delete') {
            q('DELETE FROM posts WHERE id = ?', [$id]);
            delete_image($row['image_path']);
        } elseif ($action === 'ban') {
            ban_user((int) $row['user_id'], $admin);
        } else {
            fail(400, 'Unknown action.');
        }
        json_out(['ok' => true]);

    default:
        fail(404, 'Not found.');
}

function contact_email(): string
{
    return (string) cfg('contact_email', cfg('mail_from', cfg('smtp_user', 'contact@dogpic.net')));
}

// Deletes an account and everything in it (posts, photos, likes, comments).
function delete_user(int $id): void
{
    $paths = q('SELECT image_path FROM posts WHERE user_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
    $avatar = q('SELECT avatar_path FROM users WHERE id = ?', [$id])->fetchColumn();
    // Fix like/comment counters on other people's posts before the cascade removes this user's rows.
    q('UPDATE posts p JOIN likes l ON l.post_id = p.id SET p.like_count = GREATEST(CAST(p.like_count AS SIGNED) - 1, 0) WHERE l.user_id = ?', [$id]);
    q('UPDATE posts p JOIN (SELECT post_id, COUNT(*) n FROM comments WHERE user_id = ? GROUP BY post_id) c ON c.post_id = p.id
       SET p.comment_count = GREATEST(CAST(p.comment_count AS SIGNED) - c.n, 0)', [$id]);
    q('DELETE FROM users WHERE id = ?', [$id]);
    foreach ($paths as $p) {
        delete_image($p);
    }
    if ($avatar) {
        delete_image($avatar);
    }
}

// Suspends an account: logs it out everywhere, stops it logging in, and deletes its posts.
function ban_user(int $id, array $admin): void
{
    $target = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
    if (!$target || $target['id'] == $admin['id'] || is_admin($target) || $target['username'] === OFFICIAL) {
        fail(400, "You can't ban an admin or the official account.");
    }
    $paths = q('SELECT image_path FROM posts WHERE user_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
    q('UPDATE users SET is_banned = 1 WHERE id = ?', [$id]);
    q('DELETE FROM sessions WHERE user_id = ?', [$id]);
    q('DELETE FROM posts WHERE user_id = ?', [$id]);
    foreach ($paths as $p) {
        delete_image($p);
    }
}

// Posts any photo in starter/dogs.json that @dogpic hasn't posted yet, and returns how many it posted.
// Each photo is posted once only: deleting one later never brings it back.
function starter_list(): array
{
    $dogs = json_decode((string) @file_get_contents(dirname(__DIR__) . '/starter/dogs.json'), true);
    return is_array($dogs) ? array_values(array_filter($dogs, fn ($d) => is_array($d) && !empty($d['file']))) : [];
}

function post_starter_photos(bool $quiet = false): int
{
    $dogs = starter_list();
    if (!$dogs) {
        return 0;
    }
    $done = q('SELECT file FROM starter_posts')->fetchAll(PDO::FETCH_COLUMN);
    if (!array_diff(array_column($dogs, 'file'), $done)) {
        return 0; // nothing new: the usual case, one small query
    }
    // Only one request at a time may post, so two visitors can't post a photo twice.
    if (!q("SELECT GET_LOCK('dogpic_starter', 10)")->fetchColumn()) {
        return 0;
    }
    try {
        return starter_locked($dogs, $quiet);
    } finally {
        q("SELECT RELEASE_LOCK('dogpic_starter')");
    }
}

function starter_locked(array $dogs, bool $quiet): int
{
    $official = q('SELECT * FROM users WHERE username = ?', [OFFICIAL])->fetch();
    if (!$official) {
        // The account has no password. If you own its email, "Forgot password?" lets you log in as @dogpic.
        $host = parse_url((string) cfg('site_url', 'https://dogpic.net'), PHP_URL_HOST) ?: 'dogpic.net';
        $email = strtolower((string) cfg('mail_from', "hello@$host"));
        if (q('SELECT 1 FROM users WHERE email = ?', [$email])->fetch()) {
            $email = "team@$host";
        }
        q('INSERT INTO users (email, username, email_verified, created_at) VALUES (?, ?, 1, ?)', [$email, OFFICIAL, now()]);
        $official = q('SELECT * FROM users WHERE username = ?', [OFFICIAL])->fetch();
    }
    // Starter photos posted before this list was tracked (e.g. Aston): match them by name.
    if (!q('SELECT COUNT(*) FROM starter_posts')->fetchColumn()) {
        foreach ($dogs as $d) {
            $id = q('SELECT id FROM posts WHERE user_id = ? AND dog_name = ? ORDER BY id LIMIT 1', [$official['id'], $d['dogName']])->fetchColumn();
            if ($id) {
                q('INSERT IGNORE INTO starter_posts (file, post_id, created_at) VALUES (?, ?, ?)', [$d['file'], $id, now()]);
            }
        }
    }
    $done = array_flip(q('SELECT file FROM starter_posts')->fetchAll(PDO::FETCH_COLUMN));
    $todo = array_values(array_filter($dogs, fn ($d) => !isset($done[$d['file']])));
    $added = 0;
    // Oldest first, a few minutes apart, so the first one in the list ends up on top of the feed.
    foreach (array_reverse($todo) as $i => $d) {
        $src = dirname(__DIR__) . '/starter/' . basename((string) $d['file']);
        if (!is_file($src)) {
            continue;
        }
        $rel = gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.jpg';
        $abs = dirname(__DIR__) . '/uploads/' . $rel;
        if ((!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0755, true) && !is_dir(dirname($abs))) || !@copy($src, $abs)) {
            if ($quiet) {
                return $added;
            }
            fail(500, "We couldn't save the photos. Check that the uploads folder is writable.");
        }
        $caption = trim(($d['caption'] ?? '') . (!empty($d['credit']) ? ' 📷 ' . $d['credit'] : ''));
        q('INSERT INTO posts (user_id, image_path, dog_name, breed, caption, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$official['id'], $rel, mb_substr((string) $d['dogName'], 0, 40), mb_substr((string) $d['breed'], 0, 40), mb_substr($caption, 0, 300),
             gmdate('Y-m-d H:i:s', time() - (count($todo) - $i) * 180)]);
        q('INSERT INTO starter_posts (file, post_id, created_at) VALUES (?, ?, ?)', [$d['file'], (int) db()->lastInsertId(), now()]);
        $added++;
    }
    if ($added) {
        dogs_backfill(db(), (int) $official['id']);
    }
    return $added;
}

// The Google sign-in Client ID (public, not a secret). Set it here or as 'google_client_id' in config.php.
function google_client_id(): string
{
    return trim((string) cfg('google_client_id', GOOGLE_CLIENT_ID));
}

// Asks Google whether a sign-in token is genuine, and returns what it says about it (or null).
function google_token_info(string $credential): ?array
{
    if ($credential === '' || strlen($credential) > 4096) {
        return null;
    }
    $endpoint = getenv('DOGPIC_TEST_GOOGLE_TOKENINFO') ?: 'https://oauth2.googleapis.com/tokeninfo'; // test hook for local tests only
    $url = $endpoint . '?id_token=' . rawurlencode($credential);
    $body = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200) {
            return null;
        }
    } else {
        $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 10]]));
    }
    $data = is_string($body) ? json_decode($body, true) : null;
    return is_array($data) && empty($data['error']) && empty($data['error_description']) ? $data : null;
}
