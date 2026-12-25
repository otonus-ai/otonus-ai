<?php
// Otonus Gallery hearts (favourites). Only devices that unlocked the album can heart: they send a token made
// from the album key, and lock.json holds only a hash of that token. Counts are stored outside the website.
// GET  hearts.php?a=<slug>&t=<token>             -> {"counts": {"<photo id>": n}}
// POST hearts.php {"a","t","id","on": true|false} -> {"counts": {...}}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
function out($d, $c = 200) { http_response_code($c); echo json_encode($d); exit; }

$in = $_SERVER['REQUEST_METHOD'] === 'POST' ? (json_decode(file_get_contents('php://input', false, null, 0, 2000), true) ?: []) : $_GET;
$slug = (string)($in['a'] ?? ''); $tok = (string)($in['t'] ?? ($_SERVER['HTTP_X_T'] ?? ''));  // X-T header keeps it out of logs
if (!preg_match('/^[a-z0-9][a-z0-9-]{1,60}$/', $slug) || !preg_match('/^[0-9a-f]{64}$/', $tok)) out(['error' => 'bad'], 400);
$lock = json_decode((string)@file_get_contents(__DIR__ . "/$slug/lock.json"), true);
if (!is_array($lock) || empty($lock['heart']) || !hash_equals($lock['heart'], hash('sha256', $tok))) out(['error' => 'locked'], 403);

$root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
$dir = ($root !== '' ? dirname($root) : __DIR__ . '/..') . "/otonus-events-data/gallery-$slug";
if (!is_dir($dir)) @mkdir($dir, 0700, true);
if (!is_dir($dir) || !is_writable($dir)) out(['error' => 'storage'], 500);
$file = "$dir/hearts.json";

$fh = fopen($file, 'c+');
if (!$fh || !flock($fh, LOCK_EX)) out(['error' => 'storage'], 500);
$data = json_decode(stream_get_contents($fh), true);
if (!is_array($data)) $data = ['counts' => [], 'ips' => []];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = (string)($in['id'] ?? '');
  if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,80}$/', $id)) { flock($fh, LOCK_UN); out(['error' => 'bad'], 400); }
  // gentle limit: 300 taps per hour per address (shared party Wi-Fi friendly)
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . $slug); $hour = (int)(time() / 3600);
  $data['ips'] = array_filter($data['ips'] ?? [], fn($v) => ($v['h'] ?? 0) === $hour);
  $n = ($data['ips'][$ip]['n'] ?? 0) + 1;
  if ($n > 300) { flock($fh, LOCK_UN); out(['error' => 'slow down', 'counts' => (object)$data['counts']], 429); }
  $data['ips'][$ip] = ['h' => $hour, 'n' => $n];
  $c = (int)($data['counts'][$id] ?? 0) + (!empty($in['on']) ? 1 : -1);
  if ($c > 0) $data['counts'][$id] = $c; else unset($data['counts'][$id]);
  $json = json_encode($data);
  ftruncate($fh, 0); rewind($fh);
  if (fwrite($fh, $json) !== strlen($json)) { flock($fh, LOCK_UN); out(['error' => 'storage'], 500); }
  fflush($fh);
}
flock($fh, LOCK_UN); fclose($fh);
out(['counts' => (object)($data['counts'] ?? [])]);
