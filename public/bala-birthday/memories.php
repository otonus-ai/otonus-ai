<?php
// Otonus Events: memory wall for one party page (photos, messages, hearts).
// Loaded by api.php on every request; only actions that start with "m_" are handled here.
// Photos and posts are kept next to the guest list, outside public_html.
// Guests need the album key (in the Memories link, and given at door check-in).
// The wall stays closed until the organiser opens it or presses SURPRISE! on the desk.
if (!defined('SLUG')) { http_response_code(404); exit; }

const MEM_MAX_POSTS = 3000;
const MEM_MAX_PHOTOS = 4000;
const MEM_STATES = ['auto', 'open', 'archive', 'off'];

function mem_dir() {
  $d = data_dir() . '/memories';
  if (!is_dir($d)) @mkdir($d, 0700, true);
  if (!is_dir("$d/p")) @mkdir("$d/p", 0700, true);
  return $d;
}
function with_mem(callable $fn) {
  $dir = mem_dir();
  $lock = fopen("$dir/mem.lock", 'c');
  flock($lock, LOCK_EX);
  $m = is_file("$dir/mem.json") ? json_decode(file_get_contents("$dir/mem.json"), true) : null;
  if (!is_array($m) && is_file("$dir/mem.bak")) $m = json_decode(file_get_contents("$dir/mem.bak"), true);
  if (!is_array($m)) $m = [];
  $before = json_encode($m);
  $m += ['key' => '', 'state' => 'auto', 'posts' => [], 'rev' => 1, 'rl' => []];
  if ($m['key'] === '') $m['key'] = substr(bin2hex(random_bytes(8)), 0, 10);
  $result = $fn($m);
  if (json_encode($m) !== $before) {
    // Never replace the good file with a half-written one (a full disk used to wipe the whole bank index).
    $j = json_encode($m, JSON_INVALID_UTF8_SUBSTITUTE);
    if ($j === false || file_put_contents("$dir/mem.tmp", $j) !== strlen($j)) { flock($lock, LOCK_UN); fail('storage', 507); }
    if (is_file("$dir/mem.json") && filesize("$dir/mem.json") > 2) @copy("$dir/mem.json", "$dir/mem.bak");
    rename("$dir/mem.tmp", "$dir/mem.json");
  }
  flock($lock, LOCK_UN);
  return $result;
}
function mem_key() { return with_mem(function (&$m) { return $m['key']; }); }
function party_mode() {
  $f = data_dir() . '/db.json';
  $db = is_file($f) ? json_decode(file_get_contents($f), true) : [];
  return $db['mode'] ?? 'ready';
}
// Once the party day is over the wall opens by itself, even if nobody pressed SURPRISE!.
function party_over() {
  $f = data_dir() . '/db.json';
  $db = is_file($f) ? json_decode(file_get_contents($f), true) : [];
  $d = (string)($db['settings']['date'] ?? '');
  $ts = $d !== '' ? strtotime($d) : false;
  $d = $ts ? date('Y-m-d', $ts) : '2026-12-06'; // the party date, unless Setup changed it
  $tz = new DateTimeZone('America/Toronto');
  return (new DateTime('now', $tz))->format('Y-m-d') > $d;
}
// What guests see: closed (not yet), open (can post) or archive (view only).
function mem_view_state($m) {
  if ($m['state'] === 'open') return 'open';
  if ($m['state'] === 'archive') return 'archive';
  if ($m['state'] === 'auto' && (party_mode() === 'boom' || party_over())) return 'open';
  if (party_over()) return 'archive'; // after the party, everyone with the link can at least look (SURESH's call)
  return 'closed';
}
function mem_key_ok($m, $k) { return is_string($k) && $k !== '' && hash_equals($m['key'], $k); }
function mem_rate_ok(&$m, $cost = 1) {
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . SLUG . 'mem');
  $now = time();
  foreach ($m['rl'] as $k => $r) if ($r[1] < $now - 3600) unset($m['rl'][$k]);
  $r = $m['rl'][$ip] ?? [0, $now];
  if ($r[0] + $cost > 4000) return false; // a whole hall can share one Wi-Fi address
  $m['rl'][$ip] = [$r[0] + $cost, $r[1]];
  return true;
}
function mem_public($p, $org = false) {
  $o = ['id' => $p['id'], 'name' => $p['name'], 'text' => $p['text'], 'ph' => $p['ph'], 't' => $p['t'], 'h' => $p['h']];
  if ($org) $o['hidden'] = !empty($p['hidden']);
  return $o;
}
function mem_find(&$m, $id) { foreach ($m['posts'] as $i => $p) if ($p['id'] === $id) return $i; return -1; }
function mem_photo_count($m) { $n = 0; foreach ($m['posts'] as $p) $n += count($p['ph']); return $n; }
function mem_rm_files($p) {
  foreach ($p['ph'] as $pid) { @unlink(mem_dir() . "/p/$pid.jpg"); @unlink(mem_dir() . "/p/{$pid}_t.jpg"); }
}
function mem_org_view($m) {
  return ['ok' => true, 'key' => $m['key'], 'state' => $m['state'], 'view' => mem_view_state($m), 'rev' => $m['rev'],
    'photos' => mem_photo_count($m), 'posts' => array_map(function ($p) { return mem_public($p, true); }, array_reverse($m['posts']))];
}
function mem_clean_text($s, $max) {
  $s = str_replace(["\r\n", "\r"], "\n", (string)$s);
  $s = preg_replace('/[^\P{C}\n]/u', '', $s);
  $s = preg_replace("/\n{3,}/", "\n\n", trim($s));
  return mb_substr($s, 0, $max);
}

