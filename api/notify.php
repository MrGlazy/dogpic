<?php
// Notifications: "@sam loved Rex's photo", "@kim commented …", "@max mentioned you …".
// Shown under the 🔔 on the site, and emailed in small batches to people who are away
// (at most one email every few hours, never while they're on the site, and only if they want them).
declare(strict_types=1);

const NOTIFY_TYPES = ['like', 'comment', 'mention', 'follow', 'win', 'birthday', 'invite'];

function notify(int $to, int $actor, string $type, ?int $postId, ?int $commentId = null): void
{
    if ($to === $actor || !in_array($type, NOTIFY_TYPES, true)) {
        return;
    }
    // One "loved your photo" per person per photo, even if they unlike and like again.
    if ($type === 'like' && q("SELECT 1 FROM notifications WHERE type = 'like' AND user_id = ? AND actor_id = ? AND post_id = ?",
        [$to, $actor, $postId])->fetch()) {
        return;
    }
    q('INSERT INTO notifications (user_id, actor_id, type, post_id, comment_id, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$to, $actor, $type, $postId, $commentId, now()]);
}

// Tells anyone @mentioned in a comment (up to 5 people), except those already told about it.
function notify_mentions(string $text, int $actor, int $postId, int $commentId, array $skip): void
{
    if (!preg_match_all('/(?<![a-z0-9_])@([a-z0-9_]{3,20})\b/i', $text, $m)) {
        return;
    }
    $names = array_slice(array_unique(array_map('strtolower', $m[1])), 0, 5);
    foreach ($names as $name) {
        $id = q('SELECT id FROM users WHERE username = ? AND is_banned = 0', [$name])->fetchColumn();
        if ($id && !in_array((int) $id, $skip, true)) {
            notify((int) $id, $actor, 'mention', $postId, $commentId);
        }
    }
}

function unread_count(int $userId): int
{
    return (int) q('SELECT COUNT(*) FROM notifications n JOIN users a ON a.id = n.actor_id
                    WHERE n.user_id = ? AND n.read_at IS NULL AND a.is_banned = 0', [$userId])->fetchColumn();
}

function notifications_for(int $userId, int $offset): array
{
    $rows = q('SELECT n.id, n.type, n.post_id, n.comment_id, n.read_at, n.created_at,
                 a.username, a.avatar_path, p.dog_name, p.image_path, c.body
               FROM notifications n
               JOIN users a ON a.id = n.actor_id AND a.is_banned = 0
               LEFT JOIN posts p ON p.id = n.post_id
               LEFT JOIN comments c ON c.id = n.comment_id
               WHERE n.user_id = ? ORDER BY n.id DESC LIMIT 40 OFFSET ' . max(0, min(10000, $offset)), [$userId])->fetchAll();
    return array_map(fn ($r) => [
        'id' => (string) $r['id'],
        'type' => $r['type'],
        'username' => $r['username'],
        'avatar' => avatar_url($r['avatar_path']),
        'postId' => $r['post_id'] ? (string) $r['post_id'] : null,
        'dogName' => $r['dog_name'],
        'image' => $r['image_path'] ? image_url($r['image_path']) : null,
        'text' => $r['body'] !== null ? mb_substr($r['body'], 0, 140) : null,
        'read' => $r['read_at'] !== null,
        'createdAt' => iso($r['created_at']),
    ], $rows);
}

// ---------- Emails ----------

function unsubscribe_token(int $userId): string
{
    return substr(hash_hmac('sha256', 'unsubscribe|' . $userId, (string) cfg('secret')), 0, 32);
}

function unsubscribe_url(int $userId): string
{
    $site = rtrim((string) cfg('site_url', 'https://dogpic.net'), '/');
    return "$site/api/index.php?r=unsubscribe&u=$userId&t=" . unsubscribe_token($userId);
}

// Runs after the response has been sent, at most once a minute: emails a few people their new notifications.
function run_notification_emails(): void
{
    try {
        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } elseif (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        $every = (int) cfg('notify_job_seconds', 60);
        if ($every > 0) {
            q("INSERT IGNORE INTO app_state (k, v) VALUES ('mailjob', '2000-01-01 00:00:00')");
            if (!q("UPDATE app_state SET v = ? WHERE k = 'mailjob' AND v <= ?", [now(), gmdate('Y-m-d H:i:s', time() - $every)])->rowCount()) {
                return; // another request ran the job less than a minute ago
            }
        }
        $ago = fn (float $minutes) => gmdate('Y-m-d H:i:s', (int) (time() - $minutes * 60));
        $people = q("SELECT u.id, u.email, u.username FROM users u
                     WHERE u.notify_email = 1 AND u.is_banned = 0 AND u.email_verified = 1 AND u.username IS NOT NULL AND u.username <> 'dogpic'
                       AND (u.last_emailed_at IS NULL OR u.last_emailed_at <= ?)
                       AND (u.last_seen_at IS NULL OR u.last_seen_at <= ?)
                       AND EXISTS (SELECT 1 FROM notifications n WHERE n.user_id = u.id AND n.read_at IS NULL AND n.emailed = 0 AND n.created_at <= ?)
                     LIMIT 5", [
            $ago(60 * (float) cfg('notify_every_hours', 6)),   // at most one email every 6 hours
            $ago((float) cfg('notify_idle_minutes', 30)),       // not while they're on the site
            $ago((float) cfg('notify_delay_minutes', 10)),      // wait a little so likes arrive together
        ])->fetchAll();
        foreach ($people as $p) {
            q('UPDATE users SET last_emailed_at = ? WHERE id = ?', [now(), $p['id']]);
            $items = q('SELECT n.id, n.type, a.username, p.dog_name, c.body FROM notifications n
                        JOIN users a ON a.id = n.actor_id AND a.is_banned = 0
                        LEFT JOIN posts p ON p.id = n.post_id LEFT JOIN comments c ON c.id = n.comment_id
                        WHERE n.user_id = ? AND n.read_at IS NULL AND n.emailed = 0 ORDER BY n.id DESC LIMIT 30', [$p['id']])->fetchAll();
            if (!$items) {
                continue;
            }
            try {
                send_notification_email($p, $items);
            } catch (Throwable $e) {
                error_log('DogPic notification email: ' . $e->getMessage());
                continue;
            }
            $ids = implode(',', array_map(fn ($i) => (int) $i['id'], $items));
            q("UPDATE notifications SET emailed = 1 WHERE user_id = ? AND id IN ($ids)", [$p['id']]);
        }
    } catch (Throwable $e) {
        error_log('DogPic notification job: ' . $e->getMessage());
    }
}

function notification_line(array $i): string
{
    $dog = $i['dog_name'] ?: 'your dog';
    $snippet = $i['body'] !== null ? '“' . mb_strimwidth($i['body'], 0, 80, '…') . '”' : '';
    return match ($i['type']) {
        'like' => "@{$i['username']} loved {$dog}'s photo ❤️",
        'comment' => "@{$i['username']} commented on {$dog}: $snippet",
        'mention' => "@{$i['username']} mentioned you: $snippet",
        'follow' => "@{$i['username']} started following you 🐾",
        'win' => "🏆 {$dog}'s photo won! Congratulations from the DogPic team",
        'birthday' => "🎂 Happy birthday {$dog}! Share a birthday photo today",
        'invite' => "🎉 @{$i['username']}, who joined from your invite, shared their first dog: {$dog}!",
        default => "@{$i['username']} did something on DogPic",
    };
}

function send_notification_email(array $person, array $items): void
{
    $site = rtrim((string) cfg('site_url', 'https://dogpic.net'), '/');
    $link = "$site/#/notifications";
    $settings = "$site/#/settings";
    $unsub = unsubscribe_url((int) $person['id']);
    $n = count($items);
    $lines = array_map('notification_line', array_slice($items, 0, 8));
    $more = $n > 8 ? $n - 8 : 0;
    $subject = $n === 1 ? $lines[0] : "You have $n new notifications on DogPic 🐾";

    $text = "Hi @{$person['username']},\n\n" . implode("\n", array_map(fn ($l) => "• $l", $lines))
        . ($more ? "\n…and $more more." : '') . "\n\nSee them: $link\n\n"
        . "You get these emails because you have a DogPic account. Turn them off in Settings ($settings) or unsubscribe: $unsub\n";
    $h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:24px;color:#2b2118">'
        . '<h2 style="margin:0 0 12px">🐶 DogPic</h2>'
        . '<p style="font-size:15px">Hi @' . $h($person['username']) . ', here\'s what happened while you were away:</p>'
        . '<ul style="font-size:15px;padding-left:18px;line-height:1.6">'
        . implode('', array_map(fn ($l) => '<li>' . $h($l) . '</li>', $lines)) . '</ul>'
        . ($more ? '<p style="font-size:14px;color:#7a6a5c">…and ' . $more . ' more.</p>' : '')
        . '<p style="margin:22px 0"><a href="' . $h($link) . '" style="background:#ff7a45;color:#fff;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:bold">See them on DogPic</a></p>'
        . '<p style="font-size:12px;color:#7a6a5c">You get these emails because you have a DogPic account. '
        . '<a href="' . $h($settings) . '" style="color:#a93d0c">Email settings</a> · <a href="' . $h($unsub) . '" style="color:#a93d0c">Unsubscribe</a></p></div>';
    send_mail($person['email'], $subject, $text, $html, [
        "List-Unsubscribe: <$unsub>",
        'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
    ]);
}
