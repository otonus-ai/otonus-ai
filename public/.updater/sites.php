<?php
// Sets up the extra sites listed in sites.json at the top of the repo, so a new
// subdomain needs no cPanel clicks. For each site it:
//   1. creates the subdomain in cPanel if it isn't there (cPanel adds its DNS record),
//   2. adds the DNS record itself if it is still missing,
//   3. copies the site's files from the repo into the subdomain's folder,
//   4. gets a free Let's Encrypt certificate with acme.sh once the address resolves,
//      installs it in cPanel, and then turns on the https redirect.
// acme.sh's own daily cron renews the certificates afterwards.
// It only does these fixed steps; sites.json is data, never commands.
// Each change is emailed to info@otonus.ai, so it is clear what happened.

const SITES_NOTIFY = 'info@otonus.ai';
const SITES_RETRY_SECONDS = 1800;

function sites_bin($names) {
  foreach ($names as $n) if (is_file($n) && is_executable($n)) return $n;
  return '';
}

function sites_can_exec() {
  if (!function_exists('exec')) return false;
  $off = array_map('trim', explode(',', (string)ini_get('disable_functions')));
  return !in_array('exec', $off, true);
}

// Runs a cPanel command line tool (uapi or cpapi2) and returns its decoded JSON.
function sites_cp($tool, $module, $func, $args = []) {
  $bin = sites_bin($tool === 'uapi'
    ? ['/usr/bin/uapi', '/usr/local/cpanel/bin/uapi']
    : ['/usr/bin/cpapi2', '/usr/local/cpanel/bin/cpapi2']);
  if ($bin === '') return null;
  $cmd = escapeshellcmd($bin) . ' --output=json ' . escapeshellarg($module) . ' ' . escapeshellarg($func);
  foreach ($args as $k => $v) $cmd .= ' ' . escapeshellarg("$k=$v");
  $out = [];
  exec($cmd . ' 2>/dev/null', $out);
  $j = json_decode(implode("\n", $out), true);
  return is_array($j) ? $j : null;
}

function sites_uapi($module, $func, $args = []) {
  $j = sites_cp('uapi', $module, $func, $args);
  if ($j === null) return null;
  return $j['result'] ?? $j;
}

function sites_ok($r) {
  return is_array($r) && !empty($r['status']);
}

function sites_err($r) {
  if (!is_array($r)) return 'no answer from cPanel';
  $e = $r['errors'] ?? null;
  return is_array($e) ? implode('; ', $e) : (string)($e ?: 'unknown error');
}

function sites_mail($subject, $body) {
  $headers = "From: Otonus.ai Site Updater <noreply@otonus.ai>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
  @mail(SITES_NOTIFY, $subject, $body, $headers, '-fnoreply@otonus.ai');
}

function sites_list_files($root, $prefix = '') {
  $out = [];
  foreach (scandir("$root/$prefix") as $f) {
    if ($f === '.' || $f === '..') continue;
    $rel = ltrim("$prefix/$f", '/');
    if (is_dir("$root/$rel")) $out = array_merge($out, sites_list_files($root, $rel));
    else $out[] = $rel;
  }
  return $out;
}

function sites_valid($s, $home) {
  $host = strtolower((string)($s['host'] ?? ''));
  $dir = (string)($s['dir'] ?? '');
  $files = (string)($s['files'] ?? '');
  if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host)) return 'bad host';
  if (!preg_match('/^[A-Za-z0-9._-]+(\/[A-Za-z0-9._-]+)*$/', $dir) || strpos($dir, '..') !== false) return 'bad dir';
  if ($dir === 'public_html' || strpos($dir, 'public_html/') === 0 || $dir[0] === '.') return 'dir must be its own folder, outside public_html';
  if (!preg_match('/^sites\/[A-Za-z0-9._-]+$/', $files)) return 'files must be sites/<name>';
  return '';
}

// Every domain in this cPanel account: main, addon, parked and sub, with their folders.
function sites_domains() {
  $r = sites_uapi('DomainInfo', 'domains_data', ['format' => 'hash']);
  if (!sites_ok($r)) return null;
  $d = $r['data'];
  $all = [];
  $main = $d['main_domain'] ?? null;
  if ($main) $all[$main['domain']] = $main + ['kind' => 'main'];
  foreach (['addon_domains' => 'addon', 'sub_domains' => 'sub', 'parked_domains' => 'parked'] as $k => $kind) {
    foreach (($d[$k] ?? []) as $x) if (is_array($x) && isset($x['domain'])) $all[$x['domain']] = $x + ['kind' => $kind];
  }
  return $all;
}

