<?php
// Otonus Events platform API: sign-in (phone code, Google, email code, owner link), My events, create and manage events,
// and the public side of an event (see it, join with a name).
require __DIR__ . '/lib.php';

$a = $_GET['a'] ?? '';
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

// Events SURESH ran before the platform; listed on his screen, managed with their own admin links.
const EARLIER = [
  ['key' => 'tamils-xmas26', 'title' => "Tamils in Railway Christmas Celebration", 'date' => '2026-12-12', 'url' => '/tamils-christmas/', 'note' => 'Manage with your Tamils Christmas admin link'],
  ['key' => 'bala50-auagyg', 'title' => "Bala's 50th birthday", 'date' => '2026-12-06', 'url' => '/bala-birthday/', 'note' => 'Manage with your party desk link'],
];

function user_out($u) { return ['id' => $u['id'], 'name' => $u['name'] ?? '', 'email' => $u['email'] ?? '', 'phone' => $u['phone'] ?? '', 'role' => $u['role'] ?? 'organiser',
  'photo' => is_file(photo_path($u['id'])) ? 'api.php?a=photo&u=' . $u['id'] . '&v=' . filemtime(photo_path($u['id'])) : '', 'since' => substr($u['at'] ?? '', 0, 10)]; }
function photo_path($uid) { return data_dir() . '/photos/' . preg_replace('/[^a-f0-9]/', '', $uid) . '.jpg'; }
function event_card($ev, $u) {
  return ['id' => $ev['id'], 'slug' => $ev['slug'], 'title' => $ev['title'], 'type' => $ev['type'], 'date' => $ev['date'], 'time' => $ev['time'],
    'venue' => $ev['venue'], 'access' => $ev['access'], 'guests' => count($ev['guests'] ?? []),
    'mine' => ($ev['by'] ?? '') === $u['id'], 'by_name' => $ev['by_name'] ?? ''];
}
function need_user() { $u = current_user(); if (!$u) fail('signin', 401); return $u; }
function code_hash($kind, $who, $code) { return hash('sha256', "$kind|$who|$code"); }

if ($a === 'methods') out(['ok' => true] + methods());

