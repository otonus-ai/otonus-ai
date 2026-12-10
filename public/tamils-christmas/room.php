<?php
// Otonus Events: the party room for the Tamils in Railway Christmas Celebration 2026.
// One feed: guests post a photo (shrunk on the phone first) and/or a short wish.
// Photos and the feed are kept outside public_html with the registrations.
// Organisers remove a post with SURESH's organiser code (hash only, same as api.php).
header('X-Robots-Tag: noindex, nofollow');

const SLUG = 'tamils-xmas26';
const OLD_SLUG = 'hitachi' . '-xmas26'; // first storage folder name; moved to SLUG on first use
const ADMIN_HASH = '723432bd5a455e9237d3569c835e8d27d27576c2eacabaf7f92e54803e33e53c';
const MAX_ITEMS = 3000;
const MAX_BYTES = 4000000;   // one photo after the phone shrinks it (normally ~300 KB)
const MIN_FREE = 200000000;  // stop taking photos when less than ~200 MB is free

function out($data, $code = 200) {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); header('Pragma: no-cache'); header('Expires: 0'); header('X-LiteSpeed-Cache-Control: no-cache');
  echo json_encode($data); exit;
}
function fail($msg, $code = 400) { out(['ok' => false, 'error' => $msg], $code); }

function data_dir() {
  static $dir = null;
  if ($dir) return $dir;
  $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
  if ($root !== '') {
    $base = dirname(rtrim($root, '/')) . '/otonus-events-data/';
    $d = $base . SLUG;
    if (!is_dir($d) && is_dir($base . OLD_SLUG)) @rename($base . OLD_SLUG, $d);
    if (!is_dir($d)) @mkdir($d, 0700, true);
    if (is_dir($d) && is_writable($d)) return $dir = $d;
  }
  $d = __DIR__ . '/data';
  if (!is_dir($d)) @mkdir($d, 0700, true);
  if (!is_file("$d/.htaccess")) file_put_contents("$d/.htaccess",
    "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
  if (!is_writable($d)) fail('storage', 500);
  return $dir = $d;
}
function photo_dir() {
  $d = data_dir() . '/room';
  if (!is_dir($d)) @mkdir($d, 0700, true);
  return $d;
}

// The feed file, changed under a lock; checked write and a .bak copy.
function with_feed(callable $fn) {
  $dir = data_dir();
  $lock = fopen("$dir/room.lock", 'c');
  flock($lock, LOCK_EX);
  $db = is_file("$dir/room.json") ? json_decode(file_get_contents("$dir/room.json"), true) : null;
  if (!is_array($db) && is_file("$dir/room.bak")) $db = json_decode(file_get_contents("$dir/room.bak"), true);
  if (!is_array($db)) $db = [];
  $db += ['items' => [], 'next' => 1, 'rl' => []];
  $F = JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
  $before = json_encode($db, $F);
  $result = $fn($db);
  if (json_encode($db, $F) !== $before) {
    $j = json_encode($db, $F);
    if ($j === false || file_put_contents("$dir/room.tmp", $j) !== strlen($j)) { flock($lock, LOCK_UN); fail('storage', 507); }
    if (is_file("$dir/room.json") && filesize("$dir/room.json") > 2) @copy("$dir/room.json", "$dir/room.bak");
    // Saved only if the file on disk now holds exactly the new data.
    if (!rename("$dir/room.tmp", "$dir/room.json") || (clearstatcache() || true) && @file_get_contents("$dir/room.json") !== $j) { flock($lock, LOCK_UN); fail('storage', 507); }
  }
  flock($lock, LOCK_UN);
  return $result;
}
function read_feed() {
  $dir = data_dir();
  $db = is_file("$dir/room.json") ? json_decode(file_get_contents("$dir/room.json"), true) : null;
  if (!is_array($db) && is_file("$dir/room.bak")) $db = json_decode(file_get_contents("$dir/room.bak"), true);
  return is_array($db) ? ($db['items'] ?? []) : [];
}
// Short change log (who changed what, on which server) so a lost change can be traced. No codes or phone numbers.
function wlog($what) {
  $f = data_dir() . '/changes.log';
  if (is_file($f) && filesize($f) > 200000) @rename($f, $f . '.old');
  @file_put_contents($f, date('D H:i:s') . ' ' . gethostname() . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
}
function clean($s, $max) { return mb_substr(trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', (string)$s))), 0, $max); }
function is_org($code) {
  $given = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string)$code));
  if (strlen($given) < 24) return false;
  $h = hash('sha256', $given);
  if (hash_equals(ADMIN_HASH, $h)) return true;
  // Helper admins added on the admin page (only hashes are kept).
  $list = is_file(data_dir() . '/admins.json') ? json_decode(file_get_contents(data_dir() . '/admins.json'), true) : [];
  foreach (is_array($list) ? $list : [] as $x) if (!empty($x['hash']) && hash_equals($x['hash'], $h)) return true;
  return false;
}
// At most 3000 posts an hour from one address: the whole hall shares one Wi-Fi address on the night.
// Abuse is still bounded by MAX_ITEMS and the free-disk check.
function rate_ok(&$db) {
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . SLUG);
  $now = time();
  foreach ($db['rl'] as $k => $r) if ($r[1] < $now - 3600) unset($db['rl'][$k]);
  $r = $db['rl'][$ip] ?? [0, $now];
  if ($r[0] >= 3000) return false;
  $db['rl'][$ip] = [$r[0] + 1, $r[1]];
  return true;
}
function pub($it) { return ['id' => $it['id'], 'name' => $it['name'], 'text' => $it['text'], 'photo' => !empty($it['photo']), 'w' => $it['w'] ?? 0, 'h' => $it['h'] ?? 0, 'at' => $it['at']]; }

