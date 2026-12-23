<?php
// Dog profiles: every dog gets a page with all its photos, its breed, age and birthday.
// Dogs are created automatically from photos (one per owner and dog name); owners can then add details.
declare(strict_types=1);

function dogs_route(string $key): void
{
    switch ($key) {
        case 'GET dog':
            $id = (int) ($_GET['id'] ?? 0);
            $dog = $id > 0 ? q('SELECT d.*, u.username, u.avatar_path, u.plus_until FROM dogs d JOIN users u ON u.id = d.user_id
                                WHERE d.id = ? AND u.is_banned = 0', [$id])->fetch() : null;
            if (!$dog) {
                json_out(['dog' => null]);
            }
            $viewer = current_user();
            $owner = $viewer && ((int) $viewer['id'] === (int) $dog['user_id'] || is_admin($viewer));
            $posts = q(POST_SELECT . ' WHERE p.dog_id = ? AND p.is_hidden = 0 ORDER BY p.id DESC LIMIT 60', [$id])->fetchAll();
            json_out([
                'dog' => dog_out($dog) + ['owner' => ['username' => $dog['username'], 'avatar' => avatar_url($dog['avatar_path']), 'plus' => is_plus($dog)]],
                'posts' => array_map('post_out', $posts),
                'canEdit' => $owner,
            ]);

        case 'GET dogs':
            $name = strtolower((string) ($_GET['username'] ?? ''));
            $user = preg_match(USERNAME_RE, $name) ? q('SELECT id FROM users WHERE username = ? AND is_banned = 0', [$name])->fetch() : null;
            if (!$user) {
                json_out(['dogs' => []]);
            }
            $rows = q('SELECT d.* FROM dogs d WHERE d.user_id = ? AND EXISTS (SELECT 1 FROM posts p WHERE p.dog_id = d.id AND p.is_hidden = 0)
                       ORDER BY d.id', [$user['id']])->fetchAll();
            json_out(['dogs' => array_map('dog_out', $rows)]);

        case 'POST dog/update':
            $u = require_user();
            $b = body();
            $dog = q('SELECT * FROM dogs WHERE id = ?', [int_in($b['id'] ?? '')])->fetch();
            if (!$dog) {
                fail(404, "We couldn't find that dog.");
            }
            if ((int) $dog['user_id'] !== (int) $u['id'] && !is_admin($u)) {
                fail(403, 'You can only edit your own dogs.');
            }
            rate_limit('dogedit:' . $u['id'], 60, 3600);
            $name = text_in($b, 'name', 40, "Your dog's name");
            $breed = text_in($b, 'breed', 60, 'Breed');
            $bio = trim(mb_substr(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', (string) ($b['bio'] ?? '')) ?? '', 0, 300));
            $sex = in_array($b['sex'] ?? '', ['girl', 'boy'], true) ? $b['sex'] : null;
            $birthday = trim((string) ($b['birthday'] ?? ''));
            if ($birthday !== '') {
                $t = DateTime::createFromFormat('!Y-m-d', $birthday, new DateTimeZone('UTC'));
                if (!$t || $t->format('Y-m-d') !== $birthday || $birthday > gmdate('Y-m-d') || $birthday < '1990-01-01') {
                    fail(400, "That birthday doesn't look right.");
                }
            }
            if (mb_strtolower($name) !== mb_strtolower((string) $dog['name'])
                && q('SELECT 1 FROM dogs WHERE user_id = ? AND name = ? AND id <> ?', [$dog['user_id'], $name, $dog['id']])->fetch()) {
                fail(409, "You already have a dog called $name.");
            }
            q('UPDATE dogs SET name = ?, breed = ?, birthday = ?, sex = ?, bio = ? WHERE id = ?',
                [$name, $breed, $birthday ?: null, $sex, $bio ?: null, $dog['id']]);
            // Photos show the dog's name and breed, so keep them in step.
            q('UPDATE posts SET dog_name = ?, breed = ? WHERE dog_id = ?', [$name, $breed, $dog['id']]);
            $row = q('SELECT * FROM dogs WHERE id = ?', [$dog['id']])->fetch();
            if (function_exists('indexnow')) {
                require_once dirname(__DIR__) . '/seo.php';
                indexnow(dog_profile_path($row));
            }
            json_out(['dog' => dog_out($row)]);
    }
}

function dog_out(array $d): array
{
    $stats = q('SELECT COUNT(*) n, COALESCE(SUM(like_count), 0) likes, MAX(id) latest FROM posts WHERE dog_id = ? AND is_hidden = 0', [$d['id']])->fetch();
    $cover = $stats['latest'] ? q('SELECT image_path FROM posts WHERE id = ?', [$stats['latest']])->fetchColumn() : null;
    return [
        'id' => (string) $d['id'],
        'name' => $d['name'],
        'breed' => $d['breed'],
        'birthday' => $d['birthday'],
        'sex' => $d['sex'],
        'bio' => $d['bio'] ?? '',
        'photos' => (int) $stats['n'],
        'likes' => (int) $stats['likes'],
        'cover' => $cover ? image_url($cover) : null,
        'createdAt' => iso($d['created_at']),
    ];
}

// Daily: tells owners when it's their dog's birthday (once a year), so they can share a birthday photo.
function dog_birthdays(int $official): void
{
    $md = gmdate('m-d');
    $days = [$md];
    if ($md === '02-28' && !checkdate(2, 29, (int) gmdate('Y'))) {
        $days[] = '02-29'; // leap-day pups celebrate on the 28th
    }
    $year = gmdate('Y');
    $rows = q("SELECT d.id, d.user_id, (SELECT MAX(p.id) FROM posts p WHERE p.dog_id = d.id AND p.is_hidden = 0) post_id
               FROM dogs d JOIN users u ON u.id = d.user_id AND u.is_banned = 0
               WHERE d.birthday IS NOT NULL AND DATE_FORMAT(d.birthday, '%m-%d') IN ('" . implode("','", $days) . "') LIMIT 500")->fetchAll();
    foreach ($rows as $r) {
        if (!$r['post_id']) {
            continue;
        }
        if (q('INSERT IGNORE INTO app_state (k, v) VALUES (?, ?)', ["bday:{$r['id']}:$year", now()])->rowCount()) {
            notify((int) $r['user_id'], $official, 'birthday', (int) $r['post_id']);
        }
    }
}
