<?php
// One page per dog photo, e.g. /dog/1-aston-golden-retriever.
// Same content for visitors and search engines; liking and commenting happen in the app.
declare(strict_types=1);
require __DIR__ . '/seo.php';

$id = (string) ($_GET['id'] ?? '');
if (!ctype_digit($id) || strlen($id) > 9) {
    not_found_page();
}
try {
    $p = q('SELECT p.*, u.username FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.is_hidden = 0', [(int) $id])->fetch();
} catch (Throwable $e) {
    $p = false;
}
if (!$p) {
    not_found_page();
}

// One address per dog: fix a missing or outdated name in the link.
$path = dog_path($p);
$asked = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
if ($asked !== $path) {
    header('Location: ' . site() . $path, true, 301);
    exit;
}

$name = $p['dog_name'];
$breed = $p['breed'];
$caption = trim((string) $p['caption']);
$title = "$name the $breed · Dog photo on DogPic";
$desc = $caption !== ''
    ? mb_strimwidth("$name the $breed: $caption", 0, 158, '…')
    : "Photo of $name, a $breed, shared by @{$p['username']} on DogPic, the free community for dog lovers.";
$img = image_abs($p);
$file = __DIR__ . '/uploads/' . $p['image_path'];
[$w, $hgt] = (is_file($file) ? @getimagesize($file) : false) ?: [1200, 1200];

$comments = q('SELECT c.body, c.created_at, u.username FROM comments c JOIN users u ON u.id = c.user_id
               WHERE c.post_id = ? ORDER BY c.id LIMIT 30', [$p['id']])->fetchAll();
$more = q('SELECT p.id, p.dog_name, p.breed, p.image_path FROM posts p
           WHERE p.breed = ? AND p.id <> ? AND p.is_hidden = 0 ORDER BY p.like_count DESC, p.id DESC LIMIT 6', [$breed, $p['id']])->fetchAll();
if (count($more) < 6) {
    $more = array_merge($more, q('SELECT p.id, p.dog_name, p.breed, p.image_path FROM posts p
           WHERE p.breed <> ? AND p.is_hidden = 0 ORDER BY p.id DESC LIMIT ' . (6 - count($more)), [$breed])->fetchAll());
}

// Photos the site posted from other photographers carry a linked credit (author, license, source).
$credit = null;
try {
    $file = q('SELECT file FROM starter_posts WHERE post_id = ?', [$p['id']])->fetchColumn();
    if ($file) {
        foreach (json_decode((string) @file_get_contents(__DIR__ . '/starter/dogs.json'), true) ?: [] as $d) {
            if (($d['file'] ?? '') === $file && !empty($d['author'])) {
                $credit = $d;
            }
        }
    }
} catch (Throwable $e) {
    $credit = null;
}

$crumbs = [['DogPic', '/'], ['Breeds', '/breeds'], [$breed, breed_path($breed)], [$name, $path]];
$ld = [
    [
        '@context' => 'https://schema.org',
        '@type' => 'ImageObject',
        'contentUrl' => $img,
        'url' => site() . $path,
        'name' => "$name the $breed",
        'caption' => $caption !== '' ? $caption : "$name, a $breed",
        'width' => $w,
        'height' => $hgt,
        'uploadDate' => iso_date($p['created_at']),
        'author' => ['@type' => 'Person', 'name' => '@' . $p['username'], 'url' => site() . '/u/' . rawurlencode($p['username'])],
        'creditText' => $credit ? $credit['author'] : '@' . $p['username'],
        'license' => $credit['licenseUrl'] ?? site() . '/terms.html',
        'acquireLicensePage' => $credit['source'] ?? site() . '/terms.html',
        'interactionStatistic' => [
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/LikeAction', 'userInteractionCount' => (int) $p['like_count']],
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => (int) $p['comment_count']],
        ],
    ],
    breadcrumbs($crumbs),
];

page_head($title, $desc, $path, $img, $ld);
?>
<main class="seo-main">
  <?= breadcrumb_html($crumbs) ?>
  <article class="card post big seo-post">
    <header class="post-head">
      <a class="user" href="/u/<?= h(rawurlencode($p['username'])) ?>"><span>@<?= h($p['username']) ?></span><?= $p['username'] === 'dogpic' ? ' <span class="official">✓ Official</span>' : '' ?></a>
      <time datetime="<?= h(iso_date($p['created_at'])) ?>"><?= h(nice_date($p['created_at'])) ?></time>
    </header>
    <div class="post-img"><img src="/uploads/t/800/<?= h($p['image_path']) ?>" srcset="/uploads/t/400/<?= h($p['image_path']) ?> 400w, /uploads/t/800/<?= h($p['image_path']) ?> 800w, /uploads/<?= h($p['image_path']) ?> 1600w" sizes="(max-width: 720px) 100vw, 640px" fetchpriority="high" alt="<?= h("$name, a $breed") ?>" width="<?= (int) $w ?>" height="<?= (int) $hgt ?>"></div>
    <div class="post-body">
      <h1 class="seo-title"><?= h($name) ?> <span class="muted">the <a href="<?= h(breed_path($breed)) ?>"><?= h($breed) ?></a></span></h1>
      <?php if ($caption !== ''): ?><p class="caption"><?= h($caption) ?></p><?php endif; ?>
      <?php if ($credit): ?><p class="muted small photo-credit">📷 Photo: <a href="<?= h($credit['source'] ?? '#') ?>" rel="nofollow noopener"><?= h($credit['author']) ?></a>,
        <?php if (!empty($credit['licenseUrl'])): ?><a href="<?= h($credit['licenseUrl']) ?>" rel="license nofollow noopener"><?= h($credit['license']) ?></a><?php else: ?><?= h($credit['license']) ?><?php endif; ?>,
        via Wikimedia Commons</p><?php endif; ?>
      <p class="muted">❤️ <?= (int) $p['like_count'] ?> <?= (int) $p['like_count'] === 1 ? 'like' : 'likes' ?> · 💬 <?= (int) $p['comment_count'] ?> <?= (int) $p['comment_count'] === 1 ? 'comment' : 'comments' ?></p>
      <p><a class="btn primary" href="/#/p/<?= (int) $p['id'] ?>">❤️ Like or comment</a> <a class="btn" href="/#/new">📸 Share your dog</a></p>
    </div>
    <?php if ($comments): ?>
    <section class="seo-comments">
      <h2>Comments</h2>
      <ul class="comments">
        <?php foreach ($comments as $c): ?>
        <li><strong>@<?= h($c['username']) ?></strong> <p><?= h($c['body']) ?></p></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
  </article>
  <?php if ($more): ?>
  <section class="more-breed">
    <h2>More dog photos</h2>
    <?= dog_grid($more) ?>
  </section>
  <?php endif; ?>
  <p class="seo-links"><a href="<?= h(breed_path($breed)) ?>">See all <?= h($breed) ?> photos →</a> · <?= !empty($p['dog_id']) ? '<a href="' . h(dog_profile_path(['id' => $p['dog_id'], 'name' => $p['dog_name'], 'breed' => $p['breed']])) . '">All photos of ' . h($p['dog_name']) . ' →</a> · ' : '' ?><a href="/u/<?= h(rawurlencode($p['username'])) ?>">More from @<?= h($p['username']) ?> →</a> · <a href="/top">Top dogs →</a></p>
</main>
<?php
page_foot();
