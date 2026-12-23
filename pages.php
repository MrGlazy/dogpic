<?php
// Search-friendly pages for parts of the app:
//   /u/<username>  a dog owner's profile and photos
//   /top           the most-loved dogs (this week, this month, all time)
//   /challenge     today's photo challenge, its entries and recent winners
declare(strict_types=1);
require __DIR__ . '/seo.php';

$view = (string) ($_GET['view'] ?? '');

function owner_grid(array $posts, bool $likes = false): string
{
    $out = '<div class="grid seo-grid">';
    foreach ($posts as $p) {
        $out .= '<a class="thumb" href="' . h(dog_path($p)) . '"><img src="/uploads/t/400/' . h($p['image_path']) . '" alt="'
            . h($p['dog_name'] . ', a ' . $p['breed']) . '" loading="lazy" width="300" height="300"><span>' . h($p['dog_name'])
            . ($likes ? ' · ❤️ ' . (int) $p['like_count'] : '') . '</span></a>';
    }
    return $out . '</div>';
}

function item_list(string $name, array $posts): array
{
    $items = [];
    foreach (array_values($posts) as $i => $p) {
        $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => site() . dog_path($p), 'name' => $p['dog_name'] . ' the ' . $p['breed']];
    }
    return ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $name, 'itemListElement' => $items];
}

const PAGE_POSTS = 'SELECT p.id, p.dog_name, p.breed, p.image_path, p.like_count, p.created_at, u.username FROM posts p JOIN users u ON u.id = p.user_id';

