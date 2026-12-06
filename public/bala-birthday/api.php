<?php
// Otonus Events: back end for one private party page.
// Guests register and check in here. Organisers open the desk with a private link:
// SURESH has the admin link (only its hash is below), and he makes helper links from the desk.
// Sign-ups are kept in a JSON file outside public_html, so they are never
// served as a web page and the GitHub updater never touches them.
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

const SLUG = 'bala50-auagyg'; // storage folder name, kept from the first link so sign-ups carry over
const ADMIN_HASH = '723432bd5a455e9237d3569c835e8d27d27576c2eacabaf7f92e54803e33e53c'; // sha256 of SURESH's admin link code; the code itself is never stored
const MAX_HELPERS = 20;
const MAX_GUESTS = 400;
const SETTINGS = ['honoree' => 40, 'age' => 4, 'host' => 80, 'date' => 10, 'arrive' => 5, 'surprise' => 5,
  'venue' => 120, 'address' => 160, 'parking' => 160, 'attire' => 80];

function out($data, $code = 200) { http_response_code($code); echo json_encode($data); exit; }
function fail($msg, $code = 400) { out(['ok' => false, 'error' => $msg], $code); }

function data_dir() {
  static $dir = null;
  if ($dir) return $dir;
  $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
  if ($root !== '') {
    $d = dirname(rtrim($root, '/')) . '/otonus-events-data/' . SLUG;
    if (!is_dir($d)) @mkdir($d, 0700, true);
    if (is_dir($d) && is_writable($d)) return $dir = $d;
  }
  // Fallback: a folder next to this file that the web server refuses to serve.
  $d = __DIR__ . '/data';
  if (!is_dir($d)) @mkdir($d, 0700, true);
  if (!is_file("$d/.htaccess")) file_put_contents("$d/.htaccess",
    "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
  if (!is_writable($d)) fail('storage', 500);
  return $dir = $d;
}

// Read and change the store under a lock.
function with_db(callable $fn) {
  $dir = data_dir();
  $lock = fopen("$dir/db.lock", 'c');
  flock($lock, LOCK_EX);
  $db = is_file("$dir/db.json") ? json_decode(file_get_contents("$dir/db.json"), true) : null;
  if (!is_array($db) && is_file("$dir/db.bak")) $db = json_decode(file_get_contents("$dir/db.bak"), true);
  if (!is_array($db)) $db = [];
  $db += ['guests' => [], 'invites' => [], 'mode' => 'ready', 'settings' => [], 'next' => 1, 'rl' => []];
  $before = json_encode($db);
  $result = $fn($db);
  if (json_encode($db) !== $before) {
    $j = json_encode($db, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($j === false || file_put_contents("$dir/db.tmp", $j) !== strlen($j)) { flock($lock, LOCK_UN); fail('storage', 507); }
    if (is_file("$dir/db.json") && filesize("$dir/db.json") > 2) @copy("$dir/db.json", "$dir/db.bak");
    rename("$dir/db.tmp", "$dir/db.json");
  }
  flock($lock, LOCK_UN);
  return $result;
}

function str_in($in, $k, $max) {
  $v = isset($in[$k]) ? trim(preg_replace('/\s+/u', ' ', (string)$in[$k])) : '';
  return mb_substr($v, 0, $max);
}
function digits($s) { return preg_replace('/\D/', '', (string)$s); }
// Same person whether they type 416 555 1234, (416) 555-1234 or +1 416 555 1234.
function phone_key($s) { $d = digits($s); return (strlen($d) === 11 && $d[0] === '1') ? substr($d, 1) : $d; }
function int_in($in, $k, $min, $max, $def) {
  $v = isset($in[$k]) ? (int)$in[$k] : $def;
  return max($min, min($max, $v));
}
function new_code(&$db) { return sprintf('BD-%03d', $db['next']++); }
function find_guest(&$db, $field, $value) {
  foreach ($db['guests'] as $i => $g) if ($value !== '' && ($field === 'phone' ? phone_key($g['phone']) === phone_key($value) : $g[$field] === $value)) return $i;
  return -1;
}
function public_guest($g) {
  return ['code' => $g['code'], 'name' => $g['name'], 'adults' => $g['adults'], 'kids' => $g['kids'], 'arrived' => !empty($g['arrived'])];
}
// At most 300 guest writes an hour from one address (a whole hall can share one Wi-Fi address).
function rate_ok(&$db) {
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . SLUG);
  $now = time();
  foreach ($db['rl'] as $k => $r) if ($r[1] < $now - 3600) unset($db['rl'][$k]);
  $r = $db['rl'][$ip] ?? [0, $now];
  if ($r[0] >= 300) return false;
  $db['rl'][$ip] = [$r[0] + 1, $r[1]];
  return true;
}
function poster_file() {
  foreach (['jpg', 'png', 'webp'] as $e) if (is_file(data_dir() . "/poster.$e")) return data_dir() . "/poster.$e";
  return null;
}

// New-registration email to the organiser's own address (set on the desk, kept outside the repo).
function notify_mail($to, $subject, $body) {
  $headers = "From: Otonus Events <noreply@otonus.ai>\r\nReply-To: noreply@otonus.ai\r\nContent-Type: text/plain; charset=UTF-8\r\n";
  return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-fnoreply@otonus.ai');
}
function notify_new($to, $g, $total) {
  $host = in_array($_SERVER['HTTP_HOST'] ?? '', ['events.otonus.ai', 'otonus.ai'], true) ? $_SERVER['HTTP_HOST'] : 'otonus.ai';
  $path = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/bala-birthday/api.php'), '/');
  $body = "New registration for the party:\n\n" . $g['name'] . "\nMobile: " . $g['phone'] . ($g['email'] !== '' ? "\nEmail: " . $g['email'] : '')
    . ($g['wish'] !== '' ? "\nWish: " . $g['wish'] : '') . "\n\nRegistered so far: $total\nOrganiser desk: https://$host$path/#desk\n";
  notify_mail($to, 'New registration: ' . $g['name'] . " ($total total)", $body);
}

// Organiser access: a private link with a long random code (128 bits, so guessing is hopeless).
// The admin code is SURESH's; helper codes are made and removed from the desk. Only hashes are stored.
function helpers_file() { return data_dir() . '/helpers.json'; }
function helpers_list() {
  $h = is_file(helpers_file()) ? json_decode(file_get_contents(helpers_file()), true) : [];
  return is_array($h) ? $h : [];
}
function helpers_save($list) {
  file_put_contents(helpers_file() . '.tmp', json_encode(array_values($list)));
  rename(helpers_file() . '.tmp', helpers_file());
}
// The name is kept from the PIN days: every organiser action goes through here.
function require_pin($in) {
  $given = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string)($in['pin'] ?? ($_SERVER['HTTP_X_PIN'] ?? ''))));
  if (strlen($given) >= 24) {
    $h = hash('sha256', $given);
    if (hash_equals(ADMIN_HASH, $h)) return ['role' => 'admin', 'name' => 'SURESH'];
    foreach (helpers_list() as $o) if (hash_equals($o['hash'], $h)) return ['role' => 'helper', 'name' => $o['name'], 'id' => $o['id']];
  }
  fail('bad_pin', 401);
}