if (defined('LIB_ONLY')) return; // admin.php reuses the functions above
$a = $_GET['a'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($a === 'feed') {
  $items = array_map('pub', read_feed());
  out(['ok' => true, 'items' => array_reverse($items)]);
}

if ($a === 'img') {
  $id = (int)($_GET['id'] ?? 0);
  $f = photo_dir() . "/$id.jpg";
  if ($id < 1 || !is_file($f)) { http_response_code(404); exit; }
  header('Content-Type: image/jpeg');
  header('Content-Length: ' . filesize($f));
  header('Cache-Control: public, max-age=604800, immutable');
  readfile($f);
  exit;
}

if ($a === 'post') {
  if ($method !== 'POST') fail('method', 405);
  $name = clean($_POST['name'] ?? '', 60);
  $text = clean($_POST['text'] ?? '', 400);
  if (clean($_POST['hp'] ?? '', 20) !== '') out(['ok' => true]); // spam trap
  if ($name === '') fail('name');
  $file = $_FILES['photo'] ?? null;
  $has = $file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
  if (!$has && $text === '') fail('empty');
  $w = 0; $h = 0;
  if ($has) {
    if ($file['error'] !== UPLOAD_ERR_OK) fail('upload');
    if ($file['size'] > MAX_BYTES) fail('big');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) fail('type');
    [$w, $h] = $info;
    $free = @disk_free_space(data_dir());
    if ($free !== false && $free < MIN_FREE) fail('full', 507);
  }
  $res = with_feed(function (&$db) use ($name, $text, $has, $file, $w, $h) {
    if (!rate_ok($db)) return 'busy';
    if (count($db['items']) >= MAX_ITEMS) return 'full';
    $id = $db['next']++;
    if ($has) {
      $dest = photo_dir() . "/$id.jpg";
      if (!move_uploaded_file($file['tmp_name'], $dest) || filesize($dest) !== (int)$file['size']) { @unlink($dest); return 'storage'; }
    }
    $key = bin2hex(random_bytes(16));
    $it = ['id' => $id, 'name' => $name, 'text' => $text, 'photo' => $has, 'w' => $w, 'h' => $h, 'at' => date('c'), 'kh' => hash('sha256', $key)];
    $db['items'][] = $it;
    $it['key'] = $key;
    return $it;
  });
  if ($res === 'busy') fail('busy', 429);
  if ($res === 'full') fail('full', 507);
  if ($res === 'storage') fail('storage', 507);
  out(['ok' => true, 'item' => pub($res), 'key' => $res['key']]);
}

if ($a === 'del') {
  if ($method !== 'POST') fail('method', 405);
  $org = is_org($_POST['org'] ?? '');
  $kh = hash('sha256', strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string)($_POST['key'] ?? ''))));
  $id = (int)($_POST['id'] ?? 0);
  $gone = with_feed(function (&$db) use ($id, $org, $kh) {
    // Organisers can remove any post; a guest can remove a post made from their own phone.
    foreach ($db['items'] as $i => $it) if ($it['id'] === $id && ($org || (!empty($it['kh']) && hash_equals($it['kh'], $kh)))) { array_splice($db['items'], $i, 1); return true; }
    return false;
  });
  if ($gone) @unlink(photo_dir() . "/$id.jpg");
  wlog('room delete post ' . $id . ' by ' . ($org ? 'admin' : 'guest') . ': ' . ($gone ? 'done' : 'NOT FOUND or not allowed'));
  out(['ok' => $gone]);
}

if ($a === 'check') {
  out(['ok' => is_org($_GET['org'] ?? '')]);
}

fail('unknown', 404);