// ---------- sign-in ----------
if ($a === 'email_start' && $post) {
  $email = email_key(str_in($in, 'email', 120));
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('email');
  $code = (string)random_int(100000, 999999);
  $ok = with_db(function (&$db) use ($email, $code, $ip) {
    if (!rate_ok($db, "e|$email", 6) || !rate_ok($db, "ip|$ip", 40)) return 'slow';
    $db['codes']["email|$email"] = ['h' => code_hash('email', $email, $code), 'exp' => time() + CODE_MINUTES * 60, 'tries' => 0];
    return 'ok';
  });
  if ($ok === 'slow') fail('slow', 429);
  if (!send_mail($email, "Your Otonus Events code: $code", "Your sign-in code is $code\n\nIt works for " . CODE_MINUTES . " minutes. If you did not ask for it, ignore this email.\n\nOtonus Events\n")) fail('mail', 500);
  out(['ok' => true]);
}
if ($a === 'phone_start' && $post) {
  if (!methods()['phone']) fail('off', 400);
  $phone = phone_e164(str_in($in, 'phone', 30));
  if ($phone === '') fail('phone');
  $ok = with_db(function (&$db) use ($phone, $ip) { return rate_ok($db, "p|$phone", 5) && rate_ok($db, "ip|$ip", 40); });
  if (!$ok) fail('slow', 429);
  if (!sms_start($phone)) fail('sms', 502);
  out(['ok' => true]);
}
if (($a === 'email_verify' || $a === 'phone_verify') && $post) {
  $kind = $a === 'email_verify' ? 'email' : 'phone';
  $who = $kind === 'email' ? email_key(str_in($in, 'email', 120)) : phone_e164(str_in($in, 'phone', 30));
  $code = preg_replace('/\D/', '', str_in($in, 'code', 10));
  if ($who === '' || strlen($code) !== 6) fail('code');
  if ($kind === 'phone') { if (!methods()['phone'] || !sms_check($who, $code)) fail('code'); }
  $res = with_db(function (&$db) use ($kind, $who, $code) {
    if ($kind === 'email') {
      $c = $db['codes']["email|$who"] ?? null;
      if (!$c || $c['exp'] < time() || $c['tries'] >= 5) { unset($db['codes']["email|$who"]); return 'code'; }
      if (!hash_equals($c['h'], code_hash('email', $who, $code))) { $db['codes']["email|$who"]['tries']++; return 'code'; }
      unset($db['codes']["email|$who"]);
    }
    $uid = user_for($db, $kind, $who);
    start_session($db, $uid);
    return 'ok';
  });
  if ($res !== 'ok') fail($res);
  out(['ok' => true]);
}
if ($a === 'google' && $post) {
  if (!methods()['google']) fail('off', 400);
  $g = google_email(str_in($in, 'credential', 4000));
  if (!$g || $g['email'] === '') fail('google');
  with_db(function (&$db) use ($g) { $uid = user_for($db, 'email', $g['email'], $g['name']); start_session($db, $uid); });
  out(['ok' => true]);
}
// Carry-over from the private links people already have (?org=CODE):
//  - SURESH's owner code signs him in as the owner;
//  - a helper link from an earlier event's admin page (only its hash is kept there) signs that helper in,
//    with the name and email the owner gave them, and links them to that event. Nothing on the old page changes.
const LEGACY = ['tamils-xmas26'];
if ($a === 'link' && $post) {
  $given = strtolower(preg_replace('/[^a-fA-F0-9]/', '', str_in($in, 'org', 200)));
  $ok = with_db(function (&$db) use ($ip) { return rate_ok($db, "link|$ip", 20); });
  if (!$ok) fail('slow', 429);
  if (strlen($given) < 24) fail('link', 401);
  $h = hash('sha256', $given);
  if (hash_equals(OWNER_LINK_HASH, $h)) { with_db(function (&$db) { start_session($db, owner_id($db)); }); out(['ok' => true, 'as' => 'owner']); }
  foreach (LEGACY as $slug) {
    $f = dirname(data_dir()) . "/$slug/admins.json";
    $list = is_file($f) ? json_decode(file_get_contents($f), true) : [];
    foreach (is_array($list) ? $list : [] as $x) {
      if (empty($x['hash']) || !hash_equals($x['hash'], $h)) continue;
      $name = mb_substr(trim((string)($x['name'] ?? '')), 0, 60);
      $email = email_key($x['email'] ?? '');
      with_db(function (&$db) use ($slug, $x, $name, $email) {
        $uid = filter_var($email, FILTER_VALIDATE_EMAIL) ? user_for($db, 'email', $email, $name) : user_for($db, 'legacy', "$slug:" . $x['id'], $name);
        $l = $db['users'][$uid]['linked'] ?? [];
        if (!in_array($slug, $l, true)) $l[] = $slug;
        $db['users'][$uid]['linked'] = $l;
        start_session($db, $uid);
      });
      out(['ok' => true, 'as' => 'helper']);
    }
  }
  fail('link', 401);
}
if ($a === 'signout' && $post) { end_session(); out(['ok' => true]); }