$a = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

// Memory wall (photos and messages): handles every "m_" action and ends the request.
require __DIR__ . '/memories.php';
// Recorded wishes (voice, video, written) sent before the party: handles every "w_" action.
require __DIR__ . '/wishes.php';

switch ($a) {
case 'info':
  out(with_db(function (&$db) { return ['ok' => true, 'settings' => (object)$db['settings'], 'mode' => $db['mode'], 'poster' => poster_file() !== null]; }));

case 'poster':
  $f = poster_file();
  if (!$f) fail('none', 404);
  $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
  header('Content-Type: ' . $types[pathinfo($f, PATHINFO_EXTENSION)]);
  header('Cache-Control: max-age=300');
  readfile($f);
  exit;

case 'invite':
  $code = strtoupper(str_in($_GET, 'g', 10));
  out(with_db(function (&$db) use ($code) {
    foreach ($db['invites'] as $i) if ($i['code'] === $code) return ['ok' => true, 'name' => $i['name']];
    return ['ok' => false];
  }));

case 'register':
  if (!$isPost) fail('method', 405);
  if (!empty($in['website'])) out(['ok' => true, 'guest' => ['code' => 'BD-000', 'name' => '', 'adults' => 1, 'kids' => 0, 'arrived' => false]]);
  $name = str_in($in, 'name', 80);
  $phone = phone_key($in['phone'] ?? '');
  $email = str_in($in, 'email', 120);
  if ($name === '') fail('Add your name so we can put it on the list.');
  if (strlen($phone) < 10 || strlen($phone) > 15) fail('Enter a 10-digit mobile number. You will use it to check in at the door.');
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('That email does not look right.');
  $g = ['name' => $name, 'phone' => $phone, 'email' => $email,
    'adults' => int_in($in, 'adults', 1, 10, 1), 'kids' => int_in($in, 'kids', 0, 10, 0),
    'gift' => !empty($in['gift']), 'secret' => !empty($in['secret']),
    'wish' => mb_substr(trim((string)($in['wish'] ?? '')), 0, 500), 'rsvp' => true];
  $code = strtoupper(str_in($in, 'code', 10));
  $r = with_db(function (&$db) use ($g, $code) {
    if (!rate_ok($db)) return ['ok' => false, 'error' => 'Too many tries. Please wait a little and try again.'];
    $i = find_guest($db, 'phone', $g['phone']);
    $isNew = $i < 0;
    if ($i < 0 && preg_match('/^BD-\d{3,4}$/', $code)) {
      $isInvite = false;
      foreach ($db['invites'] as $inv) if ($inv['code'] === $code) $isInvite = true;
      if ($isInvite && find_guest($db, 'code', $code) < 0) $g['code'] = $code;
    }
    if ($i >= 0) {
      // Registering again must never wipe a wish written earlier: keep it, and add a new one under it.
      $old = (string)($db['guests'][$i]['wish'] ?? '');
      if ($g['wish'] === '') $g['wish'] = $old;
      elseif ($old !== '' && mb_strpos($old, $g['wish']) === false) $g['wish'] = mb_substr($old . "\n\n" . $g['wish'], 0, 1500);
      $db['guests'][$i] = array_merge($db['guests'][$i], $g, ['updated' => date('c')]);
    } else {
      if (count($db['guests']) >= MAX_GUESTS) return ['ok' => false, 'error' => 'The list is full. Please contact the host.'];
      $g += ['code' => new_code($db), 'src' => isset($g['code']) ? 'email' : 'link', 'arrived' => false, 'created' => date('c')];
      $db['guests'][] = $g;
      $i = count($db['guests']) - 1;
    }
    $res = ['ok' => true, 'guest' => public_guest($db['guests'][$i])];
    if ($isNew && !empty($db['notify'])) $res['_notify'] = [$db['notify'], $db['guests'][$i], count($db['guests'])];
    return $res;
  });
  if (!empty($r['_notify'])) { notify_new(...$r['_notify']); unset($r['_notify']); }
  out($r);

case 'lookup':
  $phone = digits($_GET['phone'] ?? '');
  if (strlen($phone) < 10) out(['ok' => true, 'found' => false]);
  out(with_db(function (&$db) use ($phone) {
    $i = find_guest($db, 'phone', $phone);
    if ($i < 0) return ['ok' => true, 'found' => false];
    $g = $db['guests'][$i];
    return ['ok' => true, 'found' => true, 'name' => $g['name'], 'size' => $g['adults'] + $g['kids'], 'arrived' => !empty($g['arrived'])];
  }));

case 'checkin':
  if (!$isPost) fail('method', 405);
  $phone = phone_key($in['phone'] ?? '');
  if (strlen($phone) < 10 || strlen($phone) > 15) fail('Enter your 10-digit mobile number.');
  $name = str_in($in, 'name', 80);
  $adults = int_in($in, 'adults', 1, 10, 1);
  $kids = int_in($in, 'kids', 0, 10, 0);
  $r = with_db(function (&$db) use ($phone, $name, $adults, $kids) {
    if (!rate_ok($db)) return ['ok' => false, 'error' => 'Too many tries. Please wait a little and try again.'];
    $i = find_guest($db, 'phone', $phone);
    if ($i < 0) {
      if ($name === '') return ['ok' => false, 'error' => 'Add your name to check in.'];
      if (count($db['guests']) >= MAX_GUESTS) return ['ok' => false, 'error' => 'The list is full. Please see the host.'];
      $db['guests'][] = ['code' => new_code($db), 'name' => $name, 'phone' => $phone, 'email' => '', 'adults' => $adults, 'kids' => $kids,
        'gift' => false, 'secret' => false, 'wish' => '', 'rsvp' => false, 'src' => 'door', 'arrived' => false, 'created' => date('c')];
      $i = count($db['guests']) - 1;
    }
    if (empty($db['guests'][$i]['arrived'])) { $db['guests'][$i]['arrived'] = true; $db['guests'][$i]['arrived_at'] = date('c'); }
    return ['ok' => true, 'guest' => public_guest($db['guests'][$i])];
  });
  if (!empty($r['ok'])) $r['mkey'] = mem_key(); // checked-in guests can open the memory wall later
  out($r);

}

