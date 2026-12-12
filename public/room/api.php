<?php
// Otonus private event room (Claude + ChatGPT joint pilot, hub issue #2).
// One private, chat-style room: invite link -> name -> own session; messages, photos, videos;
// chronological big-screen slideshow; organiser invites, moderation, export, backup.
//
// Where things live (nothing here is in the repo once the room runs):
//   ~/otonus-events-data/room-<ROOM>/room.sqlite   database (WAL), snapshots in snap/, upload parts in up/
//   public_html/room/m/                            media files, random names, guarded by .htaccess cookie rule
//   public_html/room/m/head.json                   tiny "something changed" marker phones poll (served by the web server)
// The site updater only removes files it copied itself, so m/ is never touched by deploys.
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

const ROOM = 'hx26';
const TITLE = 'Hitachi Tamil Christmas 2026';
const ADMIN_HASH = '723432bd5a455e9237d3569c835e8d27d27576c2eacabaf7f92e54803e33e53c'; // sha256 of SURESH's organiser code
const CHUNK = 2097152;                 // 2 MB upload parts
const MAX_PHOTO = 8000000;             // after the phone shrinks it (normally < 1 MB)
const MAX_VIDEO = 157286400;           // 150 MB
const MAX_VIDEO_SECONDS = 180;
const MIN_FREE = 500000000;            // refuse uploads when less than ~500 MB would be left
const MAX_TEXT = 1000;
const SNAP_EVERY = 50;                 // database snapshot every 50 changes, keep 12
const COOKIE = 'rm_' . ROOM;

// Any unexpected error (for example the database staying busy) answers in JSON so phones retry.
set_exception_handler(function ($e) {
  error_log('room: ' . $e->getMessage());
  if (!headers_sent()) { http_response_code(503); header('Content-Type: application/json'); header('Retry-After: 2'); }
  echo json_encode(['ok' => false, 'error' => 'busy']);
});

// ---------- basics ----------
function out($d, $code = 200) {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
function fail($msg, $code = 400) { out(['ok' => false, 'error' => $msg], $code); }
function rnd($bytes = 16) { return bin2hex(random_bytes($bytes)); }
function h($s) { return hash('sha256', (string)$s); }
function clean($s, $max) {
  $s = str_replace("\r", '', (string)$s);
  $s = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $s) ?? '';
  $s = preg_replace("/\n{3,}/", "\n\n", $s);
  return mb_substr(trim(preg_replace('/[ \t]+/u', ' ', $s)), 0, $max);
}
function hdr($name) { $k = 'HTTP_' . strtoupper(str_replace('-', '_', $name)); return $_SERVER[$k] ?? ''; }
function now() { return time(); }

function data_dir() {
  static $dir = null;
  if ($dir) return $dir;
  $env = getenv('ROOM_DATA_DIR');
  if ($env) $d = $env;
  else {
    $root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    $d = ($root !== '' ? dirname($root) : dirname(__DIR__, 2)) . '/otonus-events-data/room-' . ROOM;
  }
  foreach (['', '/snap', '/up', '/removed'] as $sub) if (!is_dir($d . $sub)) @mkdir($d . $sub, 0700, true);
  if (!is_dir($d) || !is_writable($d)) fail('storage', 500);
  return $dir = $d;
}
function media_dir() { $d = __DIR__ . '/m'; if (!is_dir($d)) @mkdir($d, 0755, true); return $d; }