// ---------- /u/<username> ----------
if ($view === 'user') {
    $name = strtolower((string) ($_GET['u'] ?? ''));
    $user = preg_match('/^[a-z0-9_]{3,20}$/', $name)
        ? q('SELECT id, username, display_name, bio, location, avatar_path, created_at FROM users WHERE username = ? AND is_banned = 0', [$name])->fetch()
        : null;
    if (!$user) {
        not_found_page();
    }
    $posts = q(PAGE_POSTS . ' WHERE p.user_id = ? AND p.is_hidden = 0 ORDER BY p.id DESC LIMIT 60', [$user['id']])->fetchAll();
    $count = (int) q('SELECT COUNT(*) FROM posts WHERE user_id = ? AND is_hidden = 0', [$user['id']])->fetchColumn();
    $likes = (int) q('SELECT COALESCE(SUM(like_count), 0) FROM posts WHERE user_id = ? AND is_hidden = 0', [$user['id']])->fetchColumn();
    $followers = (int) q('SELECT COUNT(*) FROM follows f JOIN users u ON u.id = f.follower_id AND u.is_banned = 0 WHERE f.followee_id = ?', [$user['id']])->fetchColumn();
    $dogs = array_values(array_unique(array_column($posts, 'dog_name')));
    $breeds = array_values(array_unique(array_column($posts, 'breed')));
    $display = trim((string) $user['display_name']) ?: '@' . $user['username'];
    $official = $user['username'] === 'dogpic';
    $path = '/u/' . $user['username'];
    $title = $official ? 'DogPic (official) · Dog photos'
        : ($dogs ? implode(', ', array_slice($dogs, 0, 3)) . " · dog photos by $display" : "$display on DogPic");
    $desc = $user['bio'] ? mb_substr((string) $user['bio'], 0, 150)
        : "$display shares " . ($count === 1 ? 'a photo' : "$count photos") . ($dogs ? ' of ' . implode(', ', array_slice($dogs, 0, 3)) : '')
            . ($breeds ? ' (' . implode(', ', array_slice($breeds, 0, 2)) . ')' : '') . ' on DogPic, the free community for dog lovers.';
    $crumbs = [['DogPic', '/'], ['@' . $user['username'], $path]];
    $ld = [
        '@context' => 'https://schema.org', '@type' => 'ProfilePage',
        'dateCreated' => iso_date($user['created_at']),
        'mainEntity' => array_filter([
            '@type' => 'Person', 'name' => $display, 'alternateName' => '@' . $user['username'],
            'description' => $user['bio'] ?: null,
            'image' => $user['avatar_path'] ? site() . '/uploads/' . $user['avatar_path'] : null,
            'interactionStatistic' => [
                ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/FollowAction', 'userInteractionCount' => $followers],
                ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/WriteAction', 'userInteractionCount' => $count],
            ],
        ]),
    ];
    // A profile with no photos has nothing for search results.
    page_head($title, $desc, $path, $posts ? site() . '/uploads/t/800/' . $posts[0]['image_path'] : null, [breadcrumbs($crumbs), $ld], $count === 0);
    ?>
<main class="seo-main">
  <?= breadcrumb_html($crumbs) ?>
  <section class="card seo-profile">
    <?php if ($user['avatar_path']): ?><img class="seo-avatar" src="/uploads/<?= h($user['avatar_path']) ?>" alt="" width="84" height="84"><?php else: ?><span class="seo-avatar seo-avatar-blank">🐶</span><?php endif; ?>
    <div>
      <h1><?= h($display) ?><?= $official ? ' <span class="official">✓ Official</span>' : '' ?></h1>
      <p class="muted">@<?= h($user['username']) ?><?= $user['location'] ? ' · 📍 ' . h($user['location']) : '' ?> · on DogPic since <?= h(gmdate('F Y', strtotime($user['created_at'] . ' UTC'))) ?></p>
      <?php if ($user['bio']): ?><p><?= nl2br(h($user['bio'])) ?></p><?php endif; ?>
      <p class="seo-stats"><strong><?= $count ?></strong> <?= $count === 1 ? 'photo' : 'photos' ?> · <strong><?= $likes ?></strong> likes · <strong><?= $followers ?></strong> <?= $followers === 1 ? 'follower' : 'followers' ?></p>
      <?php if ($breeds): ?><p class="small">Breeds: <?= implode(', ', array_map(fn ($b) => '<a href="' . h(breed_path($b)) . '">' . h($b) . '</a>', $breeds)) ?></p><?php endif; ?>
    </div>
  </section>
  <?php
  $ownDogs = $official ? [] : q('SELECT d.id, d.name, d.breed FROM dogs d WHERE d.user_id = ? AND EXISTS (SELECT 1 FROM posts p WHERE p.dog_id = d.id AND p.is_hidden = 0) ORDER BY d.id', [$user['id']])->fetchAll();
  if ($ownDogs): ?>
  <p class="breed-links"><strong><?= count($ownDogs) === 1 ? 'Dog' : 'Dogs' ?>:</strong> <?= implode(' · ', array_map(fn ($d) => '<a href="' . h(dog_profile_path($d)) . '">' . h($d['name']) . '</a> <span class="muted small">' . h($d['breed']) . '</span>', $ownDogs)) ?></p>
  <?php endif; ?>
  <?php if ($posts): ?>
  <h2><?= h($official ? 'Photos' : ($dogs ? 'Photos of ' . implode(', ', array_slice($dogs, 0, 4)) : 'Photos')) ?></h2>
  <?= owner_grid($posts, true) ?>
  <?php else: ?>
  <section class="card center"><p class="muted">No photos yet.</p></section>
  <?php endif; ?>
  <p class="seo-cta-row"><a class="btn primary" href="/#/u/<?= h(rawurlencode($user['username'])) ?>">Follow @<?= h($user['username']) ?> on DogPic</a> <a class="btn" href="/top">Top dogs</a></p>
</main>
<?php
    page_foot();
    exit;
}