if (strpos($a, 'm_') !== 0) return; // not a memory-wall action: back to api.php

$k = (string)($_GET['k'] ?? ($in['k'] ?? ''));

switch ($a) {
case 'm_list':
  out(with_mem(function (&$m) use ($k) {
    if (!mem_key_ok($m, $k)) return ['ok' => false, 'error' => 'key'];
    $view = mem_view_state($m);
    if ($view === 'closed') return ['ok' => true, 'view' => 'closed'];
    if ((int)($_GET['rev'] ?? 0) === $m['rev']) return ['ok' => true, 'view' => $view, 'same' => true, 'rev' => $m['rev']];
    $posts = [];
    foreach (array_reverse($m['posts']) as $p) if (empty($p['hidden']) && ($p['text'] !== '' || $p['ph'])) $posts[] = mem_public($p);
    return ['ok' => true, 'view' => $view, 'rev' => $m['rev'], 'posts' => $posts];
  }));

case 'm_book':
  // The wishes book: every registration wish plus the wall, for the guest of honour. Closed until the wall opens.
  $m = with_mem(function (&$m) { return $m; });
  $isOrg = false;
  if (!mem_key_ok($m, $k) || mem_view_state($m) === 'closed') {
    if (empty($in['pin'])) fail(mem_key_ok($m, $k) ? 'closed' : 'nokey', 403);
    require_pin($in);
    $isOrg = true;
  }
  $f = data_dir() . '/db.json';
  $db = is_file($f) ? json_decode(file_get_contents($f), true) : [];
  $wishes = [];
  foreach ($db['guests'] ?? [] as $g) if (trim($g['wish'] ?? '') !== '') $wishes[] = ['name' => $g['name'], 'wish' => $g['wish'], 't' => $g['created'] ?? ''];
  $posts = [];
  foreach ($m['posts'] as $p) if (empty($p['hidden']) && ($p['text'] !== '' || $p['ph'])) $posts[] = mem_public($p);
  out(['ok' => true, 'key' => $isOrg ? $m['key'] : null, 'wishes' => $wishes, 'posts' => array_reverse($posts)]);

case 'm_img':
  $pid = preg_replace('/[^a-f0-9]/', '', (string)($_GET['p'] ?? ''));
  $ok = with_mem(function (&$m) use ($k) { return mem_key_ok($m, $k) && mem_view_state($m) !== 'closed'; });
  if (!$ok && (string)($_GET['o'] ?? '') !== '') { require_pin(['pin' => (string)$_GET['o']]); $ok = true; } // organisers (slideshow) before the wall opens
  $f = mem_dir() . "/p/$pid" . (($_GET['s'] ?? '') === 't' ? '_t' : '') . '.jpg';
  if (!$ok || strlen($pid) !== 16 || !is_file($f)) fail('none', 404);
  header('Content-Type: image/jpeg');
  header('Cache-Control: private, max-age=604800');
  if (!empty($_GET['dl'])) header('Content-Disposition: attachment; filename="bala-50th-' . $pid . '.jpg"');
  header('Content-Length: ' . filesize($f));
  readfile($f);
  exit;

case 'm_post':
  if (!$isPost) fail('method', 405);
  $name = str_in($in, 'name', 60);
  $text = mem_clean_text($in['text'] ?? '', 1000);
  $n = int_in($in, 'n', 0, 12, 0);
  if ($name === '') fail('Add your name so everyone knows who shared it.');
  if ($text === '' && $n === 0) fail('Write a message or add a photo.');
  out(with_mem(function (&$m) use ($k, $name, $text, $n) {
    if (!mem_key_ok($m, $k)) return ['ok' => false, 'error' => 'key'];
    if (mem_view_state($m) !== 'open') return ['ok' => false, 'error' => 'The memory wall is not open for posts right now.'];
    if (!mem_rate_ok($m)) return ['ok' => false, 'error' => 'Too many posts from here. Please wait a little.'];
    if (count($m['posts']) >= MEM_MAX_POSTS) return ['ok' => false, 'error' => 'The wall is full.'];
    $tok = bin2hex(random_bytes(12));
    $p = ['id' => bin2hex(random_bytes(6)), 'name' => $name, 'text' => $text, 'ph' => [], 'want' => $n, 't' => date('c'), 'h' => 0, 'tok' => hash('sha256', $tok)];
    $m['posts'][] = $p;
    if ($text !== '') $m['rev']++;
    return ['ok' => true, 'id' => $p['id'], 'tok' => $tok];
  }));

case 'm_add':
  if (!$isPost) fail('method', 405);
  $id = preg_replace('/[^a-f0-9]/', '', (string)($in['id'] ?? ''));
  $tok = (string)($in['tok'] ?? '');
  $full = $_FILES['full'] ?? null;
  $thumb = $_FILES['thumb'] ?? null;
  foreach ([[$full, 4], [$thumb, 1]] as [$f, $mb]) {
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > $mb * 1024 * 1024) fail('That photo could not be uploaded. Try again.');
    $info = @getimagesize($f['tmp_name']);
    if (($info['mime'] ?? '') !== 'image/jpeg' || $info[0] > 2400 || $info[1] > 2400) fail('That photo could not be read. Try another one.');
  }
  out(with_mem(function (&$m) use ($k, $id, $tok, $full, $thumb) {
    if (!mem_key_ok($m, $k)) return ['ok' => false, 'error' => 'key'];
    if (mem_view_state($m) !== 'open') return ['ok' => false, 'error' => 'The memory wall is not open for posts right now.'];
    $i = mem_find($m, $id);
    if ($i < 0 || !hash_equals($m['posts'][$i]['tok'], hash('sha256', $tok))) return ['ok' => false, 'error' => 'That post was not found.'];
    if (count($m['posts'][$i]['ph']) >= $m['posts'][$i]['want']) return ['ok' => false, 'error' => 'Too many photos in one post.'];
    if (mem_photo_count($m) >= MEM_MAX_PHOTOS) return ['ok' => false, 'error' => 'The album is full.'];
    if (!mem_rate_ok($m)) return ['ok' => false, 'error' => 'Too many uploads from here. Please wait a little.'];
    $pid = bin2hex(random_bytes(8));
    if (!move_uploaded_file($full['tmp_name'], mem_dir() . "/p/$pid.jpg") || !move_uploaded_file($thumb['tmp_name'], mem_dir() . "/p/{$pid}_t.jpg"))
      return ['ok' => false, 'error' => 'storage'];
    $m['posts'][$i]['ph'][] = $pid;
    $m['rev']++;
    return ['ok' => true, 'p' => $pid];
  }));

