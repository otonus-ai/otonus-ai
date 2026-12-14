// Tests for the "Add your photos" worker with a fake R2 and a fake otonus.ai. Run: node --test gallery/tests/
import test from "node:test";
import assert from "node:assert/strict";
import { createHash } from "node:crypto";
import W from "../upload-worker/worker.js";

const T = "a".repeat(64), BAD = "b".repeat(64), OWNER = "6".repeat(32), HELPER = "7".repeat(32);
const sha = s => createHash("sha256").update(s).digest("hex");
const JPG = new Uint8Array([0xff, 0xd8, 0xff, 0xe0, 0, 16, 74, 70, 73, 70, 0, 1, 1, 0, 0, 1, 9, 9]);
const MP4 = new Uint8Array([0, 0, 0, 24, 102, 116, 121, 112, 105, 115, 111, 109, 0, 0, 2, 0]);
const SVG = new TextEncoder().encode("<svg xmlns='http://www.w3.org/2000/svg'><script>alert(1)</script></svg>");

function world() {
  const store = new Map(); let site = "ok", calls = 0;
  const R2 = {
    async head(k) { return store.has(k) ? {} : null; },
    async get(k, o) { const x = store.get(k); if (!x) return null; const b = o?.range ? x.body.slice(o.range.offset, o.range.offset + o.range.length) : x.body;
      return { body: new Response(b).body, httpMetadata: x.h, customMetadata: x.m, text: async () => new TextDecoder().decode(x.body) }; },
    async put(k, b, o = {}) { const buf = b instanceof ReadableStream ? new Uint8Array(await new Response(b).arrayBuffer()) : typeof b === "string" ? new TextEncoder().encode(b) : b; store.set(k, { body: buf, h: o.httpMetadata, m: o.customMetadata }); },
    async delete(k) { store.delete(k); },
    async list({ prefix }) { return { objects: [...store].filter(([k]) => k.startsWith(prefix)).map(([k, x]) => ({ key: k, size: x.body.length, customMetadata: x.m })), truncated: false }; },
  };
  const pub = new Map(); let ver = 0;
  const PUB = {
    async head(k) { const x = pub.get(k); return x ? { etag: x.etag, customMetadata: x.m || {} } : null; },
    async get(k) { const x = pub.get(k); return x ? { body: new Response(x.body).body, etag: x.etag } : null; },
    async list({ prefix }) { return { objects: [...pub.keys()].filter(k => k.startsWith(prefix)).sort().map(key => ({ key })), truncated: false }; },
    async put(k, b, o = {}) { const x = pub.get(k); if (o.onlyIf?.etagMatches && (!x || x.etag !== o.onlyIf.etagMatches)) return null;
      const buf = b instanceof Uint8Array ? b : new Uint8Array(await new Response(b).arrayBuffer()); const etag = "e" + (++ver); pub.set(k, { body: buf, etag, h: o.httpMetadata, m: o.customMetadata }); return { etag }; },
  };
  globalThis.fetch = async (u, o = {}) => { calls++; u = String(u);
    if (site === "down") throw new Error("timeout");
    if (site === "html") return new Response("<html>maintenance</html>", { status: 200 });
    if (u.endsWith("/lock.json")) return new Response(JSON.stringify({ heart: sha(T) }), { status: 200 });
    if (u.includes("shows.php")) return new Response(JSON.stringify({ shows: [], admin: (o.headers || {})["x-org"] === HELPER }), { status: 200 });
    return new Response("?", { status: 404 }); };
  const env = { ORIG: R2, PUB, SITE: "https://otonus.ai/gallery/", ALLOWED_ORIGINS: "https://otonus.ai", ALBUMS: '{"alb-one":{"group":"g","into":"Holidays 2026"}}',
    PHOTO_MB: "25", VIDEO_MB: "95", PER_DAY: "3", MB_PER_DAY: "4000", ORG_HASHES: sha(OWNER) };
  const call = async (path, { t = T, org, method = "GET", body, headers = {} } = {}) => {
    const r = await W.fetch(new Request(`https://w.dev${path}${path.includes("?") ? "&" : "?"}a=alb-one&t=${t}`, { method, body, duplex: "half",
      headers: { origin: "https://otonus.ai", ...(org ? { "x-org": org } : {}), ...headers } }), env);
    const text = await r.text(); let json = null; try { json = JSON.parse(text); } catch {}
    return { status: r.status, json, text, h: r.headers };
  };
  const up = (file, data = JPG, ip = "1.1.1.1", name = "Ann Lee") => call("/up", { method: "PUT", body: data, headers: { "x-name": encodeURIComponent(name), "x-file": encodeURIComponent(file), "content-type": "image/jpeg", "content-length": String(data.length), "cf-connecting-ip": ip } });
  const setShow = v => { env.ALBUMS = JSON.stringify({ "alb-one": { group: "g", into: "Holidays 2026", ...(v ? { show: v } : {}) } }); };
  return { store, pub, call, up, env, setShow, set site(v) { site = v; }, get calls() { return calls; } };
}

