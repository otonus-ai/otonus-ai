<?php
// Otonus Events: organiser admin page back end (Tamils in Railway Christmas 2026).
// Sign-in = a private admin link (?org=CODE). SURESH's code is the owner (ADMIN_HASH in api.php);
// he adds helper admins here, each with their own code. Only hashes are stored.
define('LIB_ONLY', 1);
require __DIR__ . '/api.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); header('Pragma: no-cache'); header('Expires: 0'); header('X-LiteSpeed-Cache-Control: no-cache');

function admins_file() { return data_dir() . '/admins.json'; }
function admins() { $l = is_file(admins_file()) ? json_decode(file_get_contents(admins_file()), true) : []; return is_array($l) ? $l : []; }
function admins_save($l) { $j = json_encode(array_values($l)); file_put_contents(admins_file() . '.tmp', $j); rename(admins_file() . '.tmp', admins_file()); }
function settings() { $s = is_file(data_dir() . '/settings.json') ? json_decode(file_get_contents(data_dir() . '/settings.json'), true) : []; return (is_array($s) ? $s : []) + ['fee' => 0, 'fee_per' => 'family', 'announce' => '']; }
function settings_save($s) { $j = json_encode($s); file_put_contents(data_dir() . '/settings.tmp', $j); rename(data_dir() . '/settings.tmp', data_dir() . '/settings.json'); }

// SURESH's final payments list (11 Dec, 50 payments, 76 people, $5,320), encrypted. The key is not in this repo:
// it is only in his private link (load-list.html#k=...). Tapping the button there puts the list on the Guests tab once.
const PAYLIST_BLOB = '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';
const PAYLIST_N = 50, PAYLIST_PEOPLE = 76, PAYLIST_MONEY = 5320;
if (($_GET['a'] ?? '') === 'paylist_key' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $in = json_decode(file_get_contents('php://input'), true); $k = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string)($in['k'] ?? '')));
  $raw = base64_decode(PAYLIST_BLOB); $rows = strlen($k) === 64 ? json_decode((string)openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hex2bin($k), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)), true) : null;
  if (!is_array($rows)) { wlog('payments list link: wrong key'); fail('This link does not work. Nothing was changed.', 403); }
  foreach ($rows as $r) if (!is_string($r['name'] ?? null) || preg_match('/\d|:/', $r['name']) || fmod((float)$r['amount'], 70) != 0 || (int)$r['people'] !== (int)($r['amount'] / 70) || $r['people'] < 1 || $r['people'] > 6) fail('The list did not check out. Nothing was changed.', 422);
  if (count($rows) !== PAYLIST_N || array_sum(array_column($rows, 'amount')) != PAYLIST_MONEY || array_sum(array_column($rows, 'people')) !== PAYLIST_PEOPLE) fail('The list did not add up to 50 / 76 / $5,320. Nothing was changed.', 422);
  $res = with_db(function (&$db) use ($rows) {
    if (!empty($db['paylist_from_link'])) return ['done' => true];
    $dir = data_dir(); $ev = $dir . '/evidence-' . date('Y-m-d-His') . '-before-payments-list'; @mkdir($ev, 0700);
    foreach (['db.json', 'db.bak', 'changes.log', 'settings.json'] as $f) if (is_file("$dir/$f")) @copy("$dir/$f", "$ev/$f");
    if (!is_file("$ev/db.json") || @file_get_contents("$ev/db.json") !== @file_get_contents("$dir/db.json")) return ['error' => 'evidence'];
    $P = array_filter($db['guests'], function ($x) { return !empty($x['paid']); });
    $was = 'old guest records: ' . count($P) . ' paid, $' . array_sum(array_map(function ($x) { return (float)($x['amount'] ?? 0); }, $P)) . ' (kept as they are, no longer shown on Guests)';
    if (!empty($db['paylist'])) $db['paylist_history'] = array_slice(array_merge($db['paylist_history'] ?? [], [$db['paylist']]), -20);
    $db['paylist'] = ['at' => date('c'), 'by' => 'SURESH (his private link)', 'rows' => $rows]; $db['paylist_from_link'] = date('c');
    wlog('payments list put in from SURESH\'s private link: 50 payments, 76 people, $5320; ' . $was . '; evidence in ' . basename($ev));
    foreach ($rows as $r) wlog('payments list: ' . $r['name'] . ' $' . $r['amount'] . ' (' . $r['people'] . ')');
    return ['done' => false];
  });
  if (($res['error'] ?? '') === 'evidence') fail('The safety copy could not be saved, so nothing was changed.', 500);
  out(['ok' => true, 'already' => $res['done'], 'n' => PAYLIST_N, 'people' => PAYLIST_PEOPLE, 'money' => PAYLIST_MONEY]);
}

if (($_GET['a'] ?? '') === 'public_list' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $in = json_decode(file_get_contents('php://input'), true); $t = strtolower(preg_replace('/[^a-f0-9]/i', '', (string)($in['s'] ?? '')));
  $db = with_db(function (&$db) { return $db; });
  if (strlen($t) !== 24 || empty($db['share_tok']) || !hash_equals($db['share_tok'], $t)) fail('This link does not work.', 403);
  $rows = array_map(function ($r) { return ['name' => $r['name'], 'people' => (int)$r['people']]; }, $db['paylist']['rows'] ?? []);
  out(['ok' => true, 'rows' => $rows]); // names and head counts only: no money on the group page (SURESH, 11 Dec)
}

// Who is signing in?
function who() {
  $in = json_decode(file_get_contents('php://input'), true);
  $code = $_GET['org'] ?? ($_POST['org'] ?? (is_array($in) ? ($in['org'] ?? '') : ''));
  $given = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string)$code));
  if (strlen($given) < 24) return null;
  $h = hash('sha256', $given);
  if (hash_equals(ADMIN_HASH, $h)) return ['role' => 'owner', 'name' => 'SURESH', 'id' => 0];
  foreach (admins() as $x) if (hash_equals($x['hash'], $h)) return ['role' => 'helper', 'name' => $x['name'], 'id' => $x['id']];
  return null;
}
// A guest is found by their private tok (guests added from a payments list have no mobile), else by mobile.
function same_guest($g, $key, $tk) {
  if (tok_ok($tk)) return ($g['tok'] ?? '') === $tk;
  return $key !== '' && phone_key($g['phone'] ?? '') === $key;
}
function name_key($s) { return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z ]/', '', strtolower((string)$s)))); }
function bad_paid($g) { $st = settings(); $pr = (float)($st['fee'] ?? 0) > 0 ? (float)$st['fee'] : 70; $m = (float)($g['amount'] ?? 0);
  return !empty($g['paid']) && ($m > $pr * 6 || fmod($m, $pr) != 0); }
function guests_rev($g) { return substr(md5(json_encode($g)), 0, 16); }
function money($v) { return round(max(0, min(1000000, (float)$v)), 2); }

$me = who();
if (!$me) { wlog('refused admin request ' . preg_replace('/[^a-z_]/', '', (string)($_GET['a'] ?? '')) . ' (link not recognised)'); fail('org', 401); }
$a = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

// Everything the page needs in one go.
function state($me) {
  // Opening the admin writes nothing (audit F11): no head counts, statuses, tasks or tokens are changed on load.
  // The one-time jobs that used to run here have all run on the live data already.
  $db = with_db(function (&$db) {
    return $db;
  });
  $guests = array_values($db['guests']);
  foreach ($guests as $i => &$g) { $g['i'] = $i; $g['status'] = guest_status($g); if (!empty($g['paid']) && $g['status'] === 'invited') $g['status'] = 'coming'; /* shown only, not saved */ $g += ['paid' => false, 'amount' => 0, 'method' => '', 'note' => '', 'arrived' => false, 'party' => 1]; }
  unset($g);
  $budget = $db['budget'] ?? [];
  $tasks = $db['tasks'] ?? [];
  $admins = $me['role'] === 'owner' ? array_map(function ($x) { return ['id' => $x['id'], 'name' => $x['name'], 'email' => $x['email'], 'at' => $x['at']]; }, admins()) : [];
  return ['ok' => true, 'pl_rev' => pl_rev($db), 'paylist_removed' => array_slice($db['paylist_removed'] ?? [], -10), 'paylist' => $db['paylist'] ?? null, 'paylist_names' => $db['paylist_names'] ?? (object)[], 'final_list_done' => !empty($db['final_list_done']), 'final_list_result' => !empty($db['final_list_result']['open']) ? $db['final_list_result'] : null, 'rev' => guests_rev($db['guests']), 'me' => ['name' => $me['name'], 'role' => $me['role']], 'guests' => $guests, 'budget' => $budget, 'tasks' => $tasks, 'phones' => $db['phones'] ?? (object)[], 'removed' => array_map(function ($g) { return ['name' => $g['name'], 'tok' => $g['tok'] ?? '', 'at' => $g['removed_at'] ?? '', 'paid' => !empty($g['paid']), 'party' => (int)($g['party'] ?? 1)]; }, array_values(array_filter($db['removed'] ?? [], function ($g) { return !bad_paid($g); }))), 'team' => array_merge(['SURESH'], array_map(function ($x) { return $x['name']; }, admins())), 'settings' => settings(), 'admins' => $admins];
}

