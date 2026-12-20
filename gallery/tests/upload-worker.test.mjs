// Tests for the "Add your photos" worker with a fake R2, a fake Durable Object and a fake otonus.ai. Run: node --test gallery/tests/
import test from "node:test";
import assert from "node:assert/strict";
import { createHash } from "node:crypto";
import W, { Limits, kick } from "../upload-worker/worker.js";

const T = "a".repeat(64), BAD = "b".repeat(64), OWNER = "6".repeat(32), HELPER = "7".repeat(32);
const sha = s => createHash("sha256").update(s).digest("hex");
// a different tiny "JPEG" for every n (ids come from the bytes)
const jpg = (n = 0) => new Uint8Array([0xff, 0xd8, 0xff, 0xe0, 0, 16, 74, 70, 73, 70, 0, 1, 1, 0, 0, 1, n & 255, (n >> 8) & 255, 7]);
const JPG = jpg(0);
const MP4 = new Uint8Array([0, 0, 0, 24, 102, 116, 121, 112, 105, 115, 111, 109, 0, 0, 2, 0]);
const SVG = new TextEncoder().encode("<svg xmlns='http://www.w3.org/2000/svg'><script>alert(1)</script></svg>");
const idOf = (b, year = "2026") => `${year}-m-${createHash("sha256").update(b).digest("hex").slice(0, 20)}`;

function bucket() {
  const m = new Map(); let ver = 0;
  const toBuf = async b => b instanceof Uint8Array ? b : typeof b === "string" ? new TextEncoder().encode(b) : new Uint8Array(await new Response(b).arrayBuffer());
  const obj = (k, x) => ({ key: k, size: x.body.length, etag: x.etag, httpMetadata: x.h, customMetadata: x.m || {} });
  return { m,
    async head(k) { const x = m.get(k); return x ? obj(k, x) : null; },
    async get(k, o) { const x = m.get(k); if (!x) return null; const b = o?.range ? x.body.slice(o.range.offset, o.range.offset + o.range.length) : x.body;
      return { ...obj(k, x), body: new Response(b).body, text: async () => new TextDecoder().decode(b), arrayBuffer: async () => b.buffer.slice(b.byteOffset, b.byteOffset + b.byteLength) }; },
    async put(k, b, o = {}) {
      const c = o.onlyIf, x = m.get(k);
      const none = c instanceof Headers ? c.get("if-none-match") : null;
      if (none === "*" && x) return null;
      if (c?.etagMatches && (!x || x.etag !== c.etagMatches)) return null;
      const etag = "e" + (++ver); m.set(k, { body: await toBuf(b), etag, h: o.httpMetadata, m: o.customMetadata }); return obj(k, m.get(k)); },
    async delete(k) { m.delete(k); },
    async list({ prefix, cursor, limit = 1000 }) { const all = [...m.keys()].filter(k => k.startsWith(prefix)).sort(), from = cursor ? +cursor : 0;
      const page = all.slice(from, from + limit); return { objects: page.map(k => obj(k, m.get(k))), truncated: from + limit < all.length, cursor: String(from + limit) }; },
  };
}
// the real Limits class over an in-memory store; calls to one album run one at a time, like a Durable Object
function durable() {
  const objs = new Map();
  const store = () => { const d = new Map(); return { async get(k) { return Array.isArray(k) ? new Map(k.filter(x => d.has(x)).map(x => [x, d.get(x)])) : d.get(k); },
    async put(o) { for (const [k, v] of Object.entries(o)) d.set(k, v); } }; };
  return { idFromName: n => n, get(n) { if (!objs.has(n)) objs.set(n, { o: new Limits({ storage: store() }), q: Promise.resolve() }); const x = objs.get(n);
    return { fetch: (u, init) => { const r = x.q.then(() => x.o.fetch(new Request(u, init))); x.q = r.catch(() => {}); return r; } }; } };
}

