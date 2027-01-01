<?php
// Money and community features:
//  • site settings the admin page can change (Amazon affiliate tag, donation link, Plus price)
//  • DogPic Plus: a monthly supporter subscription paid through Stripe (keys go in config.php)
//  • sponsored contests
//  • following people
declare(strict_types=1);

const AMAZON_DOMAINS = ['amazon.fr', 'amazon.com', 'amazon.co.uk', 'amazon.de', 'amazon.es', 'amazon.it', 'amazon.ca', 'amazon.nl', 'amazon.com.be'];

// Handles the routes in this file. Returns false for any other route.
function extras_route(string $key): bool
{
    switch ($key) {

        // ---------- Plus (supporter subscription) ----------

        case 'GET plus':
            $u = current_user();
            $row = $u ? q('SELECT plus_until, stripe_customer FROM users WHERE id = ?', [$u['id']])->fetch() : null;
            json_out(['plus' => [
                'enabled' => plus_enabled(),
                'price' => setting('plus_price', '€2.99 / month'),
                'isPlus' => is_plus($row ?: null),
                'until' => $row && is_plus($row) ? iso($row['plus_until']) : null,
                'canManage' => $row && !empty($row['stripe_customer']) && plus_enabled(),
                'supporters' => (int) q('SELECT COUNT(*) FROM users WHERE plus_until > UTC_TIMESTAMP() AND is_banned = 0')->fetchColumn(),
            ]]);

        case 'POST plus/checkout':
            $u = require_user();
            if (!plus_enabled()) {
                fail(400, "DogPic Plus isn't open yet. Check back soon!");
            }
            rate_limit('checkout:' . $u['id'], 20, 3600);
            $row = q('SELECT email, stripe_customer FROM users WHERE id = ?', [$u['id']])->fetch();
            $site = site_url();
            $params = [
                'mode' => 'subscription',
                'line_items' => [['price' => (string) cfg('stripe_price_id'), 'quantity' => 1]],
                'success_url' => "$site/#/plus?welcome=1",
                'cancel_url' => "$site/#/plus",
                'client_reference_id' => (string) $u['id'],
                'allow_promotion_codes' => 'true',
                'subscription_data' => ['metadata' => ['user_id' => (string) $u['id']]],
                'metadata' => ['user_id' => (string) $u['id']],
            ];
            if (!empty($row['stripe_customer'])) {
                $params['customer'] = $row['stripe_customer'];
            } else {
                $params['customer_email'] = $row['email'];
            }
            $s = stripe_api('POST', 'checkout/sessions', $params);
            if (empty($s['url'])) {
                fail(502, "We couldn't open the payment page. Please try again in a minute.");
            }
            json_out(['url' => $s['url']]);

        case 'POST plus/portal':
            // Stripe's own page to cancel, change card or see invoices.
            $u = require_user();
            $customer = plus_enabled() ? q('SELECT stripe_customer FROM users WHERE id = ?', [$u['id']])->fetchColumn() : null;
            if (!$customer) {
                fail(400, "There's no subscription to manage on this account.");
            }
            rate_limit('portal:' . $u['id'], 20, 3600);
            $s = stripe_api('POST', 'billing_portal/sessions', ['customer' => $customer, 'return_url' => site_url() . '/#/plus']);
            if (empty($s['url'])) {
                fail(502, "We couldn't open the subscription page. Please try again in a minute.");
            }
            json_out(['url' => $s['url']]);

        case 'POST stripe/webhook':
            stripe_webhook();
            return true;

        // ---------- Contests ----------

        case 'GET contests':
            $today = gmdate('Y-m-d');
            $out = fn ($rows) => array_map('contest_out', $rows);
            json_out(['contests' => [
                'active' => $out(q('SELECT * FROM contests WHERE starts_on <= ? AND ends_on >= ? ORDER BY ends_on, id', [$today, $today])->fetchAll()),
                'upcoming' => $out(q('SELECT * FROM contests WHERE starts_on > ? ORDER BY starts_on, id LIMIT 10', [$today])->fetchAll()),
                'past' => $out(q('SELECT * FROM contests WHERE ends_on < ? ORDER BY ends_on DESC, id DESC LIMIT 12', [$today])->fetchAll()),
            ]]);

        case 'GET contest':
            $id = int_in($_GET['id'] ?? '');
            $c = q('SELECT * FROM contests WHERE id = ?', [$id])->fetch();
            json_out(['contest' => $c ? contest_out($c) : null]);

        // ---------- Following ----------

        case 'POST follow':
            $u = require_user();
            $id = int_in(body()['userId'] ?? '');
            if ($id === (int) $u['id']) {
                fail(400, "You can't follow yourself.");
            }
            rate_limit('follow:' . $u['id'], 300, 3600, "You're following people very fast. Take a short break.");
            if (!empty(body()['follow'])) {
                if (!q('SELECT 1 FROM users WHERE id = ? AND is_banned = 0 AND username IS NOT NULL', [$id])->fetch()) {
                    fail(404, 'That account no longer exists.');
                }
                if (q('INSERT IGNORE INTO follows (follower_id, followee_id, created_at) VALUES (?, ?, ?)', [$u['id'], $id, now()])->rowCount()
                    && !q("SELECT 1 FROM notifications WHERE type = 'follow' AND user_id = ? AND actor_id = ?", [$id, $u['id']])->fetch()) {
                    notify($id, (int) $u['id'], 'follow', null);
                }
            } else {
                q('DELETE FROM follows WHERE follower_id = ? AND followee_id = ?', [$u['id'], $id]);
                q("DELETE FROM notifications WHERE type = 'follow' AND actor_id = ? AND user_id = ? AND read_at IS NULL", [$u['id'], $id]);
            }
            json_out(['followers' => (int) q('SELECT COUNT(*) FROM follows WHERE followee_id = ?', [$id])->fetchColumn()]);

        case 'GET follows':
            // Who follows someone (type=followers) or who they follow (type=following).
            $name = strtolower((string) ($_GET['username'] ?? ''));
            $uid = q('SELECT id FROM users WHERE username = ? AND is_banned = 0', [$name])->fetchColumn();
            if (!$uid) {
                json_out(['users' => []]);
            }
            [$mine, $other] = ($_GET['type'] ?? '') === 'following' ? ['follower_id', 'followee_id'] : ['followee_id', 'follower_id'];
            $rows = q("SELECT u.id, u.username, u.display_name, u.avatar_path, u.plus_until FROM follows f JOIN users u ON u.id = f.$other
                       WHERE f.$mine = ? AND u.is_banned = 0 AND u.username IS NOT NULL ORDER BY f.created_at DESC LIMIT 200", [$uid])->fetchAll();
            json_out(['users' => array_map(fn ($r) => [
                'id' => (string) $r['id'], 'username' => $r['username'], 'displayName' => $r['display_name'] ?? '',
                'avatar' => avatar_url($r['avatar_path']), 'plus' => is_plus($r),
            ], $rows)]);

        // ---------- Admin: money settings, supporters, contests ----------

        case 'GET admin/money':
            require_admin();
            $supporters = q('SELECT id, username, email, plus_until, stripe_customer FROM users WHERE plus_until > UTC_TIMESTAMP() ORDER BY plus_until DESC LIMIT 200')->fetchAll();
            json_out(['money' => [
                'settings' => [
                    'amazonTag' => setting('amazon_tag'),
                    'amazonDomain' => setting('amazon_domain', 'amazon.fr'),
                    'donateUrl' => setting('donate_url'),
                    'plusPrice' => setting('plus_price', '€2.99 / month'),
                ],
                'amazonDomains' => AMAZON_DOMAINS,
                'stripe' => [
                    'secretKey' => (string) cfg('stripe_secret_key', '') !== '',
                    'priceId' => (string) cfg('stripe_price_id', '') !== '',
                    'webhookSecret' => (string) cfg('stripe_webhook_secret', '') !== '',
                    'testMode' => str_starts_with((string) cfg('stripe_secret_key', ''), 'sk_test_'),
                    'webhookUrl' => site_url() . '/api/index.php?r=stripe/webhook',
                ],
                'supporters' => array_map(fn ($r) => [
                    'id' => (string) $r['id'], 'username' => $r['username'], 'email' => $r['email'],
                    'until' => iso($r['plus_until']), 'paid' => !empty($r['stripe_customer']),
                ], $supporters),
            ]]);

        case 'POST admin/money':
            require_admin();
            $b = body();
            $tag = text_in($b, 'amazonTag', 40, 'Amazon tracking ID', false);
            if ($tag !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,39}$/', $tag)) {
                fail(400, 'The Amazon tracking ID looks like "dogpic-21": letters, numbers and dashes only.');
            }
            $domain = (string) ($b['amazonDomain'] ?? 'amazon.fr');
            if (!in_array($domain, AMAZON_DOMAINS, true)) {
                fail(400, 'Pick an Amazon store from the list.');
            }
            $donate = text_in($b, 'donateUrl', 300, 'Donation link', false);
            if ($donate !== '' && (!filter_var($donate, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($donate), 'https://'))) {
                fail(400, 'The donation link must be a full https:// address, like https://ko-fi.com/dogpic');
            }
            $price = text_in($b, 'plusPrice', 30, 'Plus price', false);
            foreach (['amazon_tag' => $tag, 'amazon_domain' => $domain, 'donate_url' => $donate, 'plus_price' => $price ?: '€2.99 / month'] as $k => $v) {
                q('INSERT INTO site_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
            }
            json_out(['ok' => true]);

        case 'POST admin/plus':
            // Give someone Plus for free (a prize, a thank-you…), or take it away.
            require_admin();
            $id = int_in(body()['id'] ?? '');
            $months = (int) (body()['months'] ?? 0);
            if ($months < 0 || $months > 120) {
                fail(400, 'Choose between 0 and 120 months.');
            }
            if (!q('SELECT 1 FROM users WHERE id = ?', [$id])->fetch()) {
                fail(404, 'That user no longer exists.');
            }
            if ($months === 0) {
                q('UPDATE users SET plus_until = NULL WHERE id = ?', [$id]);
            } else {
                q('UPDATE users SET plus_until = DATE_ADD(GREATEST(COALESCE(plus_until, UTC_TIMESTAMP()), UTC_TIMESTAMP()), INTERVAL ? MONTH) WHERE id = ?', [$months, $id]);
            }
            json_out(['ok' => true]);

        case 'POST admin/contest':
            require_admin();
            $b = body();
            $title = text_in($b, 'title', 80, 'Title');
            $desc = text_in($b, 'description', 600, 'Description', false);
            $prize = text_in($b, 'prize', 120, 'Prize', false);
            $sponsor = text_in($b, 'sponsorName', 80, 'Sponsor', false);
            $url = text_in($b, 'sponsorUrl', 300, 'Sponsor website', false);
            if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url))) {
                fail(400, 'The sponsor website must be a full address starting with https://');
            }
            $start = (string) ($b['startsOn'] ?? '');
            $end = (string) ($b['endsOn'] ?? '');
            foreach ([$start, $end] as $d) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) {
                    fail(400, 'Pick a start and an end date.');
                }
            }
            if ($end < $start) {
                fail(400, 'The contest has to end after it starts.');
            }
            $id = (string) ($b['id'] ?? '') !== '' ? int_in($b['id']) : 0;
            $args = [$title, $desc, $prize, $sponsor, $url, $start, $end];
            if ($id) {
                q('UPDATE contests SET title = ?, description = ?, prize = ?, sponsor_name = ?, sponsor_url = ?, starts_on = ?, ends_on = ? WHERE id = ?', [...$args, $id]);
            } else {
                q('INSERT INTO contests (title, description, prize, sponsor_name, sponsor_url, starts_on, ends_on, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$args, now()]);
                $id = (int) db()->lastInsertId();
            }
            json_out(['contest' => contest_out(q('SELECT * FROM contests WHERE id = ?', [$id])->fetch())]);

        case 'POST admin/contest/delete':
            require_admin();
            $id = int_in(body()['id'] ?? '');
            q('UPDATE posts SET contest_id = NULL WHERE contest_id = ?', [$id]); // the photos stay, they just leave the contest
            q('DELETE FROM contests WHERE id = ?', [$id]);
            json_out(['ok' => true]);
    }
    return false;
}