if ($a === 'state') out(state($me));

// Server check: which server answered, where the data lives, and what is saved right now. No secrets.
if ($a === 'diag') {
  $dir = data_dir(); clearstatcache();
  $db = json_decode(@file_get_contents("$dir/db.json"), true) ?: [];
  $rm = json_decode(@file_get_contents("$dir/room.json"), true) ?: [];
  $g = $db['guests'] ?? [];
  $t = function ($f) use ($dir) { return is_file("$dir/$f") ? date('D H:i:s', filemtime("$dir/$f")) : 'none'; };
  out(['ok' => true, 'server' => gethostname() . ' / ' . ($_SERVER['SERVER_ADDR'] ?? '?'), 'pid' => getmypid(),
    'folder' => (strpos($dir, '/otonus-events-data/') !== false ? 'outside the website (good): ' : 'INSIDE the website folder (fallback): ') . implode('/', array_slice(explode('/', $dir), -2)),
    'host' => $_SERVER['HTTP_HOST'] ?? '', 'now' => date('D H:i:s'),
    'version' => '2026-12-11 payments list', 'pl_people' => array_sum(array_column($db['paylist']['rows'] ?? [], 'people')), 'pl_n' => count($db['paylist']['rows'] ?? []), 'people' => array_sum(array_map(function ($x) { return guest_status($x) === 'coming' ? max(1, (int)($x['party'] ?? 1)) : 0; }, $g)), 'paid_people' => array_sum(array_map(function ($x) { return !empty($x['paid']) ? max(1, (int)($x['party'] ?? 1)) : 0; }, $g)), 'paid_money' => array_sum(array_map(function ($x) { return !empty($x['paid']) ? (float)($x['amount'] ?? 0) : 0; }, $g)), 'guests' => count($g), 'arrived' => count(array_filter($g, function ($x) { return !empty($x['arrived']); })),
    'guests_saved' => $t('db.json'), 'archived' => count($db['archive'] ?? []), 'posts' => count($rm['items'] ?? []), 'posts_saved' => $t('room.json'),
    'free_mb' => (int)(@disk_free_space($dir) / 1048576), 'writable' => is_writable($dir),
    'log' => array_slice(@file("$dir/changes.log", FILE_IGNORE_NEW_LINES) ?: [], -12),
    'pay_log' => array_slice(array_values(array_filter(@file("$dir/changes.log", FILE_IGNORE_NEW_LINES) ?: [], function ($l) { return stripos($l, 'payment') !== false || stripos($l, 'amount') !== false || stripos($l, 'removed') !== false; })), -25)]);
}

if ($a === 'guest' && $post) {
  $key = phone_key($in['phone'] ?? ''); $tk = $in['tok'] ?? '';
  $fields = $in['set'] ?? []; $was = is_array($in['was'] ?? null) ? $in['was'] : [];
  $ok = with_db(function (&$db) use ($key, $tk, $fields, $was, $me) {
    foreach ($db['guests'] as $i => $g) {
      if (!same_guest($g, $key, $tk)) continue;
      // Someone changed this guest after this page loaded: refuse rather than overwrite newer money values.
      if (array_key_exists('paid', $was) && (bool)$was['paid'] !== !empty($g['paid'])) return 'changed';
      if (array_key_exists('amount', $was) && abs((float)$was['amount'] - (float)($g['amount'] ?? 0)) > 0.001) return 'changed';
      if (array_key_exists('party', $was) && (int)($was['party'] ?: 1) !== (int)($g['party'] ?? 1)) return 'changed';
      // Money edits (paid, amount, people) must say what the page saw for all three, or they are refused (audit F01).
      $money = array_intersect(['paid', 'amount', 'party'], array_keys((array)$fields));
      if ($money && !(array_key_exists('paid', $was) && array_key_exists('amount', $was) && array_key_exists('party', $was))) return 'reload';
      if ($money) {
        // One rule for hand edits (audit F06): whole multiples of the Settings price, 1 to 6 people, people = amount / price, Paid needs an amount.
        $st = settings(); $pr = (float)($st['fee'] ?? 0) > 0 ? (float)$st['fee'] : 70;
        $nPaid = array_key_exists('paid', $fields) ? (bool)$fields['paid'] : !empty($g['paid']);
        $nAmt = array_key_exists('amount', $fields) ? money($fields['amount']) : (float)($g['amount'] ?? 0);
        $k = $nAmt / $pr;
        if ($nAmt != 0 && (abs($k - round($k)) > 0.0001 || round($k) < 1 || round($k) > 6)) return 'bad:the amount must be $' . $pr . ' times 1 to 6 people';
        if ($nPaid && $nAmt <= 0) return 'bad:type the amount before ticking Paid';
        if ($nPaid && array_key_exists('party', $fields) && (int)$fields['party'] !== (int)round($k)) return 'bad:for a paid guest the people come from the amount ($' . $pr . ' a person)';
        if (!$nPaid && array_key_exists('party', $fields) && ((int)$fields['party'] < 1 || (int)$fields['party'] > 20)) return 'bad:people must be 1 to 20';
      }
      if (array_key_exists('paid', $fields)) { $db['guests'][$i]['paid'] = (bool)$fields['paid']; $db['guests'][$i]['paid_by'] = $me['name']; $db['guests'][$i]['paid_at'] = date('c'); }
      if (array_key_exists('amount', $fields)) $db['guests'][$i]['amount'] = money($fields['amount']);
      if ($money && !empty($db['guests'][$i]['paid'])) {
        $db['guests'][$i]['party'] = (int)round((float)$db['guests'][$i]['amount'] / $pr); $db['guests'][$i]['hc_amt'] = (float)$db['guests'][$i]['amount'];
        if (($db['guests'][$i]['status'] ?? '') !== 'cant') $db['guests'][$i]['status'] = 'coming';
      }
      if (array_key_exists('method', $fields)) $db['guests'][$i]['method'] = in_array($fields['method'], ['', 'e-transfer', 'cash', 'other'], true) ? $fields['method'] : '';
      if (array_key_exists('note', $fields)) $db['guests'][$i]['note'] = str_in($fields, 'note', 200);
      if (array_key_exists('party', $fields) && empty($db['guests'][$i]['paid'])) $db['guests'][$i]['party'] = max(1, min(20, (int)$fields['party']));
      if (array_key_exists('status', $fields) && in_array($fields['status'], ['invited', 'coming', 'cant'], true)) $db['guests'][$i]['status'] = $fields['status'];
      if (array_key_exists('arrived', $fields)) { $db['guests'][$i]['arrived'] = (bool)$fields['arrived']; $db['guests'][$i]['arrived_at'] = date('c'); }
      return true;
    }
    return false;
  });
  if ($ok === 'reload') { wlog($me['name'] . ' guest ' . implode(',', array_keys((array)$fields)) . ' REFUSED: page too old to edit money'); fail('reload', 409); }
  if (is_string($ok) && strpos($ok, 'bad:') === 0) { wlog($me['name'] . ' guest ' . implode(',', array_keys((array)$fields)) . '=' . json_encode(array_values((array)$fields)) . ' REFUSED: ' . substr($ok, 4)); fail(substr($ok, 4), 422); }
  if ($ok === 'changed') { wlog($me['name'] . ' guest ' . implode(',', array_keys((array)$fields)) . ' REFUSED: changed by someone else since the page loaded'); fail('changed', 409); }
  wlog($me['name'] . ' guest ' . implode(',', array_keys((array)$fields)) . '=' . json_encode(array_values((array)$fields)) . ': ' . ($ok ? 'saved' : 'guest NOT FOUND'));
  out(['ok' => $ok]);
}