// ---------- signed-in ----------
if ($a === 'me') {
  $u = current_user();
  if (!$u) out(['ok' => true, 'user' => null]);
  $db = with_db(function (&$db) { return $db; });
  $events = [];
  foreach ($db['events'] as $ev) if (can_manage($u, $ev)) $events[] = event_card($ev, $u);
  usort($events, function ($x, $y) { return strcmp($x['date'], $y['date']); });
  out(['ok' => true, 'user' => user_out($u), 'events' => $events, 'earlier' => array_values(array_filter(EARLIER, function ($e) use ($u) { return $u['role'] === 'owner' || in_array($e['key'], $u['linked'] ?? [], true); }))]);
}
if ($a === 'name' && $post) {
  $u = need_user(); $name = str_in($in, 'name', 60);
  if ($name === '') fail('name');
  with_db(function (&$db) use ($u, $name) { $db['users'][$u['id']]['name'] = $name; });
  out(['ok' => true]);
}
if ($a === 'create' && $post) {
  $u = need_user();
  $title = str_in($in, 'title', 90); $type = str_in($in, 'type', 60);
  $date = str_in($in, 'date', 10); $time = str_in($in, 'time', 5); $venue = str_in($in, 'venue', 160);
  $access = str_in($in, 'access', 10) === 'approve' ? 'approve' : 'open';
  if ($title === '') fail('title');
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) fail('date');
  if ($time !== '' && !preg_match('/^\d{2}:\d{2}$/', $time)) fail('time');
  $ev = with_db(function (&$db) use ($u, $title, $type, $date, $time, $venue, $access) {
    if (!rate_ok($db, 'create|' . $u['id'], 30)) return null;
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-') ?: 'event';
    $slug = substr($base, 0, 32) . '-' . substr(new_id(3), 0, 4);
    $id = new_id(6);
    $db['events'][$id] = ['id' => $id, 'slug' => $slug, 'title' => $title, 'type' => $type, 'date' => $date, 'time' => $time, 'venue' => $venue,
      'access' => $access, 'by' => $u['id'], 'by_name' => $u['name'] ?: ($u['email'] ?? $u['phone'] ?? ''), 'organisers' => [], 'guests' => [], 'at' => date('c')];
    return $db['events'][$id];
  });
  if (!$ev) fail('slow', 429);
  out(['ok' => true, 'event' => event_card($ev, $u)]);
}
function managed_event($id, $u) {
  $db = with_db(function (&$db) { return $db; });
  $ev = $db['events'][$id] ?? null;
  if (!can_manage($u, $ev)) fail('event', 404);
  return $ev;
}
if ($a === 'event') {
  $u = need_user(); $ev = managed_event((string)($_GET['id'] ?? ''), $u);
  out(['ok' => true, 'event' => event_card($ev, $u), 'organisers' => $ev['organisers'] ?? [], 'guests' => array_values($ev['guests'] ?? []),
    'can_delete' => $u['role'] === 'owner' || ($ev['by'] ?? '') === $u['id']]);
}
if (($a === 'org_add' || $a === 'org_remove') && $post) {
  $u = need_user(); $id = str_in($in, 'id', 20); managed_event($id, $u);
  $raw = str_in($in, 'who', 120);
  $who = filter_var(email_key($raw), FILTER_VALIDATE_EMAIL) ? email_key($raw) : phone_e164($raw);
  if ($who === '') fail('who');
  with_db(function (&$db) use ($id, $who, $a) {
    $l = $db['events'][$id]['organisers'] ?? [];
    $l = array_values(array_filter($l, function ($x) use ($who) { return $x !== $who; }));
    if ($a === 'org_add') $l[] = $who;
    $db['events'][$id]['organisers'] = array_slice($l, 0, 30);
  });
  out(['ok' => true]);
}
if ($a === 'guest_set' && $post) {
  $u = need_user(); $id = str_in($in, 'id', 20); managed_event($id, $u);
  $gid = str_in($in, 'gid', 20); $st = str_in($in, 'status', 10);
  if (!in_array($st, ['in', 'waiting', 'no'], true)) fail('status');
  with_db(function (&$db) use ($id, $gid, $st) { if (isset($db['events'][$id]['guests'][$gid])) $db['events'][$id]['guests'][$gid]['status'] = $st; });
  out(['ok' => true]);
}
if ($a === 'delete' && $post) {
  $u = need_user(); $id = str_in($in, 'id', 20); $ev = managed_event($id, $u);
  if (!($u['role'] === 'owner' || ($ev['by'] ?? '') === $u['id'])) fail('event', 403);
  with_db(function (&$db) use ($id) { unset($db['events'][$id]); });
  out(['ok' => true]);
}

