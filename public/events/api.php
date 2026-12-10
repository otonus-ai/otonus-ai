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
  ['title' => "Tamils in Railway Christmas Celebration", 'date' => '2026-12-12', 'url' => '/tamils-christmas/', 'note' => 'Manage with your Tamils Christmas admin link'],
  ['title' => "Bala's 50th birthday", 'date' => '2026-12-06', 'url' => '/bala-birthday/', 'note' => 'Manage with your party desk link'],
];

function user_out($u) { return ['name' => $u['name'] ?? '', 'email' => $u['email'] ?? '', 'phone' => $u['phone'] ?? '', 'role' => $u['role'] ?? 'organiser']; }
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
// SURESH's existing private organiser link (?org=CODE) signs him in as the owner.
if ($a === 'link' && $post) {
  $given = strtolower(preg_replace('/[^a-fA-F0-9]/', '', str_in($in, 'org', 200)));
  $ok = with_db(function (&$db) use ($ip) { return rate_ok($db, "link|$ip", 20); });
  if (!$ok) fail('slow', 429);
  if (strlen($given) < 24 || !hash_equals(OWNER_LINK_HASH, hash('sha256', $given))) fail('link', 401);
  with_db(function (&$db) { start_session($db, owner_id($db)); });
  out(['ok' => true]);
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
  out(['ok' => true, 'user' => user_out($u), 'events' => $events, 'earlier' => ($u['role'] === 'owner') ? EARLIER : []]);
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
