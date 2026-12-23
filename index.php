<?php
// Homepage. Sends the app (index.html) with the newest dogs and a short intro already inside the page,
// so search engines and Google's ad review see real content before any JavaScript runs.
// The app replaces this content as soon as it starts. If anything fails, the plain index.html is sent.
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
$html = (string) file_get_contents(__DIR__ . '/index.html');
$content = '';

try {
    if (is_file(__DIR__ . '/api/config.php')) {
        require __DIR__ . '/seo.php';
        $pdo = new PDO(
            'mysql:host=' . cfg('db_host', 'localhost') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4',
            (string) cfg('db_user'), (string) cfg('db_pass'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 3]
        );
        $posts = $pdo->query('SELECT p.id, p.dog_name, p.breed, p.image_path, p.like_count, u.username
                              FROM posts p JOIN users u ON u.id = p.user_id
                              WHERE p.is_hidden = 0 ORDER BY p.id DESC LIMIT 12')->fetchAll();
        $breeds = $pdo->query('SELECT breed, COUNT(*) n FROM posts WHERE is_hidden = 0 GROUP BY breed ORDER BY n DESC, breed LIMIT 12')->fetchAll();
        $cards = '';
        foreach ($posts as $p) {
            $cards .= '<a class="thumb" href="' . h(dog_path($p)) . '"><img src="/uploads/t/400/' . h($p['image_path']) . '" alt="'
                . h($p['dog_name'] . ', a ' . $p['breed'] . ' shared by @' . $p['username']) . '" loading="lazy" width="300" height="300">'
                . '<span>' . h($p['dog_name']) . ' · ' . h($p['breed']) . '</span></a>';
        }
        $breedLinks = implode(' · ', array_map(fn ($b) => '<a href="' . h(breed_path($b['breed'])) . '">' . h($b['breed']) . '</a>', $breeds));
        $content = '
    <section class="card ssr-intro">
      <h1>DogPic · Share your dog with the world</h1>
      <p>DogPic is a free community for dog lovers. Share photos of your dog, like and comment on pups of every breed,
        collect badges and join the daily photo challenge: a new theme every day, and the most-liked photo is crowned the next morning.</p>
      <p><a class="btn primary" href="#/signup">Join free</a> <a class="btn" href="/challenge">Today\'s challenge</a> <a class="btn" href="/top">Top dogs</a></p>
      <p class="small">Popular: <a href="/can-dogs-eat">Can dogs eat it?</a> · <a href="/guides/new-puppy-checklist.html">New puppy checklist</a> · <a href="/guides/christmas-dangers-for-dogs.html">Christmas dangers for dogs</a> · <a href="/guides/dogs-and-fireworks.html">Dogs and fireworks</a> · <a href="/guides/dog-photo-tips.html">Dog photo tips</a> · <a href="/breeds">Breed guides</a></p>
    </section>
    <h2>Newest dogs</h2>
    ' . ($cards ? '<div class="grid seo-grid">' . $cards . '</div>' : '<p>Be the first to share your dog!</p>') . '
    ' . ($breedLinks ? '<section class="card"><h2>Browse by breed</h2><p>' . $breedLinks . ' · <a href="/breeds">All breeds</a></p></section>' : '');
    }
} catch (Throwable $e) {
    error_log('DogPic homepage: ' . $e->getMessage());
    $content = '';
}

if ($content !== '') {
    $html = str_replace('<main id="view" class="main"></main>', '<main id="view" class="main">' . $content . "\n  </main>", $html);
}
echo $html;