// SURESH, 11 Dec 11:17 UTC: start the Guests page fresh from his final list (50 payments, 76 people, $5,320).
// The list itself is never in this public repo: only its fingerprint. He pastes the WhatsApp message once; anything else is refused.
// Guests are kept (mobiles, replies, links, door). Only payments are reset and set from the list; the old state is kept in db['final_list_before'] and an evidence copy of the files.
const FINAL_LIST_HASH = '425ce2f5e37b91239af28df39f6e7208ce36b54e381a45b69adb079b5d63dcd7';
const FINAL_LIST_N = 50, FINAL_LIST_PEOPLE = 76, FINAL_LIST_MONEY = 5320;
function final_list_parse($text) {
  $rows = []; $bad = [];
  foreach (preg_split('/\r?\n/', (string)$text) as $line) {
    $l = trim($line); if ($l === '') continue;
    if (preg_match('/^(.+?)\s+\$\s?(\d+(?:\.\d+)?)\s*$/', $l, $m)) $rows[] = ['name' => preg_replace('/\s+/', ' ', trim($m[1])), 'amount' => (int)(float)$m[2]];
    elseif (strpos($l, '$') !== false || preg_match('/\d/', $l)) $bad[] = $l;
  }
  $keys = array_map(function ($r) { return strtolower($r['name']) . '|' . $r['amount']; }, $rows); sort($keys, SORT_STRING);
  return [$rows, $bad, hash('sha256', implode("\n", $keys))];
}
// Which existing guest each list line most likely is. Exact name first; then short forms and nicknames (Mathi = Mathialagan,
// Laven = Laventhiran); never a guest with a clearly different last name. Each guest is used once.
function fl_words($n) { return array_values(array_filter(explode(' ', strtolower(preg_replace('/[^a-z ]+/i', ' ', (string)$n))))); }
function fl_pre($a, $b) { $m = min(strlen($a), strlen($b)); return $m >= 3 && strncmp($a, $b, $m) === 0; }
function fl_score($list, $guest) {
  $L = fl_words($list); $G = fl_words($guest); if (!$L || !$G) return 0;
  if (implode(' ', $L) === implode(' ', $G)) return 100;
  similar_text(implode(' ', $L), implode(' ', $G), $pct); $best = $pct >= 88 ? 75 : 0;
  // Every word of the admin name must be a short form (or near spelling) of a different word of the list name.
  $hit = 0; $usedW = [];
  foreach ($G as $gw) { foreach ($L as $j => $lw) { if (isset($usedW[$j])) continue; similar_text($gw, $lw, $p2);
    if ($gw === $lw || fl_pre($gw, $lw) || (strlen($gw) === 1 && $j > 0 && $lw[0] === $gw) || (strlen($gw) >= 5 && $p2 >= 80)) { $usedW[$j] = 1; $hit++; continue 2; } } }
  if ($hit === count($G)) $best = max($best, count($G) >= 2 ? 90 : 70);
  return $best;
}
function fl_plan($rows, $guests) {
  $plan = []; $taken = [];
  foreach ($rows as $i => $r) foreach ($guests as $g) if (strtolower(preg_replace('/\s+/', ' ', trim($g['name']))) === strtolower($r['name']) && !isset($taken[$g['tok']]) && !isset($plan[$i])) { $plan[$i] = ['kind' => 'exact', 'tok' => $g['tok']]; $taken[$g['tok']] = 1; }
  $pairs = [];
  foreach ($rows as $i => $r) { if (isset($plan[$i])) continue; foreach ($guests as $g) { if (isset($taken[$g['tok']])) continue; $sc = fl_score($r['name'], $g['name']); if ($sc >= 70) $pairs[] = [$sc, $i, $g['tok']]; } }
  usort($pairs, function ($a, $b) { return $b[0] <=> $a[0]; });
  $cands = []; foreach ($pairs as $p) $cands[$p[1]][] = $p[2];
  foreach ($pairs as $p) { [$sc, $i, $tk] = $p; if (isset($plan[$i]) || isset($taken[$tk])) continue; $plan[$i] = ['kind' => 'likely', 'tok' => $tk]; $taken[$tk] = 1; }
  $byTok = []; foreach ($guests as $g) $byTok[$g['tok']] = $g;
  $out = [];
  foreach ($rows as $i => $r) { $p = $plan[$i] ?? ['kind' => 'new', 'tok' => 'new'];
    $p['cands'] = array_values(array_map(function ($t) use ($byTok) { return ['tok' => $t, 'name' => $byTok[$t]['name'], 'paid' => !empty($byTok[$t]['paid']), 'amount' => (float)($byTok[$t]['amount'] ?? 0)]; }, array_unique(array_merge($p['tok'] !== 'new' ? [$p['tok']] : [], $cands[$i] ?? []))));
    $out[] = ['name' => $r['name'], 'amount' => $r['amount']] + $p; }
  return $out;
}
// SURESH, 11 Dec 11:41 UTC: the Guests tab is just his payments list. He pastes it; the page shows those names, people and amounts.
// Registered guests stay in db['guests'] untouched (invite links, door check-in); they are no longer shown on the Guests tab.
function paylist_parse($text, $price) {
  $rows = []; $bad = [];
  foreach (preg_split('/\r?\n/', (string)$text) as $line) {
    $l = trim($line); if ($l === '') continue;
    if (preg_match('/^(.+?)\s+\$\s?(\d+(?:\.\d+)?)\s*$/', $l, $m)) {
      $amt = (float)$m[2]; $k = $amt / $price; $name = preg_replace('/\s+/', ' ', trim($m[1]));
      if (abs($k - round($k)) > 0.0001 || round($k) < 1 || round($k) > 6 || preg_match('/\d|:/', $name)) $bad[] = $l . '  (not $' . $price . ' times 1 to 6 people)';
      else $rows[] = ['name' => $name, 'amount' => $amt, 'people' => (int)round($k)];
    } elseif (strpos($l, '$') !== false || preg_match('/\d/', $l)) $bad[] = $l . '  (can\'t read this line)';
  }
  return [$rows, $bad];
}
if ($a === 'final_list_ack' && $post) {
  if ($me['role'] !== 'owner') fail('owner', 403);
  with_db(function (&$db) { if (isset($db['final_list_result'])) $db['final_list_result']['open'] = false; });
  out(['ok' => true]);
}
if ($a === 'final_list' && $post) {
  if ($me['role'] !== 'owner') fail('owner', 403);
  [$rows, $bad, $h] = final_list_parse($in['text'] ?? '');
  $n = count($rows); $mo = array_sum(array_column($rows, 'amount')); $pp = array_sum(array_map(function ($r) { return intdiv($r['amount'], 70); }, $rows));
  if ($bad || $h !== FINAL_LIST_HASH) { wlog($me['name'] . ' final list REFUSED: not the approved list (' . $n . ' lines, $' . $mo . ', ' . count($bad) . ' unreadable)'); fail('This is not the exact list you approved (it reads ' . $n . ' payments, $' . $mo . '). Paste the whole WhatsApp message again, unchanged. Nothing was changed.', 422); }
  if (!empty($in['preview'])) {
    $db = with_db(function (&$db) { return $db; });
    if (!empty($db['final_list_done'])) fail('The final list is already loaded. Nothing was changed.', 409);
    out(['ok' => true, 'plan' => fl_plan($rows, $db['guests'])]);
  }
  $picks = is_array($in['pick'] ?? null) ? $in['pick'] : null;
  $res = with_db(function (&$db) use ($rows, $me, $picks) {
    if (!empty($db['final_list_done'])) return ['error' => 'done'];
    // Who gets each payment: the plan, with his choices for the lines that weren't exact. Exact names are fixed.
    $pl = fl_plan($rows, $db['guests']); $tix = []; foreach ($db['guests'] as $i => $g) $tix[$g['tok'] ?? ''] = $i; $seen = [];
    foreach ($pl as $k => $p) {
      if ($p['kind'] !== 'exact' && $picks !== null && array_key_exists($k, $picks)) { $c = (string)$picks[$k]; if ($c !== 'new' && !isset($tix[$c])) return ['error' => 'pick']; $pl[$k]['tok'] = $c; }
      if ($pl[$k]['tok'] !== 'new') { if (isset($seen[$pl[$k]['tok']])) return ['error' => 'twice']; $seen[$pl[$k]['tok']] = 1; }
    }
    $orig = $db;
    $dir = data_dir(); $ev = $dir . '/evidence-' . date('Y-m-d-His') . '-before-final-list'; @mkdir($ev, 0700);
    foreach (['db.json', 'db.bak', 'changes.log', 'changes.log.old', 'settings.json', 'room.json'] as $f) if (is_file("$dir/$f")) @copy("$dir/$f", "$ev/$f");
    if (!is_file("$ev/db.json") || @file_get_contents("$ev/db.json") !== @file_get_contents("$dir/db.json")) return ['error' => 'evidence'];
    $tot = function ($G) { $p = array_filter($G, function ($x) { return !empty($x['paid']); }); return count($G) . ' guests, ' . count($p) . ' paid, $' . array_sum(array_map(function ($x) { return (float)($x['amount'] ?? 0); }, $p)) . ', ' . array_sum(array_map(function ($x) { return max(1, (int)($x['party'] ?? 1)); }, $p)) . ' people'; };
    $was = $tot($db['guests']); $old = $db['guests'];
    // Guests stay (mobiles, replies, personal links, door). Only the payment side is reset, then set from the list.
    $paidBefore = [];
    foreach ($db['guests'] as $i => $g) {
      if (!empty($g['paid'])) $paidBefore[$g['tok'] ?? $i] = $g['name'] . ' ($' . ($g['amount'] ?? 0) . ')';
      if (!empty($g['paid']) || (float)($g['amount'] ?? 0) != 0) { $db['guests'][$i]['paid_by'] = $me['name']; $db['guests'][$i]['paid_at'] = date('c'); }
      $db['guests'][$i]['paid'] = false; $db['guests'][$i]['amount'] = 0; unset($db['guests'][$i]['hc_amt']);
    }
    $matched = 0; $added = []; $used = []; $cant = []; $pairs = [];
    foreach ($rows as $k => $r) {
      $at = $pl[$k]['tok'] !== 'new' ? $tix[$pl[$k]['tok']] : null;
      $pay = ['paid' => true, 'amount' => (float)$r['amount'], 'party' => intdiv($r['amount'], 70), 'hc_amt' => (float)$r['amount'], 'method' => 'e-transfer', 'paid_by' => $me['name'], 'paid_at' => date('c'), 'status' => 'coming'];
      if ($at !== null) {
        $o = $db['guests'][$at]; if (($o['status'] ?? '') === 'cant') { $pay['status'] = 'cant'; $cant[] = $o['name']; }
        foreach ($pay as $f => $v) $db['guests'][$at][$f] = $v; $used[$at] = 1; $matched++; unset($paidBefore[$o['tok'] ?? $at]);
        if (strtolower(trim($o['name'])) !== strtolower($r['name'])) $pairs[] = $r['name'] . ' = ' . $o['name']; }
      else { $g = ['name' => $r['name'], 'phone' => '', 'email' => '', 'at' => date('c'), 'from_final_list' => true, 'note' => ''] + $pay; guest_tok($g); $db['guests'][] = $g; $added[] = $r['name']; }
    }
    $db['final_list_before'] = array_merge($db['final_list_before'] ?? [], [['at' => date('c'), 'by' => $me['name'], 'evidence' => basename($ev), 'guests' => $old]]);
    unset($db['pay_undo']); $db['final_list_done'] = date('c');
    $after = $tot($db['guests']); $P = array_filter($db['guests'], function ($x) { return !empty($x['paid']); });
    if (count($P) !== FINAL_LIST_N || array_sum(array_map(function ($x) { return (float)$x['amount']; }, $P)) != FINAL_LIST_MONEY || array_sum(array_map(function ($x) { return (int)$x['party']; }, $P)) !== FINAL_LIST_PEOPLE) { $db = $orig; return ['error' => 'totals']; }
    wlog('final list: before ' . $was . '; after ' . $after . '; ' . $matched . ' matched to existing guests, ' . count($added) . ' added as new guests; evidence in ' . basename($ev));
    foreach ($old as $g) if (!empty($g['paid'])) wlog('final list: payment before reset ' . $g['name'] . ' $' . ($g['amount'] ?? 0) . ', ' . (int)($g['party'] ?? 1) . ' people');
    if ($added) wlog('final list: added (no exact name in the admin) ' . implode('; ', $added));
    if ($paidBefore) wlog('final list: paid before but no exact name on the list, now not paid: ' . implode('; ', $paidBefore));
    if ($cant) wlog('final list: paid but said can\'t come (kept): ' . implode('; ', $cant));
    if ($pairs) wlog('final list: matched as the same person (his choice) ' . implode('; ', $pairs));
    $db['final_list_result'] = ['at' => date('c'), 'added' => $added, 'unmatched' => array_values($paidBefore), 'cant' => $cant, 'pairs' => $pairs, 'open' => true];
    return ['before' => $was, 'after' => $after, 'matched' => $matched, 'added' => $added, 'unmatched' => array_values($paidBefore), 'cant' => $cant, 'pairs' => $pairs];
  });
  if (($res['error'] ?? '') === 'done') fail('The final list is already loaded. Nothing was changed.', 409);
  if (in_array($res['error'] ?? '', ['pick', 'twice'], true)) fail('The list changed while you were choosing (or one guest was picked twice). Tap Check again. Nothing was changed.', 409);
  if (($res['error'] ?? '') === 'totals') { wlog($me['name'] . ' final list REFUSED: result did not equal 50 / 76 / $5,320; nothing changed'); fail('The result did not come to 50 payments, 76 people, $5,320, so nothing was changed.', 500); }
  if (($res['error'] ?? '') === 'evidence') { wlog($me['name'] . ' final list REFUSED: evidence copy failed; nothing changed'); fail('The safety copy could not be saved, so nothing was changed.', 500); }
  out(['ok' => true, 'n' => FINAL_LIST_N, 'people' => FINAL_LIST_PEOPLE, 'money' => FINAL_LIST_MONEY] + $res);
}

