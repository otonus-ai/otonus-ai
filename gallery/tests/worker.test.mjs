// Run: node --test gallery/tests/   (Node 20+, no packages needed)
import { test } from "node:test";
import assert from "node:assert/strict";
import worker from "../worker/worker.js";

class FakeR2 {
  constructor() { this.m = new Map(); }
  async put(k, v) { this.m.set(k, typeof v === "string" ? v : Buffer.from(v)); }
  async head(k) { return this.m.has(k) ? { key: k } : null; }
  async get(k, opts) {
    if (!this.m.has(k)) return null;
    const v = this.m.get(k), etag = `"e-${k.length}"`;
    const base = { key: k, httpEtag: etag, writeHttpMetadata() {} };
    const inm = opts?.onlyIf?.get?.("if-none-match");
    if (inm === etag) return base; // precondition failed: no body
    return { ...base, body: new Blob([v]).stream(), json: async () => JSON.parse(v) };
  }
}
const CODE = "AbCdEfGhIjKlMnOpQrStUv";
function env() {
  const BUCKET = new FakeR2();
  BUCKET.put("_private/albums.json", JSON.stringify({ party: { code: CODE, title: "Party" } }));
  BUCKET.put("gallery/party/album.json", JSON.stringify({ title: "Party", photos: [{ id: "img_1", w: 2048, h: 1365 }] }));
  BUCKET.put("gallery/party/thumb/img_1.webp", "THUMB");
  return { BUCKET, TOKEN_SECRET: "s".repeat(40), ADMIN_KEY: "admin-key-123456", ALLOWED_ORIGINS: "https://otonus.ai", TOKEN_HOURS: "12" };
}
const call = (e, path, init) => worker.fetch(new Request("https://g.example" + path, init), e);
const admin = (e, action, body) => call(e, `/api/admin/${action}`, { method: "POST", headers: { "x-admin-key": e.ADMIN_KEY }, body: JSON.stringify(body) });

test("unknown or malformed code is 404", async () => {
  const e = env();
  assert.equal((await call(e, "/api/a/nope")).status, 404);
  assert.equal((await call(e, "/api/a/" + "x".repeat(30))).status, 404);
});

test("open album returns photos and a working image token", async () => {
  const e = env();
  const r = await call(e, "/api/a/" + CODE, { headers: { origin: "https://otonus.ai" } });
  assert.equal(r.status, 200);
  assert.equal(r.headers.get("access-control-allow-origin"), "https://otonus.ai");
  const a = await r.json();
  assert.equal(a.count, 1);
  const img = await call(e, `${a.img}thumb/img_1.webp?t=${a.t}`);
  assert.equal(img.status, 200);
  assert.equal(await img.text(), "THUMB");
  assert.match(img.headers.get("cache-control"), /private/);
});

test("images need a valid, unexpired token for that album", async () => {
  const e = env();
  assert.equal((await call(e, "/img/party/thumb/img_1.webp")).status, 403);
  assert.equal((await call(e, "/img/party/thumb/img_1.webp?t=9999999999.bad")).status, 403);
  assert.equal((await call(e, "/img/party/thumb/img_1.webp?t=1.x")).status, 403);
  assert.equal((await call(e, "/img/party/thumb/..%2F..%2F_private%2Falbums.json?t=x")).status, 404);
  assert.equal((await call(e, "/img/party/raw/img_1.webp?t=x")).status, 404);
});

test("etag gives 304", async () => {
  const e = env();
  const a = await (await call(e, "/api/a/" + CODE)).json();
  const first = await call(e, `${a.img}thumb/img_1.webp?t=${a.t}`);
  const again = await call(e, `${a.img}thumb/img_1.webp?t=${a.t}`, { headers: { "if-none-match": first.headers.get("etag") } });
  assert.equal(again.status, 304);
});

test("PIN album: locked, wrong PIN refused, right PIN opens", async () => {
  const e = env();
  assert.equal((await admin(e, "set-pin", { slug: "party", pin: "1213" })).status, 200);
  const locked = await call(e, "/api/a/" + CODE);
  assert.equal(locked.status, 401);
  assert.equal((await locked.json()).needPin, true);
  const unlock = (pin) => call(e, `/api/a/${CODE}/unlock`, { method: "POST", body: JSON.stringify({ pin }) });
  assert.equal((await unlock("0000")).status, 403);
  assert.equal((await unlock("abc")).status, 403);
  const ok = await unlock("1213");
  assert.equal(ok.status, 200);
  assert.ok((await ok.json()).t);
  const stored = JSON.parse(e.BUCKET.m.get("_private/albums.json"));
  assert.ok(!JSON.stringify(stored).includes("1213"), "PIN is stored only as a hash");
});

test("rate limiter blocks PIN guessing", async () => {
  const e = env();
  let n = 0;
  e.PIN_LIMITER = { limit: async () => ({ success: ++n <= 5 }) };
  for (let i = 0; i < 5; i++) await call(e, `/api/a/${CODE}/unlock`, { method: "POST", body: "{}" });
  assert.equal((await call(e, `/api/a/${CODE}/unlock`, { method: "POST", body: "{}" })).status, 429);
});

test("admin needs the key; new link retires the old one; hidden album disappears", async () => {
  const e = env();
  assert.equal((await call(e, "/api/admin/list")).status, 403);
  assert.equal((await call(e, "/api/admin/list", { headers: { "x-admin-key": "wrong-key-123456" } })).status, 403);
  const list = await (await call(e, "/api/admin/list", { headers: { "x-admin-key": e.ADMIN_KEY } })).json();
  assert.equal(list[0].slug, "party");
  const fresh = await (await admin(e, "new-link", { slug: "party" })).json();
  assert.notEqual(fresh.code, CODE);
  assert.equal((await call(e, "/api/a/" + CODE)).status, 404);
  assert.equal((await call(e, "/api/a/" + fresh.code)).status, 200);
  await admin(e, "set", { slug: "party", hidden: true });
  assert.equal((await call(e, "/api/a/" + fresh.code)).status, 404);
});

test("CORS only for allowed origins", async () => {
  const e = env();
  const r = await call(e, "/api/a/" + CODE, { headers: { origin: "https://evil.example" } });
  assert.equal(r.headers.get("access-control-allow-origin"), null);
});
