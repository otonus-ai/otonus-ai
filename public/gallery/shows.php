<?php
// Otonus Gallery saved slideshows: named sets of photos ("Couples", "Nimal's pick") that everyone who
// unlocked the album can play. Reading needs the album token (as hearts.php); saving needs an organiser
// code of the event named in the album's lock.json "org" (the same codes as that event's admin page).
// GET  shows.php?a=<slug>&t=<token>[&org=CODE]  -> {"shows": [...], "admin": bool}
// GET  shows.php?a=<slug>&t=<token>&s=<id>  -> {"link": {...}}   POST {"a","t","op": "link", "show": {name, ids, songs}} -> {"id"}
// POST shows.php?org=CODE {"a","t","op": "save", "show": {"id"?, "name", "ids": [...]}} | {"a","t","op": "del", "id"}
//      | {"a","t","op": "hide"|"unhide", "ids": [...]}: remove photos from the album for everyone / put them back (logged)
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
function reply($d, $c = 200) { http_response_code($c); echo json_encode($d); exit; }

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$in = $post ? (json_decode(file_get_contents('php://input', false, null, 0, 200000), true) ?: []) : $_GET;
// the member token may come in the X-T header (kept out of addresses, which end up in logs) or, for old pages, as t
$slug = (string)($in['a'] ?? ''); $tok = (string)($in['t'] ?? ($_SERVER['HTTP_X_T'] ?? ''));
if (!preg_match('/^[a-z0-9][a-z0-9-]{1,60}$/', $slug) || !preg_match('/^[0-9a-f]{64}$/', $tok)) reply(['error' => 'bad'], 400);
$lock = json_decode((string)@file_get_contents(__DIR__ . "/$slug/lock.json"), true);
if (!is_array($lock) || empty($lock['heart']) || !hash_equals($lock['heart'], hash('sha256', $tok))) reply(['error' => 'locked'], 403);

// organiser check: borrow is_org() from the event's api.php (SURESH's code + helper admin codes)
function admin_ok($lock) {
  // the organiser code may come in an X-Org header (kept out of addresses and logs) instead of ?org=
  if (!isset($_GET['org']) && !empty($_SERVER['HTTP_X_ORG'])) $_GET['org'] = (string)$_SERVER['HTTP_X_ORG'];
  $org = (string)($lock['org'] ?? '');
  if (!isset($_GET['org']) || !preg_match('/^[a-z0-9-]{2,60}$/', $org)) return false;
  $api = dirname(__DIR__) . "/$org/api.php";
  if (!is_file($api)) return false;
  if (!defined('LIB_ONLY')) define('LIB_ONLY', 1);
  require_once $api;
  return function_exists('is_org') && is_org();
}
$admin = admin_ok($lock);
header('Content-Type: application/json; charset=utf-8'); // api.php may set headers too

$root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
$dir = ($root !== '' ? dirname($root) : __DIR__ . '/..') . "/otonus-events-data/gallery-$slug";
if (!is_dir($dir)) @mkdir($dir, 0700, true);
if (!is_dir($dir) || !is_writable($dir)) reply(['error' => 'storage'], 500);

