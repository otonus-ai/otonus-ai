// Otonus Gallery photo worker (Cloudflare Workers + R2).
// Serves private albums: the album link carries a long random code; an album can also need a PIN.
// Every photo URL carries a short-lived signed token, so the R2 bucket itself stays private.
//
// R2 layout (bucket bound as env.BUCKET):
//   gallery/<slug>/album.json            title, date, cover, photos [{id,w,h}]   (written by the sync job)
//   gallery/<slug>/thumb/<id>.webp       480 px
//   gallery/<slug>/full/<id>.webp        2048 px
//   gallery/<slug>/music/<id>.<mp3|m4a>  slideshow songs (from the album's "Music" folder in Drive)
//   _private/albums.json                 { <slug>: { code, pinSalt?, pinHash?, hidden?, video?, created } }
//   _private/<slug>/manifest.json        sync job bookkeeping (never served)
//
// Secrets (wrangler secret put): TOKEN_SECRET (random 32+ bytes), ADMIN_KEY (long random string).
// Vars (wrangler.toml): ALLOWED_ORIGINS (comma list), TOKEN_HOURS.

const enc = new TextEncoder();
const JSON_HDR = { "content-type": "application/json; charset=utf-8" };
const SLUG_RE = /^[a-z0-9][a-z0-9-]{1,60}$/;
const ID_RE = /^[a-z0-9][a-z0-9_-]{0,80}$/;
const CODE_RE = /^[A-Za-z0-9_-]{16,64}$/;

// ---------- small helpers ----------
const b64url = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
async function hmac(secret, msg) {
  const key = await crypto.subtle.importKey("raw", enc.encode(secret), { name: "HMAC", hash: "SHA-256" }, false, ["sign"]);
  return b64url(await crypto.subtle.sign("HMAC", key, enc.encode(msg)));
}
function safeEqual(a, b) {
  if (typeof a !== "string" || typeof b !== "string" || a.length !== b.length) return false;
  let d = 0;
  for (let i = 0; i < a.length; i++) d |= a.charCodeAt(i) ^ b.charCodeAt(i);
  return d === 0;
}
async function pinHash(pin, salt) {
  const key = await crypto.subtle.importKey("raw", enc.encode(String(pin)), "PBKDF2", false, ["deriveBits"]);
  const bits = await crypto.subtle.deriveBits({ name: "PBKDF2", hash: "SHA-256", salt: enc.encode(salt), iterations: 100000 }, key, 256);
  return b64url(bits);
}
function randomCode(bytes = 18) {
  const a = new Uint8Array(bytes); crypto.getRandomValues(a); return b64url(a);
}

// Token = "<slug>.<expiry>.<hmac>" ; scoped to one album.
async function makeToken(env, slug) {
  const exp = Math.floor(Date.now() / 1000) + 3600 * Number(env.TOKEN_HOURS || 12);
  return `${exp}.${await hmac(env.TOKEN_SECRET, `${slug}.${exp}`)}`;
}
async function checkToken(env, slug, t) {
  if (!t) return false;
  const [exp, sig] = String(t).split(".");
  if (!exp || !sig || Number(exp) < Date.now() / 1000) return false;
  return safeEqual(sig, await hmac(env.TOKEN_SECRET, `${slug}.${exp}`));
}

// Registry is small and read often: keep it in memory for 60 s per isolate.
const regCache = new WeakMap(); // per bucket binding: { reg, at }
async function registry(env, fresh = false) {
  const c = regCache.get(env.BUCKET);
  if (!fresh && c && Date.now() - c.at < 60000) return c.reg;
  const o = await env.BUCKET.get("_private/albums.json");
  const reg = o ? await o.json() : {};
  regCache.set(env.BUCKET, { reg, at: Date.now() });
  return reg;
}
async function saveRegistry(env, reg) {
  await env.BUCKET.put("_private/albums.json", JSON.stringify(reg, null, 1), { httpMetadata: { contentType: "application/json" } });
  regCache.set(env.BUCKET, { reg, at: Date.now() });
}
async function findByCode(env, code) {
  if (!CODE_RE.test(code || "")) return null;
  const reg = await registry(env);
  for (const [slug, a] of Object.entries(reg)) if (!a.hidden && safeEqual(a.code, code)) return { slug, a };
  return null;
}