// ---------- Settings ----------

function setting(string $key, string $default = ''): string
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (q('SELECT k, v FROM site_settings')->fetchAll() as $r) {
            $all[$r['k']] = $r['v'];
        }
    }
    return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
}

function site_url(): string
{
    return rtrim((string) cfg('site_url', 'https://dogpic.net'), '/');
}

// What the site shows visitors about money features (never any secret).
function money_public(): array
{
    return [
        'donateUrl' => setting('donate_url'),
        'plus' => plus_enabled(),
        'plusPrice' => setting('plus_price', '€2.99 / month'),
        'amazonTag' => setting('amazon_tag'),
        'amazonDomain' => setting('amazon_domain', 'amazon.fr'),
    ];
}

// An Amazon search link that carries the affiliate tag (when one is set).
function amazon_link(string $search): string
{
    $q = ['k' => $search];
    if (($tag = setting('amazon_tag')) !== '') {
        $q['tag'] = $tag;
    }
    return 'https://www.' . setting('amazon_domain', 'amazon.fr') . '/s?' . http_build_query($q);
}

// ---------- Contests ----------

function contest_out(array $c): array
{
    $today = gmdate('Y-m-d');
    $status = $c['starts_on'] > $today ? 'upcoming' : ($c['ends_on'] < $today ? 'ended' : 'active');
    $out = [
        'id' => (string) $c['id'], 'title' => $c['title'], 'description' => $c['description'], 'prize' => $c['prize'],
        'sponsorName' => $c['sponsor_name'], 'sponsorUrl' => $c['sponsor_url'],
        'startsOn' => $c['starts_on'], 'endsOn' => $c['ends_on'], 'status' => $status,
        'entries' => (int) q('SELECT COUNT(*) FROM posts WHERE contest_id = ? AND is_hidden = 0', [$c['id']])->fetchColumn(),
        'winner' => null,
    ];
    if ($status === 'ended') {
        $w = q(POST_SELECT . ' WHERE p.contest_id = ? AND p.is_hidden = 0 ORDER BY p.like_count DESC, p.id ASC LIMIT 1', [$c['id']])->fetch();
        $out['winner'] = $w ? post_out($w) : null;
    }
    return $out;
}

