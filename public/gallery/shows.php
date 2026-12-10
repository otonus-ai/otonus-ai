<?php
// Otonus Gallery saved slideshows: named sets of photos ("Couples", "Nimal's pick") that everyone who
// unlocked the album can play. Reading needs the album token (as hearts.php); saving needs an organiser
// code of the event named in the album's lock.json "org" (the same codes as that event's admin page).
// GET  shows.php?a=<slug>&t=<token>[&org=CODE]  -> {"shows": [...], "admin": bool}
// POST shows.php?org=CODE {"a","t","op": "save", "show": {"id"?, "name", "ids": [...]}} | {"a","t","op": "del", "id"}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
function reply($d, $c = 200) { http_response_code($c); echo json_encode($d); exit; }

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$in = $post ? (json_decode(file_get_contents('php://input', false, null, 0, 200000), true) ?: []) : $_GET;
$slug = (string)($in['a'] ?? ''); $tok = (string)($in['t'] ?? '');
if (!preg_match('/^[a-z0-9][a-z0-9-]{1,60}$/', $slug) || !preg_match('/^[0-9a-f]{64}$/', $tok)) reply(['error' => 'bad'], 400);
$lock = json_decode((string)@file_get_contents(__DIR__ . "/$slug/lock.json"), true);
if (!is_array($lock) || empty($lock['heart']) || !hash_equals($lock['heart'], hash('sha256', $tok))) reply(['error' => 'locked'], 403);

// organiser check: borrow is_org() from the event's api.php (SURESH's code + helper admin codes)
function admin_ok($lock) {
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
reply(['shows' => $data['shows'], 'admin' => $admin]);
