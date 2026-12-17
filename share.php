<?php
// Link previews for shared posts: Facebook, WhatsApp, X and others read these tags,
// then people are sent on to the post in the app.
declare(strict_types=1);
require __DIR__ . '/api/lib.php';

$id = (string) ($_GET['p'] ?? '');
$site = rtrim((string) cfg('site_url', 'https://dogpic.net'), '/');
$post = null;
if (ctype_digit($id) && strlen($id) < 10) {
    try {
        $post = q('SELECT p.*, u.username FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.is_hidden = 0', [(int) $id])->fetch() ?: null;
    } catch (Throwable $e) {
        $post = null;
    }
}
$h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$target = $post ? "$site/#/p/{$post['id']}" : "$site/";
$title = $post ? "{$post['dog_name']} the {$post['breed']} on DogPic" : 'DogPic · Share your dog with the world';
$desc = $post && $post['caption'] !== '' ? $post['caption'] : 'Share your dog, collect badges and enter the daily photo challenge on DogPic.';
$image = $post ? "$site/uploads/{$post['image_path']}" : "$site/icons/og-image.png";
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8">
<title><?= $h($title) ?></title>
<meta name="description" content="<?= $h($desc) ?>">
<meta property="og:type" content="article">
<meta property="og:site_name" content="DogPic">
<meta property="og:title" content="<?= $h($title) ?>">
<meta property="og:description" content="<?= $h($desc) ?>">
<meta property="og:image" content="<?= $h($image) ?>">
<meta property="og:url" content="<?= $h($site . '/share.php?p=' . ($post['id'] ?? '')) ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="canonical" href="<?= $h($target) ?>">
<meta http-equiv="refresh" content="0; url=<?= $h($target) ?>">
</head><body>
<p><a href="<?= $h($target) ?>">See <?= $h($post['dog_name'] ?? 'the dogs') ?> on DogPic</a></p>
<script>location.replace(<?= json_encode($target, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);</script>
</body></html>