// ---------- profile ----------
// Add or change your email or mobile: it must be checked with a code first, and can't belong to someone else.
if (($a === 'add_email_start' || $a === 'add_phone_start') && $post) {
  $u = need_user();
  if ($a === 'add_email_start') {
    $email = email_key(str_in($in, 'email', 120));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('email');
    $code = (string)random_int(100000, 999999);
    $r = with_db(function (&$db) use ($u, $email, $code, $ip) {
      foreach ($db['users'] as $id => $x) if (($x['email'] ?? '') === $email && $id !== $u['id']) return 'taken';
      if (!rate_ok($db, "e|$email", 6) || !rate_ok($db, "ip|$ip", 40)) return 'slow';
      $db['codes']["add|{$u['id']}|$email"] = ['h' => code_hash('add', $email, $code), 'exp' => time() + CODE_MINUTES * 60, 'tries' => 0];
      return 'ok';
    });
    if ($r !== 'ok') fail($r, $r === 'slow' ? 429 : 400);
    if (!send_mail($email, "Your Otonus Events code: $code", "Use this code to add this email to your Otonus Events profile: $code\n\nIt works for " . CODE_MINUTES . " minutes.\n")) fail('mail', 500);
    out(['ok' => true]);
  }
  if (!methods()['phone']) fail('off');
  $phone = phone_e164(str_in($in, 'phone', 30));
  if ($phone === '') fail('phone');
  $r = with_db(function (&$db) use ($u, $phone, $ip) {
    foreach ($db['users'] as $id => $x) if (($x['phone'] ?? '') === $phone && $id !== $u['id']) return 'taken';
    return (rate_ok($db, "p|$phone", 5) && rate_ok($db, "ip|$ip", 40)) ? 'ok' : 'slow';
  });
  if ($r !== 'ok') fail($r, $r === 'slow' ? 429 : 400);
  if (!sms_start($phone)) fail('sms', 502);
  out(['ok' => true]);
}
if (($a === 'add_email_verify' || $a === 'add_phone_verify') && $post) {
  $u = need_user();
  $kind = $a === 'add_email_verify' ? 'email' : 'phone';
  $who = $kind === 'email' ? email_key(str_in($in, 'email', 120)) : phone_e164(str_in($in, 'phone', 30));
  $code = preg_replace('/\D/', '', str_in($in, 'code', 10));
  if ($who === '' || strlen($code) !== 6) fail('code');
  if ($kind === 'phone' && (!methods()['phone'] || !sms_check($who, $code))) fail('code');
  $r = with_db(function (&$db) use ($u, $kind, $who, $code) {
    if ($kind === 'email') {
      $k = "add|{$u['id']}|$who"; $c = $db['codes'][$k] ?? null;
      if (!$c || $c['exp'] < time() || $c['tries'] >= 5) { unset($db['codes'][$k]); return 'code'; }
      if (!hash_equals($c['h'], code_hash('add', $who, $code))) { $db['codes'][$k]['tries']++; return 'code'; }
      unset($db['codes'][$k]);
    }
    foreach ($db['users'] as $id => $x) if (($x[$kind] ?? '') === $who && $id !== $u['id']) return 'taken';
    $db['users'][$u['id']][$kind] = $who;
    if ($kind === 'email' && $who === OWNER_EMAIL) $db['users'][$u['id']]['role'] = 'owner';
    return 'ok';
  });
  if ($r !== 'ok') fail($r);
  out(['ok' => true]);
}
// Profile photo: the page shrinks it to 400 px JPEG first; the server checks it really is an image.
if ($a === 'photo_set' && $post) {
  $u = need_user();
  $data = (string)($in['jpg'] ?? '');
  if (strpos($data, 'data:image/jpeg;base64,') !== 0 || strlen($data) > 700000) fail('photo');
  $bin = base64_decode(substr($data, 23), true);
  $info = $bin ? @getimagesizefromstring($bin) : false;
  if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] > 1200 || $info[1] > 1200) fail('photo');
  if (!is_dir(data_dir() . '/photos')) @mkdir(data_dir() . '/photos', 0700, true);
  $f = photo_path($u['id']);
  if (file_put_contents("$f.tmp", $bin) !== strlen($bin)) fail('storage', 507);
  rename("$f.tmp", $f);
  out(['ok' => true]);
}
if ($a === 'photo_remove' && $post) { $u = need_user(); @unlink(photo_path($u['id'])); out(['ok' => true]); }
if ($a === 'photo') {
  $f = photo_path((string)($_GET['u'] ?? ''));
  if (!is_file($f)) { http_response_code(404); exit; }
  header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=86400'); readfile($f); exit;
}
// Delete my account: events I made pass to the owner (guests keep their link), and I am signed out everywhere.
if ($a === 'delete_account' && $post) {
  $u = need_user();
  if ($u['role'] === 'owner') fail('owner');
  with_db(function (&$db) use ($u) {
    $oid = owner_id($db);
    foreach ($db['events'] as $id => $ev) if (($ev['by'] ?? '') === $u['id']) { $db['events'][$id]['by'] = $oid; $db['events'][$id]['by_name'] .= ' (account deleted)'; }
    foreach ($db['sessions'] as $h => $s) if ($s['uid'] === $u['id']) unset($db['sessions'][$h]);
    unset($db['users'][$u['id']]);
  });
  @unlink(photo_path($u['id']));
  end_session();
  out(['ok' => true]);
}
if ($a === 'signout_all' && $post) {
  $u = need_user();
  with_db(function (&$db) use ($u) { foreach ($db['sessions'] as $h => $s) if ($s['uid'] === $u['id']) unset($db['sessions'][$h]); });
  end_session(); out(['ok' => true]);
}
// ---------- owner settings: sign-in keys typed on the owner's own screen, kept in config.json on the server ----------
const KEYS = ['google_client_id', 'twilio_sid', 'twilio_token', 'twilio_verify_sid'];
if ($a === 'settings') {
  $u = need_user(); if ($u['role'] !== 'owner') fail('owner', 403);
  $c = config(); $set = [];
  foreach (KEYS as $k) $set[$k] = !empty($c[$k]) ? ($k === 'twilio_token' ? 'saved' : substr($c[$k], 0, 6) . '…' . substr($c[$k], -4)) : '';
  $ml = is_file(data_dir() . '/mail-log.json') ? (json_decode(file_get_contents(data_dir() . '/mail-log.json'), true) ?: []) : [];
  out(['ok' => true, 'keys' => $set, 'mail_log' => array_reverse(array_slice($ml, -10)), 'tz' => date('T')] + methods());
}
if ($a === 'mail_test' && $post) {
  $u = need_user(); if ($u['role'] !== 'owner') fail('owner', 403);
  $to = email_key(str_in($in, 'to', 120));
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) fail('email');
  $ok = send_mail($to, 'Test from Otonus Events ' . date('g:i A'), "This is a test email from otonus.ai/events, sent at " . date('g:i:s A T') . ".\nIf you can read this, sign-in codes to this address will arrive too.\n");
  out(['ok' => $ok, 'error' => $ok ? null : 'mail']);
}
if ($a === 'settings_save' && $post) {
  $u = need_user(); if ($u['role'] !== 'owner') fail('owner', 403);
  $pat = ['google_client_id' => '/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', 'twilio_sid' => '/^AC[a-f0-9]{32}$/',
    'twilio_token' => '/^[a-f0-9]{32}$/', 'twilio_verify_sid' => '/^VA[a-f0-9]{32}$/'];
  $c = config();
  foreach (KEYS as $k) {
    $v = trim((string)($in[$k] ?? ''));
    if ($v === '') continue;
    if ($v === '-') { unset($c[$k]); continue; }
    if (!preg_match($pat[$k], $v)) fail("bad_$k");
    $c[$k] = $v;
  }
  $f = data_dir() . '/config.json'; $j = json_encode($c);
  if (file_put_contents("$f.tmp", $j) !== strlen($j)) fail('storage', 507);
  @chmod("$f.tmp", 0600); rename("$f.tmp", $f);
  out(['ok' => true]);
}