function cors(env, req) {
  const origin = req.headers.get("origin") || "";
  const allowed = String(env.ALLOWED_ORIGINS || "").split(",").map((s) => s.trim()).filter(Boolean);
  const h = { vary: "origin" };
  if (allowed.includes(origin)) {
    h["access-control-allow-origin"] = origin;
    h["access-control-allow-methods"] = "GET,POST,OPTIONS";
    h["access-control-allow-headers"] = "content-type,x-admin-key";
    h["access-control-max-age"] = "86400";
  }
  return h;
}
const json = (data, status, extra) => new Response(JSON.stringify(data), { status: status || 200, headers: { ...JSON_HDR, "cache-control": "no-store", ...extra } });

// ---------- album API ----------
async function albumPayload(env, slug, a) {
  const o = await env.BUCKET.get(`gallery/${slug}/album.json`);
  if (!o) return null;
  const album = await o.json();
  const t = await makeToken(env, slug);
  return { slug, title: album.title, date: album.date || null, cover: album.cover || album.photos?.[0]?.id || null,
    count: album.photos?.length || 0, photos: album.photos || [], music: album.music || [], video: a.video || null,
    img: `/img/${slug}/`, t };
}

async function getAlbum(env, code) {
  const hit = await findByCode(env, code);
  if (!hit) return json({ error: "not_found" }, 404);
  if (hit.a.pinHash) {
    const o = await env.BUCKET.head(`gallery/${hit.slug}/album.json`);
    return json({ needPin: true, title: hit.a.title || null, found: !!o }, 401);
  }
  const p = await albumPayload(env, hit.slug, hit.a);
  return p ? json(p) : json({ error: "not_ready" }, 404);
}

async function unlock(env, req, code) {
  const ip = req.headers.get("cf-connecting-ip") || "x";
  if (env.PIN_LIMITER) {
    const { success } = await env.PIN_LIMITER.limit({ key: `${ip}:${code}` });
    if (!success) return json({ error: "too_many_tries" }, 429);
  }
  const hit = await findByCode(env, code);
  if (!hit) return json({ error: "not_found" }, 404);
  let pin = "";
  try { pin = String((await req.json()).pin || "").trim(); } catch {}
  if (!/^\d{4,8}$/.test(pin)) return json({ error: "bad_pin" }, 403);
  if (hit.a.pinHash && !safeEqual(await pinHash(pin, hit.a.pinSalt), hit.a.pinHash)) return json({ error: "bad_pin" }, 403);
  const p = await albumPayload(env, hit.slug, hit.a);
  return p ? json(p) : json({ error: "not_ready" }, 404);
}

const AUDIO = { mp3: "audio/mpeg", m4a: "audio/mp4", aac: "audio/aac", ogg: "audio/ogg", opus: "audio/ogg" };

// Songs stream with byte ranges (Safari and iPhone need 206 replies to play audio).
async function song(env, req, slug, file, url) {
  const m = /^([a-z0-9][a-z0-9_-]{0,80})\.(mp3|m4a|aac|ogg|opus)$/.exec(file);
  if (!SLUG_RE.test(slug) || !m) return new Response("Not found", { status: 404 });
  if (!(await checkToken(env, slug, url.searchParams.get("t")))) return new Response("Link expired", { status: 403 });
  const obj = await env.BUCKET.get(`gallery/${slug}/music/${file}`, { range: req.headers, onlyIf: req.headers });
  if (!obj) return new Response("Not found", { status: 404 });
  const h = new Headers();
  h.set("etag", obj.httpEtag);
  h.set("content-type", AUDIO[m[2]]);
  h.set("accept-ranges", "bytes");
  h.set("cache-control", "private, max-age=604800, immutable");
  h.set("x-robots-tag", "noindex");
  if (!("body" in obj) || obj.body === undefined) return new Response(null, { status: 304, headers: h });
  const r = obj.range;
  if (r && req.headers.has("range")) {
    const start = r.offset ?? (r.suffix != null ? obj.size - r.suffix : 0);
    const len = r.length ?? (r.suffix ?? obj.size - start);
    h.set("content-range", `bytes ${start}-${start + len - 1}/${obj.size}`);
    h.set("content-length", String(len));
    return new Response(obj.body, { status: 206, headers: h });
  }
  h.set("content-length", String(obj.size));
  return new Response(obj.body, { headers: h });
}