function world() {
  let site = "ok", calls = 0;
  const ORIG = bucket(), PUB = bucket(), store = ORIG.m, pub = PUB.m;
  globalThis.fetch = async (u, o = {}) => { calls++; u = String(u);
    if (site === "down") throw new Error("timeout");
    if (site === "html") return new Response("<html>maintenance</html>", { status: 200 });
    if (u.endsWith("/lock.json")) return new Response(JSON.stringify({ heart: sha(T) }), { status: 200 });
    if (u.includes("shows.php")) return new Response(JSON.stringify({ shows: [], admin: (o.headers || {})["x-org"] === HELPER }), { status: 200 });
    return new Response("?", { status: 404 }); };
  const env = { ORIG, PUB, LIMITS: durable(), SITE: "https://otonus.ai/gallery/", ALLOWED_ORIGINS: "https://otonus.ai", ALBUMS: '{"alb-one":{"group":"g","into":"Holidays 2026"}}',
    PHOTO_MB: "25", VIDEO_MB: "95", PER_DAY: "3", MB_PER_DAY: "4000", IP_PER_DAY: "5", IP_MB_PER_DAY: "4000", ALBUM_PER_DAY: "8", ALBUM_MB_PER_DAY: "4000", ORG_HASHES: sha(OWNER) };
  const call = async (path, { t = T, org, method = "GET", body, headers = {}, query = false } = {}) => {
    const r = await W.fetch(new Request(`https://w.dev${path}${path.includes("?") ? "&" : "?"}a=alb-one${query ? "&t=" + t : ""}`, { method, body, duplex: "half",
      headers: { origin: "https://otonus.ai", ...(query ? {} : { "x-t": t }), ...(org ? { "x-org": org } : {}), ...headers } }), env);
    const text = await r.text(); let json = null; try { json = JSON.parse(text); } catch {}
    return { status: r.status, json, text, h: r.headers };
  };
  const up = (file, data = JPG, ip = "1.1.1.1", name = "Ann Lee", { org, dev } = {}) => call("/up", { org, method: "PUT", body: data, headers: { "x-name": encodeURIComponent(name), "x-file": encodeURIComponent(file),
    "content-type": "image/jpeg", "content-length": String(data.length), "cf-connecting-ip": ip, ...(dev ? { "x-dev": dev } : {}) } });
  const setShow = v => { env.ALBUMS = JSON.stringify({ "alb-one": { group: "g", into: "Holidays 2026", ...(v ? { show: v } : {}) } }); };
  const enc = (k, wtk, body = new Uint8Array([1, 2, 3, 4, 5])) => call("/enc?k=" + k, { method: "PUT", body, headers: { "content-length": String(body.length), ...(wtk ? { "x-w": wtk } : {}) } });
  // what a sender's page does after a direct upload: both copies, then the record
  const publish = async (r) => { for (const part of ["full", "thumb", "rec"]) { const x = await enc(`${part}-${r.id}`, r.w); if (x.status !== 200) return x; } return { status: 200 }; };
  return { store, pub, ORIG, PUB, call, up, enc, publish, env, setShow, set site(v) { site = v; }, get calls() { return calls; } };
}
const OWN = (w, data = JPG, file = "IMG_9.jpg") => w.up(file, data, "5.5.5.5", "Suresh", { org: OWNER });

test("strangers and broken pages are refused (fails closed)", async () => {
  const w = world();
  assert.equal((await w.call("/status", { t: BAD })).status, 403);
  w.site = "html"; assert.equal((await w.call("/status", { t: BAD })).status, 403);
  w.site = "down"; const r = await W.fetch(new Request("https://w.dev/status?a=alb-two", { headers: { origin: "https://otonus.ai", "x-t": T } }),
    { ...w.env, ALBUMS: '{"alb-two":{"group":"g","into":"x"}}' }); assert.equal(r.status, 502); assert.equal(r.headers.get("access-control-allow-origin"), "https://otonus.ai");
  // strangers can't list records, send copies or upload
  assert.equal((await w.call("/added", { t: BAD })).status, 403);
  assert.equal((await w.call("/up", { t: BAD, method: "PUT", body: JPG, headers: { "content-length": String(JPG.length) } })).status, 403);
});