// ---------- public side of an event ----------
function by_slug($slug) {
  $db = with_db(function (&$db) { return $db; });
  foreach ($db['events'] as $ev) if ($ev['slug'] === $slug) return $ev;
  return null;
}
if ($a === 'public') {
  $ev = by_slug(str_in($_GET, 's', 60));
  if (!$ev) fail('event', 404);
  out(['ok' => true, 'event' => ['title' => $ev['title'], 'type' => $ev['type'], 'date' => $ev['date'], 'time' => $ev['time'], 'venue' => $ev['venue'], 'access' => $ev['access'], 'host' => $ev['by_name'] ?? '']]);
}
if ($a === 'join' && $post) {
  if (str_in($in, 'hp', 50) !== '') out(['ok' => true, 'status' => 'in']); // spam trap
  $slug = str_in($in, 's', 60); $name = str_in($in, 'name', 80);
  if ($name === '') fail('name');
  $ev = by_slug($slug);
  if (!$ev) fail('event', 404);
  $res = with_db(function (&$db) use ($ev, $name, $ip) {
    if (!rate_ok($db, "join|$ip", 300)) return null;
    $guests = $db['events'][$ev['id']]['guests'] ?? [];
    if (count($guests) >= 2000) return null;
    $gid = new_id(5);
    $st = $ev['access'] === 'approve' ? 'waiting' : 'in';
    $db['events'][$ev['id']]['guests'][$gid] = ['id' => $gid, 'name' => $name, 'status' => $st, 'at' => date('c')];
    return ['gid' => $gid, 'status' => $st];
  });
  if (!$res) fail('slow', 429);
  out(['ok' => true] + $res);
}
fail('action', 404);