// The contest a new post enters, if it asked for one that's running today.
function contest_for_new_post($raw): ?int
{
    if ($raw === null || $raw === '' || $raw === '0') {
        return null;
    }
    $id = int_in((string) $raw);
    $today = gmdate('Y-m-d');
    if (!q('SELECT 1 FROM contests WHERE id = ? AND starts_on <= ? AND ends_on >= ?', [$id, $today, $today])->fetch()) {
        fail(400, 'That contest is closed. Uncheck it and post again.');
    }
    return $id;
}

// ---------- Stripe ----------

function plus_enabled(): bool
{
    return (string) cfg('stripe_secret_key', '') !== '' && (string) cfg('stripe_price_id', '') !== '' && (string) cfg('stripe_webhook_secret', '') !== '';
}

function stripe_api(string $method, string $path, array $params = []): array
{
    $base = getenv('DOGPIC_TEST_STRIPE_API') ?: 'https://api.stripe.com/v1'; // test hook for local tests only
    $url = "$base/$path";
    $ch = curl_init($method === 'GET' && $params ? $url . '?' . http_build_query($params) : $url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_USERPWD => cfg('stripe_secret_key') . ':',
        CURLOPT_CUSTOMREQUEST => $method,
    ]);
    if ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    if ($code < 200 || $code >= 300 || !is_array($data)) {
        error_log("DogPic Stripe $path: HTTP $code " . (is_string($body) ? substr($body, 0, 300) : ''));
        fail(502, 'The payment service is not answering right now. Please try again in a minute.');
    }
    return $data;
}

