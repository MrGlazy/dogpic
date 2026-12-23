<?php
// IndexNow: tells Bing (and the search engines that share its index: DuckDuckGo, Yahoo, Ecosia, Yandex…) about new
// and changed pages within minutes, instead of waiting for them to crawl. Google doesn't use IndexNow; it reads the sitemap.
// The key is public by design: search engines check it against /1c9c39b7218ccd57e5c1df847839b399.txt on this site.
declare(strict_types=1);

const INDEXNOW_KEY = '1c9c39b7218ccd57e5c1df847839b399';
$GLOBALS['indexnow_urls'] = [];

// Queues the pages that change when a photo is posted or removed.
function indexnow_post(array $row): void
{
    require_once dirname(__DIR__) . '/seo.php';
    $paths = [dog_path($row), breed_path((string) $row['breed']), '/top', '/'];
    if (!empty($row['dog_id']) && ($dog = q('SELECT id, name, breed FROM dogs WHERE id = ?', [$row['dog_id']])->fetch())) {
        $paths[] = dog_profile_path($dog);
    }
    if (!empty($row['username'])) {
        $paths[] = '/u/' . $row['username'];
    }
    if (!empty($row['challenge_date'])) {
        $paths[] = '/challenge';
    }
    indexnow(...$paths);
}

// Queue pages; they're sent once, after the response, so visitors never wait.
function indexnow(string ...$paths): void
{
    if (cfg('indexnow', true) === false) {
        return;
    }
    if (!$GLOBALS['indexnow_urls']) {
        register_shutdown_function('indexnow_send');
    }
    foreach ($paths as $p) {
        $GLOBALS['indexnow_urls'][] = rtrim(site_url(), '/') . $p;
    }
}

function indexnow_send(): void
{
    $urls = array_values(array_unique($GLOBALS['indexnow_urls']));
    $host = (string) parse_url(site_url(), PHP_URL_HOST);
    if (!$urls || $host === '' || $host === 'localhost' || !function_exists('curl_init')) {
        return;
    }
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    $ch = curl_init('https://api.indexnow.org/indexnow');
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_POSTFIELDS => json_encode(['host' => $host, 'key' => INDEXNOW_KEY, 'keyLocation' => rtrim(site_url(), '/') . '/' . INDEXNOW_KEY . '.txt', 'urlList' => $urls]),
    ]);
    curl_exec($ch);
    curl_close($ch);
}