async function image(env, req, slug, size, file, url) {
  const id = file.replace(/\.webp$/, "");
  if (!SLUG_RE.test(slug) || !["thumb", "full"].includes(size) || !ID_RE.test(id)) return new Response("Not found", { status: 404 });
  if (!(await checkToken(env, slug, url.searchParams.get("t")))) return new Response("Link expired", { status: 403 });
  const key = `gallery/${slug}/${size}/${id}.webp`;
  const obj = await env.BUCKET.get(key, { onlyIf: req.headers });
  if (!obj) return new Response("Not found", { status: 404 });
  const h = new Headers();
  obj.writeHttpMetadata(h);
  h.set("etag", obj.httpEtag);
  h.set("content-type", "image/webp");
  // Private to the viewer's browser; photos never change under the same id.
  h.set("cache-control", "private, max-age=604800, immutable");
  h.set("x-robots-tag", "noindex");
  if (!("body" in obj) || obj.body === undefined) return new Response(null, { status: 304, headers: h });
  if (url.searchParams.has("dl")) h.set("content-disposition", `attachment; filename="${id}.webp"`);
  return new Response(obj.body, { headers: h });
}

// ---------- admin API (header x-admin-key) ----------
async function admin(env, req, action) {
  if (!env.ADMIN_KEY || !safeEqual(req.headers.get("x-admin-key") || "", env.ADMIN_KEY)) return json({ error: "forbidden" }, 403);
  const reg = await registry(env, true);
  if (action === "list" && req.method === "GET") {
    return json(Object.entries(reg).map(([slug, a]) => ({ slug, title: a.title || slug, code: a.code, hasPin: !!a.pinHash, hidden: !!a.hidden, video: a.video || null, created: a.created })));
  }
  if (req.method !== "POST") return json({ error: "method" }, 405);
  let b = {};
  try { b = await req.json(); } catch {}
  const a = reg[b.slug];
  if (!a) return json({ error: "no_album" }, 404);
  if (action === "set-pin") {
    if (b.pin === "" || b.pin == null) { delete a.pinHash; delete a.pinSalt; }
    else if (!/^\d{4,8}$/.test(String(b.pin))) return json({ error: "pin_must_be_4_to_8_digits" }, 400);
    else { a.pinSalt = randomCode(12); a.pinHash = await pinHash(String(b.pin), a.pinSalt); }
  } else if (action === "new-link") {
    a.code = randomCode();
  } else if (action === "set") {
    if ("hidden" in b) a.hidden = !!b.hidden;
    if ("title" in b) a.title = String(b.title).slice(0, 120);
    if ("video" in b) a.video = b.video ? String(b.video).slice(0, 300) : null;
  } else return json({ error: "unknown_action" }, 404);
  await saveRegistry(env, reg);
  return json({ ok: true, slug: b.slug, code: a.code, hasPin: !!a.pinHash, hidden: !!a.hidden });
}

export default {
  async fetch(req, env) {
    const url = new URL(req.url);
    const c = cors(env, req);
    if (req.method === "OPTIONS") return new Response(null, { status: 204, headers: c });
    const p = url.pathname.split("/").filter(Boolean);
    let res;
    try {
      if (p[0] === "api" && p[1] === "a" && p[2] && p.length === 3 && req.method === "GET") res = await getAlbum(env, p[2]);
      else if (p[0] === "api" && p[1] === "a" && p[3] === "unlock" && req.method === "POST") res = await unlock(env, req, p[2]);
      else if (p[0] === "img" && p.length === 4 && p[2] === "music" && req.method === "GET") res = await song(env, req, p[1], p[3], url);
      else if (p[0] === "img" && p.length === 4 && req.method === "GET") res = await image(env, req, p[1], p[2], p[3], url);
      else if (p[0] === "api" && p[1] === "admin" && p[2]) res = await admin(env, req, p[2]);
      else if (p.length === 0) res = new Response("Otonus Gallery", { headers: { "x-robots-tag": "noindex" } });
      else res = new Response("Not found", { status: 404 });
    } catch (e) {
      console.error(e);
      res = json({ error: "server" }, 500);
    }
    for (const [k, v] of Object.entries(c)) res.headers.set(k, v);
    return res;
  },
};
