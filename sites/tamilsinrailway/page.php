<?php if (!defined('TIR_OK')) { http_response_code(404); exit; } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex,nofollow">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>RailwayPost · Tamils in Railway</title>
<meta name="description" content="RailwayPost: news for Tamils in Railway colleagues and family.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Inter:wght@400;500;600&family=Cinzel:wght@700&family=Orbitron:wght@900&family=Exo+2:ital,wght@1,900&family=Playfair+Display:ital,wght@1,800;1,900&family=Cormorant+Garamond:ital,wght@1,500&display=swap" rel="stylesheet">
<style>
.logo-top{display:flex;justify-content:center;padding-top:14px}
.logo-top img{width:150px;height:150px;object-fit:contain;mix-blend-mode:multiply}
.scene2{display:block;width:100%;max-width:1200px;margin:0 auto;height:auto}
.mast{text-align:center;padding:6px 16px 22px}
.mast h1{margin:0;font:700 clamp(40px,9vw,84px)/1.05 "Cinzel",serif;letter-spacing:.02em;background:linear-gradient(180deg,#0f3d2e 0 55%,#1d5c46);-webkit-background-clip:text;background-clip:text;color:transparent;text-shadow:0 1px 0 rgba(196,160,74,.25)}
.mast .slogan{margin:6px 0 0;font:italic 500 clamp(18px,3.2vw,26px) "Cormorant Garamond",serif;color:#a8862f}
.issue{display:inline-flex;align-items:center;gap:10px;margin-top:14px;font:700 13px/1 Sora,sans-serif;letter-spacing:.14em;color:#0f3d2e;border:1.5px solid #c4a04a;border-radius:99px;padding:9px 16px;background:linear-gradient(90deg,#ffffff,#eef3f1)}
.issue i{font-style:normal;color:#c4a04a}.issue{white-space:nowrap}@media(max-width:480px){.issue{font-size:11px;letter-spacing:.08em;gap:7px;padding:8px 12px}}
.dot{width:8px;height:8px;border-radius:50%;background:#2fbf6a;box-shadow:0 0 0 0 rgba(47,191,106,.6);animation:led 1.6s ease-out infinite}
@keyframes led{to{box-shadow:0 0 0 8px rgba(47,191,106,0)}}

text{font-family:Sora,sans-serif}
.st{font-weight:700;font-size:19px;fill:#0f3d2e}
.lb{font-size:13px;font-weight:600;fill:#56635c}
.nl{font-size:15px;font-weight:600;fill:#0f3d2e}
.node{fill:#fff;stroke:#c4a04a;stroke-width:3}
.wire{fill:none;stroke:#c9d0d2;stroke-width:4}
.flow{fill:none;stroke:#1d5c46;stroke-width:4;stroke-dasharray:6 34;animation:flow 1.2s linear infinite}
.f2{stroke:#c4a04a;animation-duration:.9s}
@keyframes flow{to{stroke-dashoffset:-40}}
.pulse circle{fill:none;stroke:#c4a04a;stroke-width:2;transform-box:fill-box;transform-origin:center;animation:pl 2.4s ease-out infinite}
.pulse circle:nth-child(2){animation-delay:.6s}.pulse circle:nth-child(3){animation-delay:1.2s}.pulse circle:nth-child(4){animation-delay:1.8s}
@keyframes pl{from{transform:scale(1);opacity:.9}to{transform:scale(1.6);opacity:0}}
.waves path{fill:none;stroke:#c4a04a;stroke-width:3;stroke-linecap:round}
.waves{animation:wv 1.4s ease-in-out infinite}.w2{animation-delay:.45s}.w3{animation-delay:.9s}
@keyframes wv{0%,100%{opacity:.15}50%{opacity:1}}
.led{animation:wv .7s steps(2) infinite}.l2{animation-delay:.35s}
.blip{stroke-dasharray:40;animation:bl 2s linear infinite}@keyframes bl{from{stroke-dashoffset:40}to{stroke-dashoffset:-40}}
.bal{animation:wv 1.8s ease-in-out infinite}
@media(max-width:640px){.tn{font-size:22px}.lb{font-size:21px}.nl{font-size:26px}.st{font-size:28px}}
@media(prefers-reduced-motion:reduce){.scene2 *{animation:none!important}}


:root{color-scheme:light dark;
--bg:light-dark(#f2f4f3,#101815);--card:light-dark(#ffffff,#18231e);--ink:light-dark(#122019,#edf1ee);--soft:light-dark(#56635c,#b4bfb8);
--g:#0f3d2e;--g2:#1d5c46;--gt:light-dark(#0f3d2e,#8fd6b2);--gl:light-dark(#e4eeea,#1d3029);--silver:light-dark(#c9d0d2,#3a4642);--gold:#c4a04a;--red:#b5312a;--line:light-dark(#dfe4e2,#2a3632)}
:root[data-theme=light]{color-scheme:light}:root[data-theme=dark]{color-scheme:dark}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--bg);color:var(--ink);font:16.5px/1.6 Inter,system-ui,sans-serif;overflow-x:clip}
img{max-width:100%;display:block}
.note{background:#f5ecd2;color:#3a3220;font-size:13.5px;text-align:center;padding:6px 14px}
.wrap{max-width:1140px;margin:0 auto;padding:0 16px}
header{background:linear-gradient(180deg,light-dark(#ffffff,#1b2621),light-dark(#e7ebea,#151f1b));position:relative}
header::after{content:"";display:block;height:5px;background:linear-gradient(90deg,var(--g) 0 55%,var(--gold) 55% 85%,var(--red) 85%)}
.hd{display:flex;align-items:center;gap:18px;padding:14px 0}
.hd img{width:140px;height:140px;object-fit:contain;mix-blend-mode:multiply}
.hd h1{margin:0;font:800 clamp(34px,7vw,58px)/1 Sora,sans-serif;letter-spacing:-.03em;color:var(--gt)}
.hd h1 span{background:linear-gradient(90deg,var(--gold),#e3c77c);-webkit-background-clip:text;background-clip:text;color:transparent}
.hd p{margin:6px 0 0;color:var(--soft);font-size:15px}
.meta{margin-left:auto;text-align:right;font:600 13px Sora,sans-serif;color:var(--soft);line-height:1.7}
.meta b{display:block;color:var(--gt);font-size:15px}
@media(max-width:640px){.hd{flex-wrap:wrap;justify-content:center;text-align:center}.hd img{width:150px;height:150px}.meta{margin:0;text-align:center;width:100%}.meta b{display:inline}}
.hero{background:linear-gradient(180deg,light-dark(#ffffff,#18231e) 0,light-dark(#eef2f1,#141e1a) 100%);border-bottom:5px solid;border-image:linear-gradient(90deg,var(--g) 0 55%,var(--gold) 55% 85%,var(--red) 85%) 1}
.hh{padding-top:16px}
.ht{display:flex;align-items:center;gap:18px}
.ht img{width:130px;height:130px;object-fit:contain;mix-blend-mode:multiply;flex:none}
.ht h1{margin:0;font:800 clamp(34px,7vw,60px)/1 Sora,sans-serif;letter-spacing:-.03em;color:var(--gt)}
.ht h1 span{background:linear-gradient(90deg,var(--gold),#e3c77c);-webkit-background-clip:text;background-clip:text;color:transparent}
.ht p{margin:6px 0 4px;color:var(--soft)}
.ht .meta{font:600 14px Sora,sans-serif;color:var(--soft);margin:0;text-align:inherit;width:auto}.ht .meta b{color:var(--gt)}
@media(max-width:640px){.ht{flex-direction:column;text-align:center;gap:6px}.ht img{width:120px;height:120px}}
.ht .tag{margin:0;font:700 clamp(20px,3.6vw,32px)/1.2 Sora,sans-serif;color:var(--gt);letter-spacing:-.01em}
.tt{text-align:center;margin-top:8px}
.tt h1{margin:0;font:800 clamp(34px,7vw,56px)/1 Sora,sans-serif;letter-spacing:-.03em;color:var(--gt)}
.tt h1 span{background:linear-gradient(90deg,var(--gold),#e3c77c);-webkit-background-clip:text;background-clip:text;color:transparent}
.tt .meta{font:600 15px Sora,sans-serif;color:var(--soft);margin:6px 0 0;text-align:center;line-height:1.4}.tt .meta b{display:inline}.tt .meta b{color:var(--gt)}
.scene{display:block;width:100%;max-width:1200px;margin:0 auto;height:auto}
.node{fill:#fff;stroke:#c4a04a;stroke-width:3}
.wire{fill:none;stroke:#c9d0d2;stroke-width:4}
.flow{fill:none;stroke:#1d5c46;stroke-width:4;stroke-dasharray:6 34;animation:flow 1.2s linear infinite}
.f2{stroke:#c4a04a;animation-duration:.9s}
@keyframes flow{to{stroke-dashoffset:-40}}
.pulse circle{fill:none;stroke:#c4a04a;stroke-width:2;transform-box:fill-box;transform-origin:center;animation:pl 2.4s ease-out infinite}
.pulse circle:nth-child(2){animation-delay:.6s}.pulse circle:nth-child(3){animation-delay:1.2s}.pulse circle:nth-child(4){animation-delay:1.8s}
@keyframes pl{from{transform:scale(1);opacity:.9}to{transform:scale(1.6);opacity:0}}
.waves path,.tw path{fill:none;stroke:#c4a04a;stroke-width:3;stroke-linecap:round}
.waves,.tw{animation:wv 1.4s ease-in-out infinite}.w2{animation-delay:.45s}.w3{animation-delay:.9s}
@keyframes wv{0%,100%{opacity:.15}50%{opacity:1}}
@keyframes run{from{transform:translate(-420px,348px)}to{transform:translate(1220px,348px)}}
.obc{animation:wv 1s steps(2) infinite}
.led{animation:wv .7s steps(2) infinite}.l2{animation-delay:.35s}
.blip{stroke-dasharray:40;animation:bl 2s linear infinite}@keyframes bl{from{stroke-dashoffset:40}to{stroke-dashoffset:-40}}
.lamp{transition:fill .15s}
.balise{animation:wv 1.8s ease-in-out infinite}
.cap{text-align:center;font:700 14.5px/1.4 Sora,sans-serif;color:var(--gt);margin:0 auto;padding:0 16px 14px;max-width:820px}
@media(max-width:640px){.net text{font-size:31px}.lbl text{font-size:27px}.lbl .hm{display:none}#rt{font-size:24px}}
@media(prefers-reduced-motion:reduce){.scene *{animation:none!important}}
nav{background:var(--card);border-bottom:1px solid var(--line)}
nav .wrap{display:flex;gap:4px;overflow-x:auto}
nav a{flex:none;text-decoration:none;color:var(--ink);font:600 14px Sora,sans-serif;padding:12px 12px;border-bottom:3px solid transparent}
nav a:hover{border-color:var(--gold);color:var(--gt)}
.k{font:700 12px Sora,sans-serif;color:var(--gt);display:inline-flex;align-items:center;gap:8px}
.k::before{content:"";width:18px;height:2px;background:var(--gold)}
h2{font:700 clamp(24px,4.4vw,34px)/1.15 Sora,sans-serif;letter-spacing:-.02em;margin:8px 0 10px}
h3{font:700 17px/1.3 Sora,sans-serif;margin:16px 0 4px;color:var(--gt)}
p{margin:0 0 12px}
.ph{color:var(--soft);font-style:italic}
.small{font-size:13.5px;line-height:1.45;color:var(--soft)}
.card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:22px;box-shadow:0 1px 2px rgba(15,61,46,.05)}
.lead{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);gap:0;padding:0;overflow:hidden;margin-top:22px}
.lead .pic{position:relative;min-height:300px}
.lead .pic img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.lead .pic span{position:absolute;left:14px;bottom:14px;background:rgba(15,61,46,.88);color:#fff;font:600 13px Sora,sans-serif;padding:5px 10px;border-radius:8px}
.lead .tx{padding:24px}
@media(max-width:760px){.lead{grid-template-columns:minmax(0,1fr)}.lead .pic{min-height:0;aspect-ratio:3/2}}
.stat{display:flex;gap:10px;margin:14px 0}
.stat div{flex:1;border:1px solid var(--line);border-radius:12px;padding:10px 12px;font-size:13.5px;color:var(--soft)}
.stat b{display:block;font:800 26px Sora,sans-serif;color:var(--gt)}
.thanks{border-left:4px solid var(--gold);background:var(--gl);border-radius:0 12px 12px 0;padding:12px 16px;margin-top:14px;font-size:15.5px}
.strip{display:flex;gap:10px;overflow-x:auto;scroll-snap-type:x mandatory;margin-top:12px;padding-bottom:6px}
.strip img{flex:none;width:200px;aspect-ratio:1;object-fit:cover;border-radius:12px;scroll-snap-align:start}
.row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:18px;margin-top:18px}
@media(max-width:760px){.row{grid-template-columns:minmax(0,1fr)}}
.sec{margin-top:18px}
.people{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-top:10px}
.people>div{border:1px solid var(--line);border-radius:14px;padding:16px;display:grid;grid-template-columns:64px minmax(0,1fr);gap:12px;align-items:start}
.av{width:64px;aspect-ratio:1;border-radius:50%;display:grid;place-items:center;font:800 24px Sora,sans-serif;color:var(--g);background:linear-gradient(135deg,#eef1f1,#c9d0d2);box-shadow:0 0 0 2px var(--gold)}
.people b{display:block;font:700 16px/1.25 Sora,sans-serif}
.people span{display:inline-block;margin:4px 0 6px;font:700 12.5px Sora,sans-serif;color:#fff;background:var(--g2);border-radius:6px;padding:2px 8px}
.people p{margin:0;font-size:14px}
.tech{background:linear-gradient(135deg,var(--card) 60%,var(--gl));position:relative;overflow:hidden}
.tech::after{content:"";position:absolute;right:-30px;top:-30px;width:160px;height:160px;border:2px solid var(--silver);border-radius:50%;box-shadow:0 0 0 18px var(--gl),0 0 0 20px var(--silver)}
.tech>*{position:relative;z-index:1}
.chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.chips span{font:600 13px Sora,sans-serif;border:1px solid var(--silver);border-radius:99px;padding:4px 10px}
ul.news{list-style:none;margin:6px 0 0;padding:0}
.news li{display:grid;grid-template-columns:10px minmax(0,1fr);gap:12px;padding:11px 0;border-bottom:1px solid var(--line)}
.news li::before{content:"";width:8px;height:8px;border-radius:50%;background:var(--gold);margin-top:7px}
.news b{font:600 15.5px/1.35 Sora,sans-serif}
.news span{display:block;font-size:12.5px;color:var(--soft)}
.dates{list-style:none;padding:0;margin:8px 0 0}
.dates li{display:flex;gap:14px;padding:9px 0;border-bottom:1px solid var(--line)}
.dates b{flex:none;width:88px;font:700 14px Sora,sans-serif;color:var(--red)}
.btn{display:inline-block;background:var(--g);color:#fff;text-decoration:none;font:600 14.5px Sora,sans-serif;border-radius:10px;padding:12px 18px;min-height:44px;margin-top:6px}
.share pre{white-space:pre-wrap;font:15px/1.5 Inter,sans-serif;margin:8px 0;background:var(--gl);border-radius:10px;padding:12px}
button{font:600 14.5px Sora,sans-serif;min-height:44px;border:0;border-radius:10px;padding:10px 18px;background:var(--gold);color:#1d2a22;cursor:pointer}
:focus-visible{outline:3px solid var(--red);outline-offset:2px}
footer{margin-top:30px;background:var(--card);border-top:1px solid var(--line);text-align:center;font-size:13px;color:var(--soft);padding:22px 16px 40px}
footer i{display:block;font:italic 700 15px Sora,sans-serif;color:var(--gold);margin-bottom:4px}
.ticker{margin-top:4px;display:flex;align-items:stretch;background:var(--g);color:#e9f2ee;font:600 13.5px Sora,sans-serif;overflow:hidden}
.ticker>b{flex:none;background:var(--gold);color:#1d2a22;padding:9px 12px;letter-spacing:.08em;font-size:12px;display:flex;align-items:center}
.tk{overflow:hidden;flex:1;display:flex;align-items:center}
.tkin{display:flex;flex:none;white-space:nowrap;animation:tk 60s linear infinite}
.tkin span{flex:none;padding:0 22px;position:relative}.tkin span::before{content:"";position:absolute;left:6px;top:50%;width:5px;height:5px;margin-top:-2px;border-radius:50%;background:var(--gold)}
@keyframes tk{to{transform:translateX(-50%)}}
@media(prefers-reduced-motion:reduce){.tkin{animation:none}}
.tiles{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;margin-top:20px}
@media(max-width:900px){.tiles{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:480px){.tiles{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}}
.tile{display:flex;flex-direction:column;gap:4px;text-decoration:none;color:var(--ink);background:var(--card);border:1px solid var(--line);border-radius:14px;padding:14px;min-height:44px;transition:border-color .15s,transform .15s}
.tile:hover{border-color:var(--gold);transform:translateY(-2px)}
.tile b{font:700 14.5px/1.25 Sora,sans-serif;color:var(--gt)}.tile small{font-size:12.5px;color:var(--soft)}
.ico{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--gl);margin-bottom:4px;flex:none}
.ico svg{width:22px;height:22px;fill:none;stroke:var(--g2);stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.story{margin-top:18px;border-top:4px solid var(--gold)}
.facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:12px 0 4px}
.facts div{border:1px solid var(--line);border-radius:12px;padding:10px 12px;background:linear-gradient(135deg,var(--card),var(--gl))}
.facts b{display:block;font:800 clamp(20px,4vw,28px)/1.1 Sora,sans-serif;color:var(--gt)}.facts span{font-size:13px;color:var(--soft)}
.two{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);gap:20px}
@media(max-width:760px){.two{grid-template-columns:minmax(0,1fr)}.facts{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}}
.prog{list-style:none;margin:16px 0 0;padding:0 0 0 14px;border-left:2px solid var(--silver)}
.prog li{position:relative;padding:6px 0 6px 6px;font-size:14.5px}
.prog li::before{content:"";position:absolute;left:-21px;top:12px;width:10px;height:10px;border-radius:50%;background:var(--card);border:2px solid var(--gold)}
.prog b{display:inline-block;width:52px;font:700 13.5px Sora,sans-serif;color:var(--red)}
.glink{display:flex;align-items:center;gap:12px;margin-top:14px;padding:12px 14px;border:1px solid var(--line);border-radius:12px;text-decoration:none;color:var(--ink);min-height:44px}
.glink:hover{border-color:var(--gold)}.glink b{display:block;font:700 15px Sora,sans-serif;color:var(--gt)}.glink small{font-size:13px;color:var(--soft)}.glink>span:nth-child(2){flex:1}.glink i{font:700 24px Sora,sans-serif;color:var(--gold);font-style:normal}
.mono{width:64px;aspect-ratio:1;border-radius:16px;display:grid;place-items:center;font:800 22px Sora,sans-serif;color:#fff;background:linear-gradient(135deg,var(--g2),var(--g));box-shadow:inset 0 0 0 2px rgba(196,160,74,.7)}
.mono.plus{background:var(--gl);color:var(--gt)}
.recog{margin:4px 0 12px;padding-left:20px}.recog li{margin:3px 0}

/* v4 header */
.top{position:relative;background:
 radial-gradient(120% 140% at 0% 0%,rgba(196,160,74,.16),transparent 55%),
 radial-gradient(100% 140% at 100% 0%,rgba(29,92,70,.12),transparent 60%),
 linear-gradient(180deg,#ffffff,#f1f4f2);border-bottom:1px solid rgba(196,160,74,.45)}
.top::after{content:"";position:absolute;left:0;right:0;bottom:-1px;height:3px;background:linear-gradient(90deg,#0f3d2e,#1d5c46 35%,#c4a04a 60%,#e3c77c 75%,#c9d0d2 90%,#b5312a)}
.topin{max-width:1200px;margin:0 auto;display:flex;align-items:center;gap:18px;padding:10px 20px 12px}
.tlogo{width:120px;height:120px;object-fit:contain;flex:none;filter:drop-shadow(0 2px 6px rgba(15,61,46,.18))}
.ttl{min-width:0}
.ttl h1{margin:0;font:italic 900 clamp(30px,5.6vw,62px)/1 "Playfair Display",Georgia,serif;letter-spacing:-.01em;color:#0f3d2e}
.ttl .the,.ttl .po{color:#0f3d2e}
.ttl .rw{background:linear-gradient(180deg,#d9b65c 0,#b08a2e 60%,#8f6d1f);-webkit-background-clip:text;background-clip:text;color:transparent;padding-right:.06em}
.slogan2{margin:6px 0 0;font:800 clamp(11.5px,1.6vw,16px)/1.2 Sora,sans-serif;letter-spacing:.22em;text-transform:uppercase;color:#1d5c46;display:flex;align-items:center;gap:10px}
.slogan2::before{content:"";width:28px;height:3px;border-radius:2px;background:linear-gradient(90deg,#c4a04a,#e3c77c);flex:none}
@media(max-width:560px){.topin{gap:10px;padding:8px 12px 10px}.tlogo{width:68px;height:68px}.slogan2{letter-spacing:.12em}.slogan2::before{width:16px}}
.ticker{margin-top:0}
.hero2{background:linear-gradient(180deg,#f7f8f7,#eef2f0);padding-bottom:6px;border-bottom:1px solid var(--line)}
.issuewrap{text-align:center}
/* logo colours through the page */
body{background:
 radial-gradient(900px 500px at 100% 0,rgba(196,160,74,.07),transparent 70%),
 radial-gradient(900px 600px at 0 40%,rgba(29,92,70,.06),transparent 70%),
 var(--bg)}
.card{border-top:3px solid transparent;border-image:none;background-image:linear-gradient(var(--card),var(--card)),linear-gradient(90deg,#1d5c46,#c4a04a 60%,#c9d0d2);background-origin:border-box;background-clip:padding-box,border-box}
.story{border-top-width:4px}
.k{color:#1d5c46}.k::before{background:linear-gradient(90deg,#c4a04a,#e3c77c)}
h2{color:#0f3d2e}
/* tiles: coloured high-tech icons */
.tile{position:relative;overflow:hidden;border:1px solid rgba(196,160,74,.35);background:linear-gradient(160deg,#ffffff 55%,#f4f1e6)}
.tile::after{content:"";position:absolute;right:-18px;bottom:-18px;width:64px;height:64px;border-radius:50%;border:1.5px solid var(--a,#c4a04a);opacity:.25;box-shadow:0 0 0 8px rgba(255,255,255,.6),0 0 0 9.5px var(--a,#c4a04a)}
.tile .ico{width:46px;height:46px;border-radius:14px;background:linear-gradient(145deg,var(--a1),var(--a2));box-shadow:0 4px 12px -4px var(--a2),inset 0 1px 0 rgba(255,255,255,.45);position:relative}
.tile .ico::after{content:"";position:absolute;right:-3px;top:-3px;width:9px;height:9px;border-radius:50%;background:#fff;border:2px solid var(--a1)}
.tile .ico svg{stroke:#fff;width:24px;height:24px;stroke-width:2.1}
.tile:hover{border-color:var(--a);transform:translateY(-2px);box-shadow:0 8px 20px -12px var(--a2)}
.c1{--a1:#2f8a63;--a2:#0f3d2e;--a:#1d5c46}
.c2{--a1:#e3c77c;--a2:#a8862f;--a:#c4a04a}
.c3{--a1:#3aa58a;--a2:#16604f;--a:#2a8c74}
.c4{--a1:#d95b52;--a2:#9b2a24;--a:#b5312a}
.c5{--a1:#a9b6b9;--a2:#5f6f73;--a:#8d9a9d}
.c6{--a1:#d4ae55;--a2:#1d5c46;--a:#c4a04a}
.glink .ico{background:linear-gradient(145deg,#2f8a63,#0f3d2e)}.glink .ico svg{stroke:#fff}
.mono{background:linear-gradient(145deg,#2f8a63,#0f3d2e)}
.ttl h1.wmA{font:900 clamp(25px,4.9vw,58px)/1 Orbitron,Sora,sans-serif;letter-spacing:.02em;white-space:nowrap}
.wmA .a-r{color:#0f3d2e}.wmA .a-p{background:linear-gradient(180deg,#e3c77c,#a8862f);-webkit-background-clip:text;background-clip:text;color:transparent}
.ttl .slogan2{margin-top:8px}
.ttl h1.wmB{display:flex;align-items:center;white-space:nowrap;line-height:1}
.wmB .b-r{font:italic 900 clamp(31px,5.2vw,62px)/1 "Exo 2",Sora,sans-serif;color:#0f3d2e;letter-spacing:-.01em}
.wmB .b-p{font:900 clamp(17px,2.85vw,34px)/1 Orbitron,Sora,sans-serif;color:#fff;background:linear-gradient(135deg,#d9b65c,#a8862f);border-radius:clamp(6px,.7vw,8px);padding:.2em .3em .18em;margin-left:4px;transform:skewX(-10deg);box-shadow:0 4px 12px -4px rgba(168,134,47,.8),inset 0 1px 0 rgba(255,255,255,.5);letter-spacing:.06em}
.wmB .b-p{background:linear-gradient(135deg,#7d1828,#4a0c16);color:#f3dfa8;box-shadow:0 0 0 2px #c4a04a,0 5px 14px -4px rgba(74,12,22,.85),inset 0 1px 0 rgba(255,255,255,.2)}
.top{background:radial-gradient(120% 140% at 0% 0%,rgba(196,160,74,.16),transparent 55%),radial-gradient(90% 160% at 100% 0,rgba(110,20,35,.13),transparent 62%),linear-gradient(180deg,#ffffff,#f4f1ee)}
.top::after{background:linear-gradient(90deg,#0f3d2e,#1d5c46 35%,#c4a04a 60%,#e3c77c 72%,#8a1c2b 88%,#5a0f1b)}
.tile .gi{width:66px;height:66px;margin:-4px 0 4px -4px;filter:drop-shadow(0 3px 6px rgba(15,61,46,.22))}
/* tiles exactly as the first version (SURESH 23 Dec) */
.tile{overflow:visible;border:1px solid var(--line);background:var(--card);box-shadow:none}
.tile::after{display:none}
.tile:hover{border-color:var(--gold);box-shadow:none}
.tile .ico,.glink .ico{width:40px;height:40px;border-radius:12px;background:var(--gl);box-shadow:none}
.tile .ico::after{display:none}
.tile .ico svg,.glink .ico svg{stroke:var(--g2);width:22px;height:22px;stroke-width:2}
</style>
</head>
<body>
<header class="top">
 <div class="topin">
  <img class="tlogo" src="img/logo2.webp" alt="Tamils in Railway logo">
  <div class="ttl">
   <h1 class="wmB" aria-label="RailwayPost"><span class="b-r">Railway</span><span class="b-p">POST</span></h1>
   <p class="slogan2">Different Tracks. One Journey.</p>
  </div>
 </div>
</header>
<div class="ticker" aria-label="Rail tech headlines (samples)"><b>RAIL TECH</b><div class="tk"><div class="tkin"><span>Metro line begins CBTC testing ahead of opening</span><span>How digital signalling is cutting delays on busy lines</span><span>City transit agency trials AI track inspection</span><span>New interlocking goes live over a long weekend</span><span>Radio-based train control: what changes for crews</span><span>Metro line begins CBTC testing ahead of opening</span><span>How digital signalling is cutting delays on busy lines</span><span>City transit agency trials AI track inspection</span><span>New interlocking goes live over a long weekend</span><span>Radio-based train control: what changes for crews</span></div></div></div>
<section class="hero2" aria-label="Railway signalling animation">
 <svg id="sc" class="scene2" viewBox="0 0 1200 560" role="img" aria-label="Control centre, wayside controller, data network and interlocking talk by radio to four trains on a double track with a crossover. Each train has its own green movement authority, signals turn green ahead and red behind, the points move and one train crosses to the other line while a small control screen shows the same.">
 <defs>
  <linearGradient id="tb" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff"/><stop offset=".6" stop-color="#dfe5e6"/><stop offset="1" stop-color="#b9c3c5"/></linearGradient>
  <pattern id="sl" width="26" height="14" patternUnits="userSpaceOnUse"><rect x="4" y="0" width="12" height="14" rx="2" fill="#c9d0d2"/></pattern>
 </defs>
 <!-- network row -->
 <g class="nl" text-anchor="middle">
  <path class="wire" d="M190 66H1010M300 66V196M600 66V196M900 66V196"/>
  <path class="flow" d="M190 66H1010"/><path class="flow f2" d="M300 66V196M600 66V196M900 66V196"/>
  <g transform="translate(190 66)"><circle r="32" class="node"/><rect x="-16" y="-12" width="32" height="20" rx="3" fill="none" stroke="#0f3d2e" stroke-width="3"/><path d="M-8 14h16" stroke="#0f3d2e" stroke-width="3"/><path class="blip" d="M-10 2l6-6 5 4 7-8" fill="none" stroke="#c4a04a" stroke-width="2.5"/><text y="54">Control centre</text></g>
  <g transform="translate(463 66)"><circle r="32" class="node"/><rect x="-13" y="-16" width="26" height="9" rx="2" fill="#0f3d2e"/><rect x="-13" y="-4" width="26" height="9" rx="2" fill="#0f3d2e"/><rect x="-13" y="8" width="26" height="9" rx="2" fill="#0f3d2e"/><circle class="led" cx="8" cy="-11" r="2" fill="#7fe0a8"/><circle class="led l2" cx="8" cy="1" r="2" fill="#7fe0a8"/><text y="54">Wayside controller</text></g>
  <g transform="translate(737 66)"><circle r="32" class="node"/><path d="M-16 6a9 9 0 0 1 3-17a12 12 0 0 1 23 2a8 8 0 0 1 4 15z" fill="#0f3d2e"/><text y="54">Data network</text></g>
  <g transform="translate(1010 66)"><circle r="32" class="node"/><circle r="5" fill="#0f3d2e"/><circle cx="-13" cy="-10" r="4" fill="#0f3d2e"/><circle cx="13" cy="-10" r="4" fill="#0f3d2e"/><circle cx="0" cy="15" r="4" fill="#0f3d2e"/><path d="M0 0L-13-10M0 0L13-10M0 0V15" stroke="#0f3d2e" stroke-width="2.5"/><text y="54">Interlocking</text></g>
  <g class="pulse"><circle cx="190" cy="66" r="32"/><circle cx="463" cy="66" r="32"/><circle cx="737" cy="66" r="32"/><circle cx="1010" cy="66" r="32"/></g>
 </g>
 <text id="status" class="st" x="600" y="545" text-anchor="middle"></text>
 <!-- radios -->
 <g id="radios"></g>
 <!-- control screen -->
 <g id="mimic" transform="translate(1040 160)"><rect width="150" height="74" rx="8" fill="#0f3d2e"/><text x="75" y="15" text-anchor="middle" font-size="10.5" font-weight="700" fill="#cfe9dc">Control screen</text><g id="mm"></g></g>
 <g id="tracks"></g><g id="routes"></g><g id="pts"></g><g id="sigs"></g><g id="labels"></g><g id="links"></g><g id="flashes"></g><g id="trains"></g>
</svg>
</section>



<main class="wrap">
  <section class="tiles" aria-label="In this issue">
    <a class="tile c1" href="#party"><span class="ico"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M5 8h22v18H5zM5 13h22M11 5v6M21 5v6"/></svg></span><b>Holidays Celebration</b><small>Our night in Markham</small></a>
    <a class="tile c2" href="#people"><span class="ico"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M16 4l3.6 7.6 8.2 1-6 5.7 1.6 8.2L16 22.4 8.6 26.5l1.6-8.2-6-5.7 8.2-1z"/></svg></span><b>Rising on the Rails</b><small>People this season</small></a>
    <a class="tile c3" href="#tech"><span class="ico"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M10 10h12v12H10zM13 4v6M19 4v6M13 22v6M19 22v6M4 13h6M4 19h6M22 13h6M22 19h6"/></svg></span><b>Tech on the Tracks</b><small>Member article</small></a>
    <a class="tile c4" href="#news"><span class="ico"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M12 4h8v16h-8zM16 20v8M10 28h12"/><circle cx="16" cy="9" r="2"/><circle cx="16" cy="15" r="2"/></svg></span><b>Rail tech news</b><small>CBTC and automation</small></a>
    <a class="tile c5" href="#coming"><span class="ico"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M16 28s-9-8-9-15a9 9 0 0118 0c0 7-9 15-9 15z"/><circle cx="16" cy="13" r="3"/></svg></span><b>Coming up</b><small>Dates ahead</small></a>
    <a class="tile c6" href="#write"><span class="ico"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M6 26l4-1 14-14-3-3L7 22zM18 8l3 3"/></svg></span><b>Write for us</b><small>Your story here</small></a>
  </section>

  <article class="card story" id="party">
    <div class="k">Top story · Holidays Celebration 2026</div>
    <h2>A night to remember</h2>
    <div class="facts"><div><b>12 Dec</b><span>Saturday evening</span></div><div><b>Markham</b><span>J &amp; J Swagat Centre</span></div></div>
    <div class="story-body">
        <h3>What happened on the night</h3>
        <p class="ph">Placeholder: your account of the evening goes here.</p>
        <h3>Recognised on stage</h3>
        <p>A few of our colleagues were called up on stage and recognised.</p>
        <ul class="recog"><li class="ph">Placeholder: name and why they were recognised</li><li class="ph">Placeholder: name and why they were recognised</li><li class="ph">Placeholder: name and why they were recognised</li><li class="ph">More to come</li></ul>
        <h3>Fun shows and games</h3>
        <p class="ph">Placeholder: the shows and games, details coming from you.</p>
    </div>
    <div class="thanks"><b>Thank you to our organisers.</b> A night like this takes weeks of quiet work: booking the hall, planning the programme, shopping, decorating and keeping every detail on track. Thank you for giving us an evening to remember.</div>
    <a class="glink" href="https://otonus.ai/gallery/"><span class="ico"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M8 14h16v13H8zM11 14V10a5 5 0 0110 0v4"/></svg></span><span><b>Photos from the night</b><small>In our private gallery. Ask any organiser for the password.</small></span><i>›</i></a>
  </article>

  <section class="card sec" id="people">
    <div class="k">Rising on the Rails</div>
    <h2>Our people, rising this season</h2>
    <div class="people">
      <div><div class="mono">★</div><div><b>Member name</b><span>Milestone to come</span><p class="ph">Placeholder: their story.</p></div></div>
      <div><div class="mono">★</div><div><b>Member name</b><span>Milestone to come</span><p class="ph">Placeholder: their story.</p></div></div>
      <div><div class="mono plus">+</div><div><b>Your nomination</b><span>Next season</span><p>Know someone who reached a milestone? Tell any organiser.</p></div></div>
    </div>
    <p class="small" style="margin-top:10px">Names and spellings to be checked. Each person says yes before anything is shared.</p>
  </section>

  <div class="row">
    <section class="card tech" id="tech">
      <div class="k">Tech on the Tracks</div>
      <h2>How AI and new technology are changing the railway</h2>
      <p class="ph">Placeholder: an article by one of our members, in plain words.</p>
      <div class="chips"><span>Predictive maintenance</span><span>Driverless trains</span><span>Track inspection by camera</span><span>Digital twins</span></div>
    </section>
    <section class="card" id="news">
      <div class="k">Rail tech news</div>
      <h2>CBTC and automation</h2>
      <ul class="news">
        <li><div><b>Metro line begins CBTC testing ahead of opening</b><span>Sample · industry source</span></div></li>
        <li><div><b>How digital signalling is cutting delays on busy lines</b><span>Sample · trade magazine</span></div></li>
        <li><div><b>City transit agency trials AI track inspection</b><span>Sample · news site</span></div></li>
      </ul>
      <p class="small" style="margin-top:10px">Sample headlines. Later this updates daily and links to the original articles.</p>
    </section>
  </div>

  <div class="row">
    <section class="card" id="coming">
      <div class="k">Coming up</div>
      <h2>Dates for your calendar</h2>
      <ul class="dates">
        <li><b>January</b><span>Tamil Heritage Month and Thai Pongal</span></li>
        <li><b>March</b><span>Spring issue of RailwayPost</span></li>
        <li><b>Summer</b><span class="ph">Family picnic. Date to be set.</span></li>
      </ul>
    </section>
    <section class="card" id="write">
      <div class="k">Write for us</div>
      <h2>Your story belongs here</h2>
      <p>A promotion, a project you are proud of, a tech idea, or news from your family. Send a few lines to any organiser on WhatsApp.</p>
    </section>
  </div>

  <section class="card share sec">
    <div class="k">Share this issue</div>
<pre id="msg">*📰 RailwayPost*
Tamils in Railway, Winter 2026. Tap to read:
https://tamilsinrailway.otonus.ai/</pre>
    <button id="copy" type="button">Copy message</button> <span id="done" class="small" role="status"></span>
  </section>
</main>
<footer><i>Different Tracks. One Journey.</i>Tamils in Railway · Otonus</footer>
<script>
{
  const b=document.getElementById('copy'),d=document.getElementById('done');
  b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(document.getElementById('msg').textContent);d.textContent='Copied.'}catch(e){d.textContent='Press and hold the message to copy.'}});
}

{
const NS='http://www.w3.org/2000/svg',$=id=>document.getElementById(id);
const el=(tag,at,par)=>{const e=document.createElementNS(NS,tag);for(const k in at)e.setAttribute(k,at[k]);par&&par.appendChild(e);return e};
const YA=262,YB=402,X1=520,X2=760,V=165,CAR=66,GAP=5,NC=3,LEN=NC*(CAR+GAP),HEAD=8,SEP=70;
const segs=P=>{let a=[],d=0;for(let i=1;i<P.length;i++){const[x0,y0]=P[i-1],[x1,y1]=P[i],l=Math.hypot(x1-x0,y1-y0);a.push({x0,y0,x1,y1,l,d});d+=l}a.L=d;return a};
const at=(S,d)=>{let s=S.find(s=>d<=s.d+s.l)||S[S.length-1];if(d<0)s=S[0];const f=(d-s.d)/s.l;return{x:s.x0+(s.x1-s.x0)*f,y:s.y0+(s.y1-s.y0)*f,a:Math.atan2(s.y1-s.y0,s.x1-s.x0)*180/Math.PI}};
const dX=(S,x)=>{for(const s of S){const lo=Math.min(s.x0,s.x1),hi=Math.max(s.x0,s.x1);if(x>=lo&&x<=hi)return s.d+Math.abs(x-s.x0)/Math.abs(s.x1-s.x0)*s.l}return x<S[0].x0===(S[0].x1>S[0].x0)?-1:S.L};
const sub=(S,d0,d1)=>{const p=[at(S,d0)];S.forEach(s=>{const e=s.d+s.l;if(e>d0&&e<d1)p.push({x:s.x1,y:s.y1})});p.push(at(S,d1));return p.map(q=>q.x.toFixed(1)+','+q.y.toFixed(1)).join(' ')};
const PA=segs([[-900,YA],[2100,YA]]), PX=segs([[-900,YA],[X1,YA],[X2,YB],[2100,YB]]), PB=segs([[2300,YB],[-700,YB]]);
// tracks
const tg=$('tracks');
[[`M0 ${YA}H1200`],[`M0 ${YB}H1200`]].forEach(([d])=>{el('path',{d,stroke:'url(#sl)','stroke-width':14},tg);el('path',{d,stroke:'#8e9a96','stroke-width':3,transform:'translate(0 -7)'},tg);el('path',{d,stroke:'#8e9a96','stroke-width':3,transform:'translate(0 7)'},tg)});
el('path',{d:`M${X1} ${YA}L${X2} ${YB}`,stroke:'#c9d0d2','stroke-width':14},tg);
const xoR=el('path',{d:`M${X1} ${YA}L${X2} ${YB}`,stroke:'#8e9a96','stroke-width':4,'stroke-dasharray':'10 8'},tg);
// balises
const BAL=[[380,YA],[880,YA],[300,YB],[960,YB]];BAL.forEach(([x,y])=>el('path',{d:`M${x-11} ${y}h22`,stroke:'#c4a04a','stroke-width':6,'stroke-linecap':'round',class:'bal'},tg));
// radios
const rg=$('radios');
[300,600,900].forEach((x,i)=>{const g=el('g',{transform:`translate(${x} 232)`},rg);el('path',{d:'M0 0v-30',stroke:'#5d6b66','stroke-width':3},g);el('circle',{cy:-34,r:5,fill:'#0f3d2e'},g);
 const w=el('g',{class:'waves'+(i?' w'+(i+1):'')},g);el('path',{d:'M-12-46a16 16 0 0 1 24 0'},w);el('path',{d:'M-20-54a28 28 0 0 1 40 0'},w)});
// labels
const lb=$('labels'),T=(t,x,y,a='middle')=>{const e=el('text',{x,y,class:'lb','text-anchor':a},lb);e.textContent=t;return e};
T('Up line',14,YA+32,'start');T('Down line',14,YB+34,'start');T('Crossover',640,(YA+YB)/2-4);T('Radio link',318,218,'start');T('Radio link',918,218,'start');
T('Balise',380,YA+30);T('Balise',960,YB+30);
// points
const pg=$('pts'),ang=Math.atan2(YB-YA,X2-X1)*180/Math.PI;
const blade=(x,y,dir)=>{const g=el('g',{transform:`translate(${x} ${y})`},pg);const b=el('path',{d:`M0 0h${dir*46}`,stroke:'#c4a04a','stroke-width':6,'stroke-linecap':'round'},g);el('circle',{r:6,fill:'#0f3d2e'},g);return b};
const b1=blade(X1,YA,1),b2=blade(X2,YB,-1);T('Points',X1+40,YA+30);T('Points',X2-44,YB+30);
// signals: line, x, dir
const SG=[['A',150],['A',X1-70],['A',880],['A',1110],['B',1100],['B',X2+80],['B',420],['B',130]].map(([l,x])=>({l,x}));
SG.forEach(s=>{const y=s.l==='A'?YA:YB,py=y+12,g=el('g',{},$('sigs'));el('path',{d:`M${s.x} ${py}V${py+26}`,stroke:'#5d6b66','stroke-width':4},g);
 el('rect',{x:s.x-10,y:py+22,width:20,height:38,rx:8,fill:'#16251f'},g);s.g=el('circle',{cx:s.x,cy:py+32,r:6},g);s.r=el('circle',{cx:s.x,cy:py+50,r:6},g);
 el('path',{d:`M${s.x} ${py+68}l${s.l==='A'?12:-12} 0`,stroke:'#c4a04a','stroke-width':3},g)});
// mimic
const mm=$('mm'),mx=x=>10+Math.max(0,Math.min(1200,x))/1200*130,MA_=32,MB_=58,my=y=>y===YA?MA_:MB_;
el('path',{d:`M10 ${MA_}H140M10 ${MB_}H140M${mx(X1)} ${MA_}L${mx(X2)} ${MB_}`,stroke:'#5f7d72','stroke-width':3},mm);
SG.forEach(s=>{s.m=el('circle',{cx:mx(s.x),cy:my(s.l==='A'?YA:YB)+(s.l==='A'?-7:7),r:3},mm)});
// trains
const mkT=(id,fill,S,start,mfill)=>{const g=el('g',{},$('trains')),cars=[...Array(NC)].map((_,i)=>{const c=el('g',{},g);
 el('path',{d:i===0?`M${-CAR/2} -12H${CAR/2-16}Q${CAR/2} -12 ${CAR/2+6} 0Q${CAR/2} 12 ${CAR/2-16} 12H${-CAR/2}Z`:`M${-CAR/2} -12H${CAR/2}V12H${-CAR/2}Z`,fill:'url(#tb)',stroke:'#8e9a96','stroke-width':1.2},c);
 el('rect',{x:-CAR/2+4,y:-4,width:CAR-12,height:8,rx:2,fill},c);if(i===0)el('circle',{cx:CAR/2+2,cy:0,r:3,fill:'#ffe7a3'},c);return c});
 const num=el('text',{class:'tn','font-size':13,'font-weight':800,fill:'#0f3d2e','text-anchor':'middle'},g);num.textContent='Train '+id;
 const R=el('g',{},$('routes')),rl=el('polyline',{fill:'none',stroke:'#2fbf6a','stroke-width':8,'stroke-linecap':'round','stroke-linejoin':'round',opacity:.85},R),rd=el('polyline',{fill:'none',stroke:'#eafff2','stroke-width':3,'stroke-dasharray':'8 14'},R),ra=el('path',{d:'M0 0l-18-11v22z',fill:'#2fbf6a'},R);
 const mt=el('polyline',{fill:'none',stroke:mfill,'stroke-width':6,'stroke-linecap':'round'},mm),mr=el('polyline',{fill:'none',stroke:'#2fbf6a','stroke-width':3},mm);
 const lk=el('g',{},$('links')),up=el('line',{stroke:'#c4a04a','stroke-width':2.5,'stroke-dasharray':'4 9','stroke-linecap':'round'},lk),dn=el('line',{stroke:'#2fbf6a','stroke-width':2.5,'stroke-dasharray':'4 9','stroke-linecap':'round'},lk);
 const ant=el('g',{},$('trains'));el('path',{d:'M0 0v-8',stroke:'#5d6b66','stroke-width':2.5},ant);el('circle',{cy:-10,r:3,fill:'#c4a04a'},ant);const glow=el('circle',{cy:-10,r:6,fill:'none',stroke:'#c4a04a','stroke-width':2},ant);
 return{lk,up,dn,ant,glow,id,num,S,d:start,start,cars,R,rl,rd,ra,mt,mr,lim:start}};
const t1=mkT('1','#1d5c46',PX,dX(PX,-120),'#e8cf86'),t3=mkT('3','#1d5c46',PA,dX(PA,-640),'#e8cf86'),t2=mkT('2','#c4a04a',PB,dX(PB,1330),'#ffffff'),t4=mkT('4','#c4a04a',PB,dX(PB,1760),'#ffffff');
const TR=[t1,t2,t3,t4];
// interlocking state
let ph,pk,ptT,tm,doneT;
const reset=()=>{TR.forEach(t=>t.d=t.start);ph=0;pk=0;ptT=0;tm=0;doneT=0};reset();
const tailX=t=>at(t.S,t.d-LEN).x;
const sigD=(t,s)=>dX(t.S,s.x);
function step(dt){tm+=dt;
 // phases: 0 down line route for 2 and 4, 1 points to reverse, 2 crossover route for 1, 3 points to normal, 4 up line route for 3
 if(ph===0&&tailX(t4)<X1-30){ph=1;ptT=tm}
 if(ph===1){pk=Math.min(1,(tm-ptT)/.9);if(pk>=1){ph=2}}
 if(ph===2&&at(PX,t1.d-LEN).x>X2+30){ph=3;ptT=tm}
 if(ph===3){pk=Math.max(0,1-(tm-ptT)/.9);if(pk<=0){ph=4}}
 const stopA=dX(PA,X1-70)-6;
 t2.lim=PB.L;t4.lim=t2.d-LEN-SEP;
 t1.lim=ph>=2?PX.L:dX(PX,X1-70)-6;
 t3.lim=Math.min(ph>=4?PA.L:stopA,at(PX,t1.d-LEN).x<X1?t1.d-LEN-SEP:PA.L);
 TR.forEach(t=>{t.d=Math.min(t.d+V*dt,Math.max(t.d,t.lim))});
 if(at(PA,t3.d-LEN).x>1260&&at(PX,t1.d-LEN).x>1260&&at(PB,t4.d-LEN).x<-60){doneT+=dt;if(doneT>.8)reset()}
}
const setSig=(s,g)=>{s.g.setAttribute('fill',g?'#33d17a':'#203a2c');s.r.setAttribute('fill',g?'#3a2422':'#e5483d');s.m.setAttribute('fill',g?'#33d17a':'#e5483d')};
let last='';
function draw(ms){
 TR.forEach(t=>{{const q=at(t.S,t.d-LEN/2);t.num.setAttribute('x',q.x);t.num.setAttribute('y',q.y-18)}t.cars.forEach((c,i)=>{const p=at(t.S,t.d-CAR/2-6-i*(CAR+GAP));c.setAttribute('transform',`translate(${p.x} ${p.y}) rotate(${p.a})`)});
  const lo=t.d+HEAD,hi=t.lim;const vis=hi-lo>16&&at(t.S,lo).x>-40&&at(t.S,lo).x<1240;
  const e=Math.min(hi,dX(t.S,t.S===PB?-10:1210));
  if(vis&&e-lo>16){t.R.style.display='';const p=sub(t.S,Math.max(lo,dX(t.S,t.S===PB?1200:0)),e-12);t.rl.setAttribute('points',p);t.rd.setAttribute('points',p);t.rd.style.strokeDashoffset=-(ms/22)%22;const q=at(t.S,e);t.ra.setAttribute('transform',`translate(${q.x} ${q.y}) rotate(${q.a})`)}else t.R.style.display='none';
  const pts=[];for(let k=0;k<=6;k++){const q=at(t.S,t.d-LEN+k*LEN/6);pts.push(mx(q.x)+','+(q.y===YA?MA_:q.y===YB?MB_:MA_+(q.y-YA)/(YB-YA)*(MB_-MA_)))}
  const fx=at(t.S,t.d).x;t.mt.setAttribute('points',fx>-60&&at(t.S,t.d-LEN).x<1260?pts.join(' '):'');
  const mp=[];if(vis&&e-lo>16)for(let k=0;k<=6;k++){const q=at(t.S,lo+k*(e-lo)/6);mp.push(mx(q.x)+','+(q.y===YA?MA_:q.y===YB?MB_:MA_+(q.y-YA)/(YB-YA)*(MB_-MA_)))}t.mr.setAttribute('points',mp.join(' '))});
 b1.setAttribute('transform',`rotate(${pk*ang})`);b2.setAttribute('transform',`rotate(${pk*ang})`);xoR.setAttribute('stroke-dasharray',pk>=1?'none':'10 8');
 SG.forEach(s=>{const trs=s.l==='A'?[t1,t3]:[t2,t4];let g=false;
  for(const t of trs){if(s.l==='A'&&t===t1&&s.x>X1)continue;const sd=sigD(t,s);if(t.d<=sd){g=t.lim>sd+4;break}}
  setSig(s,g)});
 const msg=ph===0?(t1.d>=t1.lim-2?'Train 1 waits at a red signal while trains 2 and 4 pass':'Trains 2 and 4 follow each other on the down line'):ph===1?'Points move to the crossover':ph===2?'Route set: train 1 crosses to the down line':ph===3?'Points move back':'Route set: train 3 continues on the up line';
 if(msg!==last){$('status').textContent=msg;last=msg}
}
const FL=BAL.map(([x,y])=>{const g=el('g',{opacity:0},$('flashes'));el('circle',{cx:x,cy:y,r:16,fill:'none',stroke:'#2fbf6a','stroke-width':3},g);el('path',{d:`M${x} ${y-4}v-18`,stroke:'#2fbf6a','stroke-width':3,'stroke-dasharray':'3 4'},g);const tx=el('text',{x:x,y:y+(y===YA?-44:46),'text-anchor':'middle','font-size':12,'font-weight':700,fill:'#1f9a55',class:'tn'},g);tx.textContent='Position fix';return g});
const RAD=[300,600,900],RY=198;
function comms(ms){TR.forEach(t=>{const q=at(t.S,t.d-CAR/2-6);const on=q.x>-20&&q.x<1220;
  t.ant.style.display=on?'':'none';t.lk.style.display=on?'':'none';if(!on)return;
  const ay=q.y-12;t.ant.setAttribute('transform',`translate(${q.x} ${q.y-12})`);
  const ph=((ms/900)+(+t.id)*.3)%1;t.glow.setAttribute('r',4+ph*12);t.glow.setAttribute('opacity',1-ph);
  const r=RAD.reduce((a,b)=>Math.abs(b-q.x)<Math.abs(a-q.x)?b:a);
  [t.up,t.dn].forEach((l,i)=>{l.setAttribute('x1',q.x+(i?4:-4));l.setAttribute('y1',ay-10);l.setAttribute('x2',r+(i?4:-4));l.setAttribute('y2',RY+4)});
  t.up.style.strokeDashoffset=(ms/18)%13;t.dn.style.strokeDashoffset=-(ms/18)%13});
 BAL.forEach(([x,y],i)=>{let best=99;TR.forEach(t=>{const f=at(t.S,t.d);if(Math.abs(f.y-y)<2){const dd=Math.abs(f.x-x);if(dd<best)best=dd}});FL[i].setAttribute('opacity',best<60?(1-best/60).toFixed(2):0)})}
const rm=matchMedia('(prefers-reduced-motion: reduce)').matches;
if(rm){for(let i=0;i<500;i++)step(.02);draw(0);comms(0)}else{let p=performance.now();const loop=n=>{step(Math.min(.05,(n-p)/1000));p=n;draw(n);comms(n);requestAnimationFrame(loop)};requestAnimationFrame(loop)}
const sc=$('sc'),fit=()=>sc.setAttribute('viewBox',innerWidth<640?'0 20 1200 545':'0 0 1200 560');fit();addEventListener('resize',fit);
}
</script>
</body>
</html>
