<?php
// Otonus Events: registrations for the Tamils in Railway Christmas Celebration 2026 page.
// Guests POST ?a=register with name, phone, email. Registrations live in a JSON file
// outside public_html (never served, never touched by the GitHub updater).
// Organisers open the list with SURESH's private organiser code (the same one as his
// Bala party desk link; only its hash is stored here):
//   https://otonus.ai/tamils-christmas/api.php?a=list&org=CODE        (web page)
//   https://otonus.ai/tamils-christmas/api.php?a=csv&org=CODE         (download for Excel)
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); header('Pragma: no-cache'); header('Expires: 0'); header('X-LiteSpeed-Cache-Control: no-cache');

const SLUG = 'tamils-xmas26';
const OLD_SLUG = 'hitachi' . '-xmas26'; // first storage folder name; moved to SLUG on first use
const ADMIN_HASH = '723432bd5a455e9237d3569c835e8d27d27576c2eacabaf7f92e54803e33e53c'; // sha256 of SURESH's organiser code
const MAX_GUESTS = 600;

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

// Read and change the store under a lock; write a temp file, check it, keep a .bak.
function with_db(callable $fn) {
  $dir = data_dir();
  $lock = fopen("$dir/db.lock", 'c');
  flock($lock, LOCK_EX);
  $db = is_file("$dir/db.json") ? json_decode(file_get_contents("$dir/db.json"), true) : null;
  if (!is_array($db) && is_file("$dir/db.bak")) $db = json_decode(file_get_contents("$dir/db.bak"), true);
  if (!is_array($db)) $db = [];
  $db += ['guests' => [], 'rl' => []];
  $F = JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
  $before = json_encode($db, $F);
  $result = $fn($db);
  if (json_encode($db, $F) !== $before) {
    $j = json_encode($db, JSON_PRETTY_PRINT | $F);
    if ($j === false || file_put_contents("$dir/db.tmp", $j) !== strlen($j)) { flock($lock, LOCK_UN); fail('storage', 507); }
    if (is_file("$dir/db.json") && filesize("$dir/db.json") > 2) @copy("$dir/db.json", "$dir/db.bak");
    // Saved only if the file on disk now holds exactly the new data.
    if (!rename("$dir/db.tmp", "$dir/db.json") || (clearstatcache() || true) && @file_get_contents("$dir/db.json") !== $j) { flock($lock, LOCK_UN); fail('storage', 507); }
  }
  flock($lock, LOCK_UN);
  return $result;
}

// Short change log (who changed what, on which server) so a lost change can be traced. No codes or phone numbers.
function wlog($what) {
  $f = data_dir() . '/changes.log';
  if (is_file($f) && filesize($f) > 200000) @rename($f, $f . '.old');
  @file_put_contents($f, date('D H:i:s') . ' ' . gethostname() . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
}
function str_in($in, $k, $max) {
  $v = isset($in[$k]) ? trim(preg_replace('/\s+/u', ' ', (string)$in[$k])) : '';
  return mb_substr($v, 0, $max);
}
// Same person whether they type 416 555 1234, (416) 555-1234 or +1 416 555 1234.
function phone_key($s) { $d = preg_replace('/\D/', '', (string)$s); return (strlen($d) === 11 && $d[0] === '1') ? substr($d, 1) : $d; }
// At most 300 sign-ups an hour from one address (a whole hall can share one Wi-Fi address).
function rate_ok(&$db) {
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . SLUG);
  $now = time();
  foreach ($db['rl'] as $k => $r) if ($r[1] < $now - 3600) unset($db['rl'][$k]);
  $r = $db['rl'][$ip] ?? [0, $now];
  if ($r[0] >= 300) return false;
  $db['rl'][$ip] = [$r[0] + 1, $r[1]];
  return true;
}
function is_org() {
  $given = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string)($_GET['org'] ?? '')));
  if (strlen($given) < 24) return false;
  $h = hash('sha256', $given);
  if (hash_equals(ADMIN_HASH, $h)) return true;
  // Helper admins added on the admin page (only hashes are kept).
  $list = is_file(data_dir() . '/admins.json') ? json_decode(file_get_contents(data_dir() . '/admins.json'), true) : [];
  foreach (is_array($list) ? $list : [] as $x) if (!empty($x['hash']) && hash_equals($x['hash'], $h)) return true;
  return false;
}

// Guests added by an admin start as 'invited' and answer on their personal link; self-registered guests are 'coming'.
function guest_status($g) { $s = $g['status'] ?? 'coming'; return in_array($s, ['invited', 'coming', 'cant'], true) ? $s : 'coming'; }
// Personal link code for a guest (unguessable; kept only in the private data folder).
function guest_tok(&$g) { if (empty($g['tok'])) $g['tok'] = bin2hex(random_bytes(12)); return $g['tok']; }
function tok_ok($t) { return is_string($t) && preg_match('/^[a-f0-9]{24}$/', $t); }

