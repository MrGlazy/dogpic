<?php
// Shared helpers for the DogPic API: config, database, JSON, auth, rate limits, email.
declare(strict_types=1);

function cfg(string $key, $default = null)
{
    static $c = null;
    if ($c === null && isset($GLOBALS['DOGPIC_SETUP_CONFIG'])) {
        $c = $GLOBALS['DOGPIC_SETUP_CONFIG']; // only used by setup.php before config.php exists
    }
    if ($c === null) {
        $file = __DIR__ . '/config.php';
        if (!is_file($file)) {
            fail(503, 'DogPic is not set up yet: api/config.php is missing.');
        }
        $c = require $file;
    }
    return $c[$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    try {
        $pdo = new PDO(
            'mysql:host=' . cfg('db_host', 'localhost') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4',
            (string) cfg('db_user'),
            (string) cfg('db_pass'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $e) {
        error_log('DogPic DB connect: ' . $e->getMessage());
        fail(503, "We couldn't reach the database. Please try again in a moment.");
    }
    $pdo->exec("SET time_zone = '+00:00'");
    install_if_needed($pdo);
    return $pdo;
}

// Creates the tables the first time the API runs.
function install_if_needed(PDO $pdo): void
{
    try {
        $pdo->query('SELECT 1 FROM rate_limits LIMIT 0');
    } catch (PDOException $e) {
        // tables missing: create them
        $sql = file_get_contents(__DIR__ . '/schema.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            $pdo->exec($stmt);
        }
    }
    // Sites set up before passwords existed get the new columns. Their existing
    // accounts already proved their email with a login code, so they count as verified.
    try {
        $pdo->query('SELECT password_hash FROM users LIMIT 0');
    } catch (PDOException $e) {
        $pdo->exec('ALTER TABLE users ADD COLUMN password_hash VARCHAR(255) NULL AFTER username,
                    ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash');
        $pdo->exec('UPDATE users SET email_verified = 1');
    }
    // Profile details (settings page) and "last seen" for the admin page.
    try {
        $pdo->query('SELECT bio FROM users LIMIT 0');
    } catch (PDOException $e) {
        $pdo->exec('ALTER TABLE users ADD COLUMN display_name VARCHAR(40) NULL AFTER is_banned,
                    ADD COLUMN bio VARCHAR(300) NULL AFTER display_name,
                    ADD COLUMN location VARCHAR(60) NULL AFTER bio,
                    ADD COLUMN avatar_path VARCHAR(120) NULL AFTER location,
                    ADD COLUMN last_seen_at DATETIME NULL AFTER avatar_path');
    }
    // Notifications (🔔) and their email settings.
    try {
        $pdo->query('SELECT notify_email FROM users LIMIT 0');
    } catch (PDOException $e) {
        $pdo->exec('ALTER TABLE users ADD COLUMN notify_email TINYINT(1) NOT NULL DEFAULT 1 AFTER last_seen_at,
                    ADD COLUMN last_emailed_at DATETIME NULL AFTER notify_email');
    }
    try {
        $pdo->query('SELECT 1 FROM notifications LIMIT 0');
    } catch (PDOException $e) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  actor_id INT UNSIGNED NOT NULL,
  type VARCHAR(12) NOT NULL,
  post_id INT UNSIGNED NULL,
  comment_id INT UNSIGNED NULL,
  read_at DATETIME NULL,
  emailed TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  INDEX notif_user (user_id, id),
  INDEX notif_mail (emailed, created_at),
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
  FOREIGN KEY (comment_id) REFERENCES comments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_state (
  k VARCHAR(40) NOT NULL PRIMARY KEY,
  v DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
    // Sites set up before starter photos were tracked get the table.
    try {
        $pdo->query('SELECT 1 FROM starter_posts LIMIT 0');
    } catch (PDOException $e) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS starter_posts (file VARCHAR(120) NOT NULL PRIMARY KEY, post_id INT UNSIGNED NULL,
                    created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
    // Invites: who brought each member to DogPic (from a ?ref=username link).
    try {
        $pdo->query('SELECT referred_by FROM users LIMIT 0');
    } catch (PDOException $e) {
        try {
            $pdo->query('SELECT 1 FROM users LIMIT 0');
            $pdo->exec('ALTER TABLE users ADD COLUMN referred_by INT UNSIGNED NULL, ADD COLUMN invite_notified TINYINT(1) NOT NULL DEFAULT 0,
                        ADD COLUMN feature_ok TINYINT(1) NOT NULL DEFAULT 0, ADD INDEX user_referrer (referred_by)');
        } catch (PDOException $e2) {
            // users table not created yet
        }
    }
    // Founding Pack: the first 100 members to share a dog get a number forever. first_post_nudged: one reminder email sent.
    try {
        $pdo->query('SELECT founder_no FROM users LIMIT 0');
    } catch (PDOException $e) {
        try {
            $pdo->query('SELECT 1 FROM users LIMIT 0');
            $pdo->exec('ALTER TABLE users ADD COLUMN founder_no SMALLINT UNSIGNED NULL, ADD COLUMN first_post_nudged TINYINT(1) NOT NULL DEFAULT 0, ADD UNIQUE KEY user_founder (founder_no)');
            // Members who already shared a dog get the first numbers, in the order they first posted.
            $rows = $pdo->query("SELECT p.user_id FROM posts p JOIN users u ON u.id = p.user_id
                                 WHERE p.is_hidden = 0 AND u.is_banned = 0 AND u.username <> 'dogpic'
                                 GROUP BY p.user_id ORDER BY MIN(p.created_at), p.user_id LIMIT 100")->fetchAll(PDO::FETCH_COLUMN);
            $set = $pdo->prepare('UPDATE users SET founder_no = ? WHERE id = ?');
            foreach ($rows as $i => $uid) {
                $set->execute([$i + 1, $uid]);
            }
        } catch (PDOException $e2) {
            // users table not created yet
        }
    }
    // Dog profiles: one row per dog, and each photo points at its dog.
    try {
        $pdo->query('SELECT 1 FROM dogs LIMIT 0');
    } catch (PDOException $e) {
        try {
            $pdo->query('SELECT 1 FROM posts LIMIT 0');
            $pdo->exec('CREATE TABLE IF NOT EXISTS dogs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(40) NOT NULL,
  breed VARCHAR(60) NOT NULL,
  birthday DATE NULL,
  sex VARCHAR(4) NULL,
  bio VARCHAR(300) NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY dog_owner_name (user_id, name),
  INDEX dog_birthday (birthday),
  CONSTRAINT dog_owner FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            try {
                $pdo->query('SELECT dog_id FROM posts LIMIT 0');
            } catch (PDOException $e3) {
                $pdo->exec('ALTER TABLE posts ADD COLUMN dog_id INT UNSIGNED NULL, ADD INDEX post_dog (dog_id)');
            }
            dogs_backfill($pdo);
        } catch (PDOException $e2) {
            // posts table not created yet: the dogs table is made on a later request
        }
    }
    // Visitor statistics for the admin page's Traffic tab.
    try {
        $pdo->query('SELECT 1 FROM pageviews LIMIT 0');
    } catch (PDOException $e) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS pageviews (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  path VARCHAR(255) NOT NULL,
  referrer VARCHAR(300) NULL,
  referrer_host VARCHAR(120) NULL,
  utm_source VARCHAR(60) NULL,
  visitor CHAR(16) NOT NULL,
  ip VARCHAR(45) NULL,
  user_id INT UNSIGNED NULL,
  device VARCHAR(10) NOT NULL,
  browser VARCHAR(20) NOT NULL,
  os VARCHAR(20) NOT NULL,
  lang VARCHAR(10) NULL,
  country CHAR(2) NULL,
  INDEX pv_time (created_at),
  INDEX pv_visitor (visitor, created_at),
  INDEX pv_ip (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
    // Weekly "top dogs" email (its own on/off switch in Settings).
    try {
        $pdo->query('SELECT digest_email FROM users LIMIT 0');
    } catch (PDOException $e) {
        try {
            $pdo->query('SELECT 1 FROM users LIMIT 0');
            $pdo->exec('ALTER TABLE users ADD COLUMN digest_email TINYINT(1) NOT NULL DEFAULT 1, ADD COLUMN last_digest_at DATETIME NULL');
        } catch (PDOException $e2) {
            // users table not created yet: nothing to add
        }
    }
    // Money and community features: site settings, DogPic Plus supporters, contests and follows.
    try {
        $pdo->query('SELECT 1 FROM follows LIMIT 0');
    } catch (PDOException $e) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS site_settings (
  k VARCHAR(40) NOT NULL PRIMARY KEY,
  v VARCHAR(500) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $pdo->exec('CREATE TABLE IF NOT EXISTS contests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(80) NOT NULL,
  description VARCHAR(600) NOT NULL DEFAULT \'\',
  prize VARCHAR(120) NOT NULL DEFAULT \'\',
  sponsor_name VARCHAR(80) NOT NULL DEFAULT \'\',
  sponsor_url VARCHAR(300) NOT NULL DEFAULT \'\',
  starts_on DATE NOT NULL,
  ends_on DATE NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX contest_dates (ends_on, starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        try {
            $pdo->query('SELECT contest_id FROM posts LIMIT 0');
        } catch (PDOException $e2) {
            $pdo->exec('ALTER TABLE posts ADD COLUMN contest_id INT UNSIGNED NULL, ADD INDEX post_contest (contest_id, like_count)');
        }
        try {
            $pdo->query('SELECT plus_until FROM users LIMIT 0');
        } catch (PDOException $e2) {
            $pdo->exec('ALTER TABLE users ADD COLUMN plus_until DATETIME NULL, ADD COLUMN stripe_customer VARCHAR(64) NULL');
        }
        $pdo->exec('CREATE TABLE IF NOT EXISTS follows (
  follower_id INT UNSIGNED NOT NULL,
  followee_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (follower_id, followee_id),
  INDEX follow_followee (followee_id),
  FOREIGN KEY (follower_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (followee_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(int $code, string $message): void
{
    json_out(['error' => $message], $code);
}

function body(): array
{
    static $b = null;
    if ($b === null) {
        $ct = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($ct, 'application/json') === 0) {
            $b = json_decode((string) file_get_contents('php://input'), true);
            if (!is_array($b)) {
                $b = [];
            }
        } else {
            $b = $_POST;
        }
    }
    return $b;
}

// Reads a text field, trims it and checks its length.
function text_in(array $src, string $key, int $max, string $label, bool $required = true): string
{
    $v = $src[$key] ?? '';
    if (!is_string($v)) {
        fail(400, "$label is not valid.");
    }
    $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '');
    if ($required && $v === '') {
        fail(400, "$label is required.");
    }
    if (mb_strlen($v) > $max) {
        fail(400, "$label can be up to $max characters.");
    }
    return $v;
}

function int_in($v): int
{
    if (is_int($v)) {
        return $v;
    }
    if (is_string($v) && ctype_digit($v) && strlen($v) < 10) {
        return (int) $v;
    }
    fail(400, 'Invalid id.');
    return 0;
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function iso(?string $dt): ?string
{
    return $dt ? str_replace(' ', 'T', $dt) . 'Z' : null;
}

// Behind Hostinger's CDN every request can come from the CDN's address, so prefer the
// visitor's own address from the forwarding header. (Faking that header only gets around the
// per-IP limit; the per-email and site-wide limits still apply.)
function client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $h) {
        $ip = trim(explode(',', (string) ($_SERVER[$h] ?? ''))[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// Allows at most $max hits per $seconds for a bucket, else answers 429.
function rate_limit(string $bucket, int $max, int $seconds, string $message = 'Too many tries. Please wait a bit and try again.'): void
{
    $bucket = substr($bucket, 0, 190);
    $row = q('SELECT hits, window_start FROM rate_limits WHERE bucket = ?', [$bucket])->fetch();
    if (!$row || strtotime($row['window_start'] . ' UTC') <= time() - $seconds) {
        q('INSERT INTO rate_limits (bucket, hits, window_start) VALUES (?, 1, ?)
           ON DUPLICATE KEY UPDATE hits = 1, window_start = VALUES(window_start)', [$bucket, now()]);
        return;
    }
    if ((int) $row['hits'] >= $max) {
        fail(429, $message);
    }
    q('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ?', [$bucket]);
}

// ---------- Auth ----------

function current_user(): ?array
{
    static $done = false, $user = null;
    if ($done) {
        return $user;
    }
    $done = true;
    $token = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $row = q('SELECT u.id, u.email, u.username, u.is_banned, u.avatar_path, u.last_seen_at, u.password_hash, u.created_at, u.plus_until
              FROM sessions s JOIN users u ON u.id = s.user_id
              WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP()', [hash('sha256', $token)])->fetch();
    if ($row && !$row['is_banned']) {
        $user = $row;
        // "Last seen" for the admin page, written at most every 5 minutes per person.
        if (!$row['last_seen_at'] || strtotime($row['last_seen_at'] . ' UTC') < time() - 300) {
            q('UPDATE users SET last_seen_at = ? WHERE id = ?', [now(), $row['id']]);
        }
    }
    return $user;
}

function require_user(bool $needUsername = true): array
{
    $u = current_user();
    if (!$u) {
        fail(401, 'Please log in first.');
    }
    if ($needUsername && !$u['username']) {
        fail(403, 'Pick a username first.');
    }
    return $u;
}

function is_admin(?array $u): bool
{
    if (!$u) {
        return false;
    }
    $admins = array_map('strtolower', (array) cfg('admin_emails', []));
    return in_array(strtolower($u['email']), $admins, true);
}

function require_admin(): array
{
    $u = require_user();
    if (!is_admin($u)) {
        fail(403, 'Admins only.');
    }
    return $u;
}

function user_out(array $u): array
{
    return [
        'id' => (string) $u['id'],
        'username' => $u['username'],
        'needsUsername' => !$u['username'],
        'isAdmin' => is_admin($u),
        'avatar' => avatar_url($u['avatar_path'] ?? null),
        'plus' => is_plus($u),
        'hasPosted' => (bool) q('SELECT 1 FROM posts WHERE user_id = ? LIMIT 1', [$u['id']])->fetchColumn(),
    ];
}

// DogPic Plus supporter (paid through Stripe, or given by an admin).
function is_plus(?array $u): bool
{
    return $u && !empty($u['plus_until']) && strtotime($u['plus_until'] . ' UTC') > time();
}

function avatar_url(?string $path): ?string
{
    return $path ? image_url($path) : null;
}

function code_hash(string $email, string $purpose, string $code): string
{
    return hash_hmac('sha256', strtolower($email) . '|' . $purpose . '|' . $code, (string) cfg('secret'));
}

function email_in(): string
{
    $email = strtolower(text_in(body(), 'email', 190, 'Email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/', $email)) {
        fail(400, 'Please enter a valid email address.');
    }
    return $email;
}

function password_in(string $key = 'password'): string
{
    $p = body()[$key] ?? '';
    if (!is_string($p) || strlen($p) < 8) {
        fail(400, 'Passwords need at least 8 characters.');
    }
    if (strlen($p) > 100) {
        fail(400, 'Passwords can be up to 100 characters.');
    }
    return $p;
}

// Emails a 6-digit code. $purpose is 'verify' (new account) or 'reset' (forgot password):
// a code made for one purpose never works for the other.
function send_code(string $email, string $purpose): void
{
    rate_limit('code-all', 1000, 3600, 'Lots of people are signing up right now. Please try again in a few minutes.');
    rate_limit('code-ip:' . client_ip(), 20, 3600);
    rate_limit('code-email:' . $email, 6, 3600, 'We already sent several codes to this email. Please wait a while, then try again.');
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    q('INSERT INTO login_codes (email, code_hash, attempts, expires_at) VALUES (?, ?, 0, ?)
       ON DUPLICATE KEY UPDATE code_hash = VALUES(code_hash), attempts = 0, expires_at = VALUES(expires_at)',
        [$email, code_hash($email, $purpose, $code), gmdate('Y-m-d H:i:s', time() + 900)]);
    $site = (string) cfg('site_url', 'https://dogpic.net');
    $host = htmlspecialchars(parse_url($site, PHP_URL_HOST) ?: $site);
    [$subject, $lead] = $purpose === 'reset'
        ? ["$code is your DogPic password reset code", 'Enter this code to choose a new password:']
        : ["$code is your DogPic verification code", 'Welcome to DogPic! Enter this code to verify your email:'];
    $text = "$lead $code\n\nIt expires in 15 minutes. If you didn't ask for this, you can ignore this email.\n\n$site";
    $html = '<div style="font-family:Arial,sans-serif;max-width:460px;margin:auto;padding:24px;color:#2b2118">'
        . '<h2 style="margin:0 0 12px">🐶 DogPic</h2>'
        . '<p style="font-size:15px">' . htmlspecialchars($lead) . '</p>'
        . '<p style="font-size:34px;font-weight:bold;letter-spacing:8px;background:#fff3e8;border-radius:12px;padding:14px 0;text-align:center;margin:16px 0">' . $code . '</p>'
        . '<p style="font-size:13px;color:#7a6a5c">It expires in 15 minutes. If you didn\'t ask for this, you can ignore this email.</p>'
        . '<p style="font-size:13px;color:#7a6a5c"><a href="' . htmlspecialchars($site) . '" style="color:#a93d0c">' . $host . '</a></p></div>';
    try {
        send_mail($email, $subject, $text, $html);
    } catch (Throwable $e) {
        error_log('DogPic mail: ' . $e->getMessage());
        fail(502, "We couldn't send the email right now. Please try again in a minute.");
    }
}

// Checks a code and uses it up. Fails with a friendly message if it's wrong.
function use_code(string $email, string $purpose): void
{
    $code = preg_replace('/\D/', '', (string) (body()['code'] ?? ''));
    rate_limit('verify-ip:' . client_ip(), 40, 3600);
    $row = q('SELECT code_hash, attempts, expires_at FROM login_codes WHERE email = ?', [$email])->fetch();
    if (!$row || strtotime($row['expires_at'] . ' UTC') < time()) {
        fail(400, 'That code has expired. Tap “Send a new code”.');
    }
    if ((int) $row['attempts'] >= 5) {
        fail(400, 'Too many wrong tries. Tap “Send a new code”.');
    }
    if (strlen($code) !== 6 || !hash_equals($row['code_hash'], code_hash($email, $purpose, $code))) {
        q('UPDATE login_codes SET attempts = attempts + 1 WHERE email = ?', [$email]);
        fail(400, "That code isn't right. Check the email and try again.");
    }
    q('DELETE FROM login_codes WHERE email = ?', [$email]);
}

// Logs the user in: returns a session token the browser keeps.
function start_session(array $user): void
{
    if ($user['is_banned']) {
        fail(403, 'This account has been suspended.');
    }
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO sessions (token_hash, user_id, expires_at, created_at) VALUES (?, ?, ?, ?)',
        [hash('sha256', $token), $user['id'], gmdate('Y-m-d H:i:s', time() + 90 * 86400), now()]);
    q('UPDATE users SET last_seen_at = ? WHERE id = ?', [now(), $user['id']]);
    q('DELETE FROM sessions WHERE expires_at < UTC_TIMESTAMP()');
    json_out(['token' => $token, 'user' => user_out($user)]);
}

// ---------- Posts ----------

function image_url(string $path): string
{
    return 'uploads/' . $path;
}

// Gives every photo without a dog its dog (one per owner and name), creating dogs as needed.
function dogs_backfill(PDO $pdo, ?int $userId = null): void
{
    $only = $userId ? ' AND p.user_id = ' . (int) $userId : '';
    $pdo->exec("INSERT IGNORE INTO dogs (user_id, name, breed, created_at)
                SELECT p.user_id, p.dog_name, SUBSTRING_INDEX(GROUP_CONCAT(p.breed ORDER BY p.id DESC SEPARATOR '\\n'), '\\n', 1), MIN(p.created_at)
                FROM posts p WHERE p.dog_id IS NULL$only GROUP BY p.user_id, p.dog_name");
    $pdo->exec("UPDATE posts p JOIN dogs d ON d.user_id = p.user_id AND d.name = p.dog_name SET p.dog_id = d.id WHERE p.dog_id IS NULL$only");
}

// The dog a new photo belongs to: the owner's dog with that name, or a new one.
function dog_for(int $userId, string $name, string $breed): int
{
    q('INSERT INTO dogs (user_id, name, breed, created_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
        [$userId, $name, $breed, now()]);
    return (int) db()->lastInsertId();
}

function post_out(array $r): array
{
    return [
        'id' => (string) $r['id'],
        'userId' => (string) $r['user_id'],
        'username' => $r['username'],
        'avatar' => avatar_url($r['avatar_path'] ?? null),
        'image' => image_url($r['image_path']),
        'dogName' => $r['dog_name'],
        'dogId' => !empty($r['dog_id']) ? (string) $r['dog_id'] : null,
        'breed' => $r['breed'],
        'caption' => $r['caption'],
        'challengeDate' => $r['challenge_date'],
        'contestId' => !empty($r['contest_id']) ? (string) $r['contest_id'] : null,
        'contestTitle' => $r['contest_title'] ?? null,
        'plus' => is_plus($r),
        'likes' => (int) $r['like_count'],
        'comments' => (int) $r['comment_count'],
        'createdAt' => iso($r['created_at']),
    ];
}

function delete_image(string $path): void
{
    $file = dirname(__DIR__) . '/uploads/' . $path;
    if (preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.jpg$#', $path)) {
        @unlink($file);
        foreach ([400, 800] as $w) {
            @unlink(dirname(__DIR__) . "/uploads/t/$w/$path"); // its smaller copies
        }
    }
}

// Checks an uploaded photo, shrinks it and saves it as a clean JPEG
// (re-encoding also strips hidden data such as the GPS location from phone photos).
// $square: crop to a centred square (profile photos), at most $max pixels wide.
function save_upload(array $file, bool $square = false, int $max = 1600): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $tooBig = in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        fail(400, $tooBig ? 'That photo is too big.' : 'Please choose a photo.');
    }
    if ($file['size'] > 12 * 1024 * 1024) {
        fail(400, 'That photo is too big (max 12 MB).');
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        fail(400, 'Please upload a JPG, PNG or WebP photo.');
    }
    if ($info[0] * $info[1] > 40000000) {
        fail(400, 'That photo is too large.');
    }
    $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
    if (!$src) {
        fail(400, "We couldn't read that photo.");
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $sx = $sy = 0;
    if ($square) {
        $side = min($w, $h);
        $sx = intdiv($w - $side, 2);
        $sy = intdiv($h - $side, 2);
        $w = $h = $side;
    }
    $scale = min(1, $max / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // transparent PNGs get a white background
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $nw, $nh, $w, $h);

    $rel = gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.jpg';
    $abs = dirname(__DIR__) . '/uploads/' . $rel;
    if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0755, true) && !is_dir(dirname($abs))) {
        fail(500, "We couldn't save the photo. Check that the uploads folder is writable.");
    }
    if (!imagejpeg($dst, $abs, 85)) {
        fail(500, "We couldn't save the photo.");
    }
    imagedestroy($src);
    imagedestroy($dst);
    return $rel;
}

// ---------- Email ----------

function send_mail(string $to, string $subject, string $text, string $html, array $extraHeaders = []): void
{
    $from = (string) cfg('mail_from', cfg('smtp_user', 'contact@dogpic.net'));
    $fromName = (string) cfg('mail_from_name', 'DogPic');
    $boundary = 'dp' . bin2hex(random_bytes(12));
    $domain = substr(strrchr($from, '@') ?: '@dogpic.net', 1);
    $headers = [
        'Date: ' . date('r'),
        'From: =?UTF-8?B?' . base64_encode($fromName) . "?= <$from>",
        "To: <$to>",
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Message-ID: <' . bin2hex(random_bytes(16)) . "@$domain>",
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"$boundary\"",
    ];
    foreach ($extraHeaders as $x) {
        if (!preg_match('/[\r\n]/', $x)) {
            $headers[] = $x;
        }
    }
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text))
        . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--$boundary--\r\n";

    if (cfg('smtp_host')) {
        smtp_send($from, $to, implode("\r\n", $headers) . "\r\n\r\n" . $body);
        return;
    }
    // No SMTP configured: fall back to the server's own mail().
    $extra = array_filter($headers, fn ($h) => !preg_match('/^(To|Subject):/', $h));
    if (!mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $extra), '-f' . $from)) {
        throw new RuntimeException('mail() failed');
    }
}

function smtp_send(string $from, string $to, string $message): void
{
    $host = (string) cfg('smtp_host');
    $port = (int) cfg('smtp_port', 465);
    $secure = (string) cfg('smtp_secure', $port === 465 ? 'ssl' : 'tls');
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$fp) {
        throw new RuntimeException("SMTP connect to $host:$port failed: $errstr");
    }
    stream_set_timeout($fp, 20);

    $send = function (?string $line, array $ok, string $label) use ($fp): string {
        if ($line !== null) {
            fwrite($fp, $line . "\r\n");
        }
        $reply = '';
        while (($l = fgets($fp, 1024)) !== false) {
            $reply .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') {
                break;
            }
        }
        if (!in_array((int) substr($reply, 0, 3), $ok, true)) {
            throw new RuntimeException("SMTP $label failed: " . trim($reply));
        }
        return $reply;
    };

    $ehlo = parse_url((string) cfg('site_url', 'https://dogpic.net'), PHP_URL_HOST) ?: 'localhost';
    $send(null, [220], 'greeting');
    $send("EHLO $ehlo", [250], 'EHLO');
    if ($secure === 'tls') {
        $send('STARTTLS', [220], 'STARTTLS');
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('SMTP STARTTLS handshake failed');
        }
        $send("EHLO $ehlo", [250], 'EHLO');
    }
    if (cfg('smtp_user')) {
        $send('AUTH LOGIN', [334], 'AUTH');
        $send(base64_encode((string) cfg('smtp_user')), [334], 'username');
        $send(base64_encode((string) cfg('smtp_pass')), [235], 'login (check the email password)');
    }
    $send("MAIL FROM:<$from>", [250], 'MAIL FROM');
    $send("RCPT TO:<$to>", [250, 251], 'RCPT TO');
    $send('DATA', [354], 'DATA');
    $message = preg_replace('/^\./m', '..', $message); // dot-stuffing
    $send($message . "\r\n.", [250], 'sending');
    $send('QUIT', [221, 250], 'QUIT');
    fclose($fp);
}