case 'm_heart':
  if (!$isPost) fail('method', 405);
  $id = (string)($in['id'] ?? '');
  out(with_mem(function (&$m) use ($k, $id) {
    if (!mem_key_ok($m, $k) || mem_view_state($m) === 'closed') return ['ok' => false, 'error' => 'key'];
    $i = mem_find($m, $id);
    if ($i < 0 || !mem_rate_ok($m)) return ['ok' => false];
    $m['posts'][$i]['h']++;
    $m['rev']++;
    return ['ok' => true, 'h' => $m['posts'][$i]['h']];
  }));

case 'm_del':
  if (!$isPost) fail('method', 405);
  $id = (string)($in['id'] ?? '');
  $tok = (string)($in['tok'] ?? '');
  out(with_mem(function (&$m) use ($k, $id, $tok) {
    if (!mem_key_ok($m, $k)) return ['ok' => false, 'error' => 'key'];
    $i = mem_find($m, $id);
    if ($i < 0 || !hash_equals($m['posts'][$i]['tok'], hash('sha256', $tok))) return ['ok' => false, 'error' => 'Only the person who posted it can remove it.'];
    mem_rm_files($m['posts'][$i]);
    array_splice($m['posts'], $i, 1);
    $m['rev']++;
    return ['ok' => true];
  }));
}

