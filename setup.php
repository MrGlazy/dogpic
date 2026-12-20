<?php
// One-time setup page: https://dogpic.net/setup.php
// Tests the database and the mailbox, then writes api/config.php.
// Once api/config.php exists, this page locks itself and does nothing.
declare(strict_types=1);

$configFile = __DIR__ . '/api/config.php';
$h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

// On Hostinger the account's system user looks like u123456789, and every database
// it owns is named u123456789_something. Requiring that prefix means only someone
// who can create databases in *this* hosting account can complete setup.
function account_prefix(): ?string
{
    $user = '';
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
        $user = (string) (@posix_getpwuid(posix_geteuid())['name'] ?? '');
    }
    if ($user === '' && function_exists('get_current_user')) {
        $user = (string) @get_current_user();
    }
    if ($user === '' && preg_match('#/home/(u\d+)/#', __DIR__, $m)) {
        $user = $m[1]; // Hostinger paths look like /home/u123456789/domains/...
    }
    return preg_match('/^u\d+$/', (string) $user) ? $user . '_' : null;
}

@set_time_limit(120);
$GLOBALS['setup_rendered'] = false;
register_shutdown_function(function () {
    $err = error_get_last();
    if ($GLOBALS['setup_rendered'] || !$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        return;
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code(200);
    echo '<!DOCTYPE html><meta charset="UTF-8"><title>Set up DogPic</title><link rel="stylesheet" href="css/styles.css">'
        . '<main class="card" style="max-width:560px;margin:30px auto"><h1>Setup hit a problem</h1><p>Send this message to whoever is helping you set up DogPic:</p>'
        . '<pre style="white-space:pre-wrap;background:#fde3e3;padding:12px;border-radius:12px">'
        . htmlspecialchars($err['message'] . ' (' . basename($err['file']) . ' line ' . $err['line'] . ')', ENT_QUOTES, 'UTF-8')
        . '</pre><p><a class="btn" href="setup.php">Try again</a></p></main>';
});
ob_start();

$locked = is_file($configFile);
$errors = [];
$done = false;
$v = [
    'site_url' => 'https://' . preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'dogpic.net'),
    'db_name' => '', 'db_user' => '', 'db_pass' => '',
    'mail_user' => '', 'mail_pass' => '',
    'admin_email' => '',
];

