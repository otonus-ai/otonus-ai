<?php
// RailwayPost is not open to the public yet (SURESH, 24 Dec 2026): one shared password.
// Only a bcrypt hash of the password and a hash of the session token are stored here.
const TIR_HASH  = '$2y$12$xUj5s7GCP9bOsRu1Qebyjuibk/HHVzm5jRgmDI8i952E4IYYW0FX2';
const TIR_TOKEN = 'ccd6d222348b74f13312db462994bc97318f20f54fae7217800a951f9389b84f';
const TIR_COOKIE = 'tir_pass';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, private');

function tir_token($pw) { return hash_hmac('sha256', 'railwaypost-session-v1', $pw); }
function tir_ok() {
  $c = $_COOKIE[TIR_COOKIE] ?? '';
  return is_string($c) && $c !== '' && hash_equals(TIR_TOKEN, hash('sha256', $c));
}

$wrong = false;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $pw = trim((string)($_POST['pw'] ?? ''));
  if ($pw !== '' && password_verify($pw, TIR_HASH)) {
    setcookie(TIR_COOKIE, tir_token($pw), [
      'expires' => time() + 60 * 60 * 24 * 90, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']),
      'httponly' => true, 'samesite' => 'Lax',
    ]);
    header('Location: ./', true, 303);
    exit;
  }
  sleep(1);
  $wrong = true;
}

if (tir_ok()) { define('TIR_OK', 1); require __DIR__ . '/page.php'; exit; }
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex,nofollow">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>RailwayPost · Tamils in Railway</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f2f4f3;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;color:#122019;padding:20px;box-sizing:border-box}
.box{background:#fff;border:1px solid #dfe4e2;border-radius:16px;padding:28px 24px;max-width:360px;width:100%;text-align:center;box-shadow:0 1px 2px rgba(15,61,46,.05)}
img{width:110px;height:110px;object-fit:contain}
h1{margin:8px 0 4px;font-size:24px;color:#0f3d2e}
p{margin:0 0 16px;color:#56635c;font-size:15px}
input{width:100%;box-sizing:border-box;font:inherit;padding:12px 14px;border:1.5px solid #c9d0d2;border-radius:10px;min-height:44px}
input:focus{outline:3px solid #c4a04a;outline-offset:1px;border-color:#c4a04a}
button{margin-top:12px;width:100%;font:600 16px system-ui,sans-serif;min-height:44px;border:0;border-radius:10px;background:#0f3d2e;color:#fff;cursor:pointer}
.err{color:#b5312a;font-size:14px;margin:10px 0 0}
</style>
</head>
<body>
<form class="box" method="post" action="./">
  <img src="img/logo2.webp" alt="Tamils in Railway logo">
  <h1>RailwayPost</h1>
  <p>This page isn't open yet. Enter the password to see it.</p>
  <label for="pw" style="position:absolute;left:-9999px">Password</label>
  <input id="pw" name="pw" type="password" autocomplete="current-password" required autofocus>
  <button type="submit">Open</button>
  <?php if ($wrong): ?><p class="err" role="alert">That password didn't work. Please try again.</p><?php endif; ?>
</form>
</body>
</html>