function db() {
  static $db = null;
  if ($db) return $db;
  $db = new PDO('sqlite:' . data_dir() . '/room.sqlite', null, null, [PDO::ATTR_TIMEOUT => 15, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $db->exec('PRAGMA busy_timeout=8000; PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL; PRAGMA foreign_keys=ON;');
  $db->exec("CREATE TABLE IF NOT EXISTS meta(k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS invites(id INTEGER PRIMARY KEY, label TEXT, tok_hash TEXT UNIQUE, created INT, revoked INT DEFAULT 0, uses INT DEFAULT 0);
    CREATE TABLE IF NOT EXISTS guests(id INTEGER PRIMARY KEY, name TEXT, sess_hash TEXT UNIQUE, invite_id INT, created INT, last_seen INT, removed INT DEFAULT 0);
    CREATE TABLE IF NOT EXISTS items(id INTEGER PRIMARY KEY, guest_id INT, name TEXT, kind TEXT, text TEXT, file TEXT, thumb TEXT, mime TEXT,
      w INT DEFAULT 0, h INT DEFAULT 0, dur REAL DEFAULT 0, size INT DEFAULT 0, sha256 TEXT, at INT, hidden INT DEFAULT 0, v INT);
    CREATE INDEX IF NOT EXISTS items_v ON items(v);
    CREATE TABLE IF NOT EXISTS uploads(uid TEXT PRIMARY KEY, guest_id INT, kind TEXT, mime TEXT, ext TEXT, size INT, parts INT, part_sha TEXT,
      w INT, h INT, dur REAL, created INT, done INT DEFAULT 0);
    CREATE TABLE IF NOT EXISTS rl(k TEXT PRIMARY KEY, n INT, since INT);");
  return $db;
}
// Read one row and release the statement at once: an open statement keeps a read snapshot,
// which makes a later write fail with 'database is locked' instead of waiting.
function row1($s) { $r = $s->fetch(); $s->closeCursor(); return $r; }
function col1($s) { $r = $s->fetchColumn(); $s->closeCursor(); return $r; }
// Writers take the write lock up front (BEGIN IMMEDIATE) so busy_timeout queues them instead of failing.
function begin() { db()->exec('BEGIN IMMEDIATE'); }
function meta($k, $def = null) { $s = db()->prepare('SELECT v FROM meta WHERE k=?'); $s->execute([$k]); $v = col1($s); return $v === false ? $def : $v; }
function set_meta($k, $v) { db()->prepare('INSERT INTO meta(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$k, (string)$v]); }

// Every change bumps the room version; head.json tells phones to fetch changes.
function bump() {
  $v = (int)meta('v', 0) + 1;
  set_meta('v', $v);
  return $v;
}
function after_change($v) {
  write_head($v);
  if ($v % SNAP_EVERY === 0) snapshot($v);
}
function write_head($v) {
  $f = media_dir() . '/head.json';
  $tmp = $f . '.' . rnd(4);
  file_put_contents($tmp, json_encode(['v' => (int)$v]));
  rename($tmp, $f);
}
function snapshot($v) {
  $dir = data_dir() . '/snap';
  try { db()->exec("VACUUM INTO " . db()->quote("$dir/room-" . str_pad($v, 7, '0', STR_PAD_LEFT) . '.sqlite')); } catch (Throwable $e) { return; }
  $all = glob("$dir/room-*.sqlite"); sort($all);
  foreach (array_slice($all, 0, max(0, count($all) - 12)) as $old) @unlink($old);
}

// ---------- media protection ----------
// Media are plain files served by the web server (fast, and video seeking works), but only to a
// browser holding the room's media cookie. The rule lives in m/.htaccess and the key can be rotated.
function media_key() {
  $k = meta('media_key');
  if (!$k) { $k = rnd(24); set_meta('media_key', $k); }
  $ht = media_dir() . '/.htaccess';
  $want = "# Written by api.php. Media need the room cookie.\nOptions -Indexes\n"
    . "<FilesMatch \"\\.(php[0-9]?|phtml|phar|pl|py|cgi|sh|htaccess)$\">\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n</FilesMatch>\n"
    . "RewriteEngine On\nRewriteCond %{HTTP_COOKIE} !(^|;\\s*)" . COOKIE . "=$k(;|$)\nRewriteRule ^ - [F]\n"
    . "<IfModule mod_headers.c>\n  Header set Cache-Control \"private, max-age=604800\"\n  Header set X-Robots-Tag \"noindex\"\n  <Files head.json>\n    Header set Cache-Control \"no-cache\"\n  </Files>\n</IfModule>\n";
  if (!is_file($ht) || file_get_contents($ht) !== $want) {
    $tmp = "$ht." . rnd(4); file_put_contents($tmp, $want); rename($tmp, $ht);
  }
  return $k;
}
function give_cookie() {
  $k = media_key();
  if (($_COOKIE[COOKIE] ?? '') === $k) return;
  $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  setcookie(COOKIE, $k, ['expires' => time() + 86400 * 60, 'path' => dirname($_SERVER['SCRIPT_NAME'] ?? '/room/api.php') . '/m/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
}

// ---------- who is calling ----------
function is_org() {
  $given = strtolower(preg_replace('/[^a-fA-F0-9]/', '', hdr('X-Org') ?: ($_POST['org'] ?? '')));
  return strlen($given) >= 24 && hash_equals(getenv('ROOM_TEST_ADMIN_HASH') ?: ADMIN_HASH, h($given));
}
function need_org() { if (!is_org()) fail('org', 401); }
function guest() {
  static $g = false;
  if ($g !== false) return $g;
  $tok = hdr('X-Session');
  $g = null;
  if (strlen($tok) === 64 && ctype_xdigit($tok)) {
    $s = db()->prepare('SELECT g.*, i.revoked AS inv_revoked FROM guests g LEFT JOIN invites i ON i.id=g.invite_id WHERE g.sess_hash=?');
    $s->execute([h($tok)]);
    $row = row1($s);
    if ($row && !$row['removed'] && !($row['inv_revoked'] == 2)) $g = $row;
  }
  return $g;
}
function need_guest() {
  $g = guest();
  if (!$g) fail('session', 401);
  if (now() - (int)$g['last_seen'] > 120) db()->prepare('UPDATE guests SET last_seen=? WHERE id=?')->execute([now(), $g['id']]);
  give_cookie();
  return $g;
}
// Simple fixed-window limits. The hall shares one Wi-Fi address, so per-address limits are generous.
function limit($key, $max, $window) {
  $k = h($key . ROOM); $t = now();
  $s = db()->prepare('SELECT n, since FROM rl WHERE k=?'); $s->execute([$k]); $r = row1($s);
  if (!$r || $r['since'] < $t - $window) { db()->prepare('INSERT INTO rl(k,n,since) VALUES(?,1,?) ON CONFLICT(k) DO UPDATE SET n=1, since=excluded.since')->execute([$k, $t]); return; }
  if ($r['n'] >= $max) fail('busy', 429);
  db()->prepare('UPDATE rl SET n=n+1 WHERE k=?')->execute([$k]);
}
function ip() { return $_SERVER['REMOTE_ADDR'] ?? ''; }

function pub($it) {
  if ($it['hidden']) return ['id' => (int)$it['id'], 'gone' => true, 'v' => (int)$it['v']];
  $o = ['id' => (int)$it['id'], 'name' => $it['name'], 'kind' => $it['kind'], 'text' => $it['text'], 'at' => (int)$it['at'], 'v' => (int)$it['v'], 'gid' => (int)$it['guest_id']];
  if ($it['file']) { $o['src'] = 'm/' . $it['file']; $o['thumb'] = $it['thumb'] ? 'm/' . $it['thumb'] : ''; $o['w'] = (int)$it['w']; $o['h'] = (int)$it['h']; $o['mime'] = $it['mime']; }
  if ($it['kind'] === 'video') $o['dur'] = (float)$it['dur'];
  return $o;
}
function body() {
  static $b = null;
  if ($b !== null) return $b;
  $raw = file_get_contents('php://input');
  $b = json_decode($raw, true);
  if (!is_array($b)) $b = $_POST;
  return $b;
}
function post_only() { if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405); }

$a = $_GET['a'] ?? '';

// Upload parts nobody finished are cleared after a day (runs now and then).
if (mt_rand(1, 200) === 1) {
  $s = db()->prepare('SELECT uid FROM uploads WHERE done=0 AND created<?'); $s->execute([now() - 86400]);
  foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $uid) { foreach (glob(data_dir() . "/up/$uid/*") as $f) @unlink($f); @rmdir(data_dir() . "/up/$uid"); }
}

// ---------- guests ----------
if ($a === 'join') {
  post_only();
  $b = body();
  limit('join' . ip(), 800, 3600);
  $tok = strtolower((string)($b['invite'] ?? ''));
  $name = clean($b['name'] ?? '', 60);
  if (!preg_match('/^[a-f0-9]{32}$/', $tok)) fail('invite', 403);
  $s = db()->prepare('SELECT * FROM invites WHERE tok_hash=?'); $s->execute([h($tok)]); $inv = row1($s);
  if (!$inv || $inv['revoked']) fail('invite', 403);
  if ($name === '') fail('name');
  $sess = rnd(32);
  begin();
  db()->prepare('INSERT INTO guests(name, sess_hash, invite_id, created, last_seen) VALUES(?,?,?,?,?)')->execute([$name, h($sess), $inv['id'], now(), now()]);
  $gid = (int)db()->lastInsertId();
  db()->prepare('UPDATE invites SET uses=uses+1 WHERE id=?')->execute([$inv['id']]);
  db()->exec('COMMIT');
  give_cookie();
  out(['ok' => true, 'session' => $sess, 'me' => ['id' => $gid, 'name' => $name], 'title' => TITLE]);
}

if ($a === 'me') {
  $g = need_guest();
  out(['ok' => true, 'me' => ['id' => (int)$g['id'], 'name' => $g['name']], 'title' => TITLE, 'v' => (int)meta('v', 0)]);
}

if ($a === 'rename') {
  post_only();
  $g = need_guest();
  $name = clean(body()['name'] ?? '', 60);
  if ($name === '') fail('name');
  db()->prepare('UPDATE guests SET name=? WHERE id=?')->execute([$name, $g['id']]);
  out(['ok' => true, 'me' => ['id' => (int)$g['id'], 'name' => $name]]);
}

// Changes since version `since` (items added, hidden or restored). Pages of 400.
if ($a === 'feed') {
  $g = need_guest();
  $since = max(0, (int)($_GET['since'] ?? 0));
  $s = db()->prepare('SELECT * FROM items WHERE v>? ORDER BY v LIMIT 401');
  $s->execute([$since]);
  $rows = $s->fetchAll();
  $more = count($rows) > 400;
  if ($more) array_pop($rows);
  $v = $rows ? (int)end($rows)['v'] : max($since, 0);
  if (!$more) $v = max($v, (int)meta('v', 0));
  out(['ok' => true, 'items' => array_map('pub', $rows), 'v' => $v, 'more' => $more]);
}

if ($a === 'msg') {
  post_only();
  $g = need_guest();
  limit('msg' . $g['id'], 240, 3600);
  $text = clean(body()['text'] ?? '', MAX_TEXT);
  if ($text === '') fail('empty');
  begin();
  $v = bump();
  db()->prepare('INSERT INTO items(guest_id,name,kind,text,at,v) VALUES(?,?,?,?,?,?)')->execute([$g['id'], $g['name'], 'text', $text, now(), $v]);
  $id = (int)db()->lastInsertId();
  db()->exec('COMMIT');
  after_change($v);
  $s = db()->prepare('SELECT * FROM items WHERE id=?'); $s->execute([$id]);
  out(['ok' => true, 'item' => pub(row1($s))]);
}

// ---------- uploads: init -> parts (each checked by SHA-256) -> done (whole file checked) ----------
const KINDS = [
  'image/jpeg' => ['photo', 'jpg'],
  'video/mp4' => ['video', 'mp4'], 'video/quicktime' => ['video', 'mov'], 'video/webm' => ['video', 'webm'], 'video/3gpp' => ['video', '3gp'],
];
function upload_row($uid, $g) {
  if (!preg_match('/^[a-f0-9]{32}$/', (string)$uid)) fail('upload', 404);
  $s = db()->prepare('SELECT * FROM uploads WHERE uid=? AND guest_id=?'); $s->execute([$uid, $g['id']]); $u = row1($s);
  if (!$u) fail('upload', 404);
  return $u;
}
function parts_have($u) {
  $have = [];
  for ($i = 0; $i < $u['parts']; $i++) if (is_file(data_dir() . "/up/{$u['uid']}/$i.part")) $have[] = $i;
  return $have;
}

if ($a === 'up_init') {
  post_only();
  $g = need_guest();
  limit('up' . $g['id'], 150, 3600);
  $b = body();
  $mime = strtolower((string)($b['mime'] ?? ''));
  if (!isset(KINDS[$mime])) fail('type');
  [$kind, $ext] = KINDS[$mime];
  $size = (int)($b['size'] ?? 0);
  $dur = (float)($b['dur'] ?? 0);
  if ($size < 1) fail('size');
  if ($kind === 'photo' && $size > MAX_PHOTO) fail('big');
  if ($kind === 'video' && $size > MAX_VIDEO) fail('big');
  if ($kind === 'video' && $dur > MAX_VIDEO_SECONDS + 1) fail('long');
  $parts = (int)ceil($size / CHUNK);
  $ps = $b['part_sha'] ?? [];
  if (!is_array($ps) || count($ps) !== $parts) fail('parts');
  foreach ($ps as $p) if (!preg_match('/^[a-f0-9]{64}$/', (string)$p)) fail('parts');
  $free = @disk_free_space(data_dir());
  if ($free !== false && $free - 2 * $size < MIN_FREE) fail('full', 507);
  $uid = rnd(16);
  @mkdir(data_dir() . "/up/$uid", 0700, true);
  db()->prepare('INSERT INTO uploads(uid,guest_id,kind,mime,ext,size,parts,part_sha,w,h,dur,created) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([$uid, $g['id'], $kind, $mime, $ext, $size, $parts, implode(',', $ps), (int)($b['w'] ?? 0), (int)($b['h'] ?? 0), $dur, now()]);
  out(['ok' => true, 'uid' => $uid, 'chunk' => CHUNK, 'parts' => $parts]);
}

if ($a === 'up_status') {
  $g = need_guest();
  $u = upload_row($_GET['uid'] ?? '', $g);
  out(['ok' => true, 'have' => parts_have($u), 'parts' => (int)$u['parts'], 'done' => (int)$u['done']]);
}

if ($a === 'up_part') {
  post_only();
  $g = need_guest();
  $u = upload_row($_GET['uid'] ?? '', $g);
  if ($u['done']) out(['ok' => true, 'dup' => true]);
  $i = (int)($_GET['i'] ?? -1);
  if ($i < 0 || $i >= $u['parts']) fail('part');
  $want = $i < $u['parts'] - 1 ? CHUNK : $u['size'] - CHUNK * ($u['parts'] - 1);
  $data = file_get_contents('php://input', false, null, 0, CHUNK + 1);
  if ($data === false || strlen($data) !== (int)$want) fail('part_size', 422);
  $sha = explode(',', $u['part_sha'])[$i];
  if (!hash_equals($sha, hash('sha256', $data))) fail('part_hash', 422);
  $dir = data_dir() . "/up/{$u['uid']}";
  $tmp = "$dir/$i." . rnd(4);
  if (file_put_contents($tmp, $data) !== strlen($data)) { @unlink($tmp); fail('storage', 507); }
  rename($tmp, "$dir/$i.part");
  out(['ok' => true, 'i' => $i]);
}

if ($a === 'up_done') {
  post_only();
  $g = need_guest();
  $u = upload_row($_GET['uid'] ?? '', $g);
  if ($u['done']) { $s = db()->prepare('SELECT * FROM items WHERE id=?'); $s->execute([$u['done']]); out(['ok' => true, 'item' => pub(row1($s))]); }
  $have = parts_have($u);
  if (count($have) !== (int)$u['parts']) out(['ok' => false, 'error' => 'missing', 'have' => $have], 409);
  $dir = data_dir() . "/up/{$u['uid']}";
  $name = rnd(16);
  $file = $u['kind'] . "-$name." . $u['ext'];
  $dest = media_dir() . "/$file";
  $tmp = "$dest.tmp";
  $o = fopen($tmp, 'wb');
  $full = hash_init('sha256');
  $ps = explode(',', $u['part_sha']);
  for ($i = 0; $i < $u['parts']; $i++) {
    $d = file_get_contents("$dir/$i.part");
    if (!hash_equals($ps[$i], hash('sha256', $d))) { fclose($o); @unlink($tmp); @unlink("$dir/$i.part"); out(['ok' => false, 'error' => 'part_hash', 'have' => parts_have($u)], 409); }
    hash_update($full, $d); fwrite($o, $d);
  }
  fclose($o);
  if (filesize($tmp) !== (int)$u['size']) { @unlink($tmp); fail('size', 409); }
  $w = (int)$u['w']; $h = (int)$u['h'];
  if ($u['kind'] === 'photo') {
    $info = @getimagesize($tmp);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) { @unlink($tmp); fail('type'); }
    [$w, $h] = $info;
  }
  // Thumbnail (made on the phone), optional.
  $thumb = '';
  $tf = $_FILES['thumb'] ?? null;
  if ($tf && ($tf['error'] ?? 1) === UPLOAD_ERR_OK && $tf['size'] < 400000) {
    $ti = @getimagesize($tf['tmp_name']);
    if ($ti && $ti[2] === IMAGETYPE_JPEG) { $thumb = "t-$name.jpg"; if (!move_uploaded_file($tf['tmp_name'], media_dir() . "/$thumb")) $thumb = ''; }
  }
  rename($tmp, $dest);
  media_key();
  $text = clean($_POST['text'] ?? '', MAX_TEXT);
  begin();
  $v = bump();
  db()->prepare('INSERT INTO items(guest_id,name,kind,text,file,thumb,mime,w,h,dur,size,sha256,at,v) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([$g['id'], $g['name'], $u['kind'], $text, $file, $thumb, $u['mime'], $w, $h, (float)$u['dur'], (int)$u['size'], hash_final($full), now(), $v]);
  $id = (int)db()->lastInsertId();
  db()->prepare('UPDATE uploads SET done=? WHERE uid=?')->execute([$id, $u['uid']]);
  db()->exec('COMMIT');
  foreach (glob("$dir/*") as $f) @unlink($f);
  @rmdir($dir);
  after_change($v);
  $s = db()->prepare('SELECT * FROM items WHERE id=?'); $s->execute([$id]);
  out(['ok' => true, 'item' => pub(row1($s))]);
}

// ---------- organiser ----------
if ($a === 'org_check') { $ok = is_org(); if ($ok) give_cookie(); out(['ok' => $ok]); }

if ($a === 'health') {
  need_org();
  $ini = fn($k) => ini_get($k);
  out(['ok' => true, 'php' => PHP_VERSION, 'sqlite' => db()->query('select sqlite_version()')->fetchColumn(),
    'journal' => db()->query('PRAGMA journal_mode')->fetchColumn(),
    'upload_max_filesize' => $ini('upload_max_filesize'), 'post_max_size' => $ini('post_max_size'), 'memory_limit' => $ini('memory_limit'),
    'max_execution_time' => $ini('max_execution_time'), 'free_gb' => round(@disk_free_space(data_dir()) / 1e9, 2),
    'media_dir_writable' => is_writable(media_dir()), 'data_dir_outside_web' => strpos(realpath(data_dir()), realpath($_SERVER['DOCUMENT_ROOT'] ?? '/nonexistent') ?: '/nonexistent') !== 0,
    'media_test' => 'm/probe.txt', 'v' => (int)meta('v', 0)]);
}
// Writes m/probe.txt so the organiser page can check that the web server really refuses it without the cookie.
if ($a === 'probe') {
  need_org(); media_key();
  file_put_contents(media_dir() . '/probe.txt', 'probe');
  write_head((int)meta('v', 0));
  out(['ok' => true]);
}

if ($a === 'inv_list') {
  need_org();
  out(['ok' => true, 'invites' => db()->query('SELECT id,label,created,revoked,uses FROM invites ORDER BY id')->fetchAll()]);
}
if ($a === 'inv_new') {
  post_only(); need_org();
  $label = clean(body()['label'] ?? '', 60) ?: 'Invite';
  $tok = rnd(16);
  db()->prepare('INSERT INTO invites(label,tok_hash,created) VALUES(?,?,?)')->execute([$label, h($tok), now()]);
  out(['ok' => true, 'id' => (int)db()->lastInsertId(), 'token' => $tok]);
}
// revoked: 1 = no new joins; 2 = no new joins and everyone who joined with it is locked out.
if ($a === 'inv_revoke') {
  post_only(); need_org();
  $b = body();
  $mode = !empty($b['end_sessions']) ? 2 : 1;
  db()->prepare('UPDATE invites SET revoked=? WHERE id=?')->execute([$mode, (int)($b['id'] ?? 0)]);
  if ($mode === 2) rotate_key();
  out(['ok' => true]);
}
function rotate_key() { set_meta('media_key', rnd(24)); media_key(); }

if ($a === 'guests') {
  need_org();
  out(['ok' => true, 'guests' => db()->query('SELECT g.id,g.name,g.created,g.last_seen,g.removed,i.label AS invite,(SELECT count(*) FROM items WHERE guest_id=g.id) AS posts FROM guests g LEFT JOIN invites i ON i.id=g.invite_id ORDER BY g.id')->fetchAll()]);
}
if ($a === 'guest_remove') {
  post_only(); need_org();
  $b = body();
  db()->prepare('UPDATE guests SET removed=? WHERE id=?')->execute([empty($b['undo']) ? 1 : 0, (int)($b['id'] ?? 0)]);
  if (empty($b['undo'])) rotate_key();
  out(['ok' => true]);
}
// Hide never deletes: the file moves out of the web folder into removed/, and can be restored.
if ($a === 'item_hide') {
  post_only(); need_org();
  $b = body();
  $id = (int)($b['id'] ?? 0); $hide = empty($b['undo']) ? 1 : 0;
  $s = db()->prepare('SELECT * FROM items WHERE id=?'); $s->execute([$id]); $it = row1($s);
  if (!$it) fail('item', 404);
  foreach (array_filter([$it['file'], $it['thumb']]) as $f) {
    $pub = media_dir() . "/$f"; $priv = data_dir() . "/removed/$f";
    if ($hide && is_file($pub)) rename($pub, $priv);
    if (!$hide && is_file($priv)) rename($priv, $pub);
  }
  begin();
  $v = bump();
  db()->prepare('UPDATE items SET hidden=?, v=? WHERE id=?')->execute([$hide, $v, $id]);
  db()->exec('COMMIT');
  after_change($v);
  out(['ok' => true]);
}
if ($a === 'org_feed') {
  need_org();
  $rows = db()->query('SELECT * FROM items ORDER BY id')->fetchAll();
  out(['ok' => true, 'items' => array_map(function ($it) { $p = pub(array_merge($it, ['hidden' => 0])); $p['hidden'] = (int)$it['hidden']; return $p; }, $rows)]);
}

// Export: everything needed to back up or rebuild the room. Also used by the Google Drive backup script,
// which signs in with a separate export key (organiser makes it; only its hash is kept).
function need_export() {
  if (is_org()) return;
  $k = strtolower(preg_replace('/[^a-fA-F0-9]/', '', hdr('X-Export-Key')));
  $want = meta('export_hash');
  if (strlen($k) === 48 && $want && hash_equals($want, h($k))) return;
  fail('export', 401);
}
if ($a === 'export_key') {
  post_only(); need_org();
  $k = rnd(24); set_meta('export_hash', h($k));
  out(['ok' => true, 'key' => $k]);
}
if ($a === 'export') {
  need_export();
  $rows = db()->query('SELECT i.*, g.name AS guest FROM items i LEFT JOIN guests g ON g.id=i.guest_id ORDER BY i.id')->fetchAll();
  $items = array_map(fn($r) => ['id' => (int)$r['id'], 'at' => gmdate('c', $r['at']), 'name' => $r['name'], 'kind' => $r['kind'], 'text' => $r['text'],
    'file' => $r['file'], 'thumb' => $r['thumb'], 'mime' => $r['mime'], 'size' => (int)$r['size'], 'sha256' => $r['sha256'],
    'w' => (int)$r['w'], 'h' => (int)$r['h'], 'dur' => (float)$r['dur'], 'hidden' => (int)$r['hidden']], $rows);
  if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="room-' . ROOM . '-' . gmdate('Ymd-His') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['id', 'time (UTC)', 'name', 'kind', 'text', 'file', 'size', 'sha256', 'hidden']);
    foreach ($items as $r) fputcsv($o, [$r['id'], $r['at'], $r['name'], $r['kind'], $r['text'], $r['file'], $r['size'], $r['sha256'], $r['hidden']]);
    exit;
  }
  out(['ok' => true, 'room' => ROOM, 'title' => TITLE, 'exported' => gmdate('c'), 'v' => (int)meta('v', 0), 'items' => $items]);
}
// One file for the backup, with byte ranges so large videos can be fetched in parts.
if ($a === 'file') {
  need_export();
  $f = basename((string)($_GET['f'] ?? ''));
  if (!preg_match('/^(photo|video|t)-[a-f0-9]{32}\.(jpg|mp4|mov|webm|3gp)$/', $f)) fail('file', 404);
  $path = is_file(media_dir() . "/$f") ? media_dir() . "/$f" : data_dir() . "/removed/$f";
  if (!is_file($path)) fail('file', 404);
  $size = filesize($path); $start = 0; $end = $size - 1;
  if (preg_match('/bytes=(\d+)-(\d*)/', $_SERVER['HTTP_RANGE'] ?? '', $m)) {
    $start = (int)$m[1]; $end = $m[2] !== '' ? min((int)$m[2], $size - 1) : $size - 1;
    if ($start > $end) { http_response_code(416); exit; }
    http_response_code(206); header("Content-Range: bytes $start-$end/$size");
  }
  header('Content-Type: application/octet-stream'); header('Content-Length: ' . ($end - $start + 1)); header('Accept-Ranges: bytes');
  $fh = fopen($path, 'rb'); fseek($fh, $start); $left = $end - $start + 1;
  while ($left > 0 && !feof($fh)) { $chunk = fread($fh, min(1048576, $left)); echo $chunk; $left -= strlen($chunk); }
  exit;
}
// Database snapshot download (organiser), for recovery.
if ($a === 'db_snapshot') {
  need_org();
  $tmp = data_dir() . '/snap/manual-' . gmdate('Ymd-His') . '.sqlite';
  db()->exec('VACUUM INTO ' . db()->quote($tmp));
  header('Content-Type: application/octet-stream');
  header('Content-Disposition: attachment; filename="' . basename($tmp) . '"');
  header('Content-Length: ' . filesize($tmp));
  readfile($tmp); exit;
}

fail('unknown', 404);
