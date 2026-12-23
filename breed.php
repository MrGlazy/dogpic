<?php
// /breeds lists every breed with photos; /breed/golden-retriever shows that breed's photos.
declare(strict_types=1);
require __DIR__ . '/seo.php';
require_once __DIR__ . '/api/extras.php';

const PER_PAGE = 24;

try {
    $rows = q('SELECT breed, COUNT(*) n, MAX(id) latest FROM posts WHERE is_hidden = 0 GROUP BY breed ORDER BY n DESC, breed')->fetchAll();
} catch (Throwable $e) {
    $rows = [];
}
$slug = (string) ($_GET['b'] ?? '');

// ---------- All breeds ----------
if ($slug === '') {
    $total = array_sum(array_map(fn ($r) => (int) $r['n'], $rows));
    $crumbs = [['DogPic', '/'], ['Breeds', '/breeds']];
    $list = [];
    foreach ($rows as $i => $r) {
        $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $r['breed'] . ' photos', 'url' => site() . breed_path($r['breed'])];
    }
    page_head(
        'Dog breeds · Photos of every breed on DogPic',
        'Browse dog photos by breed on DogPic: ' . implode(', ', array_slice(array_column($rows, 'breed'), 0, 8)) . ' and more, shared by dog owners.',
        '/breeds',
        null,
        [breadcrumbs($crumbs), ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Dog breeds on DogPic', 'itemListElement' => $list]]
    );
    // One cover photo per breed: its newest post.
    $covers = [];
    if ($rows) {
        $ids = array_map(fn ($r) => (int) $r['latest'], $rows);
        foreach (q('SELECT id, image_path FROM posts WHERE id IN (' . implode(',', $ids) . ')')->fetchAll() as $c) {
            $covers[(int) $c['id']] = $c['image_path'];
        }
    }
    ?>
<main class="seo-main">
  <?= breadcrumb_html($crumbs) ?>
  <h1>Dog breeds</h1>
  <p class="muted"><?= $total ?> dog <?= $total === 1 ? 'photo' : 'photos' ?> across <?= count($rows) ?> <?= count($rows) === 1 ? 'breed' : 'breeds' ?>, all shared by dog owners. Pick a breed to see every photo.</p>
  <?php if (!$rows): ?>
    <section class="card center"><p>No dogs yet. <a href="/#/new">Be the first to share yours!</a></p></section>
  <?php else: ?>
  <div class="grid seo-grid seo-breeds">
    <?php foreach ($rows as $r): ?>
    <a class="thumb" href="<?= h(breed_path($r['breed'])) ?>">
      <img src="/uploads/t/400/<?= h($covers[(int) $r['latest']] ?? '') ?>" alt="<?= h($r['breed']) ?> photo" loading="lazy" width="300" height="300">
      <span><?= h($r['breed']) ?> · <?= (int) $r['n'] ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php
  $have = array_column($rows, 'breed');
  $guides = array_filter(array_keys(require __DIR__ . '/data/breeds.php'), fn ($b) => !in_array($b, $have, true));
  if ($guides): ?>
  <section class="card">
    <h2>More breed guides</h2>
    <p class="muted small">No photos of these breeds yet, but each has a short guide. Share yours to be the first!</p>
    <p class="breed-links"><?= implode(' · ', array_map(fn ($b) => '<a href="' . h(breed_path($b)) . '">' . h($b) . '</a>', $guides)) ?></p>
  </section>
  <?php endif; ?>
  <p class="seo-cta-row"><a class="btn primary" href="/#/new">📸 Share your dog</a></p>
</main>
<?php
    page_foot();
    exit;
}