// share links: anyone who unlocked the album can turn their own slideshow into a short link (#s=<id>)
// that opens for anyone else with the album password. Kept apart from the organisers' list.
function clean_ids($v) {
  return array_values(array_unique(array_filter(array_map('strval', is_array($v) ? $v : []), fn($x) => preg_match('/^[a-z0-9][a-z0-9_-]{0,80}$/', $x))));
}
if (isset($in['s']) || ($in['op'] ?? '') === 'link') {
  $fh = fopen("$dir/links.json", 'c+');
  if (!$fh || !flock($fh, LOCK_EX)) reply(['error' => 'storage'], 500);
  $L = json_decode(stream_get_contents($fh), true);
  if (!is_array($L)) $L = ['links' => [], 'ips' => []];
  if (!$post) { flock($fh, LOCK_UN); $x = $L['links'][(string)$in['s']] ?? null; reply($x ? ['link' => $x] : ['error' => 'not found'], $x ? 200 : 404); }
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . $slug); $hour = (int)(time() / 3600);
  $L['ips'] = array_filter($L['ips'] ?? [], fn($v) => ($v['h'] ?? 0) === $hour);
  $n = ($L['ips'][$ip]['n'] ?? 0) + 1;
  $s = is_array($in['show'] ?? null) ? $in['show'] : [];
  $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($s['name'] ?? ''))), 0, 40);
  $ids = clean_ids($s['ids'] ?? []); $songs = array_slice(clean_ids($s['songs'] ?? []), 0, 20);
  if ($n > 60 || $name === '' || !$ids || count($ids) > 3000) { flock($fh, LOCK_UN); reply(['error' => $n > 60 ? 'slow down' : 'bad'], $n > 60 ? 429 : 400); }
  $L['ips'][$ip] = ['h' => $hour, 'n' => $n];
  if (count($L['links']) >= 2000) array_shift($L['links']);
  $id = bin2hex(random_bytes(4));
  $L['links'][$id] = ['name' => $name, 'ids' => $ids, 'songs' => $songs, 't' => time()];
  $json = json_encode($L);
  ftruncate($fh, 0); rewind($fh);
  $ok = fwrite($fh, $json) === strlen($json); fflush($fh); flock($fh, LOCK_UN);
  reply($ok ? ['id' => $id] : ['error' => 'storage'], $ok ? 200 : 500);
}
$fh = fopen("$dir/shows.json", 'c+');
if (!$fh || !flock($fh, LOCK_EX)) reply(['error' => 'storage'], 500);
$data = json_decode(stream_get_contents($fh), true);
if (!is_array($data)) $data = ['shows' => []];

if ($post) {
  if (!$admin) { flock($fh, LOCK_UN); reply(['error' => 'organisers only'], 403); }
  $op = (string)($in['op'] ?? '');
  if ($op === 'save') {
    $s = is_array($in['show'] ?? null) ? $in['show'] : [];
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($s['name'] ?? ''))), 0, 40);
    $ids = array_values(array_unique(array_filter(array_map('strval', is_array($s['ids'] ?? null) ? $s['ids'] : []),
      fn($x) => preg_match('/^[a-z0-9][a-z0-9_-]{0,80}$/', $x))));
    if ($name === '' || !$ids || count($ids) > 3000) { flock($fh, LOCK_UN); reply(['error' => 'Give it a name and pick some photos'], 400); }
    $id = preg_match('/^[a-z0-9]{6,20}$/', (string)($s['id'] ?? '')) ? $s['id'] : bin2hex(random_bytes(5));
    $found = false;
    foreach ($data['shows'] as &$x) if ($x['id'] === $id) { $x = ['id' => $id, 'name' => $name, 'ids' => $ids, 't' => time()]; $found = true; }
    unset($x);
    if (!$found) {
      if (count($data['shows']) >= 12) { flock($fh, LOCK_UN); reply(['error' => 'At most 12 slideshows'], 400); }
      $data['shows'][] = ['id' => $id, 'name' => $name, 'ids' => $ids, 't' => time()];
    }
  } elseif ($op === 'hide' || $op === 'unhide') {
    // remove a photo from the album for everyone (or put it back); originals are never touched, every change is logged
    $ids = array_slice(clean_ids($in['ids'] ?? []), 0, 200);
    if (!$ids) { flock($fh, LOCK_UN); reply(['error' => 'bad'], 400); }
    $h = $data['hidden'] ?? [];
    $h = $op === 'hide' ? array_values(array_unique(array_merge($h, $ids))) : array_values(array_diff($h, $ids));
    if (count($h) > 5000) { flock($fh, LOCK_UN); reply(['error' => 'too many'], 400); }
    $data['hidden'] = $h;
    $data['hidden_log'][] = ['op' => $op, 'ids' => $ids, 't' => time(), 'by' => substr(hash('sha256', (string)($_GET['org'] ?? '')), 0, 8)];
    if (count($data['hidden_log']) > 5000) $data['hidden_log'] = array_slice($data['hidden_log'], -5000);
  } elseif ($op === 'del') {
    $id = (string)($in['id'] ?? '');
    $data['shows'] = array_values(array_filter($data['shows'], fn($x) => $x['id'] !== $id));
  } else { flock($fh, LOCK_UN); reply(['error' => 'bad'], 400); }
  $json = json_encode($data);
  ftruncate($fh, 0); rewind($fh);
  if (fwrite($fh, $json) !== strlen($json)) { flock($fh, LOCK_UN); reply(['error' => 'storage'], 500); }
  fflush($fh);
}
flock($fh, LOCK_UN); fclose($fh);
reply(['shows' => $data['shows'], 'admin' => $admin, 'hidden' => $data['hidden'] ?? []]);