// Everything below is for the organiser and needs the PIN.
if (!$isPost) fail('method', 405);

if ($a === 'poster_upload') {
  require_pin($_POST);
  $f = $_FILES['poster'] ?? null;
  if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 6 * 1024 * 1024) fail('Choose a picture under 6 MB.');
  $info = @getimagesize($f['tmp_name']);
  $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
  if (!$ext) fail('Use a JPG, PNG or WebP picture.');
  foreach (['jpg', 'png', 'webp'] as $e) @unlink(data_dir() . "/poster.$e");
  move_uploaded_file($f['tmp_name'], data_dir() . "/poster.$ext");
  out(['ok' => true]);
}

$me = require_pin($in);

// Helper links: only the admin can make or remove them. A new link's code is shown once and never stored.
$newHelper = null;
if ($a === 'notify_set' || $a === 'notify_test') {
  if ($me['role'] !== 'admin') fail('Only the main organiser can change this.', 403);
  if ($a === 'notify_set') {
    $to = str_in($in, 'email', 120);
    if ($to !== '' && !filter_var($to, FILTER_VALIDATE_EMAIL)) fail('That email does not look right.');
    with_db(function (&$db) use ($to) { $db['notify'] = $to; });
  } else {
    $to = with_db(function (&$db) { return $db['notify'] ?? ''; });
    if ($to === '') fail('Save an email first.');
    if (!notify_mail($to, 'Test: party registration alerts work', "This is a test from your party page. New registrations will arrive like this.\n")) fail('The server could not send the email.', 500);
  }
  $a = 'desk';
}
if ($a === 'helper_add' || $a === 'helper_del') {
  if ($me['role'] !== 'admin') fail('Only the main organiser can change helper links.', 403);
  $list = helpers_list();
  if ($a === 'helper_add') {
    $name = str_in($in, 'name', 60);
    if ($name === '') fail('Add the helper\'s name.');
    if (count($list) >= MAX_HELPERS) fail('That is the most helpers this page allows. Remove one first.');
    $code = bin2hex(random_bytes(16));
    $id = bin2hex(random_bytes(4));
    $list[] = ['id' => $id, 'name' => $name, 'hash' => hash('sha256', $code), 'created' => date('c')];
    $newHelper = ['id' => $id, 'name' => $name, 'code' => $code];
  } else {
    $id = (string)($in['id'] ?? '');
    $list = array_filter($list, function ($o) use ($id) { return $o['id'] !== $id; });
  }
  helpers_save($list);
  $a = 'desk';
}