if (defined('LIB_ONLY')) return; // admin.php reuses the functions above
$a = $_GET['a'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($a === 'info') {
  $s = is_file(data_dir() . '/settings.json') ? json_decode(file_get_contents(data_dir() . '/settings.json'), true) : [];
  // How many are coming (a number only, never names).
  $db = with_db(function (&$db) { return $db; });
  // The payments list is the count of record once it is in (SURESH, 11 Dec); before that, registered guests who said yes.
  if (!empty($db['paylist']['rows'])) $people = array_sum(array_map(function ($r) { return (int)($r['people'] ?? 0); }, $db['paylist']['rows']));
  else { $people = 0; foreach ($db['guests'] as $g) if (guest_status($g) === 'coming') $people += max(1, (int)($g['party'] ?? 1)); }
  out(['ok' => true, 'announce' => (string)($s['announce'] ?? ''), 'coming' => $people]);
}

if ($a === 'register') {
  if ($method !== 'POST') fail('method', 405);
  $in = json_decode(file_get_contents('php://input'), true);
  if (!is_array($in)) $in = $_POST;
  if (str_in($in, 'hp', 50) !== '') out(['ok' => true]); // spam trap
  $name = str_in($in, 'name', 80);
  $phone = str_in($in, 'phone', 30);
  $email = str_in($in, 'email', 120);
  if ($name === '') fail('name');
  if (strlen(phone_key($phone)) < 10) fail('phone');
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('email');
  $res = with_db(function (&$db) use ($name, $phone, $email) {
    if (!rate_ok($db)) return 'busy';
    $now = date('c');
    foreach ($db['guests'] as $i => $g) {
      if (phone_key($g['phone']) === phone_key($phone)) {
        $db['guests'][$i]['name'] = $name;
        $db['guests'][$i]['phone'] = $phone;
        if ($email !== '') $db['guests'][$i]['email'] = $email;
        $db['guests'][$i]['updated'] = $now;
        $db['guests'][$i]['status'] = 'coming';
        return ['again', guest_tok($db['guests'][$i])];
      }
    }
    if (count($db['guests']) >= MAX_GUESTS) return 'full';
    $g = ['name' => $name, 'phone' => $phone, 'email' => $email, 'at' => $now, 'status' => 'coming'];
    $t = guest_tok($g);
    $db['guests'][] = $g;
    return ['new', $t];
  });
  if ($res === 'busy') fail('busy', 429);
  if ($res === 'full') fail('full', 409);
  wlog('guest page: ' . ($res[0] === 'again' ? 'registration updated' : 'new registration'));
  out(['ok' => true, 'again' => $res[0] === 'again', 't' => $res[1]]);
}

// Personal invite link: who is this, and their answer. Never returns the mobile.
if ($a === 'me') {
  $t = (string)($_GET['t'] ?? '');
  if (!tok_ok($t)) fail('link', 404);
  $g = with_db(function (&$db) use ($t) { foreach ($db['guests'] as $g) if (($g['tok'] ?? '') === $t) return $g; return null; });
  if (!$g) fail('link', 404);
  out(['ok' => true, 'name' => $g['name'], 'status' => guest_status($g), 'party' => max(1, (int)($g['party'] ?? 1))]);
}
// Their answer: coming (with how many people, no names) or can't come.
if ($a === 'rsvp') {
  if ($method !== 'POST') fail('method', 405);
  $in = json_decode(file_get_contents('php://input'), true);
  if (!is_array($in)) $in = $_POST;
  $t = (string)($in['t'] ?? '');
  $st = (string)($in['status'] ?? '');
  if (!tok_ok($t) || !in_array($st, ['coming', 'cant'], true)) fail('input');
  $party = max(1, min(12, (int)($in['party'] ?? 1)));
  $g = with_db(function (&$db) use ($t, $st, $party) {
    foreach ($db['guests'] as $i => $g) if (($g['tok'] ?? '') === $t) {
      $db['guests'][$i]['status'] = $st;
      // A paid guest's people come from the amount: their reply sets only the status (audit, 11 Dec).
      if ($st === 'coming' && empty($g['paid'])) $db['guests'][$i]['party'] = $party;
      elseif ($st === 'coming' && $party !== (int)($g['party'] ?? 1)) wlog('reply from paid guest ' . $g['name'] . ': said ' . $party . ' people, kept ' . (int)($g['party'] ?? 1) . ' (from $' . ($g['amount'] ?? 0) . ')');
      if (!empty($g['paid']) && $st !== ($g['status'] ?? '')) wlog('reply from paid guest ' . $g['name'] . ': ' . $st);
      $db['guests'][$i]['answered'] = date('c');
      return $db['guests'][$i];
    }
    return null;
  });
  if (!$g) fail('link', 404);
  out(['ok' => true, 'name' => $g['name'], 'status' => $st, 'party' => max(1, (int)($g['party'] ?? 1))]);
}

if ($a === 'remove') {
  // Switched off (audit F04): it deleted guests for good. Remove guests on the admin page, which keeps them in Recently removed.
  fail('remove guests on the admin page', 410);
  if ($method !== 'POST' || !is_org()) fail('org', 401);
  $key = phone_key($_POST['phone'] ?? '');
  if ($key === '') fail('no mobile: remove this guest from the admin page', 400);
  $gone = with_db(function (&$db) use ($key) {
    foreach ($db['guests'] as $i => $g) if (phone_key($g['phone']) === $key) { $n = $g['name']; array_splice($db['guests'], $i, 1); return $n; }
    return null;
  });
  header('Location: api.php?a=list&org=' . rawurlencode($_GET['org']) . ($gone !== null ? '&removed=' . rawurlencode($gone) : ''), true, 303);
  exit;
}

if ($a === 'list' || $a === 'csv') {
  if (!is_org()) { http_response_code(401); header('Content-Type: text/plain; charset=utf-8'); echo "This link needs the organiser code."; exit; }
  $guests = with_db(function (&$db) { return $db['guests']; });
  usort($guests, function ($x, $y) { return strcmp($x['at'], $y['at']); });
  if ($a === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="tamils-christmas-registrations.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['#', 'Name', 'Mobile', 'Email', 'Registered']);
    foreach ($guests as $i => $g) {
      // Stop Excel treating a leading = + - @ as a formula.
      $row = array_map(function ($v) { return preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v; }, [$g['name'], $g['phone'], $g['email']]);
      fputcsv($f, array_merge([$i + 1], $row, [substr($g['at'], 0, 16)]));
    }
    exit;
  }
  header('Content-Type: text/html; charset=utf-8');
  $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
  $code = $e($_GET['org']);
  echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
    . '<title>Registrations - Tamils in Railway Christmas 2026</title><style>body{font:16px/1.5 system-ui,sans-serif;background:#f6f4ef;color:#1d2b22;margin:0;padding:20px}'
    . 'h1{color:#12452f;font-size:24px;margin:0 0 4px}p{margin:0 0 16px;color:#5b665e}a.b{display:inline-block;background:#12452f;color:#fff;padding:10px 18px;border-radius:999px;text-decoration:none;font-weight:600;margin:0 8px 16px 0}'
    . 'table{border-collapse:collapse;width:100%;background:#fff;border-radius:12px;overflow:hidden}th,td{text-align:left;padding:10px 12px;border-bottom:1px solid #e6e1d4;font-size:15px}th{background:#eef1e8;color:#12452f}button{font:inherit;font-size:14px;border:1px solid #c9c2b0;background:#fff;color:#8a1f24;border-radius:999px;padding:6px 12px;cursor:pointer}button.y{background:#b3262d;color:#fff;border-color:#b3262d}.note{background:#fff4d6;padding:10px 14px;border-radius:10px;color:#5b4a12}</style></head><body>'
    . '<h1>Registrations</h1><p>Tamils in Railway Christmas Celebration 2026 &middot; ' . count($guests) . ' registered</p>'
    . (isset($_GET['removed']) ? '<p class="note">Removed: ' . $e($_GET['removed']) . '</p>' : '')
    . '<a class="b" href="api.php?a=csv&amp;org=' . $code . '">Download for Excel</a><a class="b" href="api.php?a=list&amp;org=' . $code . '">Refresh</a>'
    . '<table><tr><th>#</th><th>Name</th><th>Mobile</th><th>Email</th><th>Registered</th><th></th></tr>';
  foreach ($guests as $i => $g) {
    echo '<tr><td>' . ($i + 1) . '</td><td>' . $e($g['name']) . '</td><td><a href="tel:' . $e(preg_replace('/[^\d+]/', '', $g['phone'])) . '">' . $e($g['phone']) . '</a></td><td>' . $e($g['email']) . '</td><td>' . $e(substr($g['at'], 0, 10)) . '</td><td>' . '<small>remove on the admin page</small>' . '</td></tr>';
  }
  echo '</table></body></html>';
  exit;
}

fail('unknown', 404);
