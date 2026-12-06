<?php
// Share link for the Wishes & Memories Bank: gives WhatsApp, email and social apps a designed preview,
// then opens the wishes-only page (../#wishes) on the same cream colour as the page, so nothing flashes. No venue, time or guest details here.
// For another event, change these settings and replace og.jpg (1200x630).
$EV = [
  'title'  => "Bala's 50th Birthday",
  'bank'   => 'Wishes & Memories Bank',
  'desc'   => 'Add your photos, videos and a voice wish for Bala. Please keep it a secret!',
  'image'  => 'og.jpg',
];
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$host  = preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? 'otonus.ai');
$dir   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/bala-birthday/wishes/index.php')), '/');
$here  = (($https || preg_match('/(^|\.)otonus\.ai$/', $host)) ? 'https' : 'http') . '://' . $host . $dir . '/';
$img   = $here . $EV['image'] . '?v=' . (is_file(__DIR__ . '/' . $EV['image']) ? filemtime(__DIR__ . '/' . $EV['image']) : 1);
$h = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=300');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= $h($EV['title'] . ' · ' . $EV['bank']) ?></title>
<meta name="description" content="<?= $h($EV['desc']) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Otonus Events">
<meta property="og:title" content="<?= $h($EV['title'] . ' · ' . $EV['bank']) ?>">
<meta property="og:description" content="<?= $h($EV['desc']) ?>">
<meta property="og:url" content="<?= $h($here) ?>">
<meta property="og:image" content="<?= $h($img) ?>">
<meta property="og:image:secure_url" content="<?= $h($img) ?>">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="<?= $h($EV['title'] . ', ' . $EV['bank']) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= $h($EV['title'] . ' · ' . $EV['bank']) ?>">
<meta name="twitter:description" content="<?= $h($EV['desc']) ?>">
<meta name="twitter:image" content="<?= $h($img) ?>">
<meta http-equiv="refresh" content="0; url=../#wishes">
<style>html,body{background:#fbf5e6}body{margin:0;min-height:100vh;display:grid;place-items:center;color:#6e1a26;font:600 17px/1.4 system-ui,sans-serif;text-align:center}a{color:#8a2433}p{opacity:0;animation:show .3s 2s forwards}@keyframes show{to{opacity:1}}</style>
</head>
<body>
<p>Opening the <?= $h($EV['bank']) ?>…<br><a href="../#wishes">Tap here if it doesn't open</a></p>
<script>location.replace("../#wishes")</script>
</body>
</html>
