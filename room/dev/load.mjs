// 250 phones at once: each joins, sends 4 photos (~450 KB after shrinking) and keeps checking for new posts.
const { BASE, stats, server, objects } = await import("./server.mjs");
const N = Number(process.argv[2] || 250), PHOTOS = 4;
const fn = async b => (await fetch(`${BASE}/fn`, { method: "POST", body: JSON.stringify(b) })).json();
const blob = new Uint8Array(450_000), thumb = new Uint8Array(40_000);
let fails = 0, lat = [];
const t0 = Date.now();
await Promise.all(Array.from({ length: N }, async (_, g) => {
  const j = await fn({ a: "join", slug: "test-party", name: "Guest " + g });
  const f = await fn({ a: "feed", token: j.token });
  for (let i = 0; i < PHOTOS; i++) {
    const s = Date.now();
    const sg = await fn({ a: "sign", token: j.token, kind: "photo", mime: "image/webp", size: blob.length, thumb_mime: "image/webp", thumb_size: thumb.length, w: 2048, h: 1536 });
    if (!sg.ok) { fails++; continue; }
    for (const p of sg.parts) { const r = await fetch(p.url, { method: "PUT", headers: p.headers, body: p.which === "thumb" ? thumb : blob }); if (!r.ok) fails++; }
    const d = await fn({ a: "done", token: j.token, item: sg.item.id });
    if (!d.ok) fails++; lat.push(Date.now() - s);
    const live = await fetch(f.live); if (!live.ok) fails++;
  }
}));
lat.sort((a, b) => a - b);
console.log(`${N} phones x ${PHOTOS} photos = ${N * PHOTOS} posts in ${((Date.now() - t0) / 1000).toFixed(1)} s, failures: ${fails}`);
console.log(`per photo (ask, upload, confirm): median ${lat[lat.length >> 1]} ms, slowest 5% ${lat[Math.floor(lat.length * .95)]} ms`);
console.log(`stored ${(([...objects.values()].reduce((n, o) => n + o.body.length, 0)) / 1e6).toFixed(0)} MB; calls`, JSON.stringify(stats));
server.close();
