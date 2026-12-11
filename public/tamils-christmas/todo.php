<?php
// Otonus Events: the group to-do list (simple task builder). Same tasks as the admin Tasks tab (db.tasks).
// Two kinds of link:
//   todo.html#s=CODE   group link for the organisers' WhatsApp group: tick Done, undo, add a note, add a missing item. No sign-in.
//   todo.html#org=CODE an admin's own link: same list + "Send update" message + make / replace the group link.
// Every change is logged (task log + changes.log). A tick carries the status the phone saw; if someone else
// changed it first, the save is refused and the page refreshes (hub rule 7, no silent last-write-wins).
define('LIB_ONLY', 1);
require __DIR__ . '/api.php';
header('X-Robots-Tag: noindex, nofollow');

$a = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('post', 405);

function org_of($code) {
  $g = strtolower(preg_replace('/[^a-f0-9]/i', '', (string)$code));
  if (strlen($g) < 24) return null;
  $h = hash('sha256', $g);
  if (hash_equals(ADMIN_HASH, $h)) return 'SURESH';
  $l = is_file(data_dir() . '/admins.json') ? json_decode(file_get_contents(data_dir() . '/admins.json'), true) : [];
  foreach (is_array($l) ? $l : [] as $x) if (!empty($x['hash']) && hash_equals($x['hash'], $h)) return $x['name'];
  return null;
}
$admin = org_of($in['org'] ?? '');
$s = strtolower(preg_replace('/[^a-f0-9]/i', '', (string)($in['s'] ?? '')));
$db0 = with_db(function (&$db) { return $db; });
$group = strlen($s) === 24 && !empty($db0['todo_tok']) && hash_equals($db0['todo_tok'], $s);
if (!$admin && !$group) { wlog('to-do: refused ' . preg_replace('/[^a-z_]/', '', $a) . ' (link not recognised)'); fail($s ? 'replaced' : 'code', 403); }

// What a phone sees. Notes keep only who/what/when; no phone numbers ever.
function pub($t) {
  return ['id' => $t['id'], 'title' => $t['title'], 'who' => $t['who'] ?? '', 'due' => $t['due'] ?? '', 'note' => $t['note'] ?? '',
    'status' => $t['status'] ?? 'todo', 'done_by' => $t['done_by'] ?? '', 'due_at' => $t['due_at'] ?? '', 'done_at' => $t['done_at'] ?? '', 'upd' => $t['upd'] ?? '', 'upd_by' => $t['upd_by'] ?? '',
    'notes' => array_values($t['notes'] ?? [])];
}
function view($db, $admin) {
  $r = ['ok' => true, 'tasks' => array_map('pub', $db['tasks'] ?? []), 'admin' => $admin ?: null];
  if ($admin) $r['s'] = $db['todo_tok'] ?? '';
  return $r;
}
// Name typed on the phone ("Who are you?"). Kept short; shown next to each change.
$by = str_in($in, 'by', 40);
if ($admin && $by === '') $by = $admin;
function tlog(&$t, $by, $what) { $t['log'] = array_slice(array_merge($t['log'] ?? [], [['at' => date('c'), 'by' => $by, 'what' => $what]]), -40); }

// Due date and time, as the phone's local time (Toronto): 2026-12-12T16:00. Empty = no time set.
function due_in($in) { $v = (string)($in['due_at'] ?? ''); return preg_match('/^20\d\d-[01]\d-[0-3]\dT[0-2]\d:[0-5]\d$/', $v) ? $v : ''; }
if ($a === 'list') out(view($db0, $admin));

if (in_array($a, ['done', 'undo', 'cancel', 'note', 'add'], true) && $by === '') fail('name');

// Tick Done or put it back to not done. Refused if the task changed since the phone loaded it.
if ($a === 'done' || $a === 'undo' || $a === 'cancel') {
  $id = (string)($in['id'] ?? ''); $was = (string)($in['was'] ?? '');
  $res = with_db(function (&$db) use ($id, $was, $a, $by) {
    foreach ($db['tasks'] ?? [] as $i => $t) {
      if ($t['id'] !== $id) continue;
      $now = $t['status'] ?? 'todo';
      if ($was !== $now) return ['stale' => true, 'db' => $db];
      $new = $a === 'done' ? 'done' : ($a === 'cancel' ? 'cancelled' : 'todo');
      if ($now === $new) return ['db' => $db];
      $db['tasks'][$i]['status'] = $new; $db['tasks'][$i]['done_by'] = $a === 'done' ? $by : ''; $db['tasks'][$i]['done_at'] = $a === 'done' ? date('c') : '';
      $db['tasks'][$i]['upd'] = date('c'); $db['tasks'][$i]['upd_by'] = $by;
      tlog($db['tasks'][$i], $by, "status $now -> $new");
      return ['db' => $db, 'changed' => "$now -> $new"];
    }
    return ['gone' => true, 'db' => $db];
  });
  if (!empty($res['changed'])) wlog("to-do: $by set '$id' " . $res['changed']);
  $v = view($res['db'], $admin);
  if (!empty($res['stale'])) { $v['ok'] = false; $v['error'] = 'stale'; }
  if (!empty($res['gone'])) { $v['ok'] = false; $v['error'] = 'gone'; }
  out($v);
}