if ($a === 'removed_clear' && $post) {
  if ($me['role'] !== 'owner') fail('owner', 403);
  $toks = array_flip(array_filter(is_array($in['toks'] ?? null) ? $in['toks'] : [], 'is_string'));
  // Not a hard delete (hub rule 6.4): chosen entries move to a hidden archive with who/when; the log keeps their values.
  $gone = with_db(function (&$db) use ($toks, $me) {
    $out = []; $keep = [];
    foreach ($db['removed'] ?? [] as $g) {
      if (!isset($toks[$g['tok'] ?? ''])) { $keep[] = $g; continue; }
      $db['archive'][] = $g + ['archived_at' => date('c'), 'archived_by' => $me['name']];
      $out[] = $g['name'] . ' (' . (!empty($g['paid']) ? 'paid $' . ($g['amount'] ?? 0) : 'not paid') . ', ' . (int)($g['party'] ?? 1) . ' people)';
    }
    $db['removed'] = $keep; return $out;
  });
  wlog($me['name'] . ' cleared from Recently removed (kept in archive): ' . (implode('; ', $gone) ?: 'none'));
  out(['ok' => true, 'cleared' => count($gone)]);
}

if ($a === 'guest_restore' && $post) {
  $tk = (string)($in['tok'] ?? '');
  $ok = with_db(function (&$db) use ($tk) {
    foreach ($db['removed'] ?? [] as $i => $g) if (($g['tok'] ?? '') === $tk) {
      if (bad_paid($g)) return 'bad';
      unset($g['removed_at']); array_splice($db['removed'], $i, 1);
      foreach ($db['guests'] as $x) if (($x['tok'] ?? '') === $tk) return true;
      $db['guests'][] = $g; wlog('guest restored: ' . $g['name']); return true; }
    return false;
  });
  if ($ok === 'bad') fail('that line had an impossible amount, so it can\'t be put back', 422);
  out(['ok' => $ok]);
}

if ($a === 'guest_add' && $post) {
  $name = str_in($in, 'name', 80); $phone = str_in($in, 'phone', 30);
  if ($name === '' || strlen(phone_key($phone)) < 10) fail('input');
  $res = with_db(function (&$db) use ($name, $phone) {
    foreach ($db['guests'] as $g) if (phone_key($g['phone']) === phone_key($phone)) return 'dup';
    $g = ['name' => $name, 'phone' => $phone, 'email' => '', 'at' => date('c'), 'added_by_admin' => true, 'status' => 'invited', 'party' => 1];
    guest_tok($g);
    $db['guests'][] = $g;
    return $g['tok'];
  });
  out(['ok' => $res !== 'dup', 'error' => $res === 'dup' ? 'dup' : null, 'tok' => $res !== 'dup' ? $res : null]);
}

if ($a === 'guest_remove' && $post) {
  $key = phone_key($in['phone'] ?? ''); $tk = $in['tok'] ?? '';
  $ok = with_db(function (&$db) use ($key, $tk) {
    foreach ($db['guests'] as $i => $g) if (same_guest($g, $key, $tk)) {
      // Keep the last 30 removed guests so a slip can be undone.
      $db['removed'] = array_slice(array_merge([$g + ['removed_at' => date('c')]], $db['removed'] ?? []), 0, 30);
      array_splice($db['guests'], $i, 1); wlog('guest removed: ' . $g['name']); return true; }
    return false;
  });
  out(['ok' => $ok]);
}

