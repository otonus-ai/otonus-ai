<?php
// Otonus Events: recorded wishes (voice, video or written) that friends leave before the party.
// Loaded by api.php after memories.php; only actions that start with "w_" are handled here.
// Anyone with the party page can send one. Nobody but the organisers can see or play them
// until the memory wall opens (SURPRISE! on the desk), then they appear in the wishes book.
// Files are kept next to the photos, outside public_html.
if (!defined('SLUG')) { http_response_code(404); exit; }
if (strpos($a, 'w_') !== 0) return;

const W_MAX = 3000; // whole bank; raised for the party night (250 guests, several photos each)
const W_TYPES = ['audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/aac' => 'aac', 'audio/mpeg' => 'mp3',
  'audio/wav' => 'wav', 'audio/opus' => 'opus', 'audio/x-wav' => 'wav', 'audio/3gpp' => '3gp', 'audio/amr' => 'amr',
  'video/webm' => 'webm', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/3gpp' => '3gp', 'video/x-matroska' => 'mkv'];
// Attached notes and documents, and drawings made in the page. No HTML or SVG, so nothing can run in the browser.
const W_DOCS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/heic' => 'heic', 'image/heif' => 'heif',
  'application/pdf' => 'pdf', 'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'text/plain' => 'txt'];
const W_MB = ['audio' => 25, 'video' => 250, 'file' => 25, 'drawing' => 8];
function w_type_ok($kind, $mime) {
  if ($kind === 'drawing') return $mime === 'image/png' ? 'png' : '';
  if ($kind === 'file') return W_DOCS[$mime] ?? '';
  return (isset(W_TYPES[$mime]) && strpos($mime, $kind) === 0) ? W_TYPES[$mime] : '';
}

function w_dir() {
  $d = mem_dir() . '/w';
  if (!is_dir($d)) @mkdir($d, 0700, true);
  return $d;
}
function w_find(&$m, $id) { foreach ($m['vw'] as $i => $w) if ($w['id'] === $id) return $i; return -1; }
function w_file($w) { return w_dir() . '/' . $w['id'] . '.' . $w['ext']; }
function w_public($w, $org = false) {
  $o = ['id' => $w['id'], 'name' => $w['name'], 'from' => $w['from'], 'text' => $w['text'], 'kind' => $w['kind'], 't' => $w['t'], 'mime' => $w['mime'], 'fname' => $w['fname'] ?? ''];
  if ($org) $o['hidden'] = !empty($w['hidden']);
  return $o;
}
// Organisers always; guests (with the album key) once the wall is open.
function w_can_play($in) {
  $k = (string)($_GET['k'] ?? ($in['k'] ?? ''));
  $ok = with_mem(function (&$m) use ($k) { return mem_key_ok($m, $k) && mem_view_state($m) !== 'closed'; });
  if ($ok) return true;
  $o = (string)($_GET['o'] ?? '');
  if ($o !== '') { require_pin(['pin' => $o]); return true; }
  return false;
}

switch ($a) {
case 'w_count':
  // Public: only how many people have added to the bank (no names, no content), to encourage others.
  out(with_mem(function (&$m) {
    $m += ['vw' => []];
    $who = [];
    foreach ($m['vw'] as $w) if ($w['done'] && empty($w['hidden'])) $who[strtolower(preg_replace('/\s+/', ' ', trim($w['name'])))] = 1;
    return ['ok' => true, 'people' => count($who)];
  }));

case 'w_new':
  // Start a wish. A written one is finished here; a recording then arrives in pieces (w_chunk).
  if (!$isPost) fail('method', 405);
  if (!empty($in['website'])) out(['ok' => true, 'id' => 'x', 'tok' => 'x']);
  $name = str_in($in, 'name', 60);
  $from = str_in($in, 'from', 60);
  $text = mem_clean_text($in['text'] ?? '', 1500);
  $kind = in_array($in['kind'] ?? '', ['audio', 'video', 'text', 'file', 'drawing'], true) ? $in['kind'] : '';
  $fname = mb_substr(trim(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '', (string)($in['fname'] ?? ''))), 0, 80);
  $mime = strtolower(trim(explode(';', (string)($in['mime'] ?? ''))[0]));
  $size = (int)($in['size'] ?? 0);
  if ($name === '') fail('Add your name so Bala knows who it is from.');
  if ($kind === '') fail('Choose voice, video or written.');
  if ($kind === 'text' && $text === '') fail('Write your wish first.');
  $ext = '';
  if ($kind !== 'text') {
    $ext = w_type_ok($kind, $mime);
    if ($ext === '') fail($kind === 'file' ? 'Please attach a photo, a PDF, a Word document or a text file.' : ($kind === 'drawing' ? 'The drawing could not be saved. Please try again.' : 'This recording type is not supported. Try recording again, or choose a file from your phone.'));
    if ($size < 100) fail($kind === 'file' ? 'That file is empty.' : ($kind === 'drawing' ? 'Draw something first.' : 'The recording is empty. Please record again.'));
    if ($size > W_MB[$kind] * 1024 * 1024) fail($kind === 'video' ? 'That video is too big. Please keep it under 250 MB.' : ($kind === 'audio' ? 'That recording is too long. Please keep it under 5 minutes.' : 'That file is too big. Please keep it under ' . W_MB[$kind] . ' MB.'));
  }
  out(with_mem(function (&$m) use ($name, $from, $text, $kind, $mime, $size, $ext, $fname) {
    $m += ['vw' => []];
    if (!mem_rate_ok($m, 2)) return ['ok' => false, 'error' => 'Too many messages from here. Please wait a little.'];
    if (count($m['vw']) >= W_MAX) return ['ok' => false, 'error' => 'The wishes box is full.'];
    $tok = bin2hex(random_bytes(12));
    $w = ['id' => bin2hex(random_bytes(6)), 'name' => $name, 'from' => $from, 'text' => $text, 'kind' => $kind, 'mime' => $kind === 'text' ? '' : $mime,
      'ext' => $ext, 'fname' => $fname, 'size' => $size, 'got' => 0, 'n' => 0, 'done' => $kind === 'text', 't' => date('c'), 'tok' => hash('sha256', $tok)];
    // Clear out recordings that were started but never finished.
    foreach ($m['vw'] as $i => $o) if (empty($o['done']) && strtotime($o['t']) < time() - 6 * 3600) { @unlink(w_file($o) . '.part'); unset($m['vw'][$i]); }
    $m['vw'] = array_values($m['vw']);
    $m['vw'][] = $w;
    return ['ok' => true, 'id' => $w['id'], 'tok' => $tok, 'done' => $w['done']];
  }));

case 'w_fail':
  // The sender's page reports an upload that did not finish, so the organiser sees it on the desk and by email.
  if (!$isPost) fail('method', 405);
  $id = preg_replace('/[^a-f0-9]/', '', (string)($in['id'] ?? ''));
  $tok = (string)($in['tok'] ?? '');
  $why = mem_clean_text($in['why'] ?? '', 200);
  $r = with_mem(function (&$m) use ($id, $tok, $why) {
    $m += ['vw' => []];
    $x = w_find($m, $id);
    if ($x < 0 || !hash_equals($m['vw'][$x]['tok'], hash('sha256', $tok)) || $m['vw'][$x]['done']) return ['ok' => true];
    $w = &$m['vw'][$x];
    $first = empty($w['err']);
    $w['err'] = $why; $w['ft'] = date('c');
    return ['ok' => true, '_mail' => $first ? $w : null];
  });
  if (!empty($r['_mail'])) {
    $w = $r['_mail'];
    $to = with_db(function (&$db) { return $db['notify'] ?? ''; });
    if ($to !== '') notify_mail($to, 'Wish upload did not finish: ' . $w['name'],
      "A wish did not finish uploading.\n\nFrom: " . $w['name'] . "\nType: " . $w['kind'] . ($w['fname'] !== '' ? ' (' . $w['fname'] . ')' : '')
      . "\nSize: " . round($w['size'] / 1048576, 1) . " MB, received " . round($w['got'] / 1048576, 1) . " MB\nReason shown to them: " . $w['err']
      . "\n\nThey were asked to try again. It also shows on the organiser desk.\n");
  }
  out(['ok' => true]);

case 'w_chunk':
  if (!$isPost) fail('method', 405);
  $id = preg_replace('/[^a-f0-9]/', '', (string)($_POST['id'] ?? ''));
  $tok = (string)($_POST['tok'] ?? '');
  $i = (int)($_POST['i'] ?? -1);
  $last = !empty($_POST['last']);
  $c = $_FILES['c'] ?? null;
  if (!$c || $c['error'] !== UPLOAD_ERR_OK || $c['size'] < 1 || $c['size'] > 3 * 1024 * 1024) fail('Part of the upload failed. Tap Send to try again.');
  out(with_mem(function (&$m) use ($id, $tok, $i, $last, $c) {
    $m += ['vw' => []];
    $x = w_find($m, $id);
    if ($x < 0 || !hash_equals($m['vw'][$x]['tok'], hash('sha256', $tok))) return ['ok' => false, 'error' => 'That message was not found. Please send it again.'];
    $w = &$m['vw'][$x];
    if ($w['done']) return ['ok' => true, 'done' => true];
    if ($i === $w['n'] - 1) return ['ok' => true, 'next' => $w['n']]; // the same piece sent twice
    if ($i !== $w['n']) return ['ok' => false, 'error' => 'restart', 'next' => $w['n']];
    if ($w['got'] + $c['size'] > W_MB[$w['kind']] * 1024 * 1024) return ['ok' => false, 'error' => 'That recording is too big.'];
    $part = w_file($w) . '.part';
    $data = file_get_contents($c['tmp_name']);
    if ($data === false || file_put_contents($part, $data, FILE_APPEND) === false) return ['ok' => false, 'error' => 'storage'];
    $w['got'] += strlen($data);
    $w['n']++;
    if ($last) {
      rename($part, w_file($w));
      $w['done'] = true;
      $m['rev']++;
    }
    return ['ok' => true, 'next' => $w['n'], 'done' => $w['done']];
  }));

case 'w_del':
  // The sender can take their own message back.
  if (!$isPost) fail('method', 405);
  $id = (string)($in['id'] ?? '');
  $tok = (string)($in['tok'] ?? '');
  out(with_mem(function (&$m) use ($id, $tok) {
    $m += ['vw' => []];
    $x = w_find($m, $id);
    if ($x < 0) return ['ok' => true];
    if (!hash_equals($m['vw'][$x]['tok'], hash('sha256', $tok))) return ['ok' => false, 'error' => 'Only the person who sent it can remove it.'];
    @unlink(w_file($m['vw'][$x])); @unlink(w_file($m['vw'][$x]) . '.part');
    array_splice($m['vw'], $x, 1);
    $m['rev']++;
    return ['ok' => true];
  }));

case 'w_list':
  // For the wishes book: organisers always, guests once the wall is open.
  $org = false;
  if (!empty($in['pin'])) { require_pin($in); $org = true; }
  elseif (!w_can_play($in)) fail('closed', 403);
  out(with_mem(function (&$m) use ($org) {
    $m += ['vw' => []];
    $list = [];
    foreach ($m['vw'] as $w) if ($w['done'] && ($org || empty($w['hidden']))) $list[] = w_public($w, $org);
    return ['ok' => true, 'wishes' => $list];
  }));

case 'w_media':
  // Plays one recording, with byte ranges so phones can seek and play video.
  $id = preg_replace('/[^a-f0-9]/', '', (string)($_GET['id'] ?? ''));
  if (!w_can_play($in)) fail('closed', 403);
  $w = with_mem(function (&$m) use ($id) { $m += ['vw' => []]; $x = w_find($m, $id); return $x < 0 ? null : $m['vw'][$x]; });
  if (!$w || !$w['done'] || !is_file(w_file($w))) fail('none', 404);
  $f = w_file($w);
  $len = filesize($f);
  $start = 0; $end = $len - 1;
  header_remove('Content-Type');
  header('Content-Type: ' . $w['mime']);
  header('Accept-Ranges: bytes');
  header('Cache-Control: private, max-age=86400');
  header('X-Content-Type-Options: nosniff');
  header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'");
  $inline = in_array($w['kind'], ['audio', 'video', 'drawing'], true) || strpos($w['mime'], 'image/') === 0 || $w['mime'] === 'application/pdf';
  if (!empty($_GET['dl']) || !$inline) {
    $safe = trim(preg_replace('/[^A-Za-z0-9 _-]+/', '', $w['name'])) ?: 'wish';
    header('Content-Disposition: attachment; filename="' . ($w['kind'] === 'drawing' ? 'Drawing' : 'Wish') . ' from ' . $safe . '.' . $w['ext'] . '"');
  }
  if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $r)) {
    if ($r[1] === '' && $r[2] !== '') { $start = max(0, $len - (int)$r[2]); }
    else { $start = (int)$r[1]; if ($r[2] !== '') $end = min((int)$r[2], $len - 1); }
    if ($start > $end || $start >= $len) { http_response_code(416); header("Content-Range: bytes */$len"); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$len");
  }
  header('Content-Length: ' . ($end - $start + 1));
  $fp = fopen($f, 'rb');
  fseek($fp, $start);
  $left = $end - $start + 1;
  while ($left > 0 && !feof($fp)) { $buf = fread($fp, min(65536, $left)); echo $buf; $left -= strlen($buf); flush(); }
  fclose($fp);
  exit;
}