test("the member token works from the header (and, for old pages, the address)", async () => {
  const w = world();
  assert.equal((await w.call("/status")).status, 200);
  assert.equal((await w.call("/status", { query: true })).status, 200);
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

test("limits are exact under 50 parallel sends: per device, per address, whole album", async () => {
  const w = world(); w.setShow("at-once");
  // one device: PER_DAY 3
  const a = await Promise.all(Array.from({ length: 50 }, (_, i) => w.up(`D${i}.jpg`, jpg(100 + i), "9.9.9.9", "Ann Lee", { dev: "d".repeat(16) })));
  assert.equal(a.filter(r => r.status === 200).length, 3); assert.equal(a.filter(r => r.status === 429).length, 47);
  // one address, many devices (hall Wi-Fi): IP_PER_DAY 5, so 2 more
  const b = await Promise.all(Array.from({ length: 20 }, (_, i) => w.up(`E${i}.jpg`, jpg(200 + i), "9.9.9.9", "Bo", { dev: (i + 10).toString(16).padStart(16, "0") })));
  assert.equal(b.filter(r => r.status === 200).length, 2);
  // whole album: ALBUM_PER_DAY 8, so 3 more from anywhere
  const c = await Promise.all(Array.from({ length: 20 }, (_, i) => w.up(`F${i}.jpg`, jpg(300 + i), `7.7.7.${i}`, "Cy", { dev: (i + 99).toString(16).padStart(16, "0") })));
  assert.equal(c.filter(r => r.status === 200).length, 3); assert.match(c.find(r => r.status === 429).json.error, /album/);
  // organisers aren't counted
  assert.equal((await OWN(w, jpg(999))).status, 200);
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

test("ids come from the photo's bytes; no names in any public or inbox name; the same photo twice is one photo", async () => {
  const w = world();
  const r = await OWN(w); assert.equal(r.status, 200); assert.equal(r.json.id, idOf(JPG)); assert.match(r.json.w, /^[0-9a-f]{32}$/);
  const inbox = [...w.store.keys()].filter(k => k.startsWith("g/inbox/"));
  assert.deepEqual(inbox, [`g/inbox/Holidays 2026/m-${idOf(JPG).slice(7)}.jpg`]);
  assert.equal(w.store.get(inbox[0]).m.name, "Suresh"); assert.equal(w.store.get(inbox[0]).m.file, "IMG_9.jpg");   // names only in private metadata
  // sent again before it was published: same id, a fresh ticket, nothing new stored or counted
  const again = await OWN(w, JPG, "other name.jpg"); assert.equal(again.json.id, r.json.id); assert.equal(again.json.again, true); assert.ok(again.json.w);
  assert.equal([...w.store.keys()].filter(k => k.startsWith("g/inbox/")).length, 1);
  assert.equal((await w.publish(again.json)).status, 200);
  // after it is published: no ticket at all
  const third = await OWN(w); assert.equal(third.json.again, true); assert.equal(third.json.w, undefined);
  assert.equal((await w.call("/status", { org: OWNER })).json.addedTotal, 1);
  assert.ok([...w.pub.keys()].every(k => !/suresh|img_9/i.test(k)));
});

test("publishing: ticket only, copies once, record only after both copies, ticket gone after", async () => {
  const w = world(); const r = (await OWN(w)).json, id = r.id;
  assert.equal((await w.enc("thumb-" + id)).status, 403);                     // no ticket
  assert.equal((await w.enc("thumb-" + id, "f".repeat(32))).status, 403);     // wrong ticket
  assert.equal((await w.enc("thumb-2026-m-other", r.w)).status, 403);        // a ticket is for one photo
  assert.equal((await w.enc("../x", r.w)).status, 400);
  assert.equal((await w.enc("rec-" + id, r.w)).status, 409);                  // no copies yet: no record
  assert.equal((await w.enc("thumb-" + id, r.w, new Uint8Array([9, 9]))).status, 200);
  assert.equal((await w.enc("thumb-" + id, r.w, new Uint8Array([6, 6, 6]))).status, 200);   // a retry says fine...
  assert.deepEqual([...w.pub.get(`gallery/alb-one/e/thumb-${id}.bin`).body], [9, 9]);       // ...but never replaces
  assert.equal((await w.enc("rec-" + id, r.w)).status, 409);                  // still no full copy
  assert.equal((await w.enc("full-" + id, r.w)).status, 200);
  assert.equal((await w.enc("rec-" + id, r.w, new Uint8Array(5000))).status, 413);   // records are small
  assert.equal((await w.enc("rec-" + id, r.w)).status, 200);
  assert.equal(w.store.has(`g/uploads/fast/alb-one/${id}`), false);           // ticket gone: nothing can be swapped later
  assert.equal((await w.enc("full-" + id, r.w)).status, 403);
  const g = await w.call("/added"); assert.deepEqual(g.json.items.map(x => x.id), [id]); assert.equal(g.json.items[0].data, Buffer.from([1, 2, 3, 4, 5]).toString("base64"));
});

test("a copy the build already made is never replaced", async () => {
  const w = world(); const r = (await OWN(w)).json;
  w.pub.set(`gallery/alb-one/e/full-${r.id}.bin`, { body: new Uint8Array([7]), etag: "b1" });
  assert.equal((await w.enc("full-" + r.id, r.w)).status, 200);
  assert.deepEqual([...w.pub.get(`gallery/alb-one/e/full-${r.id}.bin`).body], [7]);
});

test("old tickets stop working; closing uploads cancels every ticket", async () => {
  const w = world(); w.setShow("at-once");
  const a = (await w.up("A.jpg", jpg(1))).json, b = (await w.up("B.jpg", jpg(2))).json;
  const tkey = `g/uploads/fast/alb-one/${a.id}`, t0 = JSON.parse(new TextDecoder().decode(w.store.get(tkey).body));
  await w.ORIG.put(tkey, JSON.stringify({ ...t0, when: new Date(Date.now() - 7 * 3600000).toISOString() }));
  assert.equal((await w.enc("thumb-" + a.id, a.w)).status, 403);
  await w.call("/open", { org: OWNER, method: "POST", body: '{"open":false}' });
  assert.equal((await w.enc("thumb-" + b.id, b.w)).status, 403);
  assert.equal([...w.store.keys()].filter(k => k.includes("/fast/")).length, 0);
});

test("the record list comes in pages; 1,200 records all come back", async () => {
  const w = world();
  for (let i = 0; i < 1200; i++) w.pub.set(`gallery/alb-one/e/add/2026-m-${String(i).padStart(20, "0")}.bin`, { body: new Uint8Array([1]), etag: "x", m: { r: "QUJD" } });
  let cur = null, n = 0, pages = 0;
  do { const r = await w.call("/added" + (cur ? "?cursor=" + cur : "")); n += r.json.items.length; cur = r.json.cursor; pages++; } while (cur);
  assert.equal(n, 1200); assert.equal(pages, 3);
});

test("members: wait for the organiser by default, straight in when the album says at-once; videos after the build", async () => {
  const w = world();
  const a = await w.up("IMG_1.jpg"); assert.equal(a.status, 200); assert.equal(a.json.direct, undefined); assert.equal(a.json.w, undefined);
  assert.equal((await w.call("/status")).json.atOnce, false);
  w.setShow("at-once");
  const b = await w.up("IMG_2.jpg", jpg(2), "2.2.2.2"); assert.equal(b.json.direct, true); assert.ok(b.json.id && b.json.w);
  const v = await w.up("clip.mp4", MP4, "2.2.2.2"); assert.equal(v.json.direct, true); assert.equal(v.json.w, undefined);
  assert.ok([...w.store.keys()].some(k => /^g\/inbox\/Holidays 2026\/v-\d{14}-[0-9a-f]{6}\.mp4$/.test(k)));
  assert.ok(w.store.has("_state/dirty-alb-one"));                            // the next build is due
  await w.call("/open", { org: OWNER, method: "POST", body: '{"open":false}' });
  assert.equal((await w.up("IMG_5.jpg", jpg(5), "3.3.3.3")).status, 403);
  assert.equal((await OWN(w, jpg(6))).status, 200);                          // organisers can always add
});

test("organiser adds waiting photos: content ids, tickets for his page, counts; turned down kept", async () => {
  const w = world();
  await w.up("IMG_7.jpg", jpg(7)); await w.up("IMG_8.jpg", jpg(8));
  const items = (await w.call("/pending", { org: OWNER })).json.items;
  const d = await w.call("/decide", { org: OWNER, method: "POST", body: JSON.stringify({ op: "approve", keys: [items[0].key] }) });
  assert.equal(d.json.done, 1); const m = d.json.moved[0];
  assert.equal(m.name, "Ann Lee"); assert.ok([idOf(jpg(7)), idOf(jpg(8))].includes(m.id)); assert.ok(m.w);
  assert.ok(w.store.has(`g/inbox/Holidays 2026/m-${m.id.slice(7)}.jpg`));
  const p = (await w.call("/pending", { org: OWNER })).json; assert.equal(p.items.length, 1); assert.equal(p.addedToday, 1);
  await w.call("/decide", { org: OWNER, method: "POST", body: JSON.stringify({ op: "reject", keys: [p.items[0].key] }) });
  assert.equal([...w.store.keys()].filter(k => k.includes("/rejected/")).length, 1);
  assert.equal((await w.call("/decide", { org: OWNER, method: "POST", body: "{}" })).status, 400);
});

test("lock.json is cached between calls", async () => {
  const w = world(); await w.call("/status"); const n = w.calls; await w.call("/status"); await w.call("/status");
  assert.ok(w.calls - n <= 0, "no extra calls to otonus.ai for members");
});

test("the timer starts a build only when needed, never twice", async () => {
  const w = world(); const seen = [];
  let running = 0, runs = [];
  globalThis.fetch = async (u, o = {}) => { seen.push(`${o.method || "GET"} ${u}`);
    if (String(u).includes("/runs?status=")) return Response.json({ total_count: running });
    if (String(u).includes("/runs?")) return Response.json({ workflow_runs: runs });
    if (String(u).endsWith("/dispatches")) return new Response(null, { status: 204 }); return new Response("?", { status: 404 }); };
  const env = { ...w.env, GH_TOKEN: "x", GH_WORKFLOW: "o/r/actions/workflows/b.yml" };
  assert.deepEqual(await kick({ ...w.env }), { skipped: "no GitHub key" });
  assert.deepEqual(await kick(env), { skipped: "nothing new" });
  const t0 = new Date(Date.now() - 3600000).toISOString(); await w.ORIG.put("_state/dirty-alb-one", t0);
  running = 1; assert.deepEqual(await kick(env), { skipped: "a build is already running" });
  running = 0; assert.deepEqual(await kick(env), { started: ["alb-one"] });
  assert.ok(seen.some(s => s.startsWith("POST https://api.github.com/repos/o/r/actions/workflows/b.yml/dispatches")));
  // three builds since that photo and the mark is still there: stop and wait for a person
  runs = [1, 2, 3].map(() => ({ created_at: new Date().toISOString() }));
  assert.match((await kick(env)).skipped, /needs a look/);
  // a new photo starts the count again
  await w.ORIG.put("_state/dirty-alb-one", new Date(Date.now() + 1000).toISOString());
  assert.deepEqual(await kick(env), { started: ["alb-one"] });
});