// Budget (11 Dec, audit F17): a double tap can't add the same expense twice (cid), removing moves it to a hidden
// list instead of deleting it, and every add, remove and bill is logged with who and the values.
if ($a === 'budget_add' && $post) {
  $item = str_in($in, 'item', 80); $amt = money($in['amount'] ?? 0); $cid = preg_replace('/[^a-z0-9]/', '', strtolower((string)($in['cid'] ?? '')));
  if ($item === '') fail('Please say what it was for.');
  if ($amt <= 0 || $amt > 100000) fail('Please type the amount (more than $0).');
  $row = ['id' => bin2hex(random_bytes(6)), 'cid' => $cid, 'item' => $item, 'amount' => $amt, 'paid_by' => str_in($in, 'paid_by', 60),
    'note' => str_in($in, 'note', 200), 'by' => $me['name'], 'at' => date('c'), 'bills' => []];
  $dup = with_db(function (&$db) use ($row) {
    foreach ($db['budget'] ?? [] as $r) if ($row['cid'] !== '' && ($r['cid'] ?? '') === $row['cid']) return true;
    $db['budget'] = $db['budget'] ?? []; $db['budget'][] = $row; return false; });
  if (!$dup) wlog($me['name'] . ' budget added: ' . $item . ' $' . $amt . ($row['paid_by'] !== '' ? ' paid by ' . $row['paid_by'] : ''));
  out(['ok' => true, 'dup' => $dup]);
}

if ($a === 'budget_remove' && $post) {
  $id = (string)($in['id'] ?? '');
  $gone = with_db(function (&$db) use ($id, $me) {
    foreach ($db['budget'] ?? [] as $i => $r) if ($r['id'] === $id) { array_splice($db['budget'], $i, 1); $db['budget_removed'][] = $r + ['removed_at' => date('c'), 'removed_by' => $me['name']]; return $r; }
    return null;
  });
  if ($gone) wlog($me['name'] . ' budget removed (kept hidden): ' . $gone['item'] . ' $' . $gone['amount']);
  out(['ok' => (bool)$gone]);
}

// A bill for an expense: a photo (shrunk on the phone) or a PDF, kept in the private data folder, shown only to admins.
if ($a === 'budget_bill' && $post) {
  $id = (string)($in['id'] ?? ''); $data = base64_decode((string)($in['data'] ?? ''), true); $nm = str_in($in, 'name', 80);
  if ($data === false || $data === '') fail('No file came through. Try again.');
  if (strlen($data) > 4000000) fail('That file is too big (over 4 MB).');
  $f = new finfo(FILEINFO_MIME_TYPE); $mime = $f->buffer($data);
  $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$mime] ?? '';
  if ($ext === '') fail('Only a photo or a PDF can be attached.');
  $dir = data_dir() . '/bills'; if (!is_dir($dir)) @mkdir($dir, 0700);
  $file = bin2hex(random_bytes(8)) . '.' . $ext;
  if (@file_put_contents("$dir/$file", $data) !== strlen($data)) fail('The bill could not be saved. Nothing changed.', 507);
  $ok = with_db(function (&$db) use ($id, $file, $nm, $me) {
    foreach ($db['budget'] ?? [] as $i => $r) if ($r['id'] === $id) { $db['budget'][$i]['bills'][] = ['f' => $file, 'name' => $nm, 'at' => date('c'), 'by' => $me['name']]; return $r['item']; }
    return null;
  });
  if (!$ok) { @unlink("$dir/$file"); fail('That expense is gone. Refresh the page.', 404); }
  wlog($me['name'] . ' bill attached to ' . $ok . ': ' . $file . ($nm !== '' ? ' (' . $nm . ')' : ''));
  out(['ok' => true]);
}
if ($a === 'bill') {
  $file = (string)($_GET['f'] ?? '');
  if (!preg_match('/^[a-f0-9]{16}\.(jpg|png|webp|pdf)$/', $file) || !is_file(data_dir() . '/bills/' . $file)) fail('not found', 404);
  header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'][pathinfo($file, PATHINFO_EXTENSION)]);
  header('Content-Disposition: inline; filename="bill.' . pathinfo($file, PATHINFO_EXTENSION) . '"');
  readfile(data_dir() . '/bills/' . $file); exit;
}

// The people under one payment: a couple paying $140 can name who comes with the payer. Names only; money is untouched.
// Remove one payment line (owner). Never deleted: it moves to paylist_removed and can be put back. Refused if the
// list changed since the page loaded (stale page rule). Totals before and after are logged.
function pl_rev($db) { return substr(hash('sha256', json_encode($db['paylist']['rows'] ?? [])), 0, 16); }
function pl_sum($R) { return count($R) . ' payments, ' . array_sum(array_column($R, 'people')) . ' people, $' . array_sum(array_column($R, 'amount')); }
if ($a === 'paylist_remove' && $post) {
  if ($me['role'] !== 'owner') fail('owner', 403);
  $key = (string)($in['key'] ?? ''); $rev = (string)($in['rev'] ?? '');
  $res = with_db(function (&$db) use ($key, $rev, $me) {
    if ($rev !== pl_rev($db)) return 'changed';
    foreach ($db['paylist']['rows'] ?? [] as $i => $r) if ($r['name'] . '|' . $r['amount'] === $key) {
      $before = pl_sum($db['paylist']['rows']); array_splice($db['paylist']['rows'], $i, 1);
      $db['paylist_removed'][] = $r + ['removed_at' => date('c'), 'removed_by' => $me['name']];
      wlog($me['name'] . ' payment removed (kept hidden, can be put back): ' . $r['name'] . ' $' . $r['amount'] . ' (' . $r['people'] . '); before ' . $before . '; now ' . pl_sum($db['paylist']['rows']));
      return true; }
    return false;
  });
  if ($res === 'changed') fail('The list changed since this page opened. It has been refreshed; try again.', 409);
  out(['ok' => (bool)$res]);
}
// Add one payment (owner or helper admin). $70 per person, 1 to 4 people; a new line, never merged into another. Same name already on
// the list is refused (flagged, not guessed). cid stops a double tap; the stale rev stops an old page. Logged before/after.
if ($a === 'paylist_add' && $post) {
  // Owner and helper admins may add (SURESH, 11 Dec: his helper adds late payers). Remove stays owner-only.
  $name = trim(preg_replace('/\s+/', ' ', (string)($in['name'] ?? ''))); $pv = $in['people'] ?? null; $n = (is_int($pv) || (is_string($pv) && ctype_digit($pv))) ? (int)$pv : 0;
  $rev = (string)($in['rev'] ?? ''); $cid = preg_replace('/[^a-z0-9]/', '', (string)($in['cid'] ?? ''));
  if (strlen($name) < 2 || strlen($name) > 60 || preg_match('/[0-9:$@#<>]/', $name)) fail('Type the person’s first and last name (letters only).');
  if ($n < 1 || $n > 4) fail('Pick 1 to 4 people.');
  if (strlen($cid) < 6) fail('input');
  $res = with_db(function (&$db) use ($name, $n, $rev, $cid, $me) {
    foreach ($db['paylist_added'] ?? [] as $x) if (($x['cid'] ?? '') === $cid) return 'dup';
    if ($rev !== pl_rev($db)) return 'changed';
    if (empty($db['paylist']['rows'])) return 'nolist';
    foreach ($db['paylist']['rows'] as $r) if (strtolower(trim(preg_replace('/\s+/', ' ', $r['name']))) === strtolower($name)) return 'same';
    $before = pl_sum($db['paylist']['rows']);
    $row = ['name' => $name, 'amount' => 70 * $n, 'people' => $n];
    $db['paylist']['rows'][] = $row;
    $db['paylist_added'][] = $row + ['cid' => $cid, 'added_at' => date('c'), 'added_by' => $me['name']];
    wlog($me['name'] . ' payment added: ' . $name . ' $' . (70 * $n) . ' (' . $n . '); before ' . $before . '; now ' . pl_sum($db['paylist']['rows']));
    return 'ok';
  });
  if ($res === 'changed') fail('The list changed since this page opened. It has been refreshed; try again.', 409);
  if ($res === 'same') fail($name . ' is already on the list. If it is a second payment for them, add it with their partner’s name, or remove the old line first.', 409);
  if ($res === 'nolist') fail('The payments list is not in yet.');
  out(['ok' => true, 'dup' => $res === 'dup']);
}
if ($a === 'paylist_restore' && $post) {
  if ($me['role'] !== 'owner') fail('owner', 403);
  $at = (string)($in['at'] ?? ''); $key = (string)($in['key'] ?? '');
  $ok = with_db(function (&$db) use ($at, $key, $me) {
    foreach ($db['paylist_removed'] ?? [] as $i => $r) if (($r['removed_at'] ?? '') === $at && $r['name'] . '|' . $r['amount'] === $key) {
      foreach ($db['paylist']['rows'] as $y) if (strtolower(trim(preg_replace('/\s+/', ' ', $y['name']))) === strtolower(trim(preg_replace('/\s+/', ' ', $r['name'])))) return 'same';
      array_splice($db['paylist_removed'], $i, 1); $before = pl_sum($db['paylist']['rows']);
      $db['paylist']['rows'][] = ['name' => $r['name'], 'amount' => $r['amount'], 'people' => $r['people']];
      wlog($me['name'] . ' payment put back: ' . $r['name'] . ' $' . $r['amount'] . ' (' . $r['people'] . '); before ' . $before . '; now ' . pl_sum($db['paylist']['rows']));
      return true; }
    return false;
  });
  if ($ok === 'same') fail('That name is already on the list; remove that line first.', 409);
  out(['ok' => (bool)$ok]);
}
// A read-only link for the group (names, people, amounts, totals). The code is random and only the owner can make it.
if ($a === 'share_link' && $post) {
  if ($me['role'] !== 'owner') fail('owner', 403);
  $new = !empty($in['new']);
  $t = with_db(function (&$db) use ($new) { if ($new && !empty($db['share_tok'])) { $db['share_tok'] = bin2hex(random_bytes(12)); wlog('group share link replaced (old link stops working)'); } elseif (empty($db['share_tok'])) { $db['share_tok'] = bin2hex(random_bytes(12)); wlog('group share link made'); } return $db['share_tok']; });
  out(['ok' => true, 'tok' => $t]);
}