test("strangers and broken pages are refused (fails closed)", async () => {
  const w = world();
  assert.equal((await w.call("/status", { t: BAD })).status, 403);
  w.site = "html"; assert.equal((await w.call("/status", { t: BAD })).status, 403);
  // otonus.ai down and nothing cached for this album yet: a clear error, with CORS so the page can show it
  w.site = "down"; const r = await W.fetch(new Request("https://w.dev/status?a=alb-two&t=" + T, { headers: { origin: "https://otonus.ai" } }),
    { ...w.env, ALBUMS: '{"alb-two":{"group":"g","into":"x"}}' }); assert.equal(r.status, 502); assert.equal(r.headers.get("access-control-allow-origin"), "https://otonus.ai");
});

test("members upload real photos; fakes and other types are refused", async () => {
  const w = world();
  assert.equal((await w.up("IMG_1.jpg")).status, 200);
  assert.equal((await w.up("v.mp4", MP4)).status, 200);
  assert.equal((await w.up("x.jpg", SVG)).status, 415);        // SVG dressed as .jpg
  assert.equal((await w.up("x.svg", SVG)).status, 415);
  assert.equal((await w.up("x.gif", JPG)).status, 415);
  const keys = [...w.store.keys()].filter(k => k.includes("/pending/"));
  assert.equal(keys.length, 2);
  assert.equal(w.store.get(keys.find(k => k.endsWith(".jpg"))).h.contentType, "image/jpeg");
});

test("daily limit is per address, not per typed name", async () => {
  const w = world();
  for (const n of ["A1", "A2", "A3"]) assert.equal((await w.up(n + ".jpg", JPG, "9.9.9.9", n + " x")).status, 200);
  assert.equal((await w.up("A4.jpg", JPG, "9.9.9.9", "New Name")).status, 429);
  assert.equal((await w.up("B1.jpg", JPG, "8.8.8.8")).status, 200);
});

test("organiser code works only from the header; members can't review", async () => {
  const w = world(); await w.up("IMG_1.jpg");
  assert.equal((await w.call("/pending")).status, 403);
  assert.equal((await w.call("/pending?org=" + OWNER)).status, 403);   // code in the address is ignored
  const p = await w.call("/pending", { org: OWNER }); assert.equal(p.status, 200); assert.equal(p.json.items.length, 1);
  assert.equal((await w.call("/pending", { org: HELPER })).status, 200); // helper via shows.php
  const f = await w.call("/file?k=" + p.json.items[0].key, { org: OWNER });
  assert.equal(f.h.get("content-type"), "image/jpeg"); assert.equal(f.h.get("x-content-type-options"), "nosniff"); assert.match(f.h.get("content-security-policy"), /sandbox/);
});