// Stripe tells us when someone subscribes, renews or cancels. Each message is signed with the webhook secret.
function stripe_webhook(): void
{
    $payload = (string) file_get_contents('php://input');
    $secret = (string) cfg('stripe_webhook_secret', '');
    $sig = (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
    if ($secret === '' || !stripe_signature_ok($payload, $sig, $secret)) {
        json_out(['error' => 'Bad signature'], 400);
    }
    $event = json_decode($payload, true);
    $obj = $event['data']['object'] ?? null;
    if (!is_array($obj)) {
        json_out(['received' => true]);
    }
    switch ($event['type'] ?? '') {
        case 'checkout.session.completed':
            $uid = (int) ($obj['client_reference_id'] ?? 0);
            if ($uid && !empty($obj['customer']) && is_string($obj['customer'])) {
                q('UPDATE users SET stripe_customer = ? WHERE id = ?', [$obj['customer'], $uid]);
            }
            if (!empty($obj['subscription']) && is_string($obj['subscription'])) {
                apply_subscription(stripe_api('GET', 'subscriptions/' . rawurlencode($obj['subscription'])), $uid);
            }
            break;
        case 'customer.subscription.created':
        case 'customer.subscription.updated':
        case 'customer.subscription.deleted':
            apply_subscription($obj, 0);
            break;
    }
    json_out(['received' => true]);
}

function stripe_signature_ok(string $payload, string $header, string $secret): bool
{
    $t = null;
    $sigs = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') {
            $t = $v;
        } elseif ($k === 'v1') {
            $sigs[] = $v;
        }
    }
    if (!$t || !ctype_digit($t) || abs(time() - (int) $t) > 300 || !$sigs) {
        return false;
    }
    $expected = hash_hmac('sha256', "$t.$payload", $secret);
    foreach ($sigs as $s) {
        if (hash_equals($expected, $s)) {
            return true;
        }
    }
    return false;
}