if ($a === 'paylist_names' && $post) {
  $key = str_in($in, 'key', 140); $names = array_values(array_filter(array_map(function ($x) { return trim(mb_substr(preg_replace('/\s+/', ' ', (string)$x), 0, 60)); }, is_array($in['names'] ?? null) ? $in['names'] : [])));
  $ok = with_db(function (&$db) use ($key, $names) {
    foreach ($db['paylist']['rows'] ?? [] as $r) if ($r['name'] . '|' . $r['amount'] === $key) {
      if (count($names) > $r['people'] - 1) return 'many';
      if ($names) $db['paylist_names'][$key] = $names; else unset($db['paylist_names'][$key]); return true; }
    return false;
  });
  if ($ok === 'many') fail('More names than people on this payment.', 422);
  if ($ok) wlog($me['name'] . ' people for ' . $key . ': ' . (implode(', ', $names) ?: '(cleared)'));
  out(['ok' => (bool)$ok]);
}

// A pasted payments list (name + amount). The page matched each line to a guest (by tok) or chose "new".
// Never changes a guest already marked paid; never adds the same name twice.
// Undo the last payments save (owner only). Preview first (apply=0), then apply=1.
// Saves from 11 Dec 02:40 UTC keep an exact snapshot in $db['pay_undo']. For the save made before that,
// the batch is rebuilt from the guest records: everything one save touches carries the same paid_at/at second.
if (!defined('LEGACY_PAY_BATCH')) define('LEGACY_PAY_BATCH', '2026-12-11T02:30:39+00:00');
function pay_undo_plan($db) {
  $at = []; foreach ($db['guests'] as $i => $g) $at[$g['tok'] ?? ''] = $i;
  $plan = ['exact' => false, 'when' => '', 'restore' => [], 'remove' => [], 'unknown' => []];
  if (!empty($db['pay_undo']['before']) || !empty($db['pay_undo']['added'])) {
    $u = $db['pay_undo']; $plan['exact'] = true; $plan['when'] = $u['at'] ?? '';
    foreach ($u['before'] ?? [] as $tk => $old) if (isset($at[$tk])) $plan['restore'][] = ['tok' => $tk, 'now' => $db['guests'][$at[$tk]], 'old' => $old];
    foreach ($u['added'] ?? [] as $tk) if (isset($at[$tk])) $plan['remove'][] = $db['guests'][$at[$tk]];
    return $plan;
  }
  // Rebuild only the one save made before snapshots existed: 11 Dec 02:30:39 UTC (logged "9 added ... 47 unpaid").
  // Anchored to that logged second, so a guest ticked or unticked by hand at any other time is never touched.
  if (!empty($db['legacy_undo_done'])) return $plan;
  $t = strtotime(LEGACY_PAY_BATCH); $plan['legacy'] = true; $hit = false;
  foreach ($db['guests'] as $g) {
    $pa = strtotime($g['paid_at'] ?? '') ?: 0; if ($pa < $t || $pa > $t + 2) continue; $hit = true;
    if (!empty($g['from_payments']) && ($g['at'] ?? '') === ($g['paid_at'] ?? '')) { $plan['remove'][] = $g; continue; }
    if (empty($g['paid']) && (float)($g['amount'] ?? 0) > 0) { $old = $g; $old['paid'] = true; $plan['restore'][] = ['tok' => $g['tok'], 'now' => $g, 'old' => $old]; continue; }
    if (!empty($g['paid'])) $plan['unknown'][] = $g['name'] . ' (marked paid in that save; left as is)';
  }
  if ($hit) $plan['when'] = date('c', $t);
  return $plan;
}
if ($a === 'pay_undo' && $post) {
  fail('payments list is switched off (SURESH, 11 Dec): the money side will be rebuilt after the audit', 410);
  if ($me['role'] !== 'owner') fail('owner', 403);
  $apply = !empty($in['apply']); $applySig = (string)($in['sig'] ?? '');
  $res = with_db(function (&$db) use ($apply, $applySig, $me) {
    $p = pay_undo_plan($db);
    $show = function ($g) { return ['name' => $g['name'], 'paid' => !empty($g['paid']), 'amount' => (float)($g['amount'] ?? 0), 'party' => (int)($g['party'] ?? 1)]; };
    $out = ['when' => $p['when'], 'exact' => $p['exact'], 'unknown' => $p['unknown'],
      'restore' => array_map(function ($r) use ($show) { return ['now' => $show($r['now']), 'old' => $show($r['old'])]; }, $p['restore']),
      'remove' => array_map($show, $p['remove'])];
    $sig = $p['when'] . '|' . count($p['restore']) . '|' . count($p['remove']);
    $out['sig'] = $sig;
    // What the result will be, for the preview.
    $sim = $db['guests']; $ix = []; foreach ($sim as $i => $g) $ix[$g['tok'] ?? ''] = $i;
    foreach ($p['restore'] as $r) $sim[$ix[$r['tok']]] = $r['old'];
    $rm = array_flip(array_map(function ($g) { return $g['tok']; }, $p['remove']));
    $sp = array_values(array_filter($sim, function ($x) use ($rm) { return !empty($x['paid']) && !isset($rm[$x['tok'] ?? '']); }));
    $out['after'] = ['money' => array_sum(array_map(function ($x) { return (float)($x['amount'] ?? 0); }, $sp)), 'paid_people' => array_sum(array_map(function ($x) { return max(1, (int)($x['party'] ?? 1)); }, $sp)), 'paid_guests' => count($sp)];
    if ($apply && $sig !== $applySig) return ['changed' => true];
    if ($apply && ($p['restore'] || $p['remove'])) {
      $at = []; foreach ($db['guests'] as $i => $g) $at[$g['tok'] ?? ''] = $i;
      foreach ($p['restore'] as $r) $db['guests'][$at[$r['tok']]] = $r['old'];
      $gone = array_flip(array_map(function ($g) { return $g['tok']; }, $p['remove']));
      $keep = []; foreach ($db['guests'] as $g) { if (isset($gone[$g['tok'] ?? ''])) $db['undone'] = array_slice(array_merge([$g + ['removed_at' => date('c')]], $db['undone'] ?? []), 0, 100); else $keep[] = $g; }
      $db['guests'] = $keep; if (!empty($p['legacy'])) $db['legacy_undo_done'] = date('c'); else unset($db['pay_undo']);
      wlog($me['name'] . ' UNDO payments save of ' . $p['when'] . ': ' . count($p['restore']) . ' guests put back, ' . count($p['remove']) . ' added guests removed (' . implode('; ', array_map(function ($g) { return $g['name']; }, $p['remove'])) . ')');
      $out['done'] = true;
    }
    $paid = array_values(array_filter($db['guests'], function ($x) { return !empty($x['paid']); }));
    $out['money'] = array_sum(array_map(function ($x) { return (float)($x['amount'] ?? 0); }, $paid));
    $out['paid_people'] = array_sum(array_map(function ($x) { return max(1, (int)($x['party'] ?? 1)); }, $paid));
    $out['paid_guests'] = count($paid);
    return $out;
  });
  if (!empty($res['changed'])) fail('changed', 409);
  out(['ok' => true] + $res);
}