// ---------- /dogs/<id>-<name>-<breed> ----------
if ($view === 'dog') {
    $dog = q('SELECT d.*, u.username FROM dogs d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND u.is_banned = 0', [(int) ($_GET['id'] ?? 0)])->fetch();
    if (!$dog) {
        not_found_page();
    }
    $path = dog_profile_path($dog);
    if (strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') !== $path && str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/dogs/')) {
        header('Location: ' . site() . $path, true, 301); // one address per dog, even after a rename
        exit;
    }
    $posts = q(PAGE_POSTS . ' WHERE p.dog_id = ? AND p.is_hidden = 0 ORDER BY p.like_count DESC, p.id DESC LIMIT 60', [$dog['id']])->fetchAll();
    $likes = array_sum(array_map(fn ($p) => (int) $p['like_count'], $posts));
    $name = $dog['name'];
    $breed = $dog['breed'];
    $age = '';
    if ($dog['birthday']) {
        $diff = (new DateTime($dog['birthday'], new DateTimeZone('UTC')))->diff(new DateTime('now', new DateTimeZone('UTC')));
        $age = $diff->y >= 1 ? $diff->y . ' year' . ($diff->y === 1 ? '' : 's') . ' old'
            : max(0, $diff->m) . ' month' . ($diff->m === 1 ? '' : 's') . ' old';
    }
    $he = $dog['sex'] === 'girl' ? 'She' : ($dog['sex'] === 'boy' ? 'He' : 'They');
    $title = "$name the $breed · " . count($posts) . ' ' . (count($posts) === 1 ? 'photo' : 'photos') . ' on DogPic';
    $desc = $dog['bio'] ? mb_substr("$name the $breed: " . $dog['bio'], 0, 155)
        : "Meet $name, a " . ($age ? "$age " : '') . "$breed shared by @{$dog['username']} on DogPic. See all of $name's photos" . ($likes ? " ($likes likes)" : '') . '.';
    $crumbs = [['DogPic', '/'], ['@' . $dog['username'], '/u/' . $dog['username']], [$name, $path]];
    $ld = [
        '@context' => 'https://schema.org', '@type' => 'ImageGallery',
        'name' => "Photos of $name the $breed", 'url' => site() . $path, 'description' => $desc,
        'author' => ['@type' => 'Person', 'name' => '@' . $dog['username'], 'url' => site() . '/u/' . $dog['username']],
        'associatedMedia' => array_map(fn ($p) => ['@type' => 'ImageObject', 'contentUrl' => site() . '/uploads/' . $p['image_path'], 'url' => site() . dog_path($p)], array_slice($posts, 0, 20)),
    ];
    page_head($title, $desc, $path, $posts ? site() . '/uploads/t/800/' . $posts[0]['image_path'] : null, [breadcrumbs($crumbs), $ld], !$posts);
    ?>
<main class="seo-main">
  <?= breadcrumb_html($crumbs) ?>
  <section class="card seo-profile">
    <?php if ($posts): ?><img class="seo-avatar" src="/uploads/t/400/<?= h($posts[0]['image_path']) ?>" alt="<?= h($name) ?>" width="84" height="84"><?php else: ?><span class="seo-avatar seo-avatar-blank">🐶</span><?php endif; ?>
    <div>
      <h1><?= h($name) ?> <span class="muted">the <a href="<?= h(breed_path($breed)) ?>"><?= h($breed) ?></a></span></h1>
      <p class="muted"><?= $dog['sex'] === 'girl' ? '♀ Girl · ' : ($dog['sex'] === 'boy' ? '♂ Boy · ' : '') ?><?= $age ? h($age) . ' · 🎂 ' . h(gmdate('j F', strtotime($dog['birthday']))) . ' · ' : '' ?>with <a href="/u/<?= h(rawurlencode($dog['username'])) ?>">@<?= h($dog['username']) ?></a></p>
      <?php if ($dog['bio']): ?><p><?= nl2br(h($dog['bio'])) ?></p><?php endif; ?>
      <p class="seo-stats"><strong><?= count($posts) ?></strong> <?= count($posts) === 1 ? 'photo' : 'photos' ?> · <strong><?= $likes ?></strong> likes</p>
    </div>
  </section>
  <?php if ($posts): ?>
  <h2>Photos of <?= h($name) ?></h2>
  <?= owner_grid($posts, true) ?>
  <?php else: ?>
  <section class="card center"><p class="muted">No photos of <?= h($name) ?> yet.</p></section>
  <?php endif; ?>
  <p class="seo-cta-row"><a class="btn primary" href="/#/d/<?= (int) $dog['id'] ?>">❤️ Like <?= h($name) ?>'s photos</a> <a class="btn" href="<?= h(breed_path($breed)) ?>">More <?= h($breed) ?> dogs</a></p>
</main>
<?php
    page_foot();
    exit;
}

