<?php
// Shared helpers for the pages search engines read: /dog/…, /breed/…, /breeds and the sitemap.
// They show the same content to people and to Google, and link into the app for liking and commenting.
declare(strict_types=1);
require_once __DIR__ . '/api/lib.php';

const ADSENSE_CLIENT = 'ca-pub-9238066736593356';

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function site(): string
{
    return rtrim((string) cfg('site_url', 'https://dogpic.net'), '/');
}

// "Golden Retriever" -> "golden-retriever"
function slugify(string $s): string
{
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = strtr($s, ['ø' => 'o', 'å' => 'a', 'æ' => 'ae', 'œ' => 'oe', 'ß' => 'ss', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ã' => 'a', 'õ' => 'o', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', '&' => ' and ']);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-');
}

function dog_path(array $p): string
{
    $slug = slugify($p['dog_name'] . ' ' . $p['breed']);
    return '/dog/' . (int) $p['id'] . ($slug !== '' ? '-' . $slug : '');
}

// A dog's own page, e.g. /dogs/12-aston-golden-retriever.
function dog_profile_path(array $d): string
{
    $slug = slugify($d['name'] . ' ' . $d['breed']);
    return '/dogs/' . (int) $d['id'] . ($slug !== '' ? '-' . $slug : '');
}

function breed_path(string $breed): string
{
    return '/breed/' . slugify($breed);
}

function image_abs(array $p): string
{
    return site() . '/uploads/' . $p['image_path'];
}

function not_found_page(): void
{
    http_response_code(404);
    page_head('Page not found · DogPic', 'This page ran off chasing a squirrel.', null, null, [], true);
    echo '<main class="seo-main"><section class="card center"><h1>🐾 Not found</h1>
      <p>This page ran off chasing a squirrel.</p>
      <p><a class="btn primary" href="/">See all the dogs</a> <a class="btn" href="/breeds">Browse breeds</a></p></section></main>';
    page_foot();
    exit;
}

// $canonical is a path like "/dog/1-aston"; null for pages that shouldn't be indexed.
function page_head(string $title, string $desc, ?string $canonical, ?string $image, array $jsonLd = [], bool $noindex = false): void
{
    $site = site();
    $url = $canonical !== null ? $site . $canonical : null;
    $image = $image ?: $site . '/icons/og-image.png';
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="/js/consent.js?v=26"></script>
<!-- Google tag (Google Analytics via Tag Manager) -->
<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-WNDMWLDX"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
</script>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($title) ?></title>
<meta name="description" content="<?= h($desc) ?>">
<meta name="robots" content="<?= $noindex ? 'noindex, follow' : 'index, follow, max-image-preview:large' ?>">
<?php if ($url): ?><link rel="canonical" href="<?= h($url) ?>">
<?php endif; ?>
<meta name="theme-color" content="#ff7a45">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/icons/icon-192.png">
<meta property="og:type" content="<?= $url && str_starts_with((string) $canonical, '/dog/') ? 'article' : 'website' ?>">
<meta property="og:site_name" content="DogPic">
<meta property="og:title" content="<?= h($title) ?>">
<meta property="og:description" content="<?= h($desc) ?>">
<meta property="og:image" content="<?= h($image) ?>">
<?php if ($url): ?><meta property="og:url" content="<?= h($url) ?>">
<?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<?php foreach ($jsonLd as $ld): ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php endforeach; ?>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=<?= ADSENSE_CLIENT ?>" crossorigin="anonymous"></script>
<link rel="stylesheet" href="/css/styles.css?v=26">
</head>
<body class="seo-page">
<header class="topbar">
  <div class="topbar-in">
    <a class="logo" href="/"><img src="/favicon.svg" alt="" width="30" height="30"> DogPic</a>
    <nav class="nav seo-nav" aria-label="Main">
      <a href="/">Feed</a>
      <a href="/breeds">Breeds</a>
      <a href="/challenge">Challenge</a>
      <a href="/top">Top dogs</a>
      <a href="/guides/">Guides</a>
      <a href="/can-dogs-eat">Dog food</a>
      <a href="/dog-names">Names</a>
    </nav>
    <a class="btn primary small seo-cta" href="/#/new">＋ Post your dog</a>
  </div>
</header>
<?php
}

function page_foot(): void
{
    ?>
<footer class="seo-foot">
  <p><a href="/">DogPic</a> · <a href="/breeds">Dog breeds</a> · <a href="/top">Top dogs</a> · <a href="/challenge">Daily challenge</a> · <a href="/guides/">Guides</a> · <a href="/shop">Shop</a> · <a href="/can-dogs-eat">Can dogs eat…?</a> · <a href="/dog-names">Dog names</a> · <a href="/dog-age-calculator">Dog age calculator</a> · <a href="/about.html">About</a> · <a href="/contact.html">Contact</a> · <a href="/privacy.html">Privacy</a> · <a href="/terms.html">Terms</a></p>
  <p class="muted small">© <?= gmdate('Y') ?> DogPic.net · A free community for sharing dog photos.</p>
</footer>
</body>
</html>
<?php
}

// Small photo grid linking to dog pages.
function dog_grid(array $posts): string
{
    $out = '<div class="grid seo-grid">';
    foreach ($posts as $p) {
        $out .= '<a class="thumb" href="' . h(dog_path($p)) . '"><img src="/uploads/t/400/' . h($p['image_path']) . '" alt="'
            . h($p['dog_name'] . ', a ' . $p['breed']) . '" loading="lazy" width="300" height="300"><span>' . h($p['dog_name']) . '</span></a>';
    }
    return $out . '</div>';
}

function breadcrumbs(array $items): array
{
    $list = [];
    foreach (array_values($items) as $i => [$name, $path]) {
        $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => site() . $path];
    }
    return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
}

function breadcrumb_html(array $items): string
{
    $parts = [];
    $last = count($items) - 1;
    foreach (array_values($items) as $i => [$name, $path]) {
        $parts[] = $i === $last ? '<span aria-current="page">' . h($name) . '</span>' : '<a href="' . h($path) . '">' . h($name) . '</a>';
    }
    return '<nav class="crumbs" aria-label="Breadcrumb">' . implode(' › ', $parts) . '</nav>';
}

function nice_date(string $mysql): string
{
    return gmdate('j F Y', strtotime($mysql . ' UTC'));
}

function iso_date(string $mysql): string
{
    return gmdate('c', strtotime($mysql . ' UTC'));
}