if ($a === 'pay_import' && $post) {
  fail('payments list is switched off (SURESH, 11 Dec): the money side will be rebuilt after the audit', 410);
  // v3 (11 Dec): the page sends a plan it showed the admin; this does exactly that plan and nothing else.
  // act 'new' always adds a guest (never merges by name). act 'guest' changes only the guest with that tok.
  // v4 (11 Dec night, after the bad save): hard guards. A list can only add guests, mark unpaid guests paid, or raise an amount.
  // It can never mark anyone not paid or lower an amount, and the whole save is refused unless it ends exactly at the totals he typed.
  if ((int)($in['v'] ?? 0) < 4) fail('reload', 409);
  $price = money($in['price'] ?? 0); if ($price <= 0) $price = 70;
  $rows = array_slice(is_array($in['rows'] ?? null) ? $in['rows'] : [], 0, 400);
  $unpay = array_slice(is_array($in['unpay'] ?? null) ? $in['unpay'] : [], 0, 400);
  $rev = (string)($in['rev'] ?? ''); $batch = preg_replace('/[^a-z0-9]/', '', strtolower((string)($in['batch'] ?? '')));
  if (strlen($batch) < 12) fail('reload', 409);
  // Refuse impossible saves outright (11 Dec: a Server check text pasted as a list added $1,000,000 and 9 fake guests).
  $badrows = [];
  foreach ($rows as $row) {
    if (!is_array($row)) continue; $n = (string)($row['name'] ?? ''); $m = (float)($row['amount'] ?? 0);
    if ($m < $price || $m > $price * 6 || fmod($m, $price) != 0 || strpos($n, ':') !== false || preg_match('/^(mon|tue|wed|thu|fri|sat|sun)\b|server|version|free space|address|data|same answer|guests|people/i', $n)) $badrows[] = $n . ' $' . $m;
  }
  if ($badrows) { wlog($me['name'] . ' payments list REFUSED (impossible lines): ' . implode('; ', array_slice($badrows, 0, 10))); fail('impossible: ' . implode('; ', array_slice($badrows, 0, 5)), 422); }
  if ($unpay) { wlog($me['name'] . ' payments list REFUSED: asked to mark guests not paid'); fail('a list can never mark anyone not paid', 422); }
  $expN = (int)($in['expect_n'] ?? 0); $expM = money($in['expect_money'] ?? 0);
  $listN = 0; $listM = 0.0; foreach ($rows as $row) if (is_array($row)) { $listN++; $listM += money($row['amount'] ?? 0); }
  if ($expN <= 0 || $expM <= 0) fail('type your number of payments and total first', 422);
  if ($listN !== $expN || abs($listM - $expM) > 0.001) { wlog($me['name'] . " payments list REFUSED: list has $listN payments \$$listM, he typed $expN \$$expM"); fail("the list has $listN payments, \$$listM, but you typed $expN payments, \$$expM", 422); }
  $res = with_db(function (&$db) use ($rows, $unpay, $price, $me, $rev, $batch, $expN, $expM) {
    // Refuse a repeat (double tap, retry after a timeout) and a save made from an out-of-date check (another admin changed guests).
    if (in_array($batch, $db['pay_batches'] ?? [], true)) return ['dup' => true];
    if ($rev !== guests_rev($db['guests'])) return ['stale' => true];
    // Existing paid amounts must make sense too (catches an un-undone bad save).
    $odd = []; foreach ($db['guests'] as $g) if (!empty($g['paid']) && ((float)($g['amount'] ?? 0) > $price * 6 || fmod((float)($g['amount'] ?? 0), $price) != 0)) $odd[] = $g['name'] . ' $' . ($g['amount'] ?? 0);
    if ($odd) return ['odd' => $odd];
    $snap = $db;
    $db['pay_batches'] = array_slice(array_merge($db['pay_batches'] ?? [], [$batch]), -50);
    $r = ['updated' => 0, 'added' => 0, 'fixed' => 0, 'unchanged' => 0, 'skipped' => []]; $used = [];
    $at = []; foreach ($db['guests'] as $i => $g) $at[$g['tok'] ?? ''] = $i;
    $orig = $db['guests']; $nBefore = count($db['guests']);
    foreach ($rows as $row) {
      if (!is_array($row)) continue;
      $name = str_in($row, 'name', 80); $amt = money($row['amount'] ?? 0); $tk = (string)($row['tok'] ?? '');
      if ($name === '' || $amt <= 0) { $r['skipped'][] = ($name ?: 'a line') . ' (no amount)'; continue; }
      $people = max(1, min(20, (int)round($amt / $price)));
      if (($row['act'] ?? '') === 'new') {
        $g = ['name' => $name, 'phone' => '', 'email' => '', 'at' => date('c'), 'added_by_admin' => true, 'from_payments' => true,
          'status' => 'coming', 'party' => $people, 'paid' => true, 'amount' => $amt, 'hc_amt' => $amt, 'method' => 'e-transfer', 'paid_by' => $me['name'], 'paid_at' => date('c')];
        guest_tok($g); $db['guests'][] = $g; $r['added']++; wlog('payments list: added ' . $name . ' $' . $amt . ' (' . $people . ')'); continue;
      }
      if (!tok_ok($tk) || !isset($at[$tk])) { $r['skipped'][] = "$name (guest not found)"; continue; }
      if (isset($used[$tk])) { $r['skipped'][] = "$name (same guest as another line)"; continue; }
      $used[$tk] = 1; $i = $at[$tk]; $g = $db['guests'][$i];
      if (empty($g['paid'])) {
        $db['guests'][$i]['paid'] = true; $db['guests'][$i]['amount'] = $amt; $db['guests'][$i]['party'] = $people; $db['guests'][$i]['hc_amt'] = $amt;
        $db['guests'][$i]['paid_by'] = $me['name']; $db['guests'][$i]['paid_at'] = date('c');
        if (empty($g['method'])) $db['guests'][$i]['method'] = 'e-transfer';
        $db['guests'][$i]['status'] = 'coming'; $r['updated']++; wlog('payments list: paid ' . $g['name'] . ' $' . $amt . ' (' . $people . ')'); continue;
      }
      $same = (float)($g['amount'] ?? 0) == $amt && (int)($g['party'] ?? 1) === $people;
      if ($same) { $r['unchanged']++; continue; }
      if (!empty($row['fix']) && $amt >= (float)($g['amount'] ?? 0) && $people >= (int)($g['party'] ?? 1)) {
        $db['guests'][$i]['amount'] = $amt; $db['guests'][$i]['party'] = $people; $db['guests'][$i]['hc_amt'] = $amt; $r['fixed']++;
        wlog('payments list: changed ' . $g['name'] . ' $' . ($g['amount'] ?? 0) . ' (' . ($g['party'] ?? 1) . ') -> $' . $amt . ' (' . $people . ')'); continue;
      }
      $r['unchanged']++;
    }
    // Keep the guests exactly as they were, so the owner can undo this save in one tap.
    $before = []; foreach ($orig as $i => $g) if (json_encode($g) !== json_encode($db['guests'][$i] ?? null)) $before[$g['tok']] = $g;
    $added = array_map(function ($g) { return $g['tok']; }, array_slice($db['guests'], $nBefore));
    if ($before || $added) $db['pay_undo'] = ['at' => date('c'), 'by' => $me['name'], 'before' => $before, 'added' => $added];
    $paid = array_values(array_filter($db['guests'], function ($x) { return !empty($x['paid']); }));
    $r['money'] = array_sum(array_map(function ($x) { return (float)($x['amount'] ?? 0); }, $paid));
    $r['paid_people'] = array_sum(array_map(function ($x) { return max(1, (int)($x['party'] ?? 1)); }, $paid));
    $r['paid_guests'] = count($paid);
    $exM = 0.0; $exN = 0; foreach ($db['guests'] as $g) if (!empty($g['paid']) && !isset($used[$g['tok'] ?? '']) && !in_array($g['tok'] ?? '', $added, true)) { $exM += (float)($g['amount'] ?? 0); $exN++; }
    if (abs($r['money'] - ($expM + $exM)) > 0.001 || $r['paid_guests'] !== $expN + $exN) { $db = $snap; return ['mismatch' => "after saving the admin would be \$" . $r['money'] . " for " . $r['paid_guests'] . " paid, not your \$$expM for $expN plus \$$exM for $exN paid by hand"]; }
    return $r;
  });
  if (!empty($res['dup'])) fail('already saved', 409);
  if (!empty($res['odd'])) { wlog($me['name'] . ' payments list REFUSED: odd saved amounts ' . implode('; ', $res['odd'])); fail('fix these saved amounts first (or use Undo): ' . implode(', ', array_slice($res['odd'], 0, 6)), 422); }
  if (!empty($res['mismatch'])) { wlog($me['name'] . ' payments list REFUSED: ' . $res['mismatch']); fail('nothing saved: ' . $res['mismatch'], 422); }
  if (!empty($res['stale'])) fail('changed', 409);
  $s = settings(); if (empty($s['fee'])) { $s['fee'] = $price; $s['fee_per'] = 'person'; settings_save($s); }
  wlog($me['name'] . ' payments list: ' . $res['added'] . ' added, ' . $res['updated'] . ' paid, ' . $res['fixed'] . ' changed, ' . $res['unchanged'] . ' unchanged, ' . count($res['skipped']) . ' skipped -> $' . $res['money'] . ', ' . $res['paid_people'] . ' people' . ($res['skipped'] ? ' (' . implode('; ', $res['skipped']) . ')' : ''));
  out(['ok' => true] + $res);
}