// ---------- /top ----------
if ($view === 'top') {
    $sets = [
        ['This week', gmdate('Y-m-d H:i:s', time() - 7 * 86400)],
        ['This month', gmdate('Y-m-d H:i:s', time() - 30 * 86400)],
        ['All time', '2000-01-01 00:00:00'],
    ];
    $lists = [];
    $seen = [];
    foreach ($sets as [$label, $since]) {
        $rows = q(PAGE_POSTS . ' WHERE p.is_hidden = 0 AND p.created_at >= ? AND p.like_count > 0 ORDER BY p.like_count DESC, p.id DESC LIMIT 12', [$since])->fetchAll();
        $key = implode(',', array_column($rows, 'id'));
        if ($rows && !isset($seen[$key])) { // a young site: skip a list that repeats the one above
            $lists[$label] = $rows;
            $seen[$key] = 1;
        }
    }
    $all = q(PAGE_POSTS . ' WHERE p.is_hidden = 0 ORDER BY p.like_count DESC, p.id DESC LIMIT 12')->fetchAll();
    if (!$lists && $all) {
        $lists['Our dogs'] = $all;
    }
    $first = reset($lists) ?: [];
    $crumbs = [['DogPic', '/'], ['Top dogs', '/top']];
    page_head(
        'Top dogs · The most-loved dog photos on DogPic',
        'The most-loved dog photos on DogPic this week, this month and of all time' . ($first ? ', led by ' . $first[0]['dog_name'] . ' the ' . $first[0]['breed'] : '') . '. Vote with a ❤️ and share your own dog.',
        '/top',
        $first ? site() . '/uploads/t/800/' . $first[0]['image_path'] : null,
        [breadcrumbs($crumbs), item_list('Top dogs on DogPic', $first)]
    );
    ?>
<main class="seo-main">
  <?= breadcrumb_html($crumbs) ?>
  <h1>Top dogs</h1>
  <p class="muted">The photos people loved most. Likes come from DogPic members: open a photo and tap ❤️ to vote.</p>
  <?php if (!$lists): ?>
  <section class="card center"><p>No dogs yet. <a href="/#/new">Be the first to share yours!</a></p></section>
  <?php endif; ?>
  <?php foreach ($lists as $label => $rows): ?>
  <h2><?= h($label) ?></h2>
  <ol class="top-list">
    <?php foreach (array_slice($rows, 0, 3) as $i => $p): ?>
    <li><a href="<?= h(dog_path($p)) ?>"><span class="top-medal"><?= ['🥇', '🥈', '🥉'][$i] ?></span>
      <img src="/uploads/t/400/<?= h($p['image_path']) ?>" alt="<?= h($p['dog_name'] . ', a ' . $p['breed']) ?>" width="72" height="72" loading="lazy">
      <span><strong><?= h($p['dog_name']) ?></strong> the <?= h($p['breed']) ?><br><span class="muted small">by @<?= h($p['username']) ?> · ❤️ <?= (int) $p['like_count'] ?></span></span></a></li>
    <?php endforeach; ?>
  </ol>
  <?php if (count($rows) > 3): ?><?= owner_grid(array_slice($rows, 3), true) ?><?php endif; ?>
  <?php endforeach; ?>
  <p class="seo-cta-row"><a class="btn primary" href="/#/new">📸 Enter your dog</a> <a class="btn" href="/challenge">Today's challenge</a> <a class="btn" href="/breeds">Browse breeds</a></p>
</main>
<?php
    page_foot();
    exit;
}

