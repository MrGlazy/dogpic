<?php
// /can-dogs-eat: which people foods are safe for dogs; /can-dogs-eat/<food>: one answer per page.
declare(strict_types=1);
require __DIR__ . '/seo.php';

$foods = require __DIR__ . '/food/foods.php';
const FOOD_UPDATED = '2026-12-23';
const VERDICTS = [
    'no' => ['🚫', 'No', 'Keep away', 'verdict-no'],
    'care' => ['⚠️', 'Only a little', 'Plain, small amounts, with care', 'verdict-care'],
    'yes' => ['✅', 'Yes', 'Good occasional treats', 'verdict-yes'],
];
$slug = (string) ($_GET['f'] ?? '');

function food_disclaimer(): string
{
    return '<p class="muted small food-note">General information, not veterinary advice. Every dog is different: treats should stay a small part of their diet,
      and if your dog has a health condition or ate something worrying, call your vet or an animal poison control service.</p>';
}

// ---------- One food ----------
if ($slug !== '') {
    if (!isset($foods[$slug])) {
        not_found_page();
    }
    [$name, $emoji, $verdict, $short, $why, $serve] = $foods[$slug];
    [$vIcon, $vWord, $vLong, $vClass] = VERDICTS[$verdict];
    $question = "Can dogs eat " . lcfirst(preg_replace('/ \(.*\)$/', '', $name)) . '?';
    $path = "/can-dogs-eat/$slug";
    $crumbs = [['DogPic', '/'], ['Can dogs eat…?', '/can-dogs-eat'], [$name, $path]];
    // Related answers: same verdict first, then others, skipping this one.
    $related = array_slice(array_keys(array_filter($foods, fn ($f, $k) => $f[2] === $verdict && $k !== $slug, ARRAY_FILTER_USE_BOTH)), 0, 6);
    page_head(
        "$question " . strip_tags($short) . ' · DogPic',
        "$short $why",
        $path,
        null,
        [breadcrumbs($crumbs), [
            '@context' => 'https://schema.org', '@type' => 'FAQPage',
            'mainEntity' => [
                ['@type' => 'Question', 'name' => $question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => "$short $why"]],
                ['@type' => 'Question', 'name' => "How should I give $name to my dog?", 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $serve]],
            ],
        ]]
    );
    ?>
<main class="seo-main food-page">
  <?= breadcrumb_html($crumbs) ?>
  <article class="card doc">
    <p class="food-emoji" aria-hidden="true"><?= $emoji ?></p>
    <h1><?= h($question) ?></h1>
    <p class="verdict <?= $vClass ?>"><span class="verdict-label"><?= $vIcon ?> <?= h($vLong) ?></span><?= h($short) ?></p>
    <h2>Why</h2>
    <p><?= h($why) ?></p>
    <h2><?= $verdict === 'no' ? 'What to do' : 'How to give it' ?></h2>
    <p><?= h($serve) ?></p>
    <?php if ($verdict !== 'no'): ?>
    <p>A good rule: treats, including people food, should be no more than about a tenth of what your dog eats in a day. Try something new in a small amount first.</p>
    <?php endif; ?>
    <ins class="adsbygoogle" style="display:block;margin:20px 0" data-ad-client="<?= ADSENSE_CLIENT ?>" data-ad-slot="8098512986" data-ad-format="auto" data-full-width-responsive="true"></ins>
    <script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
    <?= food_disclaimer() ?>
    <p class="muted small">Updated <?= h(gmdate('j F Y', strtotime(FOOD_UPDATED))) ?> by the DogPic team.</p>
  </article>
  <?php if ($related): ?>
  <section class="card">
    <h2>More answers</h2>
    <ul class="food-grid">
    <?php foreach ($related as $k): [$n, $e, $v] = $foods[$k]; ?>
      <li><a class="food-tile <?= VERDICTS[$v][3] ?>" href="/can-dogs-eat/<?= h($k) ?>"><span aria-hidden="true"><?= $e ?></span> <?= h($n) ?><small><?= VERDICTS[$v][0] ?> <?= h(VERDICTS[$v][1]) ?></small></a></li>
    <?php endforeach; ?>
    </ul>
    <p><a class="btn" href="/can-dogs-eat">See all foods</a> <a class="btn" href="/shop">🛍️ Treats and toys we like</a></p>
    <p class="small">More dog care: <a href="/guides/christmas-dangers-for-dogs.html">Christmas dangers</a> · <a href="/guides/keep-your-dog-cool-in-summer.html">Heatstroke</a> · <a href="/guides/brush-your-dogs-teeth.html">Brushing teeth</a> · <a href="/guides/">All guides</a></p>
  </section>
  <?php endif; ?>
  <p class="seo-cta-row"><a class="btn primary" href="/#/new">📸 Post your dog on DogPic</a></p>