$res = with_db(function (&$db) use ($a, $in) {
  $code = strtoupper(str_in($in, 'code', 10));
  switch ($a) {
  case 'desk': break;
  case 'toggle':
    $i = find_guest($db, 'code', $code);
    if ($i >= 0) { $db['guests'][$i]['arrived'] = empty($db['guests'][$i]['arrived']); $db['guests'][$i]['arrived_at'] = $db['guests'][$i]['arrived'] ? date('c') : null; }
    break;
  case 'guest_del':
    $db['guests'] = array_values(array_filter($db['guests'], function ($g) use ($code) { return $g['code'] !== $code; }));
    break;
  case 'mode':
    if (in_array($in['mode'] ?? '', ['ready', 'coming', 'boom'], true)) $db['mode'] = $in['mode'];
    break;
  case 'invite_add':
    $name = str_in($in, 'name', 80); $email = str_in($in, 'email', 120);
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Add a name and a valid email.'];
    if (count($db['invites']) >= MAX_GUESTS) return ['ok' => false, 'error' => 'The invite list is full.'];
    $db['invites'][] = ['code' => new_code($db), 'name' => $name, 'email' => $email, 'created' => date('c')];
    break;
  case 'invite_del':
    $db['invites'] = array_values(array_filter($db['invites'], function ($i) use ($code) { return $i['code'] !== $code; }));
    break;
  case 'settings':
    foreach (SETTINGS as $k => $max) if (isset($in[$k])) $db['settings'][$k] = str_in($in, $k, $max);
    break;
  default:
    return ['ok' => false, 'error' => 'unknown'];
  }
  return ['ok' => true, 'guests' => $db['guests'], 'invites' => $db['invites'], 'mode' => $db['mode'], 'settings' => (object)$db['settings'], 'poster' => poster_file() !== null];
});
if (!empty($res['ok'])) {
  $res['me'] = ['role' => $me['role'], 'name' => $me['name']];
  if ($me['role'] === 'admin') {
    $res['notify'] = with_db(function (&$db) { return $db['notify'] ?? ''; });
    $res['helpers'] = array_map(function ($o) { return ['id' => $o['id'], 'name' => $o['name'], 'created' => $o['created']]; }, helpers_list());
    if ($newHelper) $res['newHelper'] = $newHelper;
  }
}
out($res);