function apply_subscription(array $sub, int $uid): void
{
    $uid = $uid ?: (int) ($sub['metadata']['user_id'] ?? 0);
    $customer = is_string($sub['customer'] ?? null) ? $sub['customer'] : '';
    if (!$uid && $customer !== '') {
        $uid = (int) q('SELECT id FROM users WHERE stripe_customer = ?', [$customer])->fetchColumn();
    }
    if (!$uid) {
        return;
    }
    if ($customer !== '') {
        q('UPDATE users SET stripe_customer = ? WHERE id = ?', [$customer, $uid]);
    }
    $status = (string) ($sub['status'] ?? '');
    $end = (int) ($sub['current_period_end'] ?? $sub['items']['data'][0]['current_period_end'] ?? 0);
    if (in_array($status, ['active', 'trialing', 'past_due'], true) && $end > 0) {
        // A few spare days, so a renewal that arrives a little late never switches Plus off.
        q('UPDATE users SET plus_until = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', $end + 3 * 86400), $uid]);
    } elseif (in_array($status, ['canceled', 'unpaid', 'incomplete_expired'], true)) {
        q('UPDATE users SET plus_until = NULL WHERE id = ? AND stripe_customer = ?', [$uid, $customer]);
    }
}

// ---------- Winners ----------

// Runs after a response is sent, at most every 10 minutes: tells yesterday's daily challenge winner
// and each finished contest's winner that they won (🔔, and the usual notification email).
function run_award_job(): void
{
    try {
        $every = (int) cfg('award_job_seconds', 600);
        if ($every > 0) {
            q("INSERT IGNORE INTO app_state (k, v) VALUES ('awardjob', '2000-01-01 00:00:00')");
            if (!q("UPDATE app_state SET v = ? WHERE k = 'awardjob' AND v <= ?", [now(), gmdate('Y-m-d H:i:s', time() - $every)])->rowCount()) {
                return;
            }
        }
        if (function_exists('analytics_cleanup')) {
            analytics_cleanup();
        }
        $official = (int) q('SELECT id FROM users WHERE username = ?', ['dogpic'])->fetchColumn();
        if (!$official) {
            return;
        }
        if (function_exists('dogs_backfill')) {
            dogs_backfill(db()); // safety net: any photo without its dog gets one
        }
        if (function_exists('dog_birthdays')) {
            dog_birthdays($official);
        }
        // Each award is claimed once (a row in app_state), so nobody is told twice.
        $claim = fn (string $key) => q('INSERT IGNORE INTO app_state (k, v) VALUES (?, ?)', [$key, now()])->rowCount() > 0;
        $yesterday = gmdate('Y-m-d', time() - 86400);
        $win = q('SELECT id, user_id FROM posts WHERE challenge_date = ? AND is_hidden = 0 AND like_count > 0 ORDER BY like_count DESC, id ASC LIMIT 1', [$yesterday])->fetch();
        if ($win && $claim("win-challenge:$yesterday")) {
            notify((int) $win['user_id'], $official, 'win', (int) $win['id']);
        }
        $ended = q('SELECT id FROM contests WHERE ends_on < ? AND ends_on >= ?', [gmdate('Y-m-d'), gmdate('Y-m-d', time() - 30 * 86400)])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ended as $cid) {
            $win = q('SELECT id, user_id FROM posts WHERE contest_id = ? AND is_hidden = 0 ORDER BY like_count DESC, id ASC LIMIT 1', [$cid])->fetch();
            if ($win && $claim("win-contest:$cid")) {
                notify((int) $win['user_id'], $official, 'win', (int) $win['id']);
            }
        }
        send_weekly_digests();
        send_first_post_reminders();
    } catch (Throwable $e) {
        error_log('DogPic awards: ' . $e->getMessage());
    }
}