// ---------- /challenge ----------
if ($view === 'challenge') {
    $themes = require __DIR__ . '/data/challenges.php';
    $themeFor = function (string $date) use ($themes): array {
        $day = intdiv(strtotime($date . ' 00:00:00 UTC'), 86400);
        return $themes[(($day % count($themes)) + count($themes)) % count($themes)];
    };
    $today = gmdate('Y-m-d');
    [$emoji, $theme, $hint] = $themeFor($today);
    $entries = q(PAGE_POSTS . ' WHERE p.is_hidden = 0 AND p.challenge_date = ? ORDER BY p.like_count DESC, p.id DESC LIMIT 24', [$today])->fetchAll();
    // Recent winners: the most-liked entry of each past day.
    $winners = q(str_replace('p.created_at,', 'p.created_at, p.challenge_date,', PAGE_POSTS) . ' JOIN (SELECT challenge_date d, MAX(like_count) m FROM posts WHERE is_hidden = 0 AND challenge_date < ? AND challenge_date >= ? GROUP BY challenge_date) w
        ON w.d = p.challenge_date AND w.m = p.like_count WHERE p.is_hidden = 0 AND p.like_count > 0 ORDER BY p.challenge_date DESC, p.id ASC',
        [$today, gmdate('Y-m-d', time() - 30 * 86400)])->fetchAll();
    $byDay = [];
    foreach ($winners as $w) {
        $byDay[$w['challenge_date']] ??= $w; // ties: the first to post wins
    }
    $upcoming = [];
    for ($i = 1; $i <= 6; $i++) {
        $d = gmdate('Y-m-d', time() + $i * 86400);
        $upcoming[$d] = $themeFor($d);
    }
    $crumbs = [['DogPic', '/'], ['Daily photo challenge', '/challenge']];
    page_head(
        "Daily dog photo challenge: $theme $emoji · DogPic",
        "Today's dog photo challenge on DogPic is \"$theme\": $hint Post a photo of your dog; the most-liked entry is crowned tomorrow morning. A new theme every day.",
        '/challenge',
        $entries ? site() . '/uploads/t/800/' . $entries[0]['image_path'] : null,
        [breadcrumbs($crumbs), [
            '@context' => 'https://schema.org', '@type' => 'Event', 'name' => "DogPic daily photo challenge: $theme",
            'description' => $hint, 'startDate' => $today . 'T00:00:00Z', 'endDate' => $today . 'T23:59:59Z',
            'eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode', 'eventStatus' => 'https://schema.org/EventScheduled',
            'location' => ['@type' => 'VirtualLocation', 'url' => site() . '/challenge'],
            'organizer' => ['@type' => 'Organization', 'name' => 'DogPic', 'url' => site() . '/'],
            'isAccessibleForFree' => true,
            'image' => [$entries ? site() . '/uploads/t/800/' . $entries[0]['image_path'] : site() . '/icons/og-image.png'],
        ]]
    );
    ?>
<main class="seo-main">
  <?= breadcrumb_html($crumbs) ?>
  <section class="card challenge-hero">
    <p class="muted small">Today's challenge · <?= h(gmdate('l j F Y')) ?></p>
    <h1><?= h($emoji . ' ' . $theme) ?></h1>
    <p><?= h($hint) ?></p>
    <p class="small">How it works: post a photo of your dog that fits the theme before midnight (UTC). Everyone can like the entries, and the most-liked photo wins: its owner gets a 🏆 badge and a notification the next morning.</p>
    <p class="seo-cta-row"><a class="btn primary" href="/#/new">📸 Enter your dog</a> <a class="btn" href="/#/challenge">Vote on entries</a></p>
  </section>
  <h2>Today's entries<?= $entries ? ' (' . count($entries) . ')' : '' ?></h2>
  <?= $entries ? owner_grid($entries, true) : '<p class="muted">No entries yet today. Yours could be the first!</p>' ?>
  <?php if ($byDay): ?>
  <h2>Recent winners</h2>
  <ul class="winner-list">
    <?php foreach ($byDay as $d => $w): [$we, $wt] = $themeFor($d); ?>
    <li><a href="<?= h(dog_path($w)) ?>"><img src="/uploads/t/400/<?= h($w['image_path']) ?>" alt="<?= h($w['dog_name'] . ', a ' . $w['breed']) ?>" width="64" height="64" loading="lazy">
      <span><span class="muted small"><?= h(gmdate('j M', strtotime($d))) ?> · <?= h("$we $wt") ?></span><br>🏆 <strong><?= h($w['dog_name']) ?></strong> the <?= h($w['breed']) ?> <span class="muted small">by @<?= h($w['username']) ?> · ❤️ <?= (int) $w['like_count'] ?></span></span></a></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <section class="card">
    <h2>Coming up</h2>
    <p class="muted small">Get your camera ready for the next few days:</p>
    <ul class="coming-list">
      <?php foreach ($upcoming as $d => [$ue, $ut, $uh]): ?>
      <li><strong><?= h(gmdate('D j M', strtotime($d))) ?>:</strong> <?= h("$ue $ut") ?> <span class="muted">· <?= h($uh) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p class="small">Need ideas? Read <a href="/guides/dog-photo-tips.html">how to take great photos of your dog</a> and <a href="/guides/dog-photo-ideas.html">12 fun photo ideas</a>.</p>
  </section>
</main>
<?php
    page_foot();
    exit;
}

not_found_page();