// Organiser actions below need the PIN.
if (!$isPost) fail('method', 405);
require_pin($in);

if ($a === 'm_zip') {
  // One download with every photo, a CSV of the wall and a page that shows it all offline.
  if (!class_exists('ZipArchive')) fail('Zip is not available on this server.', 500);
  @set_time_limit(600);
  $m = with_mem(function (&$m) { return $m; });
  $tmp = mem_dir() . '/archive-' . bin2hex(random_bytes(4)) . '.zip';
  $z = new ZipArchive();
  if ($z->open($tmp, ZipArchive::CREATE) !== true) fail('storage', 500);
  $rows = [['Time', 'Name', 'Message', 'Photos', 'Hearts', 'Hidden']];
  $html = '';
  $n = 0;
  foreach ($m['posts'] as $p) {
    $files = [];
    foreach ($p['ph'] as $pid) {
      $n++;
      $safe = trim(preg_replace('/[^A-Za-z0-9 _-]+/', '', $p['name'])) ?: 'guest';
      $fn = sprintf('photos/%04d %s.jpg', $n, mb_substr($safe, 0, 30));
      if (is_file(mem_dir() . "/p/$pid.jpg")) { $z->addFile(mem_dir() . "/p/$pid.jpg", $fn); $files[] = $fn; }
    }
    $rows[] = [$p['t'], $p['name'], $p['text'], implode(' | ', $files), $p['h'], empty($p['hidden']) ? 'No' : 'Yes'];
    if (!empty($p['hidden'])) continue;
    $html .= '<article><h3>' . htmlspecialchars($p['name']) . ' <small>' . htmlspecialchars(date('M j, g:i A', strtotime($p['t']))) . '</small></h3>'
      . ($p['text'] !== '' ? '<p>' . nl2br(htmlspecialchars($p['text'])) . '</p>' : '')
      . implode('', array_map(function ($f) { return '<a href="' . htmlspecialchars($f) . '"><img src="' . htmlspecialchars($f) . '" loading="lazy" alt=""></a>'; }, $files))
      . '</article>';
  }
  // Recorded wishes sent before the party.
  $wn = 0;
  foreach ($m['vw'] ?? [] as $w) {
    if (empty($w['done'])) continue;
    $file = '';
    if ($w['kind'] !== 'text') {
      $wn++;
      $safe = trim(preg_replace('/[^A-Za-z0-9 _-]+/', '', $w['name'])) ?: 'guest';
      $file = sprintf('wishes-before-the-party/%03d %s%s.%s', $wn, mb_substr($safe, 0, 30), $w['kind'] === 'drawing' ? ' drawing' : '', $w['ext']);
      $src = mem_dir() . '/w/' . $w['id'] . '.' . $w['ext'];
      if (is_file($src)) $z->addFile($src, $file); else $file = '';
    }
    $label = ['audio' => 'Voice wish. ', 'video' => 'Video wish. ', 'file' => 'Attached file. ', 'drawing' => 'Drawing. ', 'text' => ''][$w['kind']] ?? '';
    $rows[] = [$w['t'], $w['name'] . ($w['from'] !== '' ? ' (' . $w['from'] . ')' : ''), $label . $w['text'], $file, '', empty($w['hidden']) ? 'No' : 'Yes'];
    if (!empty($w['hidden'])) continue;
    $hf = htmlspecialchars($file);
    $media = $file === '' ? '' : ($w['kind'] === 'video' ? '<video controls playsinline preload="metadata" src="' . $hf . '"></video>'
      : ($w['kind'] === 'audio' ? '<audio controls preload="metadata" src="' . $hf . '"></audio>'
      : (strpos($w['mime'], 'image/') === 0 && $w['ext'] !== 'heic' && $w['ext'] !== 'heif' ? '<a href="' . $hf . '"><img src="' . $hf . '" alt="" style="width:100%"></a>' : '<p><a href="' . $hf . '">Open the attached file</a></p>')));
    $html = '<article><h3>' . htmlspecialchars($w['name']) . ' <small>' . htmlspecialchars($w['from']) . '</small></h3>' . $media
      . ($w['text'] !== '' ? '<p>' . nl2br(htmlspecialchars($w['text'])) . '</p>' : '') . '</article>' . $html;
  }
  $csv = "\xEF\xBB\xBF";
  foreach ($rows as $r) $csv .= implode(',', array_map(function ($c) { return '"' . str_replace('"', '""', (string)$c) . '"'; }, $r)) . "\n";
  $z->addFromString('wall.csv', $csv);
  $z->addFromString('memories.html', '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Party memories</title>'
    . '<style>body{margin:0;padding:16px;background:#fbf5e6;color:#1f3412;font:16px/1.5 system-ui,sans-serif}main{max-width:760px;margin:0 auto}h1{font-family:Georgia,serif}'
    . 'article{background:#fff;border-radius:16px;padding:14px 16px;margin:0 0 12px;box-shadow:0 6px 18px -12px rgba(90,70,20,.5)}h3{margin:0 0 4px}small{color:#6b6550;font-weight:400}'
    . 'img{width:calc(50% - 4px);margin:4px 4px 0 0;border-radius:10px;vertical-align:top}video{width:100%;max-height:70vh;border-radius:12px;background:#000}audio{width:100%}</style><main><h1>Party memories</h1>' . $html . '</main>');
  $z->close();
  header('Content-Type: application/zip');
  header('Content-Disposition: attachment; filename="bala-50th-memories.zip"');
  header('Content-Length: ' . filesize($tmp));
  readfile($tmp);
  @unlink($tmp);
  exit;
}

out(with_mem(function (&$m) use ($a, $in) {
  $id = (string)($in['id'] ?? '');
  switch ($a) {
  case 'm_desk': break;
  case 'm_state':
    if (in_array($in['state'] ?? '', MEM_STATES, true)) { $m['state'] = $in['state']; $m['rev']++; }
    break;
  case 'm_hide':
    $i = mem_find($m, $id);
    if ($i >= 0) { $m['posts'][$i]['hidden'] = empty($m['posts'][$i]['hidden']); $m['rev']++; }
    break;
  case 'm_rm':
    $i = mem_find($m, $id);
    if ($i >= 0) { mem_rm_files($m['posts'][$i]); array_splice($m['posts'], $i, 1); $m['rev']++; }
    break;
  default:
    return ['ok' => false, 'error' => 'unknown'];
  }
  return mem_org_view($m);
}));
