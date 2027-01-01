<?php
// Free dog tools people search for: /dog-age-calculator, /dog-names, /dog-names/<list>.
// Each one ends with a way into DogPic (post your dog, save their birthday).
declare(strict_types=1);
require __DIR__ . '/seo.php';

const TOOLS_UPDATED = '2027-01-01';
$tool = (string) ($_GET['t'] ?? '');

// Dog years by size (small, medium, large, giant) for ages 1 to 16: the chart vets and the AKC commonly publish.
const DOG_YEARS = [
    1 => [15, 15, 15, 12], 2 => [24, 24, 24, 22], 3 => [28, 28, 28, 31], 4 => [32, 32, 32, 38],
    5 => [36, 36, 36, 45], 6 => [40, 42, 45, 49], 7 => [44, 47, 50, 56], 8 => [48, 51, 55, 64],
    9 => [52, 56, 61, 71], 10 => [56, 60, 66, 79], 11 => [60, 65, 72, 86], 12 => [64, 69, 77, 93],
    13 => [68, 74, 82, 100], 14 => [72, 78, 88, 107], 15 => [76, 83, 93, 114], 16 => [80, 87, 99, 121],
];
const SIZES = [
    ['small', 'Small', 'up to 9 kg / 20 lb', 'Chihuahua, Yorkie, Shih Tzu, Dachshund'],
    ['medium', 'Medium', '10–23 kg / 21–50 lb', 'Beagle, Cocker Spaniel, Border Collie, Bulldog'],
    ['large', 'Large', '24–45 kg / 51–100 lb', 'Labrador, Golden Retriever, German Shepherd, Boxer'],
    ['giant', 'Giant', 'over 45 kg / 100 lb', 'Great Dane, Mastiff, Saint Bernard, Newfoundland'],
];

function tools_cta(string $line): string
{
    return '<section class="card tool-cta"><h2>📸 Show us your dog</h2><p>' . $line . '</p>
      <p class="seo-cta-row"><a class="btn primary" href="/#/new">Share your dog on DogPic, it\'s free</a> <a class="btn" href="/challenge">Today\'s photo challenge</a></p></section>';
}

// ---------- Dog age calculator ----------
if ($tool === 'age') {
    $path = '/dog-age-calculator';
    $crumbs = [['DogPic', '/'], ['Dog age calculator', $path]];
    $faq = [
        ['Is one dog year really seven human years?', 'No. That old rule is too simple. Dogs grow up very fast: most are like a 15-year-old person at one year old and about 24 at two. After that they age more slowly, and big dogs age faster than small ones.'],
        ['How old is a 1-year-old dog in human years?', 'About 15 human years for most dogs, and about 12 for giant breeds, which mature more slowly at first.'],
        ['Why do big dogs age faster?', 'Nobody knows for sure, but large and giant breeds grow very quickly and tend to have shorter lives, so each year counts for more human years later in life.'],
        ['When is a dog a senior?', 'Roughly from 7 to 10 years old: earlier for giant breeds, later for small ones. Senior dogs usually benefit from a vet check-up at least once a year.'],
    ];
    page_head(
        'Dog age calculator: how old is my dog in human years? · DogPic',
        'Convert dog years to human years in one tap. Our free dog age calculator uses your dog\'s age and size, because big dogs age faster than small ones. With a full dog years chart.',
        $path,
        null,
        [breadcrumbs($crumbs), [
            '@context' => 'https://schema.org', '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($q) => ['@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faq),
        ], [
            '@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => 'Dog age calculator', 'applicationCategory' => 'UtilitiesApplication',
            'operatingSystem' => 'Any', 'url' => site() . $path, 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR'],
        ]]
    );
    ?>