// Organiser actions below need the organiser link.
if (!$isPost) fail('method', 405);
require_pin($in);
out(with_mem(function (&$m) use ($a, $in) {
  $m += ['vw' => []];
  $x = w_find($m, (string)($in['id'] ?? ''));
  if ($a === 'w_hide' && $x >= 0) { $m['vw'][$x]['hidden'] = empty($m['vw'][$x]['hidden']); $m['rev']++; }
  elseif ($a === 'w_rm' && $x >= 0) { @unlink(w_file($m['vw'][$x])); array_splice($m['vw'], $x, 1); $m['rev']++; }
  elseif ($a !== 'w_desk') return ['ok' => false, 'error' => 'unknown'];
  // Bring back finished files whose entry was lost (the index was wiped by a full disk on party day).
  $known = [];
  foreach ($m['vw'] as $w) $known[$w['id']] = 1;
  $exts = array_flip(array_merge(array_values(W_TYPES), array_values(W_DOCS)));
  foreach (glob(w_dir() . '/*.*') ?: [] as $f) {
    if (!preg_match('/^([a-f0-9]{12})\.([a-z0-9]{2,4})$/', basename($f), $mm) || isset($known[$mm[1]]) || !isset($exts[$mm[2]])) continue;
    $mime = function_exists('mime_content_type') ? (string)@mime_content_type($f) : '';
    $kind = strpos($mime, 'video/') === 0 ? 'video' : (strpos($mime, 'audio/') === 0 ? 'audio' : 'file');
    if ($kind === 'file' && in_array($mm[2], ['mp4', 'mov', 'mkv', '3gp'], true)) { $kind = 'video'; $mime = $mime ?: 'video/mp4'; }
    if (in_array($mm[2], ['m4a', 'mp3', 'aac', 'ogg', 'opus', 'wav', 'amr'], true)) { $kind = 'audio'; $mime = $mm[2] === 'm4a' ? 'audio/mp4' : str_replace('video/', 'audio/', $mime); }
    $m['vw'][] = ['id' => $mm[1], 'name' => 'A guest (recovered)', 'from' => '', 'text' => '', 'kind' => $kind, 'mime' => $mime ?: 'application/octet-stream',
      'ext' => $mm[2], 'fname' => '', 'size' => filesize($f), 'got' => filesize($f), 'n' => 0, 'done' => true, 't' => date('c', filemtime($f)), 'tok' => hash('sha256', bin2hex(random_bytes(12)))];
    $known[$mm[1]] = 1;
  }
  $list = []; $stuck = [];
  foreach (array_reverse($m['vw']) as $w) {
    if ($w['done']) $list[] = w_public($w, true);
    else
      $stuck[] = ['live' => empty($w['err']) && strtotime($w['t']) > time() - 1800, 'name' => $w['name'], 'kind' => $w['kind'], 'fname' => $w['fname'] ?? '', 'mb' => round($w['size'] / 1048576, 1), 'pct' => $w['size'] ? (int)floor($w['got'] * 100 / $w['size']) : 0, 'why' => $w['err'] ?? '', 't' => $w['ft'] ?? $w['t']];
  }
  // A plain health line for the organiser: where the bank lives and whether it can take uploads.
  $wd = w_dir(); $wf = glob($wd . '/*') ?: []; $bytes = 0; foreach ($wf as $f) $bytes += (int)@filesize($f);
  $ini = function ($k) { return (string)ini_get($k); };
  $health = ['dir' => preg_replace('#^/home/[^/]+#', '~', $wd), 'files' => count($wf), 'mb' => round($bytes / 1048576, 1),
    'free_gb' => ($fr = @disk_free_space($wd)) === false ? null : round($fr / 1073741824, 1), 'writable' => is_writable($wd),
    'tmp_free_gb' => ($tf = @disk_free_space(sys_get_temp_dir())) === false ? null : round($tf / 1073741824, 1),
    'upload_max' => $ini('upload_max_filesize'), 'post_max' => $ini('post_max_size'), 'uploads' => $ini('file_uploads'),
    'bak' => is_file(mem_dir() . '/mem.bak'), 'fallback' => strpos($wd, '/public_html/') !== false];
  return ['ok' => true, 'wishes' => $list, 'stuck' => array_slice($stuck, 0, 20), 'health' => $health];
}));
