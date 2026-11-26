<?php
// Keeps this website in step with GitHub, like the Raavanaa Bowling plugin.
// cPanel cron runs it every 5 minutes. When main has a new commit, it downloads
// the repo and copies public/ over the site folder, and removes files that the
// previous update put there but the new commit no longer has.
// It also sets up the extra sites (subdomains) listed in sites.json: see sites.php.
// Cron command (cPanel, every 5 minutes): /usr/local/bin/php /home/CPANELUSER/public_html/.updater/update.php
const REPO = 'otonus-ai/otonus-ai';
const BRANCH = 'main';

// Web requests are refused (the folder is also denied in .htaccess). Some hosts run cron jobs with php-cgi, so only a real web request is turned away.
if (PHP_SAPI !== 'cli' && isset($_SERVER['REQUEST_METHOD'])) { http_response_code(404); exit; }
$here = __DIR__;
$site = dirname($here);
$stateFile = "$here/state.json";
$logFile = "$here/log.txt";

function logline($msg) {
  global $logFile;
  $lines = is_file($logFile) ? array_slice(file($logFile), -199) : [];
  $lines[] = gmdate('Y-m-d H:i:s') . " $msg\n";
  file_put_contents($logFile, implode('', $lines));
}
function fetch($url) {
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => 120, CURLOPT_USERAGENT => 'otonus-site-updater']);
  $body = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  return $code === 200 ? $body : false;
}
function rrmdir($d) {
  if (!is_dir($d)) return;
  foreach (scandir($d) as $f) {
    if ($f === '.' || $f === '..') continue;
    is_dir("$d/$f") ? rrmdir("$d/$f") : unlink("$d/$f");
  }
  rmdir($d);
}
function listFiles($root, $prefix = '') {
  $out = [];
  foreach (scandir("$root/$prefix") as $f) {
    if ($f === '.' || $f === '..') continue;
    $rel = ltrim("$prefix/$f", '/');
    if (is_dir("$root/$rel")) $out = array_merge($out, listFiles($root, $rel));
    else $out[] = $rel;
  }
  return $out;
}

$lock = fopen("$here/.lock", 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) exit;

$state = is_file($stateFile) ? json_decode(file_get_contents($stateFile), true) : null;
if (!is_array($state)) $state = ['sha' => '', 'files' => []];
$sitesNeverRan = !isset($state['sites']); // first run after this updater arrived
$state += ['sites' => [], 'sites_pending' => false, 'sites_retry_at' => 0];
function saveState() { global $stateFile, $state; file_put_contents($stateFile, json_encode($state)); }

// The git refs endpoint is not rate limited the way the GitHub API is.
$refs = fetch('https://github.com/' . REPO . '.git/info/refs?service=git-upload-pack');
if ($refs === false || !preg_match('/([0-9a-f]{40}) refs\/heads\/' . BRANCH . '\b/', $refs, $m)) {
  logline('could not read the latest commit from GitHub');
  exit(1);
}
$sha = $m[1];
$force = in_array('--force', $argv ?? []);
$newCommit = $sha !== $state['sha'] || $force;
// A site step that is waiting (usually on DNS) is tried again every half hour.
$retry = $sitesNeverRan || ($state['sites_pending'] && time() >= $state['sites_retry_at']);
if (!$newCommit && !$retry) exit;

$tmp = sys_get_temp_dir() . '/otonus-update-' . getmypid();
@mkdir($tmp, 0700, true);
$zipData = fetch('https://codeload.github.com/' . REPO . "/zip/$sha");
$zip = new ZipArchive();
if ($zipData === false || file_put_contents("$tmp/src.zip", $zipData) === false || $zip->open("$tmp/src.zip") !== true) {
  logline("download of $sha failed");
  rrmdir($tmp);
  exit(1);
}
$zip->extractTo("$tmp/x");
$zip->close();
$top = glob("$tmp/x/*", GLOB_ONLYDIR)[0] ?? '';
$src = "$top/public";
if (!is_file("$src/index.html")) {
  logline("commit $sha has no public/index.html; site left as it was");
  rrmdir($tmp);
  exit(1);
}

if ($newCommit) {
$files = listFiles($src);
foreach ($files as $rel) {
  $dest = "$site/$rel";
  if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0755, true);
  if (!is_file($dest) || md5_file($dest) !== md5_file("$src/$rel")) copy("$src/$rel", $dest);
}
foreach (array_diff($state['files'], $files) as $gone) {
  if (strpos($gone, '..') === false && is_file("$site/$gone")) unlink("$site/$gone");
}
$state['sha'] = $sha;
$state['files'] = array_values($files);
saveState();
logline('updated to ' . substr($sha, 0, 7) . ' (' . count($files) . ' files)');
}

// Extra sites. Kept apart so a problem there can never stop the main site from updating.
try {
  require_once "$here/sites.php";
  list($state['sites'], $pending) = sites_run($top, dirname($site), $state['sites'], 'logline');
  $state['sites_pending'] = $pending;
  $state['sites_retry_at'] = $pending ? time() + SITES_RETRY_SECONDS : 0;
} catch (Throwable $e) {
  logline('sites step failed: ' . $e->getMessage());
}
saveState();
rrmdir($tmp);