<main class="seo-main tool-page">
  <?= breadcrumb_html($crumbs) ?>
  <section class="card">
    <h1>🎂 Dog age calculator</h1>
    <p>How old is your dog in human years? Enter their age and size. (It's not just “times seven”: big dogs age faster than small ones.)</p>
    <form id="ageForm" class="age-form" onsubmit="return false">
      <fieldset class="age-row"><legend>Your dog's age</legend>
        <label>Years<input id="ageY" type="number" min="0" max="30" step="1" value="3" inputmode="numeric"></label>
        <label>Months<input id="ageM" type="number" min="0" max="11" step="1" value="0" inputmode="numeric"></label>
        <label class="or-birthday">or birthday<input id="ageB" type="date" max="<?= gmdate('Y-m-d') ?>"></label>
      </fieldset>
      <fieldset class="size-pick"><legend>Size when grown up</legend>
      <?php foreach (SIZES as $i => [$k, $label, $weight, $eg]): ?>
        <label class="size-opt"><input type="radio" name="size" value="<?= $i ?>"<?= $i === 1 ? ' checked' : '' ?>><span><strong><?= h($label) ?></strong><small><?= h($weight) ?></small><small class="muted"><?= h($eg) ?></small></span></label>
      <?php endforeach; ?>
      </fieldset>
    </form>
    <div class="age-result" id="ageResult" aria-live="polite"></div>
  </section>
  <?= tools_cta('Know your dog\'s birthday? Add them on DogPic and we\'ll remind you every year, so you never miss a birthday photo 🎂') ?>
  <section class="card">
    <h2>Dog years to human years chart</h2>
    <div class="table-wrap"><table class="age-table">
      <thead><tr><th scope="col">Dog's age</th><?php foreach (SIZES as [, $label, $weight]): ?><th scope="col"><?= h($label) ?><small><?= h($weight) ?></small></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach (DOG_YEARS as $y => $row): ?>
        <tr><th scope="row"><?= $y ?> year<?= $y > 1 ? 's' : '' ?></th><?php foreach ($row as $v): ?><td><?= $v ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted small">Human years, rounded. This widely used chart is an estimate: every dog ages differently, depending on breed, health and lifestyle.</p>
  </section>
  <section class="card doc">
    <h2>Questions</h2>
    <?php foreach ($faq as [$q, $a]): ?>
      <h3><?= h($q) ?></h3><p><?= h($a) ?></p>
    <?php endforeach; ?>
    <p>More reading: <a href="/guides/how-much-exercise-does-my-dog-need.html">How much exercise does my dog need?</a> · <a href="/guides/brush-your-dogs-teeth.html">Brushing your dog's teeth</a> · <a href="/dog-names">Dog names</a> · <a href="/breeds">Breed guides</a></p>
    <p class="muted small">General information, not veterinary advice. Updated <?= h(gmdate('j F Y', strtotime(TOOLS_UPDATED))) ?> by the DogPic team.</p>
  </section>
</main>
<script>
(function () {
  var T = <?= json_encode(array_values(DOG_YEARS)) ?>;
  var y = document.getElementById("ageY"), m = document.getElementById("ageM"), b = document.getElementById("ageB"), out = document.getElementById("ageResult");
  var names = ["small", "medium", "large", "giant"];
  function human(age, s) {
    if (age <= 0) return 0;
    if (age < 1) return age * T[0][s];
    if (age >= 16) return T[15][s] + (age - 16) * (T[15][s] - T[14][s]);
    var lo = Math.floor(age), f = age - lo;
    return T[lo - 1][s] + f * (T[lo][s] - T[lo - 1][s]);
  }
  function stage(h) {
    return h < 13 ? "a puppy 🍼" : h < 20 ? "a teenager 🛹" : h < 40 ? "a young adult 💪" : h < 60 ? "in the prime of life 🌟" : h < 80 ? "a wise senior 🧓" : "a true elder 🏅";
  }
  function calc() {
    if (b.value) {
      var d = new Date(b.value + "T00:00:00"), now = new Date();
      var months = (now.getFullYear() - d.getFullYear()) * 12 + now.getMonth() - d.getMonth() - (now.getDate() < d.getDate() ? 1 : 0);
      if (months >= 0) { y.value = Math.floor(months / 12); m.value = months % 12; }
    }
    var s = +document.querySelector("[name=size]:checked").value;
    var age = Math.max(0, (+y.value || 0) + Math.min(11, +m.value || 0) / 12);
    if (!age) { out.innerHTML = "<p>Enter your dog's age above.</p>"; return; }
    var h = Math.round(human(age, s));
    out.innerHTML = '<p class="age-big"><strong>' + h + '</strong> human years</p><p>Your ' + names[s] + ' dog is like a ' + h + '-year-old person: ' + stage(h) + '.</p>' +
      '<p class="muted small">The old “× 7” rule would say ' + Math.round(age * 7) + '.</p>';
    window.dataLayer && window.dataLayer.push({ event: "tool_use", tool: "dog_age" });
  }
  [y, m].forEach(function (el) { el.addEventListener("input", function () { b.value = ""; calc(); }); });
  b.addEventListener("input", calc);
  document.querySelectorAll("[name=size]").forEach(function (r) { r.addEventListener("change", calc); });
  calc();
})();
</script>
<?php
    page_foot();
    exit;
}