function sites_resolves_here($host, $root) {
  $a = gethostbyname($host);
  $b = gethostbyname($root);
  return $a !== $host && $a === $b;
}

// Runs every site step. $top is the unpacked repo, $home the cPanel home folder.
// Returns [new state, pending?]. Pending means a step is waiting (on DNS, usually) and should be tried again later.
function sites_run($top, $home, $prev, $logline) {
  $state = is_array($prev) ? $prev : [];
  $manifest = "$top/sites.json";
  if (!is_file($manifest)) return [$state, false];
  $cfg = json_decode(file_get_contents($manifest), true);
  if (!is_array($cfg) || !isset($cfg['sites']) || !is_array($cfg['sites'])) { $logline('sites.json could not be read'); return [$state, false]; }
  if (!sites_can_exec()) {
    if (empty($state['_noexec_mailed'])) {
      sites_mail('Otonus updater: cannot set up subdomains', "The hosting does not let the updater run cPanel commands (PHP exec is turned off), so subdomains in sites.json were not set up.\n");
      $state['_noexec_mailed'] = 1;
    }
    $logline('sites: PHP exec is disabled, skipped');
    return [$state, false];
  }
  $domains = sites_domains();
  if ($domains === null) {
    $logline('sites: could not list domains from cPanel');
    if (empty($state['_nocp_mailed'])) {
      sites_mail('Otonus updater: cannot reach cPanel', "The updater could not run cPanel's uapi command, so the subdomains in sites.json were not set up. It will keep trying every half hour.\n");
      $state['_nocp_mailed'] = 1;
    }
    return [$state, true];
  }
  $acme = "$home/.acme.sh/acme.sh";
  $pending = false;

  foreach ($cfg['sites'] as $s) {
    $bad = sites_valid($s, $home);
    if ($bad !== '') { $logline('sites: skipped an entry: ' . $bad); continue; }
    $host = strtolower($s['host']);
    $st = $state[$host] ?? ['files' => [], 'ssl' => false, 'https' => false, 'notes' => []];
    $news = [];

    // 1. The subdomain itself.
    if (!isset($domains[$host])) {
      $parts = explode('.', $host, 2);
      $root = $parts[1];
      if (!isset($domains[$root])) { $logline("sites: $host skipped, $root is not in this account"); continue; }
      $r = sites_uapi('SubDomain', 'addsubdomain', ['domain' => $parts[0], 'rootdomain' => $root, 'dir' => $s['dir'], 'disallowdot' => 1]);
      if (!sites_ok($r)) {
        $logline("sites: could not create $host: " . sites_err($r));
        $news[] = "Could not create the subdomain: " . sites_err($r);
        $pending = true;
        $state[$host] = $st;
        sites_mail("Otonus updater: $host needs a look", implode("\n", $news) . "\n");
        continue;
      }
      $news[] = "Created the subdomain $host (folder ~/{$s['dir']}).";
      $domains = sites_domains() ?: $domains;
    }
    $info = $domains[$host] ?? [];
    $root = $info['rootdomain'] ?? explode('.', $host, 2)[1];
    $docroot = $info['documentroot'] ?? "$home/{$s['dir']}";
    $realHome = realpath($home) ?: $home;
    if (strpos(realpath($docroot) ?: $docroot, $realHome . '/') !== 0 && strpos($docroot, $home . '/') !== 0) { $logline("sites: $host folder is outside the account, skipped"); continue; }
    if (!is_dir($docroot)) @mkdir($docroot, 0755, true);

    // 2. DNS. cPanel normally adds the record with the subdomain; add it if it is missing.
    if (!sites_resolves_here($host, $root) && empty($st['dns_added'])) {
      $label = substr($host, 0, -strlen($root) - 1);
      $ip = gethostbyname($root);
      $zone = sites_uapi('DNS', 'parse_zone', ['zone' => $root]);
      $has = false;
      if (sites_ok($zone)) {
        foreach ($zone['data'] as $rec) {
          if (($rec['type'] ?? '') !== 'record' || ($rec['record_type'] ?? '') !== 'A') continue;
          $name = base64_decode($rec['dname_b64'] ?? '');
          if ($name === $label || $name === "$host." || $name === $host) $has = true;
        }
      }
      if (!$has && $ip !== $root) {
        $r = sites_cp('cpapi2', 'ZoneEdit', 'add_zone_record', ['domain' => $root, 'name' => "$host.", 'type' => 'A', 'address' => $ip, 'ttl' => 14400]);
        $ok = isset($r['cpanelresult']['data'][0]['result']['status']) && $r['cpanelresult']['data'][0]['result']['status'];
        $news[] = $ok ? "Added the DNS record $host -> $ip." : "Could not add the DNS record for $host.";
        if ($ok) $st['dns_added'] = 1;
      }
    }

    // 3. Files: copy sites/<name> into the folder, and remove files an earlier copy put there that are gone now.
    $src = "$top/{$s['files']}";
    if (is_dir($src)) {
      $files = sites_list_files($src);
      $changed = 0;
      foreach ($files as $rel) {
        if ($rel === '.htaccess') continue; // written in step 5
        $dest = "$docroot/$rel";
        if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0755, true);
        if (!is_file($dest) || md5_file($dest) !== md5_file("$src/$rel")) { copy("$src/$rel", $dest); $changed++; }
      }
      foreach (array_diff($st['files'], $files) as $gone) {
        if (strpos($gone, '..') === false && is_file("$docroot/$gone")) { unlink("$docroot/$gone"); $changed++; }
      }
      $st['files'] = array_values($files);
      if ($changed) $logline("sites: $host files updated ($changed)");
    }

    // 4. HTTPS, once the address points at this server.
    if (!empty($s['ssl']) && empty($st['ssl'])) {
      if (!is_file($acme)) {
        $news[] = 'acme.sh is not installed, so no certificate yet.';
      } elseif (!sites_resolves_here($host, $root)) {
        $logline("sites: $host does not resolve here yet; certificate waits");
        $pending = true;
      } else {
        $out = [];
        exec(escapeshellarg($acme) . ' --list 2>/dev/null', $out);
        $have = (bool)preg_grep('/^' . preg_quote($host, '/') . '\s/', $out);
        $code = 0;
        if (!$have) {
          $out = [];
          exec(escapeshellarg($acme) . ' --issue --server letsencrypt -d ' . escapeshellarg($host) . ' -w ' . escapeshellarg($docroot) . ' --keylength 2048 2>&1', $out, $code);
          $have = $code === 0 || $code === 2; // 2 = already issued and not due
        }
        if ($have) {
          $out = [];
          exec(escapeshellarg($acme) . ' --deploy -d ' . escapeshellarg($host) . ' --deploy-hook cpanel_uapi 2>&1', $out, $code);
          if ($code === 0) { $st['ssl'] = true; $news[] = "Installed a free Let's Encrypt certificate for https://$host (it renews by itself)."; }
          else { $news[] = "Got the certificate for $host but could not install it: " . implode(' ', array_slice($out, -3)); $pending = true; }
        } else {
          $news[] = "Could not get a certificate for $host yet: " . implode(' ', array_slice($out, -3));
          $pending = true;
        }
      }
    }

    // 5. The folder's .htaccess: the site's own rules, with an https redirect on top once the certificate is in.
    $own = is_file("$src/.htaccess") ? file_get_contents("$src/.htaccess") : '';
    $https = !empty($st['ssl']) && !empty($s['https']);
    $want = $https
      ? "# Added by the Otonus updater: always use https\nRewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteCond %{REQUEST_URI} !^/\\.well-known/\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]\n\n" . $own
      : $own;
    $ht = "$docroot/.htaccess";
    $managed = !empty($st['htaccess']);
    if ($want !== '' && (!is_file($ht) || file_get_contents($ht) !== $want)) { file_put_contents($ht, $want); $st['htaccess'] = 1; }
    elseif ($want === '' && $managed && is_file($ht)) { unlink($ht); $st['htaccess'] = 0; }
    if ($https && empty($st['https'])) { $st['https'] = true; $news[] = "http://$host now redirects to https."; }

    $state[$host] = $st;
    if ($news) {
      foreach ($news as $n) $logline("sites: $n");
      sites_mail("Otonus updater: $host", implode("\n", $news) . "\n\nhttps://$host\n");
    }
  }
  return [$state, $pending];
}
