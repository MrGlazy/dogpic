<?php
// DogPic API. Every request is  api/index.php?r=<route>
declare(strict_types=1);
require __DIR__ . '/lib.php';

set_exception_handler(function (Throwable $e) {
    error_log('DogPic API: ' . $e);
    fail(500, 'Something went wrong on our side. Please try again.');
});

$route = (string) ($_GET['r'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isPost = $method === 'POST';

const USERNAME_RE = '/^[a-z0-9_]{3,20}$/';
const RESERVED = ['admin', 'administrator', 'dogpic', 'support', 'moderator', 'mod', 'staff', 'official', 'help', 'root', 'system'];

const POST_SELECT = 'SELECT p.*, u.username FROM posts p JOIN users u ON u.id = p.user_id';

switch ("$method $route") {

    case 'GET ping':
        db();
        json_out(['ok' => true]);

    // ---------- Login with an emailed 6-digit code ----------

    case 'GET session':
        $u = current_user();
        json_out(['user' => $u ? user_out($u) : null]);

    case 'POST auth/request':
        $email = strtolower(text_in(body(), 'email', 190, 'Email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/', $email)) {
            fail(400, 'Please enter a valid email address.');
        }
        rate_limit('code-all', 1000, 3600, 'Lots of people are logging in right now. Please try again in a few minutes.');
        rate_limit('code-ip:' . client_ip(), 20, 3600);
        rate_limit('code-email:' . $email, 5, 3600, 'We already sent several codes to this email. Please wait a while, then try again.');
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        q('INSERT INTO login_codes (email, code_hash, attempts, expires_at) VALUES (?, ?, 0, ?)
           ON DUPLICATE KEY UPDATE code_hash = VALUES(code_hash), attempts = 0, expires_at = VALUES(expires_at)',
            [$email, code_hash($email, $code), gmdate('Y-m-d H:i:s', time() + 600)]);
        $site = (string) cfg('site_url', 'https://dogpic.net');
        $text = "Your DogPic login code is: $code\n\nIt expires in 10 minutes. If you didn't ask for this, you can ignore this email.\n\n$site";
        $html = '<div style="font-family:Arial,sans-serif;max-width:460px;margin:auto;padding:24px;color:#2b2118">'
            . '<h2 style="margin:0 0 12px">🐶 Your DogPic login code</h2>'
            . '<p style="font-size:15px">Enter this code to log in:</p>'
            . '<p style="font-size:34px;font-weight:bold;letter-spacing:8px;background:#fff3e8;border-radius:12px;padding:14px 0;text-align:center;margin:16px 0">' . $code . '</p>'
            . '<p style="font-size:13px;color:#7a6a5c">It expires in 10 minutes. If you didn\'t ask for this, you can ignore this email.</p>'
            . '<p style="font-size:13px;color:#7a6a5c"><a href="' . htmlspecialchars($site) . '" style="color:#e85d27">' . htmlspecialchars(parse_url($site, PHP_URL_HOST) ?: $site) . '</a></p></div>';
        try {
            send_mail($email, "$code is your DogPic code", $text, $html);
        } catch (Throwable $e) {
            error_log('DogPic mail: ' . $e->getMessage());
            fail(502, "We couldn't send the email right now. Please try again in a minute.");
        }
        json_out(['sent' => true]);

    case 'POST auth/verify':
        $email = strtolower(text_in(body(), 'email', 190, 'Email'));
        $code = preg_replace('/\D/', '', (string) (body()['code'] ?? ''));
        rate_limit('verify-ip:' . client_ip(), 40, 3600);
        $row = q('SELECT code_hash, attempts, expires_at FROM login_codes WHERE email = ?', [$email])->fetch();
        if (!$row || strtotime($row['expires_at'] . ' UTC') < time()) {
            fail(400, 'That code has expired. Tap “Send a new code”.');
        }
        if ((int) $row['attempts'] >= 5) {
            fail(400, 'Too many wrong tries. Tap “Send a new code”.');
        }
        if (strlen($code) !== 6 || !hash_equals($row['code_hash'], code_hash($email, $code))) {
            q('UPDATE login_codes SET attempts = attempts + 1 WHERE email = ?', [$email]);
            fail(400, "That code isn't right. Check the email and try again.");
        }
        q('DELETE FROM login_codes WHERE email = ?', [$email]);
        $user = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if (!$user) {
            q('INSERT INTO users (email, created_at) VALUES (?, ?)', [$email, now()]);
            $user = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        }
        if ($user['is_banned']) {
            fail(403, 'This account has been suspended.');
        }
        $token = bin2hex(random_bytes(32));
        q('INSERT INTO sessions (token_hash, user_id, expires_at, created_at) VALUES (?, ?, ?, ?)',
            [hash('sha256', $token), $user['id'], gmdate('Y-m-d H:i:s', time() + 90 * 86400), now()]);
        q('DELETE FROM sessions WHERE expires_at < UTC_TIMESTAMP()');
        json_out(['token' => $token, 'user' => user_out($user)]);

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
        $paths = q('SELECT image_path FROM posts WHERE user_id = ?', [$u['id']])->fetchAll(PDO::FETCH_COLUMN);
        // Fix like/comment counters on other people's posts before the cascade removes this user's rows.
        q('UPDATE posts p JOIN likes l ON l.post_id = p.id SET p.like_count = GREATEST(CAST(p.like_count AS SIGNED) - 1, 0) WHERE l.user_id = ?', [$u['id']]);
        q('UPDATE posts p JOIN (SELECT post_id, COUNT(*) n FROM comments WHERE user_id = ? GROUP BY post_id) c ON c.post_id = p.id
           SET p.comment_count = GREATEST(CAST(p.comment_count AS SIGNED) - c.n, 0)', [$u['id']]);
        q('DELETE FROM users WHERE id = ?', [$u['id']]);
        foreach ($paths as $p) {
            delete_image($p);
        }
        json_out(['ok' => true]);

    // ---------- Posts ----------

    case 'GET posts':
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
        json_out(['posts' => array_map('post_out', $rows)]);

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
        $path = save_upload($_FILES['photo'] ?? []);
        q('INSERT INTO posts (user_id, image_path, dog_name, breed, caption, challenge_date, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$u['id'], $path, $dogName, $breed, $caption, $challenge, now()]);
        $row = q(POST_SELECT . ' WHERE p.id = ?', [db()->lastInsertId()])->fetch();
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
            if (!q('SELECT 1 FROM posts WHERE id = ?', [$id])->fetch()) {
                $pdo->rollBack();
                fail(404, 'That post no longer exists.');
            }
            if (q('INSERT IGNORE INTO likes (post_id, user_id, created_at) VALUES (?, ?, ?)', [$id, $u['id'], now()])->rowCount()) {
                q('UPDATE posts SET like_count = like_count + 1 WHERE id = ?', [$id]);
            }
        } elseif (q('DELETE FROM likes WHERE post_id = ? AND user_id = ?', [$id, $u['id']])->rowCount()) {
            q('UPDATE posts SET like_count = GREATEST(CAST(like_count AS SIGNED) - 1, 0) WHERE id = ?', [$id]);
        }
        $pdo->commit();
        $n = q('SELECT like_count FROM posts WHERE id = ?', [$id])->fetchColumn();
        json_out(['likes' => (int) $n]);

    // ---------- Comments ----------

    case 'GET comments':
        $id = int_in($_GET['postId'] ?? '');
        $rows = q('SELECT c.id, c.post_id, c.user_id, c.body, c.created_at, u.username
                   FROM comments c JOIN users u ON u.id = c.user_id
                   WHERE c.post_id = ? ORDER BY c.id LIMIT 300', [$id])->fetchAll();
        json_out(['comments' => array_map(fn ($c) => [
            'id' => (string) $c['id'], 'postId' => (string) $c['post_id'], 'userId' => (string) $c['user_id'],
            'username' => $c['username'], 'body' => $c['body'], 'createdAt' => iso($c['created_at']),
        ], $rows)]);

    case 'POST comment':
        $u = require_user();
        $id = int_in(body()['postId'] ?? '');
        $text = text_in(body(), 'body', 500, 'Comment');
        rate_limit('comment:' . $u['id'], 60, 3600, "You're commenting very fast. Take a short break and try again.");
        if (!q('SELECT 1 FROM posts WHERE id = ? AND is_hidden = 0', [$id])->fetch()) {
            fail(404, 'That post no longer exists.');
        }
        q('INSERT INTO comments (post_id, user_id, body, created_at) VALUES (?, ?, ?, ?)', [$id, $u['id'], $text, now()]);
        $cid = db()->lastInsertId();
        q('UPDATE posts SET comment_count = comment_count + 1 WHERE id = ?', [$id]);
        json_out(['comment' => [
            'id' => (string) $cid, 'postId' => (string) $id, 'userId' => (string) $u['id'],
            'username' => $u['username'], 'body' => $text, 'createdAt' => iso(now()),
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
        $user = q('SELECT id, username, created_at FROM users WHERE username = ? AND is_banned = 0', [$name])->fetch();
        if (!$user) {
            json_out(['profile' => null]);
        }
        $posts = q('SELECT created_at, like_count, challenge_date, breed FROM posts WHERE user_id = ? AND is_hidden = 0', [$user['id']])->fetchAll();
        $comments = (int) q('SELECT COUNT(*) FROM comments WHERE user_id = ?', [$user['id']])->fetchColumn();
        json_out(['profile' => [
            'user' => ['id' => (string) $user['id'], 'username' => $user['username'], 'createdAt' => iso($user['created_at'])],
            'posts' => array_map(fn ($p) => [
                'createdAt' => iso($p['created_at']), 'likes' => (int) $p['like_count'],
                'challengeDate' => $p['challenge_date'], 'breed' => $p['breed'],
            ], $posts),
            'commentCount' => $comments,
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

    case 'POST admin/post':
        require_admin();
        $id = int_in(body()['id'] ?? '');
        $action = (string) (body()['action'] ?? '');
        $row = q('SELECT user_id, image_path FROM posts WHERE id = ?', [$id])->fetch();
        if (!$row) {
            json_out(['ok' => true]);
        }
        if ($action === 'hide') {
            q('UPDATE posts SET is_hidden = 1 WHERE id = ?', [$id]);
        } elseif ($action === 'approve') {
            q('DELETE FROM reports WHERE post_id = ?', [$id]);
            q('UPDATE posts SET is_hidden = 0, report_count = 0 WHERE id = ?', [$id]);
        } elseif ($action === 'delete') {
            q('DELETE FROM posts WHERE id = ?', [$id]);
            delete_image($row['image_path']);
        } elseif ($action === 'ban') {
            $paths = q('SELECT image_path FROM posts WHERE user_id = ?', [$row['user_id']])->fetchAll(PDO::FETCH_COLUMN);
            q('UPDATE users SET is_banned = 1 WHERE id = ?', [$row['user_id']]);
            q('DELETE FROM sessions WHERE user_id = ?', [$row['user_id']]);
            q('DELETE FROM posts WHERE user_id = ?', [$row['user_id']]);
            foreach ($paths as $p) {
                delete_image($p);
            }
        } else {
            fail(400, 'Unknown action.');
        }
        json_out(['ok' => true]);

    default:
        fail(404, 'Not found.');
}
