<?php
// DogPic's own visitor statistics, for the admin page's 📈 Traffic tab.
// Every page sends a tiny "page view" message (js/consent.js). We keep the page, where the visitor came from,
// their device and browser, and their IP address. IP addresses are deleted after 30 days and everything
// else after 90 days (see analytics_cleanup). Search engine robots aren't counted.
declare(strict_types=1);

const BOT_RE = '/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|monitor|curl|wget|python|java\/|go-http|headless|lighthouse|pingdom|uptime|scan/i';

function analytics_route(string $key): void
{
    switch ($key) {
        case 'POST track':
            analytics_track();
            return;

        case 'GET admin/analytics':
            require_admin();
            $days = (int) ($_GET['days'] ?? 7);
            $days = in_array($days, [1, 7, 30, 90], true) ? $days : 7;
            json_out(['analytics' => analytics_summary($days)]);

        case 'GET admin/visits':
            require_admin();
            $where = ['1=1'];
            $args = [];
            if (($ip = trim((string) ($_GET['ip'] ?? ''))) !== '') {
                $where[] = 'v.ip = ?';
                $args[] = mb_substr($ip, 0, 45);
            }
            if (($path = trim((string) ($_GET['path'] ?? ''))) !== '') {
                $where[] = 'v.path LIKE ?';
                $args[] = '%' . addcslashes(mb_substr($path, 0, 100), '%_\\') . '%';
            }
            if (($vis = (string) ($_GET['visitor'] ?? '')) !== '' && preg_match('/^[a-f0-9]{16}$/', $vis)) {
                $where[] = 'v.visitor = ?';
                $args[] = $vis;
            }
            $offset = max(0, min(100000, (int) ($_GET['offset'] ?? 0)));
            $rows = q('SELECT v.*, u.username FROM pageviews v LEFT JOIN users u ON u.id = v.user_id WHERE ' . implode(' AND ', $where)
                . " ORDER BY v.id DESC LIMIT 100 OFFSET $offset", $args)->fetchAll();
            json_out(['visits' => array_map(fn ($r) => [
                'time' => iso($r['created_at']), 'path' => $r['path'], 'referrer' => $r['referrer'], 'referrerHost' => $r['referrer_host'],
                'utm' => $r['utm_source'], 'visitor' => $r['visitor'], 'ip' => $r['ip'], 'username' => $r['username'],
                'device' => $r['device'], 'browser' => $r['browser'], 'os' => $r['os'], 'lang' => $r['lang'], 'country' => $r['country'],
            ], $rows)]);
    }
}

function analytics_track(): void
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $b = body();
    $path = (string) ($b['path'] ?? '');
    if ($ua === '' || preg_match(BOT_RE, $ua) || $path === '' || $path[0] !== '/' || strlen($path) > 255) {
        http_response_code(204);
        exit;
    }
    $ip = client_ip();
    rate_limit('track:' . $ip, 600, 3600);
    $path = preg_replace('/[\x00-\x1F\x7F]/', '', $path) ?? '/';
    // The referrer only counts when it's another site.
    $ref = mb_substr(trim((string) ($b['ref'] ?? '')), 0, 300);
    $refHost = $ref !== '' ? strtolower((string) parse_url($ref, PHP_URL_HOST)) : '';
    $ownHost = strtolower((string) parse_url(site_url(), PHP_URL_HOST));
    if ($refHost === '' || $refHost === $ownHost || $refHost === 'www.' . $ownHost || !preg_match('#^https?://#i', $ref)) {
        $ref = $refHost = '';
    }
    $refHost = preg_replace('/^www\./', '', $refHost);
    $utm = preg_replace('/[^a-z0-9._-]/i', '', mb_substr((string) ($b['utm'] ?? ''), 0, 60));
    // Unique visitors: the visitor cookie when cookies were accepted, otherwise a code that changes every day.
    $secret = (string) cfg('secret');
    $vid = (string) ($_COOKIE['dp_vid'] ?? '');
    $visitor = preg_match('/^[a-f0-9]{16,32}$/', $vid)
        ? substr(hash('sha256', "vid|$vid|$secret"), 0, 16)
        : substr(hash('sha256', "day|$ip|$ua|" . gmdate('Y-m-d') . "|$secret"), 0, 16);
    $lang = strtolower(substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));
    $country = strtoupper((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? $_SERVER['HTTP_X_COUNTRY_CODE'] ?? $_SERVER['GEOIP_COUNTRY_CODE'] ?? ''));
    $u = current_user();
    [$device, $browser, $os] = ua_info($ua);
    q('INSERT INTO pageviews (created_at, path, referrer, referrer_host, utm_source, visitor, ip, user_id, device, browser, os, lang, country)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        now(), $path, $ref ?: null, $refHost ?: null, $utm ?: null, $visitor, $ip, $u ? $u['id'] : null,
        $device, $browser, $os, preg_match('/^[a-z]{2}$/', $lang) ? $lang : null, preg_match('/^[A-Z]{2}$/', $country) && $country !== 'XX' ? $country : null,
    ]);
    http_response_code(204);
    exit;
}

