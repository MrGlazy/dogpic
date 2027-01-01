<?php
// /sitemap.xml: every page Google should know about, built fresh from the database,
// with each dog photo listed so it can show up in Google Images.
declare(strict_types=1);
require __DIR__ . '/seo.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
$x = fn ($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$site = site();

try {
    $posts = q('SELECT p.id, p.dog_name, p.breed, p.image_path, p.caption, p.created_at FROM posts p
                WHERE p.is_hidden = 0 ORDER BY p.id DESC LIMIT 45000')->fetchAll();
    $breeds = q('SELECT breed, MAX(created_at) last FROM posts WHERE is_hidden = 0 GROUP BY breed')->fetchAll();
} catch (Throwable $e) {
    $posts = $breeds = [];
}
$newest = $posts ? gmdate('Y-m-d', strtotime($posts[0]['created_at'] . ' UTC')) : gmdate('Y-m-d');

echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">', "\n";
$url = function (string $path, string $lastmod, string $extra = '') use ($x, $site) {
    echo "  <url><loc>{$x($site . $path)}</loc><lastmod>$lastmod</lastmod>$extra</url>\n";
};
$url('/', $newest);
$url('/breeds', $newest);
foreach ($breeds as $b) {
    $url(breed_path($b['breed']), gmdate('Y-m-d', strtotime($b['last'] . ' UTC')));
}
foreach ($posts as $p) {
    $img = "<image:image><image:loc>{$x($site . '/uploads/' . $p['image_path'])}</image:loc></image:image>";
    $url(dog_path($p), gmdate('Y-m-d', strtotime($p['created_at'] . ' UTC')), $img);
}
$url('/about.html', '2026-12-20');
$url('/contact.html', '2026-12-20');
$url('/guides/', '2026-12-23');
$url('/shop', '2026-12-22');
$url('/can-dogs-eat', '2026-12-23');
$url('/dog-age-calculator', '2027-01-01');
$url('/dog-names', '2027-01-01');
foreach (array_keys(require __DIR__ . '/data/names.php') as $l) {
    $url("/dog-names/$l", '2027-01-01');
}
foreach (array_keys(require __DIR__ . '/food/foods.php') as $f) {
    $url("/can-dogs-eat/$f", '2026-12-22');
}
foreach (['dog-photo-tips', 'dog-photo-ideas', 'share-pet-photos-safely'] as $g) {
    $url("/guides/$g.html", '2026-12-20');
}
foreach (['christmas-dangers-for-dogs', 'new-puppy-checklist', 'dogs-and-fireworks', 'keep-your-dog-cool-in-summer', 'how-much-exercise-does-my-dog-need', 'stop-puppy-biting', 'dog-body-language', 'brush-your-dogs-teeth'] as $g) {
    $url("/guides/$g.html", '2026-12-23');
}
$url('/top', $newest);
$url('/challenge', gmdate('Y-m-d'));
// Breeds nobody has posted yet still have a guide page.
$withPhotos = array_column($breeds, 'breed');
foreach (array_keys(require __DIR__ . '/data/breeds.php') as $b) {
    if (!in_array($b, $withPhotos, true)) {
        $url(breed_path($b), '2026-12-23');
    }
}
// Each dog's page, for dogs with at least one photo.
try {
    foreach (q('SELECT d.id, d.name, d.breed, MAX(p.created_at) last FROM dogs d JOIN posts p ON p.dog_id = d.id AND p.is_hidden = 0
                JOIN users u ON u.id = d.user_id AND u.is_banned = 0 GROUP BY d.id ORDER BY last DESC LIMIT 20000')->fetchAll() as $d) {
        $url(dog_profile_path($d), gmdate('Y-m-d', strtotime($d['last'] . ' UTC')));
    }
} catch (Throwable $e) {
    // the sitemap still works without dog pages
}
// Dog owners' profiles, for everyone with at least one photo.
try {
    foreach (q('SELECT u.username, MAX(p.created_at) last FROM users u JOIN posts p ON p.user_id = u.id AND p.is_hidden = 0
                WHERE u.is_banned = 0 GROUP BY u.id ORDER BY last DESC LIMIT 5000')->fetchAll() as $u) {
        $url('/u/' . $u['username'], gmdate('Y-m-d', strtotime($u['last'] . ' UTC')));
    }
} catch (Throwable $e) {
    // the sitemap still works without profiles
}
echo "</urlset>\n";