test("approve moves to the inbox and counts it; close and reopen", async () => {
  const w = world(); await w.up("IMG_1.jpg"); await w.up("IMG_2.jpg");
  const p = await w.call("/pending", { org: OWNER });
  const d = await w.call("/decide", { org: OWNER, method: "POST", body: JSON.stringify({ op: "approve", keys: [p.json.items[0].key] }) });
  assert.equal(d.json.done, 1);
  assert.ok([...w.store.keys()].some(k => k.startsWith("g/inbox/Holidays 2026/Ann Lee - IMG_")));
  const p2 = await w.call("/pending", { org: OWNER }); assert.equal(p2.json.items.length, 1); assert.equal(p2.json.addedToday, 1);
  assert.equal((await w.call("/decide", { org: OWNER, method: "POST", body: "{}" })).status, 400);
  await w.call("/open", { org: OWNER, method: "POST", body: '{"open":false}' });
  assert.equal((await w.up("IMG_3.jpg")).status, 403);
  await w.call("/open", { org: OWNER, method: "POST", body: '{"open":true}' });
  assert.equal((await w.up("IMG_3.jpg")).status, 200);
});

test("lock.json is cached between calls", async () => {
  const w = world(); await w.call("/status"); const n = w.calls; await w.call("/status"); await w.call("/status");
  assert.ok(w.calls - n <= 0, "no extra calls to otonus.ai for members");
});

test("while closed, members are refused but the organiser's photos go straight into the album", async () => {
  const w = world();
  await w.call("/open", { org: OWNER, method: "POST", body: '{"open":false}' });
  const s = await w.call("/status"); assert.equal(s.json.open, false); assert.equal(s.json.admin, false);
  assert.equal((await w.up("IMG_1.jpg")).status, 403);
  const own = await w.call("/up", { org: OWNER, method: "PUT", body: JPG, headers: { "x-name": "Suresh", "x-file": "IMG_9.jpg", "content-type": "image/jpeg", "content-length": String(JPG.length) } });
  assert.equal(own.status, 200); assert.equal(own.json.direct, true);
  assert.ok([...w.store.keys()].some(k => k.startsWith("g/inbox/Holidays 2026/Suresh - IMG_9-") && k.endsWith(".jpg")));
  assert.equal([...w.store.keys()].filter(k => k.includes("/pending/")).length, 0);
  const fake = await w.call("/up", { org: OWNER, method: "PUT", body: SVG, headers: { "x-name": "Suresh", "x-file": "x.jpg", "content-length": String(SVG.length) } });
  assert.equal(fake.status, 415); assert.ok(![...w.store.keys()].some(k => k.includes("x-")));
  assert.equal((await w.call("/pending", { org: OWNER })).json.addedToday, 1);
});

test("shown at once: only the sender's ticket can send copies; never over the build's files", async () => {
  const w = world(); const B = new Uint8Array([1, 2, 3, 4, 5]);
  const enc = (k, wtk, { org, body = B } = {}) => w.call("/enc?k=" + k, { org, method: "PUT", body, headers: { "content-length": String(body.length), ...(wtk ? { "x-w": wtk } : {}) } });
  const own = await w.call("/up", { org: OWNER, method: "PUT", body: JPG, headers: { "x-name": "Suresh", "x-file": "IMG_9.jpg", "content-type": "image/jpeg", "content-length": String(JPG.length) } });
  const { id, w: tk } = own.json; assert.equal(id, "2026-" + own.json.stored.replace(/\.jpg$/, "").toLowerCase().replace(/[^a-z0-9_-]+/g, "-"));
  assert.match(tk, /^[0-9a-f]{32}$/);
  assert.equal((await enc("thumb-" + id)).status, 403);                     // no ticket
  assert.equal((await enc("thumb-" + id, "f".repeat(32))).status, 403);     // wrong ticket
  assert.equal((await enc("thumb-2026-other", tk)).status, 403);           // ticket is for one photo only
  assert.equal((await enc("../x", tk)).status, 400);
  assert.equal((await enc("thumb-" + id, tk)).status, 200);
  assert.equal((await enc("thumb-" + id, tk)).status, 200);                 // a retry of its own copy is fine
  assert.equal((await enc("rec-" + id, tk, { body: new Uint8Array(5000) })).status, 413);  // records are small
  assert.equal((await enc("rec-" + id, tk)).status, 200);
  assert.equal(w.pub.get(`gallery/alb-one/e/add/${id}.bin`).h.cacheControl, "no-cache");
  // the build made this photo since: the page can't replace it, even with a valid ticket
  w.pub.set(`gallery/alb-one/e/full-${id}.bin`, { body: B, etag: "b1" });
  assert.equal((await enc("full-" + id, tk)).status, 409);
  // an old ticket stops working
  const tkey = `g/uploads/fast/alb-one/${id}`, t0 = JSON.parse(new TextDecoder().decode(w.store.get(tkey).body));
  await w.env.ORIG.put(tkey, JSON.stringify({ ...t0, when: new Date(Date.now() - 7 * 3600000).toISOString() }));
  assert.equal((await enc("thumb-" + id, tk)).status, 403);
  // every unlocked page can read the records (they are locked); strangers can't
  assert.equal((await w.call("/added", { t: BAD })).status, 403);
  const g = await w.call("/added"); assert.deepEqual(g.json.items.map(x => x.id), [id]); assert.equal(g.json.items[0].data, Buffer.from(B).toString("base64"));
});

