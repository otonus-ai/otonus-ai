<?php
// Guest page for an event made on the platform: /events/e.php?s=SLUG. One link, name only.
require __DIR__ . '/lib.php';
header('Content-Type: text/html; charset=utf-8');
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['s'] ?? '')));
$db = with_db(function (&$db) { return $db; });
$ev = null; foreach ($db['events'] as $x) if ($x['slug'] === $slug) $ev = $x;
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$title = $ev ? $ev['title'] : 'Event not found';
?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $h($title) ?></title>
<meta property="og:title" content="<?= $h($ev ? "You're invited: " . $ev['title'] : $title) ?>">
<meta property="og:description" content="Tap to join. Just type your name.">
<meta name="robots" content="noindex">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Nunito+Sans:opsz,wght@6..12,400;6..12,700;6..12,800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="app.css">
<style>.inv{text-align:center;padding:26px 20px;background:linear-gradient(#fffaf0,#fff3df);border-radius:8px;box-shadow:0 2px 0 #e9dcc5,0 24px 40px -24px rgba(80,40,10,.55);position:relative}
.inv:before{content:"";position:absolute;inset:9px;border:1.5px solid #d4a64a;border-radius:4px;pointer-events:none}
.inv small{color:#9b7440;font-weight:700}.inv h1{font-size:clamp(32px,8vw,46px);color:#6b2a1c;margin:8px 0}.inv p{margin:4px 0;color:#5e4330}</style>
</head><body>
<main style="max-width:520px">
<?php if (!$ev): ?>
  <div class="card"><h1 style="font-size:30px">This event was not found</h1><p class="muted">The link may be wrong, or the host removed the event.</p></div>
<?php else:
  $when = date('l, F j, Y', strtotime($ev['date'])) . ($ev['time'] ? ' · ' . date('g:i A', strtotime($ev['time'])) : ''); ?>
  <div class="inv"><small>You are warmly invited to</small><h1><?= $h($ev['title']) ?></h1><p><?= $h($ev['type']) ?></p><p><b><?= $h($when) ?></b></p><?php if ($ev['venue']): ?><p><?= $h($ev['venue']) ?></p><p><a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($ev['venue']) ?>" target="_blank" rel="noopener">Directions</a></p><?php endif; ?></div>
  <div class="card" style="margin-top:16px" id="join">
    <form id="f"><label class="fld">Your name<input id="nm" required maxlength="80" autocomplete="name"></label>
    <input id="hp" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-5000px" value="">
    <button class="btn gold full" type="submit">I'm coming</button><p class="err" id="err"></p></form>
    <div id="done" hidden style="text-align:center"><h2 style="font-size:28px" id="dh"></h2><p class="muted" id="dp"></p></div>
  </div>
  <p class="muted" style="text-align:center;font-size:13px">Made with Otonus Events</p>
<script>
{
const S=<?= json_encode($ev['slug']) ?>, $=s=>document.querySelector(s);
function show(name,st){$("#f").hidden=true;$("#done").hidden=false;$("#dh").textContent=st=="waiting"?"Thank you, "+name+"!":"You're in, "+name+"!";$("#dp").textContent=st=="waiting"?"The host will confirm your place soon.":"See you there. Keep this link to come back.";}
try{const m=JSON.parse(localStorage.getItem("oe_join_"+S)||"null");if(m)show(m.name,m.status)}catch(e){}
$("#f").addEventListener("submit",async e=>{e.preventDefault();const name=$("#nm").value.trim();if(!name)return;
  const r=await fetch("api.php?a=join",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({s:S,name,hp:""})});let j={};try{j=await r.json()}catch(x){}
  if(!j.ok){$("#err").textContent="That did not go through. Please try again.";return}
  try{localStorage.setItem("oe_join_"+S,JSON.stringify({name,status:j.status}))}catch(x){}show(name,j.status)});
}
</script>
<?php endif; ?>
</main></body></html>