// Set or change a task's due date and time. Refused if it changed since the phone loaded it.
if ($a === 'due') {
  if (!$admin) fail('admin', 403); // only organisers with the admin link set dates and times
  $id = (string)($in['id'] ?? ''); $was = (string)($in['was'] ?? ''); $new = due_in($in);
  if ($new === '' && (string)($in['due_at'] ?? '') !== '') fail('input');
  $res = with_db(function (&$db) use ($id, $was, $new, $by) {
    foreach ($db['tasks'] ?? [] as $i => $t) {
      if ($t['id'] !== $id) continue;
      $now = $t['due_at'] ?? '';
      if ($was !== $now) return ['stale' => true, 'db' => $db];
      if ($now === $new) return ['db' => $db];
      $db['tasks'][$i]['due_at'] = $new; $db['tasks'][$i]['upd'] = date('c'); $db['tasks'][$i]['upd_by'] = $by;
      tlog($db['tasks'][$i], $by, "due '" . $now . "' -> '" . $new . "'");
      return ['db' => $db, 'changed' => "'$now' -> '$new'"];
    }
    return ['gone' => true, 'db' => $db];
  });
  if (!empty($res['changed'])) wlog("to-do: $by set due on '$id' " . $res['changed']);
  $v = view($res['db'], $admin);
  if (!empty($res['stale'])) { $v['ok'] = false; $v['error'] = 'stale'; }
  if (!empty($res['gone'])) { $v['ok'] = false; $v['error'] = 'gone'; }
  out($v);
}

// A short note on a task ("only found 2 packs", "need someone to pick it up"). Notes are added, never edited.
if ($a === 'note') {
  $id = (string)($in['id'] ?? ''); $text = str_in($in, 'text', 200);
  $risk = !empty($in['risk']); // "Need help" marks the task Needs help; a plain note means on track
  $ask = $risk ? str_in($in, 'ask', 40) : ''; // who was asked to help (picked from the task people); shown on the card
  if ($text === '') fail('input');
  $res = with_db(function (&$db) use ($id, $text, $by, $risk, $ask) {
    foreach ($db['tasks'] ?? [] as $i => $t) {
      if ($t['id'] !== $id) continue;
      if (count($t['notes'] ?? []) >= 30) return ['full' => true, 'db' => $db];
      $nn = $t['notes'] ?? []; $last = $nn ? $nn[count($nn) - 1] : null; // same note sent twice (double tap / slow Wi-Fi): keep one
      if ($last && $last['by'] === $by && $last['text'] === $text && !empty($last['risk']) === $risk && ($last['ask'] ?? '') === $ask) return ['db' => $db, 'ok' => true, 'same' => true];
      $note = ['by' => $by, 'text' => $text, 'at' => date('c'), 'risk' => $risk]; if ($ask !== '') $note['ask'] = $ask;
      $db['tasks'][$i]['notes'][] = $note;
      $db['tasks'][$i]['upd'] = date('c'); $db['tasks'][$i]['upd_by'] = $by;
      tlog($db['tasks'][$i], $by, ($risk ? 'needs help' . ($ask !== '' ? " (asked $ask)" : '') . ': ' : 'note: ') . $text);
      return ['db' => $db, 'ok' => true];
    }
    return ['gone' => true, 'db' => $db];
  });
  if (!empty($res['ok']) && empty($res['same'])) wlog("to-do: $by " . ($risk ? 'asked for help' . ($ask !== '' ? " from $ask" : '') : 'noted') . " on '$id': $text");
  $v = view($res['db'], $admin);
  if (empty($res['ok'])) { $v['ok'] = false; $v['error'] = !empty($res['full']) ? 'full' : 'gone'; }
  out($v);
}

// Something we forgot: anyone on the list can add an item (who / by when optional).
if ($a === 'add') {
  $title = str_in($in, 'title', 120);
  if ($title === '') fail('input');
  $row = ['id' => bin2hex(random_bytes(6)), 'title' => $title, 'who' => str_in($in, 'who', 60), 'due' => '', 'due_at' => $admin ? due_in($in) : '', 'note' => '',
    'status' => 'todo', 'by' => $by, 'at' => date('c'), 'upd' => date('c'), 'upd_by' => $by, 'from_group' => !$admin];
  tlog($row, $by, 'added');
  $res = with_db(function (&$db) use ($row) {
    $db['tasks'] = $db['tasks'] ?? [];
    if (count($db['tasks']) >= 300) return ['full' => true, 'db' => $db];
    foreach ($db['tasks'] as $t) if (strtolower($t['title']) === strtolower($row['title']) && ($t['status'] ?? '') !== 'done') return ['dup' => true, 'db' => $db];
    $db['tasks'][] = $row; return ['db' => $db, 'ok' => true];
  });
  if (!empty($res['ok'])) wlog("to-do: $by added '" . $row['id'] . "': $title");
  $v = view($res['db'], $admin);
  if (empty($res['ok'])) { $v['ok'] = false; $v['error'] = !empty($res['dup']) ? 'dup' : 'full'; }
  out($v);
}

// Admins only: make the group link, or replace it (the old one stops working).
if ($a === 'link') {
  if (!$admin) fail('admin', 403);
  $new = !empty($in['new']);
  $db = with_db(function (&$db) use ($new) { if ($new || empty($db['todo_tok'])) $db['todo_tok'] = bin2hex(random_bytes(12)); return $db; });
  wlog("to-do: $admin " . ($new ? 'replaced' : 'opened') . ' the group link');
  out(view($db, $admin));
}

fail('unknown', 404);