// Remove a party-room post (admins). Same lock and safe write as room.php, reached through admin.php.
if ($a === 'room_del' && $post) {
  $id = (int)($in['id'] ?? 0); $dir = data_dir();
  $lock = fopen("$dir/room.lock", 'c'); flock($lock, LOCK_EX);
  $db = is_file("$dir/room.json") ? json_decode(file_get_contents("$dir/room.json"), true) : null;
  $gone = false;
  if (is_array($db) && isset($db['items'])) {
    foreach ($db['items'] as $i => $it) if ((int)$it['id'] === $id) { array_splice($db['items'], $i, 1); $gone = true; break; }
    if ($gone) {
      $j = json_encode($db, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
      if ($j === false || file_put_contents("$dir/room.tmp", $j) !== strlen($j)) { flock($lock, LOCK_UN); fail('storage', 507); }
      @copy("$dir/room.json", "$dir/room.bak");
      if (!rename("$dir/room.tmp", "$dir/room.json") || @file_get_contents("$dir/room.json") !== $j) { flock($lock, LOCK_UN); fail('storage', 507); }
      @unlink("$dir/room/$id.jpg");
    }
  }
  flock($lock, LOCK_UN);
  wlog($me['name'] . ' room delete post ' . $id . ': ' . ($gone ? 'done' : 'not found'));
  out(['ok' => $gone, 'error' => $gone ? null : 'gone']);
}

if ($a === 'settings' && $post) {
  $s = settings();
  if (array_key_exists('fee', $in)) $s['fee'] = money($in['fee']);
  if (array_key_exists('fee_per', $in)) $s['fee_per'] = $in['fee_per'] === 'person' ? 'person' : 'family';
  if (array_key_exists('announce', $in)) $s['announce'] = str_in($in, 'announce', 200);
  settings_save($s);
  out(['ok' => true]);
}

// Tasks: give a job to a named person and follow it (to do, doing, done).
if ($a === 'task_add' && $post) {
  $title = str_in($in, 'title', 120);
  if ($title === '') fail('input');
  $row = ['id' => bin2hex(random_bytes(6)), 'title' => $title, 'who' => str_in($in, 'who', 60), 'due' => str_in($in, 'due', 40),
    'note' => str_in($in, 'note', 300), 'status' => 'todo', 'by' => $me['name'], 'at' => date('c'), 'upd' => date('c'), 'upd_by' => $me['name']];
  with_db(function (&$db) use ($row) { $db['tasks'] = $db['tasks'] ?? []; if (count($db['tasks']) < 300) $db['tasks'][] = $row; });
  out(['ok' => true, 'task' => $row]);
}
if ($a === 'task_set' && $post) {
  $id = (string)($in['id'] ?? ''); $f = is_array($in['set'] ?? null) ? $in['set'] : [];
  $res = with_db(function (&$db) use ($id, $f, $me) {
    foreach ($db['tasks'] ?? [] as $i => $t) {
      if ($t['id'] !== $id) continue;
      if (isset($f['status']) && in_array($f['status'], ['todo', 'doing', 'done'], true)) $db['tasks'][$i]['status'] = $f['status'];
      foreach (['title' => 120, 'who' => 60, 'due' => 40, 'note' => 300] as $k => $max) if (array_key_exists($k, $f)) $db['tasks'][$i][$k] = str_in($f, $k, $max);
      if ($db['tasks'][$i]['title'] === '') $db['tasks'][$i]['title'] = $t['title'];
      $db['tasks'][$i]['upd'] = date('c'); $db['tasks'][$i]['upd_by'] = $me['name'];
      return $db['tasks'][$i];
    }
    return null;
  });
  out(['ok' => (bool)$res, 'task' => $res]);
}
// A mobile number for a task owner (for the WhatsApp Remind button). Private admin data only.
if ($a === 'person_phone' && $post) {
  $name = strtolower(str_in($in, 'name', 60)); $phone = str_in($in, 'phone', 30);
  if ($name === '') fail('input');
  if ($phone !== '' && strlen(phone_key($phone)) < 10) fail('phone');
  with_db(function (&$db) use ($name, $phone) { $db['phones'] = $db['phones'] ?? []; if ($phone === '') unset($db['phones'][$name]); else $db['phones'][$name] = $phone; });
  out(['ok' => true]);
}
if ($a === 'task_remove' && $post) {
  $id = (string)($in['id'] ?? '');
  $ok = with_db(function (&$db) use ($id) {
    foreach ($db['tasks'] ?? [] as $i => $t) if ($t['id'] === $id) { array_splice($db['tasks'], $i, 1); return true; }
    return false;
  });
  out(['ok' => $ok]);
}

// Owner only: helper admins.
if ($a === 'admin_add' && $post) {
  if ($me['role'] !== 'owner') fail('owner', 403);
  $name = str_in($in, 'name', 60); $email = str_in($in, 'email', 120);
  if ($name === '') fail('input');
  $l = admins();
  if (count($l) >= 20) fail('full');
  $code = bin2hex(random_bytes(16));
  $l[] = ['id' => bin2hex(random_bytes(6)), 'name' => $name, 'email' => $email, 'hash' => hash('sha256', $code), 'at' => date('c')];
  admins_save($l);
  out(['ok' => true, 'code' => $code]); // shown once; never stored
}
if ($a === 'admin_remove' && $post) {
  if ($me['role'] !== 'owner') fail('owner', 403);
  $id = (string)($in['id'] ?? '');
  admins_save(array_filter(admins(), function ($x) use ($id) { return $x['id'] !== $id; }));
  out(['ok' => true]);
}

if ($a === 'csv') {
  $st = state($me);
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="tamils-christmas-' . (($_GET['what'] ?? '') === 'budget' ? 'budget' : 'guests') . '.csv"');
  $f = fopen('php://output', 'w');
  fwrite($f, "\xEF\xBB\xBF");
  $safe = function ($v) { $v = (string)$v; return preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v; };
  if (($_GET['what'] ?? '') === 'budget') {
    fputcsv($f, ['Item', 'Amount', 'Paid by', 'Note', 'Added by', 'Date']);
    foreach ($st['budget'] as $r) fputcsv($f, array_map($safe, [$r['item'], $r['amount'], $r['paid_by'], $r['note'], $r['by'], substr($r['at'], 0, 10)]));
  } else {
    fputcsv($f, ['Name', 'Mobile', 'Email', 'Answer', 'People', 'Paid', 'Amount', 'Method', 'Arrived', 'Note', 'Registered']);
    foreach ($st['guests'] as $g) fputcsv($f, array_map($safe, [$g['name'], $g['phone'], $g['email'], ['invited' => 'Invited', 'coming' => 'Coming', 'cant' => "Can't come"][$g['status']], $g['party'], $g['paid'] ? 'Yes' : 'No', $g['amount'], $g['method'], $g['arrived'] ? 'Yes' : 'No', $g['note'], substr($g['at'], 0, 10)]));
  }
  exit;
}

fail('unknown', 404);