function ua_info(string $ua): array
{
    $device = preg_match('/ipad|tablet/i', $ua) ? 'tablet' : (preg_match('/mobi|iphone|android/i', $ua) ? 'mobile' : 'desktop');
    $browser = match (true) {
        (bool) preg_match('/Edg\//', $ua) => 'Edge',
        (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
        (bool) preg_match('/SamsungBrowser/', $ua) => 'Samsung',
        (bool) preg_match('/Firefox|FxiOS/', $ua) => 'Firefox',
        (bool) preg_match('/Chrome|CriOS/', $ua) => 'Chrome',
        (bool) preg_match('/Safari/', $ua) => 'Safari',
        default => 'Other',
    };
    $os = match (true) {
        (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'iOS',
        (bool) preg_match('/Android/', $ua) => 'Android',
        (bool) preg_match('/Windows/', $ua) => 'Windows',
        (bool) preg_match('/CrOS/', $ua) => 'ChromeOS',
        (bool) preg_match('/Mac OS X|Macintosh/', $ua) => 'macOS',
        (bool) preg_match('/Linux/', $ua) => 'Linux',
        default => 'Other',
    };
    return [$device, $browser, $os];
}

function analytics_summary(int $days): array
{
    $since = gmdate('Y-m-d 00:00:00', time() - ($days - 1) * 86400);
    $today = gmdate('Y-m-d 00:00:00');
    $one = fn (string $sql, array $a) => (int) q($sql, $a)->fetchColumn();
    $count = fn (string $col, int $limit = 12) => q("SELECT COALESCE($col, '') k, COUNT(*) views, COUNT(DISTINCT visitor) visitors FROM pageviews
        WHERE created_at >= ? GROUP BY k ORDER BY views DESC LIMIT $limit", [$since])->fetchAll();
    $series = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = gmdate('Y-m-d', time() - $i * 86400);
        $series[$d] = ['date' => $d, 'views' => 0, 'visitors' => 0];
    }
    foreach (q('SELECT DATE(created_at) d, COUNT(*) v, COUNT(DISTINCT visitor) u FROM pageviews WHERE created_at >= ? GROUP BY d', [$since])->fetchAll() as $r) {
        if (isset($series[$r['d']])) {
            $series[$r['d']]['views'] = (int) $r['v'];
            $series[$r['d']]['visitors'] = (int) $r['u'];
        }
    }
    $hours = array_fill(0, 24, 0);
    foreach (q('SELECT HOUR(created_at) h, COUNT(*) n FROM pageviews WHERE created_at >= ? GROUP BY h', [$since])->fetchAll() as $r) {
        $hours[(int) $r['h']] = (int) $r['n'];
    }
    $views = $one('SELECT COUNT(*) FROM pageviews WHERE created_at >= ?', [$since]);
    $visitors = $one('SELECT COUNT(DISTINCT visitor) FROM pageviews WHERE created_at >= ?', [$since]);
    return [
        'days' => $days,
        'views' => $views,
        'visitors' => $visitors,
        'pagesPerVisitor' => $visitors ? round($views / $visitors, 1) : 0,
        'viewsToday' => $one('SELECT COUNT(*) FROM pageviews WHERE created_at >= ?', [$today]),
        'visitorsToday' => $one('SELECT COUNT(DISTINCT visitor) FROM pageviews WHERE created_at >= ?', [$today]),
        'liveNow' => $one('SELECT COUNT(DISTINCT visitor) FROM pageviews WHERE created_at >= ?', [gmdate('Y-m-d H:i:s', time() - 300)]),
        'loggedIn' => $one('SELECT COUNT(DISTINCT user_id) FROM pageviews WHERE created_at >= ? AND user_id IS NOT NULL', [$since]),
        'series' => array_values($series),
        'hours' => $hours,
        'pages' => $count('path', 25),
        'referrers' => $count('referrer_host', 15),
        'campaigns' => $count('utm_source', 10),
        'devices' => $count('device'),
        'browsers' => $count('browser'),
        'os' => $count('os'),
        'langs' => $count('lang'),
        'countries' => $count('country'),
        'ips' => q("SELECT v.ip, COUNT(*) views, MAX(v.created_at) last, GROUP_CONCAT(DISTINCT u.username) users FROM pageviews v
                    LEFT JOIN users u ON u.id = v.user_id WHERE v.created_at >= ? AND v.ip IS NOT NULL GROUP BY v.ip ORDER BY views DESC LIMIT 20", [$since])->fetchAll(),
    ];
}

// IP addresses are kept 30 days, the rest of the statistics 90 days.
function analytics_cleanup(): void
{
    q('UPDATE pageviews SET ip = NULL WHERE ip IS NOT NULL AND created_at < ?', [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
    q('DELETE FROM pageviews WHERE created_at < ? LIMIT 5000', [gmdate('Y-m-d H:i:s', time() - 90 * 86400)]);
}