// ---------- One breed ----------
$breed = null;
foreach ($rows as $r) {
    if (slugify($r['breed']) === $slug) {
        $breed = $r['breed'];
        $count = (int) $r['n'];
        break;
    }
}
if ($breed === null) {
    // Breeds nobody has posted yet still get a page with the breed guide.
    foreach (array_keys(require __DIR__ . '/data/breeds.php') as $known) {
        if (slugify($known) === $slug) {
            $breed = $known;
            $count = 0;
            break;
        }
    }
}
if ($breed === null) {
    not_found_page();
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$pages = max(1, (int) ceil($count / PER_PAGE));
if ($page > $pages || (isset($_GET['page']) && $page === 1) || slugify($breed) !== $slug) {
    // One address per page: /breed/x (not ?page=1); pages past the end don't exist.
    if ($page > $pages) {
        not_found_page();
    }
    header('Location: ' . site() . breed_path($breed) . ($page > 1 ? "?page=$page" : ''), true, 301);
    exit;
}
$posts = q('SELECT id, dog_name, breed, image_path, caption, like_count FROM posts WHERE breed = ? AND is_hidden = 0
            ORDER BY like_count DESC, id DESC LIMIT ' . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE), [$breed])->fetchAll();
$path = breed_path($breed) . ($page > 1 ? "?page=$page" : '');
$info = (require __DIR__ . '/data/breeds.php')[$breed] ?? null;
$crumbs = [['DogPic', '/'], ['Breeds', '/breeds'], [$breed, breed_path($breed)]];
$list = [];
foreach ($posts as $i => $p) {
    $list[] = ['@type' => 'ListItem', 'position' => ($page - 1) * PER_PAGE + $i + 1, 'url' => site() . dog_path($p), 'name' => $p['dog_name']];
}
page_head(
    ($count ? "$breed photos" . ($info && $page === 1 ? ' & breed facts' : '') : "$breed: breed guide & photos") . ($page > 1 ? " (page $page)" : '') . ' · DogPic',
    ($count ? "$count " . ($count === 1 ? 'photo' : 'photos') . " of $breed dogs shared by their owners on DogPic" . ($info ? ", plus $breed size, life span and care tips" : '') : "$breed breed guide: size, weight, life span, energy and care tips, on DogPic") . ". Like your favourites and share your own $breed.",
    $path,
    $posts ? image_abs($posts[0]) : null,
    [breadcrumbs($crumbs), ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => "$breed photos",
        'url' => site() . $path, 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $list]]]
);
?>
<main class="seo-main">
  <?= breadcrumb_html($crumbs) ?>
  <h1><?= h($breed) ?> photos</h1>
  <?php if ($count): ?><p class="muted"><?= $count ?> <?= $count === 1 ? 'photo' : 'photos' ?> of <?= h($breed) ?> dogs, shared by their owners. Most-loved first.</p><?php endif; ?>
  <?= $posts ? dog_grid($posts) : '<section class="card center"><p>No ' . h($breed) . ' photos yet. <a href="/#/new">Be the first to share yours!</a></p></section>' ?>
  <?php if ($info && $page === 1): [$iSize, $iWeight, $iLife, $iEnergy, $iAbout, $iTip] = $info; ?>
  <section class="card breed-info">
    <h2>About the <?= h($breed) ?></h2>
    <p><?= h($iAbout) ?></p>
    <dl class="breed-facts">
      <div><dt>Size</dt><dd><?= h($iSize) ?></dd></div>
      <div><dt>Typical weight</dt><dd><?= h($iWeight) ?></dd></div>
      <div><dt>Life span</dt><dd><?= h($iLife) ?></dd></div>
      <div><dt>Energy</dt><dd><?= h($iEnergy) ?></dd></div>
    </dl>
    <p><strong>Care tip:</strong> <?= h($iTip) ?></p>
    <p class="muted small">Typical figures for healthy adults; every dog is different. Wondering about snacks? See <a href="/can-dogs-eat">which foods dogs can eat</a>.</p>
  </section>
  <?php endif; ?>
  <?php if ($pages > 1): ?>
  <nav class="seo-pages" aria-label="Pages">
    <?php if ($page > 1): ?><a class="btn small" href="<?= h(breed_path($breed) . ($page > 2 ? '?page=' . ($page - 1) : '')) ?>">← Previous</a><?php endif; ?>
    <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn small" href="<?= h(breed_path($breed) . '?page=' . ($page + 1)) ?>">Next →</a><?php endif; ?>
  </nav>
  <?php endif; ?>
  <p class="seo-cta-row"><a class="btn primary" href="/#/new">📸 Share your <?= h($breed) ?></a> <a class="btn" href="/breeds">All breeds</a></p>
  <?php
  // Gear ideas, as Amazon links carrying DogPic's affiliate tag (only once a tag is set on the admin page).
  $tagged = false;
  try { $tagged = setting('amazon_tag') !== ''; } catch (Throwable $e) { }
  if ($tagged && $breed !== 'Mixed breed' && $breed !== 'Other'): ?>
  <section class="card shop-section">
    <h2>Gear for your <?= h($breed) ?></h2>
    <ul class="shop-list">
      <?php foreach ([['Harnesses', "$breed harness"], ['Toys', "$breed dog toys"], ['Beds', "$breed dog bed"]] as [$label, $search]): ?>
      <li><div><strong><?= h($label) ?></strong></div><a class="btn small" href="<?= h(amazon_link($search)) ?>" target="_blank" rel="sponsored noopener">See on Amazon</a></li>
      <?php endforeach; ?>
    </ul>
    <p class="muted small affiliate-note">Affiliate links: as an Amazon Associate, DogPic earns from qualifying purchases. <a href="/shop">More gear ideas</a></p>
  </section>
  <?php endif; ?>
</main>
<?php
page_foot();
