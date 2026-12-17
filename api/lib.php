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
        return;
    } catch (PDOException $e) {
        // tables missing: create them
    }
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $pdo->exec($stmt);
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
    $row = q('SELECT u.id, u.email, u.username, u.is_banned, u.created_at
              FROM sessions s JOIN users u ON u.id = s.user_id
              WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP()', [hash('sha256', $token)])->fetch();
    if ($row && !$row['is_banned']) {
        $user = $row;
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
    ];
}

function code_hash(string $email, string $code): string
{
    return hash_hmac('sha256', strtolower($email) . '|' . $code, (string) cfg('secret'));
}

// ---------- Posts ----------

function image_url(string $path): string
{
    return 'uploads/' . $path;
}

function post_out(array $r): array
{
    return [
        'id' => (string) $r['id'],
        'userId' => (string) $r['user_id'],
        'username' => $r['username'],
        'image' => image_url($r['image_path']),
        'dogName' => $r['dog_name'],
        'breed' => $r['breed'],
        'caption' => $r['caption'],
        'challengeDate' => $r['challenge_date'],
        'likes' => (int) $r['like_count'],
        'comments' => (int) $r['comment_count'],
        'createdAt' => iso($r['created_at']),
    ];
}

function delete_image(string $path): void
{
    $file = dirname(__DIR__) . '/uploads/' . $path;
    if (preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.jpg$#', $path) && is_file($file)) {
        @unlink($file);
    }
}

// Checks an uploaded photo, shrinks it and saves it as a clean JPEG
// (re-encoding also strips hidden data such as the GPS location from phone photos).
function save_upload(array $file): string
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
    $scale = min(1, 1600 / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // transparent PNGs get a white background
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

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

function send_mail(string $to, string $subject, string $text, string $html): void
{
    $from = (string) cfg('mail_from', cfg('smtp_user', 'hello@dogpic.net'));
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