</main>
<?php
    page_foot();
    exit;
}

// ---------- All foods ----------
$crumbs = [['DogPic', '/'], ['Can dogs eat…?', '/can-dogs-eat']];
$counts = array_count_values(array_column($foods, 2));
page_head(
    'Can dogs eat it? Safe and dangerous people foods for dogs · DogPic',
    'Can dogs eat chocolate, grapes, cheese, bananas or peanut butter? Quick answers for ' . count($foods) . ' everyday foods: which are good treats, which need care and which are dangerous.',
    '/can-dogs-eat',
    null,
    [breadcrumbs($crumbs), ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Can dogs eat it?',
        'itemListElement' => array_values(array_map(fn ($k, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => site() . "/can-dogs-eat/$k", 'name' => $foods[$k][0]],
            array_keys($foods), array_keys(array_keys($foods))))]]
);
?>
<main class="seo-main food-page">
  <?= breadcrumb_html($crumbs) ?>
  <section class="card">
    <h1>🍽️ Can dogs eat it?</h1>
    <p>Those puppy eyes at dinner time are hard to resist. Here's a quick answer for <?= count($foods) ?> everyday foods: which ones make good treats, which need care, and which are dangerous.</p>
    <label class="food-search">Search a food<input id="foodSearch" type="search" placeholder="e.g. banana, cheese, grapes" autocomplete="off"></label>
    <p class="muted small" id="foodNone" hidden>We don't have that one yet. When in doubt, don't share it, and ask your vet.</p>
  </section>
<?php foreach (VERDICTS as $v => [$icon, $word, $long, $class]): ?>
  <section class="card food-group" data-group>
    <h2><?= $icon ?> <?= h($word) ?> <span class="muted small">· <?= h($long) ?> (<?= (int) ($counts[$v] ?? 0) ?>)</span></h2>
    <ul class="food-grid">
    <?php foreach ($foods as $k => [$n, $e, $fv]): if ($fv !== $v) continue; ?>
      <li data-food="<?= h(mb_strtolower($n . ' ' . str_replace('-', ' ', $k))) ?>"><a class="food-tile <?= $class ?>" href="/can-dogs-eat/<?= h($k) ?>"><span aria-hidden="true"><?= $e ?></span> <?= h($n) ?></a></li>
    <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
  <section class="card">
    <h2>If your dog ate something dangerous</h2>
    <p>Call your vet straight away, or an animal poison control service, even if your dog seems fine: some poisons take hours to show. Have the packaging to hand, and tell them what your dog ate, how much and when. Don't make your dog sick unless a vet tells you to.</p>
    <?= food_disclaimer() ?>
  </section>
  <p class="seo-cta-row"><a class="btn primary" href="/#/new">📸 Post your dog on DogPic</a> <a class="btn" href="/guides/">More guides</a></p>
</main>
<script>
(function () {
  var input = document.getElementById("foodSearch"), none = document.getElementById("foodNone");
  input.addEventListener("input", function () {
    var q = input.value.trim().toLowerCase(), shown = 0;
    document.querySelectorAll("[data-food]").forEach(function (li) {
      var ok = !q || li.getAttribute("data-food").indexOf(q) !== -1;
      li.hidden = !ok; if (ok) shown++;
    });
    document.querySelectorAll("[data-group]").forEach(function (g) { g.hidden = !g.querySelector("[data-food]:not([hidden])"); });
    none.hidden = shown > 0;
  });
})();
</script>
<?php
page_foot();