if (!$locked && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        foreach ($v as $k => $_) {
            $v[$k] = trim((string) ($_POST[$k] ?? ''));
        }
        $prefix = account_prefix();

        if (!preg_match('#^https://[a-z0-9.\-]+(:\d+)?$#i', $v['site_url'])) {
            $errors[] = 'Site address should look like https://dogpic.net';
        }
        if ($v['db_name'] === '' || $v['db_user'] === '' || $v['db_pass'] === '') {
            $errors[] = 'Fill in the database name, user and password.';
        } elseif ($prefix && (strpos($v['db_name'], $prefix) !== 0 || strpos($v['db_user'], $prefix) !== 0)) {
            $errors[] = "The database name and user should both start with “{$prefix}”. Copy them exactly as hPanel shows them.";
        }
        if (!filter_var($v['mail_user'], FILTER_VALIDATE_EMAIL) || $v['mail_pass'] === '') {
            $errors[] = 'Fill in the mailbox address (like contact@dogpic.net) and its password.';
        }
        if (!filter_var($v['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Fill in your own email address (you will be the admin).';
        }

        // 1. Database
        if (!$errors) {
            try {
                new PDO('mysql:host=localhost;dbname=' . $v['db_name'] . ';charset=utf8mb4', $v['db_user'], $v['db_pass'],
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
            } catch (PDOException $e) {
                sleep(2); // slows down password guessing
                $errors[] = "Couldn't connect to the database. Check the name, user and password are copied exactly from hPanel → Bases de données. (MySQL said: "
                    . preg_replace('/\s+/', ' ', $e->getMessage()) . ')';
            }
        }

        $config = [
            'site_url' => $v['site_url'],
            'db_host' => 'localhost',
            'db_name' => $v['db_name'],
            'db_user' => $v['db_user'],
            'db_pass' => $v['db_pass'],
            'smtp_host' => 'smtp.hostinger.com',
            'smtp_port' => 465,
            'smtp_secure' => 'ssl',
            'smtp_user' => strtolower($v['mail_user']),
            'smtp_pass' => $v['mail_pass'],
            'mail_from' => strtolower($v['mail_user']),
            'mail_from_name' => 'DogPic',
            'secret' => bin2hex(random_bytes(32)),
            'admin_emails' => [strtolower($v['admin_email'])],
            'auto_hide_reports' => 3,
        ];
        // Lets the local test suite point at a test mail server; never set on a real site.
        if (getenv('DOGPIC_TEST_SMTP')) {
            [$config['smtp_host'], $port] = explode(':', getenv('DOGPIC_TEST_SMTP'));
            $config['smtp_port'] = (int) $port;
            $config['smtp_secure'] = 'none';
        }

        // 2. Email: send a real test message to the admin.
        if (!$errors) {
            $GLOBALS['DOGPIC_SETUP_CONFIG'] = $config;
            require __DIR__ . '/api/lib.php';
            try {
                send_mail($config['admin_emails'][0], 'DogPic is connected 🐶',
                    "Your DogPic site can send email. Login codes will come from {$config['mail_from']}.\n\n{$config['site_url']}",
                    '<div style="font-family:Arial,sans-serif;padding:20px"><h2>🐶 DogPic is connected</h2><p>Your site can send email. Login codes will come from <b>'
                    . $h($config['mail_from']) . '</b>.</p></div>');
            } catch (Throwable $e) {
                $errors[] = "The database works, but sending email failed. Check the mailbox address and password from hPanel → E-mails. (Mail server said: "
                    . preg_replace('/\s+/', ' ', $e->getMessage()) . ')';
            }
        }

        // 3. Create tables and save the settings.
        if (!$errors) {
            db(); // creates the tables
            $php = "<?php\n// Written by setup.php on " . gmdate('Y-m-d H:i') . " UTC. Keep this file private.\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents($configFile, $php, LOCK_EX) === false) {
                $errors[] = "Everything works, but the settings file couldn't be saved. In File Manager, make sure the “api” folder has permission 755.";
            } else {
                @chmod($configFile, 0640);
                $done = true;
                $locked = true;
            }
        }
    } catch (Throwable $e) {
        error_log('DogPic setup: ' . $e);
        $errors[] = 'Something unexpected went wrong: ' . preg_replace('/\s+/', ' ', $e->getMessage())
            . ' (in ' . basename($e->getFile()) . ' line ' . $e->getLine() . '). Send this message to whoever is helping you set up DogPic.';
        $done = false;
        $locked = is_file($configFile);
    }
}
?><?php $GLOBALS['setup_rendered'] = true; ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Set up DogPic</title>
<link rel="icon" href="favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="css/styles.css">
<style>
  .setup { max-width: 560px; margin: 30px auto; }
  .setup h2 { margin-top: 1.4em; }
  .err { background: #fde3e3; color: #8a1c1c; border-radius: 12px; padding: 10px 14px; margin: 8px 0; }
  .ok { background: #e3f6e8; color: #1d5e30; border-radius: 12px; padding: 14px; }
  .hint { font-weight: 400; color: var(--muted); font-size: .85rem; display: block; margin-top: 2px; }
</style>
</head>
<body>
<main class="card setup">
<?php if ($done): ?>
  <p class="big-emoji">🎉</p>
  <h1>DogPic is set up!</h1>
  <div class="ok">
    <p>✅ Database connected and tables created</p>
    <p>✅ Test email sent to <b><?= $h($v['admin_email']) ?></b></p>
    <p>✅ Settings saved. This setup page is now locked.</p>
  </div>
  <h2>Next</h2>
  <p>Open the site, tap <b>Log in</b>, and use <b><?= $h($v['admin_email']) ?></b>. You'll get a 6-digit code by email. As the admin, your profile will show a 🛡️ Admin button.</p>
  <p><a class="btn primary" href="./">Open DogPic</a></p>
<?php elseif ($locked): ?>
  <h1>DogPic is already set up</h1>
  <p>This page only works once. To change a setting, edit <code>api/config.php</code> in Hostinger's File Manager.</p>
  <p><a class="btn primary" href="./">Open DogPic</a></p>
<?php else: ?>
  <h1>Set up DogPic</h1>
  <p class="muted">Fill this in once. DogPic will test everything and save the settings on your server.</p>
  <?php foreach ($errors as $e): ?><p class="err"><?= $h($e) ?></p><?php endforeach; ?>
  <form method="post" autocomplete="off">
    <label>Site address<input name="site_url" value="<?= $h($v['site_url']) ?>" required></label>

    <h2>Database</h2>
    <p class="muted small">From hPanel → Bases de données. Copy each value exactly.</p>
    <label>Database name<input name="db_name" value="<?= $h($v['db_name']) ?>" required placeholder="u123456789_dogpic"></label>
    <label>Database user<input name="db_user" value="<?= $h($v['db_user']) ?>" required placeholder="u123456789_dogpic"></label>
    <label>Database password<input name="db_pass" type="password" required></label>

    <h2>Mailbox for verification codes</h2>
    <p class="muted small">From hPanel → E-mails. Login codes are sent from this address.</p>
    <label>Mailbox address<input name="mail_user" type="email" value="<?= $h($v['mail_user']) ?>" required placeholder="contact@dogpic.net"></label>
    <label>Mailbox password<input name="mail_pass" type="password" required></label>

    <h2>You</h2>
    <label>Your email<span class="hint">You'll log in with this and be the site's admin. We'll send a test email here.</span>
      <input name="admin_email" type="email" value="<?= $h($v['admin_email']) ?>" required placeholder="you@example.com"></label>

    <button class="btn primary block">Test and save</button>
  </form>
<?php endif; ?>
</main>
</body>
</html>
