<?php
// Smaller copies of photos: /uploads/t/400/2026/12/abc….jpg and /uploads/t/800/… (400 or 800 pixels wide).
// The first request makes the copy and saves it; after that the web server sends the saved file directly.
declare(strict_types=1);

$w = (int) ($_GET['w'] ?? 0);
$p = (string) ($_GET['p'] ?? '');
$src = __DIR__ . '/uploads/' . $p;
if (!in_array($w, [400, 800], true) || !preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.jpg$#', $p) || !is_file($src)) {
    http_response_code(404);
    exit;
}
$out = $src;
$info = @getimagesize($src);
if ($info && $info[0] > $w) {
    $dst = __DIR__ . "/uploads/t/$w/$p";
    if (!is_file($dst)) {
        $im = @imagecreatefromjpeg($src);
        if ($im) {
            $h = max(1, (int) round($info[1] * $w / $info[0]));
            $small = imagecreatetruecolor($w, $h);
            imagecopyresampled($small, $im, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
            if (is_dir(dirname($dst)) || @mkdir(dirname($dst), 0755, true)) {
                $tmp = $dst . '.' . bin2hex(random_bytes(4)) . '.tmp';
                if (imageinterlace($small, true) && imagejpeg($small, $tmp, 76) && @rename($tmp, $dst)) {
                    $out = $dst;
                }
                @unlink($tmp);
            }
        }
    } else {
        $out = $dst;
    }
}
header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($out));
readfile($out);