// ---------- Dog names ----------
if ($tool === 'names') {
    $lists = require __DIR__ . '/data/names.php';
    $list = (string) ($_GET['l'] ?? '');
    $clean = fn (string $n) => preg_replace('/ \(.*\)$/', '', $n);

    // The most popular names among real DogPic dogs (only once there are enough to be meaningful).
    $popular = [];
    try {
        if ((int) q('SELECT COUNT(*) FROM dogs')->fetchColumn() >= 30) {
            $popular = q('SELECT name, COUNT(*) n FROM dogs GROUP BY name HAVING n >= 2 ORDER BY n DESC, name LIMIT 20')->fetchAll();
        }
    } catch (Throwable $e) {
        $popular = [];
    }

    if ($list !== '') {
        if (!isset($lists[$list])) {
            not_found_page();
        }
        [$emoji, $title, $short, $intro, $names] = $lists[$list];
        $path = "/dog-names/$list";
        $crumbs = [['DogPic', '/'], ['Dog names', '/dog-names'], [$title, $path]];
        page_head(
            "$title: " . count($names) . " ideas for your pup · DogPic",
            "$short " . count($names) . ' ideas, including ' . implode(', ', array_map($clean, array_slice($names, 0, 6))) . '. Tap a name to pick one at random.',
            $path,
            null,
            [breadcrumbs($crumbs), ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $title,
                'numberOfItems' => count($names),
                'itemListElement' => array_map(fn ($n, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $n], $names, array_keys($names))]]
        );
        $others = array_filter($lists, fn ($k) => $k !== $list, ARRAY_FILTER_USE_KEY);
        ?>
<main class="seo-main tool-page">
  <?= breadcrumb_html($crumbs) ?>
  <section class="card">
    <h1><?= $emoji ?> <?= h($title) ?></h1>
    <p><?= h($intro) ?></p>
    <p><button type="button" class="btn primary" id="pickName">🎲 Pick one for me</button> <span id="picked" class="picked-name" aria-live="polite"></span></p>
    <ul class="name-grid" id="nameList">
    <?php foreach ($names as $n): ?>
      <li><?= h($n) ?></li>
    <?php endforeach; ?>
    </ul>
    <p class="muted small"><?= count($names) ?> names. Tip: short names with one or two syllables are easiest for dogs to learn.</p>
  </section>
  <?= tools_cta('Picked a name? Show everyone your pup on DogPic: post a photo, collect likes and enter the daily challenge.') ?>
  <section class="card">
    <h2>More name ideas</h2>
    <ul class="name-lists">
    <?php foreach ($others as $k => [$e, $t, $s]): ?>
      <li><a href="/dog-names/<?= h($k) ?>"><span aria-hidden="true"><?= $e ?></span> <?= h($t) ?></a></li>
    <?php endforeach; ?>
    </ul>
    <p>Also: <a href="/dog-age-calculator">Dog age calculator</a> · <a href="/guides/new-puppy-checklist.html">New puppy checklist</a> · <a href="/breeds">Breed guides</a></p>
  </section>
</main>
        <?php
    } else {
        $path = '/dog-names';
        $crumbs = [['DogPic', '/'], ['Dog names', $path]];
        $total = array_sum(array_map(fn ($l) => count($l[4]), $lists));
        page_head(
            "Dog names: $total ideas for boys, girls, big and small dogs · DogPic",
            "Find the perfect name for your dog: $total ideas for boy and girl dogs, cute, funny, unique, French and food names, and names for big, small, black, white and brown dogs. With a random name picker.",
            $path,
            null,
            [breadcrumbs($crumbs), ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Dog name lists',
                'itemListElement' => array_values(array_map(fn ($k, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => site() . "/dog-names/$k", 'name' => $lists[$k][1]],
                    array_keys($lists), array_keys(array_keys($lists))))]]
        );
        $all = [];
        foreach ($lists as $l) {
            foreach ($l[4] as $n) {
                $all[$clean($n)] = true;
            }
        }
        ?>
