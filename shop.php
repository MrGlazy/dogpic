<?php
// /shop: everyday gear for dogs and for taking better dog photos. Each link opens an Amazon search;
// when an Amazon affiliate tracking ID is set on the admin page, DogPic earns a small commission.
declare(strict_types=1);
require __DIR__ . '/seo.php';
require_once __DIR__ . '/api/extras.php';

try {
    $tagged = setting('amazon_tag') !== '';
    $donate = setting('donate_url');
} catch (Throwable $e) {
    $tagged = false;
    $donate = '';
}
$link = function (string $search): string {
    try {
        return amazon_link($search);
    } catch (Throwable $e) {
        return 'https://www.amazon.fr/s?' . http_build_query(['k' => $search]);
    }
};

$sections = [
    ['📸 For better dog photos', 'Most great dog photos come down to light, patience and getting your dog to look at the camera. A few small things help a lot.', [
        ['Squeaky toys', 'squeaky dog toy', 'A squeak right above your phone gets that head-tilt and makes your dog look straight into the lens.'],
        ['Treat pouch', 'dog treat pouch', 'Keeps rewards at hand, so you can reward a good "stay" without putting the phone down.'],
        ['Small training treats', 'small dog training treats', 'Tiny treats mean lots of rewards in one photo session without overfeeding.'],
        ['Phone tripod with remote', 'phone tripod bluetooth remote', 'Lets you get in the photo with your dog, or shoot from their eye level.'],
        ['Clip-on phone lens kit', 'clip on phone lens wide angle', 'A wide-angle lens is fun for close, goofy nose shots.'],
    ]],
    ['🦮 Walks and adventures', 'Comfortable gear makes walks calmer, and calmer walks make better outdoor photos.', [
        ['Harness', 'dog harness', 'Pick one that fits snugly without rubbing behind the front legs. Measure the chest before you buy.'],
        ['Long training lead', 'long dog training lead', 'Gives your dog freedom in open spaces while you stay in control.'],
        ['Collapsible water bowl', 'collapsible dog water bowl', 'Folds into a pocket for long walks and summer days.'],
        ['LED collar light', 'led dog collar light', 'Makes your dog easy to see on dark evening walks.'],
    ]],
    ['🍖 Food and treats', 'Dog food is a big decision: what suits your dog depends on age, size and health, so ask your vet if you\'re unsure. These help with treats and mealtimes. Not sure which people foods are safe? See <a href="/can-dogs-eat">Can dogs eat it?</a>', [
        ['Slow feeder bowl', 'slow feeder dog bowl', 'Slows down dogs who gulp their food, and turns dinner into a little puzzle.'],
        ['Single-ingredient treats', 'single ingredient dog treats', 'Easy to read labels, and good for dogs with sensitive tummies.'],
        ['Dental chews', 'dog dental chews', 'Pick the right size for your dog and count them as part of the daily food.'],
        ['Airtight food container', 'airtight dog food storage container', 'Keeps kibble fresh and out of reach of a clever nose.'],
        ['Treat jar', 'dog treat jar', 'Keeps treats handy by the door for training on the way out.'],
    ]],
    ['🧸 Play and enrichment', 'Play keeps dogs happy and tired, and a happy, relaxed dog is the easiest one to photograph.', [
        ['Puzzle feeder', 'dog puzzle feeder', 'Turns mealtime into a brain game. Start with an easy level.'],
        ['Lick mat', 'dog lick mat', 'Calming for many dogs, and handy during grooming or bath time.'],
        ['Tough chew toys', 'durable dog chew toy', 'Choose a size bigger than your dog\'s mouth, and check toys for damage regularly.'],
        ['Tug rope', 'dog tug rope toy', 'Great for a quick play session, and for action shots.'],
    ]],
    ['🛁 Comfort and care', 'Everyday care that keeps your dog comfortable, and looking their best in photos.', [
        ['Dog bed', 'dog bed', 'Measure your dog lying stretched out and add a bit of room.'],
        ['Grooming brush', 'dog grooming brush', 'The right brush depends on the coat: slicker brushes for long coats, rubber brushes for short ones.'],
        ['Paw balm', 'dog paw balm', 'Helps dry, cracked pads in winter and summer.'],
        ['Lint roller', 'lint roller pet hair', 'For your clothes, and the sofa, before the photo.'],
    ]],
];

page_head(
    'Dog gear and photo tips · DogPic Shop',
    'Useful gear for walks, play, care and taking better photos of your dog, with a tip for each, picked by the DogPic team.',
    '/shop',
    null,
    [breadcrumbs([['DogPic', '/'], ['Shop', '/shop']])]
);
?>
<main class="seo-main shop">
  <?= breadcrumb_html([['DogPic', '/'], ['Shop', '/shop']]) ?>
  <section class="card">
    <h1>🛍️ Dog gear we like</h1>
    <p>Useful things for walks, play, care and taking better photos of your dog, each with a short tip. Tap a button to compare options and prices on Amazon.</p>
    <?php if ($tagged): ?>
      <p class="muted small affiliate-note">These are affiliate links. As an Amazon Associate, DogPic earns from qualifying purchases, at no extra cost to you. It helps keep DogPic free.</p>
    <?php endif; ?>
  </section>
<?php foreach ($sections as [$title, $intro, $items]): ?>
  <section class="card shop-section">
    <h2><?= h($title) ?></h2>
    <p class="muted"><?= $intro /* written by us; may contain a link */ ?></p>
    <ul class="shop-list">
    <?php foreach ($items as [$name, $search, $tip]): ?>
      <li>
        <div><strong><?= h($name) ?></strong><p><?= h($tip) ?></p></div>
        <a class="btn small" href="<?= h($link($search)) ?>" target="_blank" rel="sponsored noopener">See on Amazon</a>
      </li>
    <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
  <section class="card guide-cta">
    <h2>Got the gear? Show us the pup!</h2>
    <p>Read our <a href="/guides/dog-photo-tips.html">tips for better dog photos</a>, then share yours with the community.</p>
    <p><a class="btn primary" href="/#/new">Post your dog</a> <a class="btn" href="/#/plus">⭐ Support DogPic</a>
    <?php if ($donate !== ''): ?> <a class="btn" href="<?= h($donate) ?>" target="_blank" rel="noopener">🦴 Buy us a treat</a><?php endif; ?></p>
  </section>
</main>
<?php
page_foot();