test("members: wait for the organiser by default, straight in when the album says at-once", async () => {
  const w = world();
  const a = await w.up("IMG_1.jpg"); assert.equal(a.status, 200); assert.equal(a.json.direct, undefined); assert.equal(a.json.w, undefined);
  assert.equal((await w.call("/status")).json.atOnce, false);
  w.setShow("at-once");
  assert.equal((await w.call("/status")).json.atOnce, true);
  const b = await w.up("IMG_2.jpg", JPG, "2.2.2.2", "Ann Lee"); assert.equal(b.json.direct, true); assert.ok(b.json.id && b.json.w);
  assert.ok(w.store.has("g/inbox/Holidays 2026/" + b.json.stored));
  const v = await w.up("clip.mp4", MP4, "2.2.2.2"); assert.equal(v.json.direct, true); assert.equal(v.json.w, undefined);  // videos: after the next build
  // the members' daily limit still holds (PER_DAY 3 in this test)
  await w.up("IMG_3.jpg", JPG, "2.2.2.2"); assert.equal((await w.up("IMG_4.jpg", JPG, "2.2.2.2")).status, 429);
  // closed: members can't, organisers still can
  await w.call("/open", { org: OWNER, method: "POST", body: JSON.stringify({ open: false }), headers: { "content-type": "application/json" } });
  assert.equal((await w.up("IMG_5.jpg", JPG, "3.3.3.3")).status, 403);
  // a member's ticket can't send another member's photo
  const enc = (k, tk) => w.call("/enc?k=" + k, { method: "PUT", body: new Uint8Array([1]), headers: { "content-length": "1", "x-w": tk } });
  assert.equal((await enc("full-" + b.json.id, "0".repeat(32))).status, 403);
  assert.equal((await enc("full-" + b.json.id, b.json.w)).status, 200);
});

test("organiser adds a waiting photo: the answer carries a ticket so his page shows it at once", async () => {
  const w = world();
  await w.up("IMG_7.jpg"); const k = (await w.call("/pending", { org: OWNER })).json.items[0].key;
  const d = await w.call("/decide", { org: OWNER, method: "POST", body: JSON.stringify({ op: "approve", keys: [k] }), headers: { "content-type": "application/json" } });
  assert.equal(d.json.done, 1); const m = d.json.moved[0];
  assert.equal(m.k, k); assert.equal(m.name, "Ann Lee"); assert.ok(m.id.startsWith("2026-ann-lee---img_7-")); assert.ok(w.store.has("g/inbox/Holidays 2026/" + m.stored));
  assert.ok(w.store.has("g/uploads/fast/alb-one/" + m.id));
});

test("organiser upload says where the file was stored (for the page's instant copy)", async () => {
  const w = world();
  const own = await w.call("/up", { org: OWNER, method: "PUT", body: JPG, headers: { "x-name": "Suresh", "x-file": "IMG_9.jpg", "content-type": "image/jpeg", "content-length": String(JPG.length) } });
  assert.match(own.json.stored, /^Suresh - IMG_9-[0-9a-f]{6}\.jpg$/); assert.equal(own.json.into, "Holidays 2026");
  assert.ok(w.store.has("g/inbox/Holidays 2026/" + own.json.stored));
});