<main class="seo-main tool-page">
  <?= breadcrumb_html($crumbs) ?>
  <section class="card">
    <h1>🏷️ Dog names</h1>
    <p>Naming a new puppy or a rescue? Here are <?= $total ?> ideas in <?= count($lists) ?> lists. Can't decide? Let the picker choose.</p>
    <p><button type="button" class="btn primary" id="pickName">🎲 Give me a random name</button> <span id="picked" class="picked-name" aria-live="polite"></span></p>
    <ul class="name-lists big">
    <?php foreach ($lists as $k => [$e, $t, $s, , $n]): ?>
      <li><a href="/dog-names/<?= h($k) ?>"><span aria-hidden="true"><?= $e ?></span> <strong><?= h($t) ?></strong><small><?= h($s) ?> (<?= count($n) ?>)</small></a></li>
    <?php endforeach; ?>
    </ul>
  </section>
  <?php if ($popular): ?>
  <section class="card">
    <h2>Most popular names on DogPic</h2>
    <p class="muted">The names DogPic members actually gave their dogs.</p>
    <ol class="name-grid popular"><?php foreach ($popular as $p): ?><li><?= h($p['name']) ?> <small class="muted">× <?= (int) $p['n'] ?></small></li><?php endforeach; ?></ol>
  </section>
  <?php endif; ?>
  <?= tools_cta('Named your pup? Post their photo on DogPic, collect likes and try to win today\'s challenge.') ?>
  <section class="card doc">
    <h2>How to choose a dog name</h2>
    <ul>
      <li><strong>Keep it short.</strong> One or two syllables (Max, Luna, Biscuit) are easiest for dogs to learn and for you to call.</li>
      <li><strong>Avoid names that sound like commands.</strong> “Kit” sounds like “sit” and “Bo” like “no”.</li>
      <li><strong>Say it out loud at the park.</strong> You'll shout it hundreds of times, so pick one you're happy to yell.</li>
      <li><strong>Rescue dog?</strong> You can change their name. Use it with treats and praise, and most dogs learn a new name in a week or two.</li>
    </ul>
    <p>Also: <a href="/dog-age-calculator">Dog age calculator</a> · <a href="/guides/new-puppy-checklist.html">New puppy checklist</a> · <a href="/guides/stop-puppy-biting.html">Stop puppy biting</a></p>
  </section>
</main>
        <?php
        $names = array_keys($all);
    }
    ?>
<script>
(function () {
  var names = <?= json_encode(array_values(array_map($clean, $names)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var btn = document.getElementById("pickName"), out = document.getElementById("picked"), last = "";
  btn.addEventListener("click", function () {
    var n; do { n = names[Math.floor(Math.random() * names.length)]; } while (names.length > 1 && n === last);
    last = n; out.textContent = n + " 🐾";
    window.dataLayer && window.dataLayer.push({ event: "tool_use", tool: "name_picker" });
  });
})();
</script>
<?php
    page_foot();
    exit;
}

not_found_page();
