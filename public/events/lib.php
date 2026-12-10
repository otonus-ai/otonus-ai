<?php
// Otonus Events platform: shared code for accounts, sessions and events.
// Data lives outside public_html in otonus-events-data/_platform/ (never served, never touched by the updater).
// Sign-in methods are pluggable: 'email' (6-digit code by email, works today),
// 'link' (SURESH's existing private organiser link, owner only), later 'phone' (SMS code) and 'google'.
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

const OWNER_EMAIL = 'info@otonus.ai';  // the platform owner's sign-in email (SURESH)
const OWNER_LINK_HASH = '723432bd5a455e9237d3569c835e8d27d27576c2eacabaf7f92e54803e33e53c'; // sha256 of SURESH's organiser code (same as his party desk links)
const SESSION_DAYS = 30;
const CODE_MINUTES = 10;

function out($data, $code = 200) {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data); exit;
}
function fail($msg, $code = 400) { out(['ok' => false, 'error' => $msg], $code); }

function data_dir() {
  static $dir = null;
  if ($dir) return $dir;
  $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
  if (getenv('OTONUS_EVENTS_DATA')) $d = rtrim(getenv('OTONUS_EVENTS_DATA'), '/');
  elseif ($root !== '') $d = dirname(rtrim($root, '/')) . '/otonus-events-data/_platform';
  else $d = __DIR__ . '/data';
  if (!is_dir($d)) @mkdir($d, 0700, true);
  if (strpos($d, __DIR__) === 0 && !is_file("$d/.htaccess")) file_put_contents("$d/.htaccess", "Require all denied\n");
  if (!is_dir($d) || !is_writable($d)) fail('storage', 500);
  return $dir = $d;
}

