<?php
// Old share links (share.php?p=12) now live at /dog/12-name-breed. Send people and Google there for good.
declare(strict_types=1);
require __DIR__ . '/seo.php';

$id = (string) ($_GET['p'] ?? '');
$post = null;
if (ctype_digit($id) && strlen($id) < 10) {
    try {
        $post = q('SELECT id, dog_name, breed FROM posts WHERE id = ? AND is_hidden = 0', [(int) $id])->fetch() ?: null;
    } catch (Throwable $e) {
        $post = null;
    }
}
header('Location: ' . site() . ($post ? dog_path($post) : '/'), true, 301);