// ---------- Weekly "top dogs" email ----------

// Sends the week's most-loved dogs to people who haven't visited for a week (and want it), a few per run.
function send_weekly_digests(int $batch = 10): int
{
    $week = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
    $top = q('SELECT p.id, p.dog_name, p.breed, p.image_path, p.like_count, u.username FROM posts p JOIN users u ON u.id = p.user_id
              WHERE p.is_hidden = 0 AND p.created_at >= ? ORDER BY p.like_count DESC, p.id DESC LIMIT 3', [$week])->fetchAll();
    if (!$top) {
        return 0; // a quiet week: nothing worth an email
    }
    $people = q("SELECT id, email, username FROM users
                 WHERE digest_email = 1 AND is_banned = 0 AND email_verified = 1 AND username IS NOT NULL AND username <> 'dogpic'
                   AND created_at <= ? AND (last_seen_at IS NULL OR last_seen_at <= ?) AND (last_digest_at IS NULL OR last_digest_at <= ?)
                 ORDER BY id LIMIT $batch", [$week, $week, gmdate('Y-m-d H:i:s', time() - 7 * 86400 + 3600)])->fetchAll();
    $site = site_url();
    $h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $sent = 0;
    foreach ($people as $p) {
        // Mark first, so a failure never means the same person gets several emails.
        q('UPDATE users SET last_digest_at = ? WHERE id = ?', [now(), $p['id']]);
        $unsub = unsubscribe_url((int) $p['id']) . '&what=digest';
        $lines = [];
        $cards = '';
        foreach ($top as $i => $d) {
            $url = "$site/dog/" . $d['id'];
            $lines[] = ['🥇', '🥈', '🥉'][$i] . " {$d['dog_name']} the {$d['breed']} by @{$d['username']} (❤️ {$d['like_count']}): $url";
            $cards .= '<td style="padding:6px;vertical-align:top;width:33%"><a href="' . $h($url) . '" style="color:#2b2118;text-decoration:none">'
                . '<img src="' . $h("$site/uploads/t/400/{$d['image_path']}") . '" alt="" width="160" style="width:100%;max-width:160px;border-radius:12px;display:block">'
                . '<strong style="display:block;margin-top:6px">' . ['🥇', '🥈', '🥉'][$i] . ' ' . $h($d['dog_name']) . '</strong>'
                . '<span style="font-size:13px;color:#7a6a5c">' . $h($d['breed']) . ' · ❤️ ' . (int) $d['like_count'] . '</span></a></td>';
        }
        $subject = "This week's top dogs on DogPic 🐶";
        $text = "Hi @{$p['username']},\n\nHere are this week's most-loved dogs on DogPic:\n\n" . implode("\n", $lines)
            . "\n\nThere's a new photo challenge every day: $site/#/challenge\n\n"
            . "You get this weekly email because you haven't visited DogPic for a while. Turn it off in Settings ($site/#/settings) or unsubscribe: $unsub\n";
        $html = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;padding:24px;color:#2b2118">'
            . '<h2 style="margin:0 0 12px">🐶 DogPic</h2><p style="font-size:15px">Hi @' . $h($p['username']) . ', here are this week\'s most-loved dogs:</p>'
            . '<table role="presentation" style="width:100%;border-collapse:collapse"><tr>' . $cards . '</tr></table>'
            . '<p style="margin:22px 0"><a href="' . $h("$site/#/challenge") . '" style="background:#ff7a45;color:#231004;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:bold">Join today\'s photo challenge</a></p>'
            . '<p style="font-size:12px;color:#7a6a5c">You get this weekly email because you haven\'t visited DogPic for a while. '
            . '<a href="' . $h("$site/#/settings") . '" style="color:#a93d0c">Email settings</a> · <a href="' . $h($unsub) . '" style="color:#a93d0c">Unsubscribe</a></p></div>';
        try {
            send_mail($p['email'], $subject, $text, $html, ["List-Unsubscribe: <$unsub>", 'List-Unsubscribe-Post: List-Unsubscribe=One-Click']);
            $sent++;
        } catch (Throwable $e) {
            error_log('DogPic digest: ' . $e->getMessage());
            break; // mail server trouble: try the rest next time
        }
    }
    return $sent;
}

// ---------- Invites ----------

// The member who invited a new sign-up (from the ?ref=username the app remembered), if it's a real, different member.
function referrer_id(?string $newUsername): ?int
{
    $ref = strtolower(ltrim(trim((string) (body()['ref'] ?? '')), '@'));
    if ($ref === '' || $ref === $newUsername || !preg_match(USERNAME_RE, $ref)) {
        return null;
    }
    $id = q('SELECT id FROM users WHERE username = ? AND is_banned = 0 AND email_verified = 1', [$ref])->fetchColumn();
    return $id ? (int) $id : null;
}

// Friends someone invited who have shared at least one dog (that's what counts for badges).
function invite_count(int $userId): int
{
    return (int) q('SELECT COUNT(*) FROM users u WHERE u.referred_by = ? AND u.is_banned = 0
                    AND EXISTS (SELECT 1 FROM posts p WHERE p.user_id = u.id AND p.is_hidden = 0)', [$userId])->fetchColumn();
}

function invites_route(string $key): void
{
    if ($key === 'GET admin/social') {
        // The week's most-loved photos whose owners agreed to be featured on DogPic's social media.
        require_admin();
        $since = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        $rows = q(POST_SELECT . ' WHERE p.is_hidden = 0 AND p.created_at >= ? AND u.feature_ok = 1 AND u.is_banned = 0 AND p.like_count > 0
                   ORDER BY p.like_count DESC, p.id DESC LIMIT 6', [$since])->fetchAll();
        $skipped = (int) q('SELECT COUNT(*) FROM posts p JOIN users u ON u.id = p.user_id WHERE p.is_hidden = 0 AND p.created_at >= ? AND p.like_count > 0 AND u.feature_ok = 0',
            [$since])->fetchColumn();
        json_out([
            'posts' => array_map('post_out', $rows),
            'optedIn' => (int) q('SELECT COUNT(*) FROM users WHERE feature_ok = 1 AND is_banned = 0')->fetchColumn(),
            'skipped' => $skipped,
        ]);
    }
    if ($key !== 'GET invites') {
        return;
    }
    $u = require_user();
    $rows = q('SELECT u.username, u.avatar_path, u.created_at,
                      EXISTS (SELECT 1 FROM posts p WHERE p.user_id = u.id AND p.is_hidden = 0) posted
               FROM users u WHERE u.referred_by = ? AND u.is_banned = 0 AND u.username IS NOT NULL AND u.email_verified = 1
               ORDER BY u.id DESC LIMIT 200', [$u['id']])->fetchAll();
    json_out([
        'count' => invite_count((int) $u['id']),
        'friends' => array_map(fn ($r) => ['username' => $r['username'], 'avatar' => avatar_url($r['avatar_path']),
            'joined' => iso($r['created_at']), 'posted' => (bool) $r['posted']], $rows),
    ]);
}

// ---------- Founding Pack and first-post reminder ----------

const FOUNDING_SPOTS = 100;

// Gives a member the next Founding Pack number when they share their first dog, while spots are left.
function claim_founder_spot(array $u): void
{
    if ($u['username'] === OFFICIAL || !empty($u['founder_no'])) {
        return;
    }
    try {
        q('UPDATE users u JOIN (SELECT COALESCE(MAX(founder_no), 0) + 1 n FROM users) m
           SET u.founder_no = m.n WHERE u.id = ? AND u.founder_no IS NULL AND m.n <= ?', [$u['id'], FOUNDING_SPOTS]);
    } catch (PDOException $e) {
        // Two first posts at the same moment: the unique number went to the other one. Try once more.
        try {
            q('UPDATE users u JOIN (SELECT COALESCE(MAX(founder_no), 0) + 1 n FROM users) m
               SET u.founder_no = m.n WHERE u.id = ? AND u.founder_no IS NULL AND m.n <= ?', [$u['id'], FOUNDING_SPOTS]);
        } catch (PDOException $e2) {
            error_log('DogPic founder: ' . $e2->getMessage());
        }
    }
}

function founding_left(): int
{
    return max(0, FOUNDING_SPOTS - (int) q('SELECT COALESCE(MAX(founder_no), 0) FROM users')->fetchColumn());
}

function growth_route(string $key): void
{
    if ($key === 'GET founding') {
        header('Cache-Control: public, max-age=60');
        json_out(['left' => founding_left(), 'total' => FOUNDING_SPOTS]);
    }
}

// One friendly email to members who signed up 1 to 14 days ago but never shared a dog.
function send_first_post_reminders(int $batch = 10): int
{
    $people = q("SELECT u.id, u.email, u.username FROM users u
                 WHERE u.first_post_nudged = 0 AND u.digest_email = 1 AND u.is_banned = 0 AND u.email_verified = 1
                   AND u.username IS NOT NULL AND u.username <> ? AND u.created_at BETWEEN ? AND ?
                   AND NOT EXISTS (SELECT 1 FROM posts p WHERE p.user_id = u.id)
                 ORDER BY u.id LIMIT $batch", [OFFICIAL, gmdate('Y-m-d H:i:s', time() - 14 * 86400), gmdate('Y-m-d H:i:s', time() - 86400)])->fetchAll();
    if (!$people) {
        return 0;
    }
    $site = site_url();
    $h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $left = founding_left();
    $c = challenge_for(gmdate('Y-m-d'));
    $sent = 0;
    foreach ($people as $p) {
        q('UPDATE users SET first_post_nudged = 1 WHERE id = ?', [$p['id']]);
        $unsub = unsubscribe_url((int) $p['id']) . '&what=digest';
        $founding = $left > 0 ? "The first " . FOUNDING_SPOTS . " members to share a dog join the Founding Pack, with a numbered badge forever. $left spots are left." : '';
        $subject = 'Your dog is missing from DogPic 🐾';
        $text = "Hi @{$p['username']},\n\nThanks for joining DogPic! You haven't shared your dog yet. It takes 30 seconds: $site/#/new\n\n"
            . "Today's photo challenge is \"{$c['theme']}\" {$c['emoji']}. The most-liked photo wins tomorrow.\n"
            . ($founding ? "\n$founding\n" : '')
            . "\nThis is the only reminder we'll send. Email settings: $site/#/settings · Unsubscribe: $unsub\n";
        $html = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;padding:24px;color:#2b2118">'
            . '<h2 style="margin:0 0 12px">🐶 DogPic</h2>'
            . '<p style="font-size:15px">Hi @' . $h($p['username']) . ', thanks for joining! You haven\'t shared your dog yet. It takes 30 seconds.</p>'
            . '<p style="font-size:15px">Today\'s photo challenge is <strong>' . $h($c['emoji'] . ' ' . $c['theme']) . '</strong>. The most-liked photo wins tomorrow.</p>'
            . ($founding ? '<p style="font-size:15px;background:#fff6d9;border-radius:12px;padding:12px">🏅 ' . $h($founding) . '</p>' : '')
            . '<p style="margin:22px 0"><a href="' . $h("$site/#/new") . '" style="background:#ff7a45;color:#231004;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:bold">📸 Share your dog</a></p>'
            . '<p style="font-size:12px;color:#7a6a5c">This is the only reminder we\'ll send. '
            . '<a href="' . $h("$site/#/settings") . '" style="color:#a93d0c">Email settings</a> · <a href="' . $h($unsub) . '" style="color:#a93d0c">Unsubscribe</a></p></div>';
        try {
            send_mail($p['email'], $subject, $text, $html, ["List-Unsubscribe: <$unsub>", 'List-Unsubscribe-Post: List-Unsubscribe=One-Click']);
            $sent++;
        } catch (Throwable $e) {
            error_log('DogPic reminder: ' . $e->getMessage());
            break;
        }
    }
    return $sent;
}

// Today's photo challenge, picked the same way as js/challenge.js.
function challenge_for(string $date): array
{
    $themes = require __DIR__ . '/../data/challenges.php';
    $day = intdiv(strtotime($date . ' 00:00:00 UTC'), 86400);
    [$emoji, $theme] = $themes[(($day % count($themes)) + count($themes)) % count($themes)];
    return ['emoji' => $emoji, 'theme' => $theme];
}