// One store for the whole platform, changed under a lock; temp file checked, .bak kept.
function with_db(callable $fn) {
  $dir = data_dir();
  $lock = fopen("$dir/db.lock", 'c');
  flock($lock, LOCK_EX);
  $db = is_file("$dir/db.json") ? json_decode(file_get_contents("$dir/db.json"), true) : null;
  if (!is_array($db) && is_file("$dir/db.bak")) $db = json_decode(file_get_contents("$dir/db.bak"), true);
  if (!is_array($db)) $db = [];
  $db += ['users' => [], 'sessions' => [], 'codes' => [], 'events' => [], 'rl' => []];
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
function email_key($e) { return strtolower(trim((string)$e)); }
// Same person whether they type 416 555 1234, (416) 555-1234 or +1 416 555 1234. Stored as +1XXXXXXXXXX for North America.
function phone_e164($s) {
  $d = preg_replace('/\D/', '', (string)$s);
  if (strlen($d) === 10) return '+1' . $d;
  if (strlen($d) === 11 && $d[0] === '1') return '+' . $d;
  if (strlen($d) >= 11 && strlen($d) <= 15 && strpos(trim((string)$s), '+') === 0) return '+' . $d;
  return '';
}
// Settings kept outside the repo (never in git): data_dir()/config.json, e.g.
// {"google_client_id":"...apps.googleusercontent.com","twilio_sid":"AC...","twilio_token":"...","twilio_verify_sid":"VA..."}
function config() {
  $c = null;
  { $f = data_dir() . '/config.json'; $c = is_file($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
  return $c;
}
function methods() {
  $c = config();
  return ['phone' => !empty($c['twilio_sid']) && !empty($c['twilio_token']) && !empty($c['twilio_verify_sid']),
          'google' => !empty($c['google_client_id']), 'email' => true, 'google_client_id' => (string)($c['google_client_id'] ?? '')];
}
function http_post($url, $fields, $user = '', $pass = '') {
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
  if ($user !== '') curl_setopt($ch, CURLOPT_USERPWD, "$user:$pass");
  $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return [$code, json_decode((string)$body, true)];
}
// Phone codes go through Twilio Verify (it sends the SMS and checks the code).
function sms_start($phone) {
  $c = config();
  [$code, $r] = http_post("https://verify.twilio.com/v2/Services/{$c['twilio_verify_sid']}/Verifications", ['To' => $phone, 'Channel' => 'sms'], $c['twilio_sid'], $c['twilio_token']);
  return $code >= 200 && $code < 300;
}
function sms_check($phone, $otp) {
  $c = config();
  [$code, $r] = http_post("https://verify.twilio.com/v2/Services/{$c['twilio_verify_sid']}/VerificationCheck", ['To' => $phone, 'Code' => $otp], $c['twilio_sid'], $c['twilio_token']);
  return $code >= 200 && $code < 300 && (($r['status'] ?? '') === 'approved');
}
// Google sign-in: the page gets an ID token from Google's button; Google's tokeninfo checks it.
function google_email($idtoken) {
  $c = config();
  $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idtoken));
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
  $r = json_decode((string)curl_exec($ch), true); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  if ($code !== 200 || !is_array($r)) return null;
  if (($r['aud'] ?? '') !== ($c['google_client_id'] ?? '-')) return null;
  if (!in_array($r['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) return null;
  if (($r['email_verified'] ?? '') !== 'true' && ($r['email_verified'] ?? '') !== true) return null;
  if ((int)($r['exp'] ?? 0) < time()) return null;
  return ['email' => email_key($r['email'] ?? ''), 'name' => (string)($r['name'] ?? '')];
}
function new_id($n = 8) { return bin2hex(random_bytes($n)); }

// Simple rate limit: at most $max hits per $key per hour.
function rate_ok(&$db, $key, $max) {
  $now = time(); $k = hash('sha256', $key);
  foreach ($db['rl'] as $x => $r) if ($r[1] < $now - 3600) unset($db['rl'][$x]);
  $r = $db['rl'][$k] ?? [0, $now];
  if ($r[0] >= $max) return false;
  $db['rl'][$k] = [$r[0] + 1, $r[1]];
  return true;
}

// Mail goes out through the hosting's own mail server (PHP mail with the envelope sender set).
// Full headers (Date, Message-ID, MIME) make Gmail less likely to drop or spam it. Every send is logged
// (time, masked address, result) so the owner can see on the Settings screen whether the server accepted it.
function send_mail($to, $subject, $body) {
  $host = 'otonus.ai';
  $headers = "From: Otonus Events <noreply@$host>\r\nReply-To: info@$host\r\nDate: " . date('r') . "\r\n"
    . "Message-ID: <" . bin2hex(random_bytes(12)) . "@$host>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\nX-Mailer: Otonus Events\r\n";
  if (getenv('OTONUS_EVENTS_MAILLOG')) { file_put_contents(getenv('OTONUS_EVENTS_MAILLOG'), "$to|$subject|$body\n", FILE_APPEND); $ok = true; }
  else $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, "-fnoreply@$host");
  mail_log($to, $subject, $ok);
  return $ok;
}
function mask_email($e) { $p = explode('@', (string)$e); return (strlen($p[0]) > 2 ? substr($p[0], 0, 2) . str_repeat('•', 3) : $p[0]) . '@' . ($p[1] ?? ''); }
function mail_log($to, $subject, $ok) {
  $f = data_dir() . '/mail-log.json';
  $l = is_file($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
  $l[] = ['at' => date('c'), 'to' => mask_email($to), 'what' => preg_replace('/\d{6}/', '••••••', $subject), 'ok' => (bool)$ok];
  $l = array_slice($l, -30);
  @file_put_contents("$f.tmp", json_encode($l)); @rename("$f.tmp", $f);
}
// Find or create the user for a verified email or phone. The owner email becomes the owner.
function user_for(&$db, $kind, $value, $name = '') {
  foreach ($db['users'] as $id => $u) if (($u[$kind] ?? '') === $value) {
    if ($name !== '' && empty($u['name'])) $db['users'][$id]['name'] = $name;
    return $id;
  }
  $id = new_id(6);
  $db['users'][$id] = [$kind => $value, 'name' => $name, 'role' => ($kind === 'email' && $value === OWNER_EMAIL) ? 'owner' : 'organiser', 'at' => date('c')];
  return $id;
}
function user_for_email(&$db, $email, $name = '') { return user_for($db, 'email', email_key($email), $name); }
function owner_id(&$db) { return user_for_email($db, OWNER_EMAIL, 'SURESH'); }

function start_session(&$db, $uid) {
  $tok = new_id(24);
  $db['sessions'][hash('sha256', $tok)] = ['uid' => $uid, 'exp' => time() + SESSION_DAYS * 86400];
  foreach ($db['sessions'] as $h => $s) if ($s['exp'] < time()) unset($db['sessions'][$h]);
  $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off');
  setcookie('oe_s', $tok, ['expires' => time() + SESSION_DAYS * 86400, 'path' => '/events/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
}
// The signed-in user, or null.
function current_user() {
  $tok = (string)($_COOKIE['oe_s'] ?? '');
  if (!preg_match('/^[a-f0-9]{48}$/', $tok)) return null;
  $h = hash('sha256', $tok);
  return with_db(function (&$db) use ($h) {
    $s = $db['sessions'][$h] ?? null;
    if (!$s || $s['exp'] < time() || empty($db['users'][$s['uid']])) return null;
    return ['id' => $s['uid']] + $db['users'][$s['uid']];
  });
}
function end_session() {
  $tok = (string)($_COOKIE['oe_s'] ?? '');
  if ($tok !== '') with_db(function (&$db) use ($tok) { unset($db['sessions'][hash('sha256', $tok)]); });
  setcookie('oe_s', '', ['expires' => 1, 'path' => '/events/']);
}

// Can this user manage this event? Owner manages everything; the creator and added organisers manage their own.
function can_manage($u, $ev) {
  if (!$u || !$ev) return false;
  if (($u['role'] ?? '') === 'owner') return true;
  if (($ev['by'] ?? '') === $u['id']) return true;
  foreach ($ev['organisers'] ?? [] as $o) if ((($u['email'] ?? '') !== '' && $o === $u['email']) || (($u['phone'] ?? '') !== '' && $o === $u['phone'])) return true;
  return false;
}
