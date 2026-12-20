// Otonus Gallery "Add your photos" worker. See wrangler.toml for what it is for.
//
// Who may do what:
//   member    = a device that unlocked the album: sends the album's hearts token in the X-T header; the Worker checks
//               sha256(token) against "heart" in the album's public lock.json (cached 5 minutes)   -> may upload
//   organiser = member + an organiser code in the X-Org header (never in the address): the owner's code is
//               checked here by its fingerprint (ORG_HASHES); helper codes are asked of the album's shows.php
//               (verdict cached 10 minutes per code)                                         -> may list, look, add, turn down, open/close
//
// Photo identity: a photo's id comes from its own bytes: "<year>-m-" + the first 20 hex of its SHA-256. The original is
// stored as "m-<hash>.<ext>", so the gallery build gives it exactly that id, public file names carry no names, and the
// same photo sent twice is one photo. The sender's name and file name stay in the private original's metadata.
//
// R2 layout (bucket otonus-originals, private):
//   <group>/inbox/<into>/m-<hash>.<ext>        photos that went straight in (organisers; members when show = "at-once")
//   <group>/inbox/<into>/v-<rnd>.<ext>         videos that went straight in (shown after the next build)
//   <group>/uploads/pending/<slug>/<file>      waiting for an organiser ("after-ok" albums)
//   <group>/uploads/rejected/<slug>/<file>     turned down (kept, never deleted)
//   <group>/uploads/closed-<slug>              present = uploads closed for that album (closing also cancels open tickets)
//   <group>/uploads/ids/<slug>/<id>            this photo is already in (a second send of it adds nothing)
//   <group>/uploads/fast/<slug>/<id>           write ticket for one photo that shows at once (secret, time); gone once published
//   _state/dirty-<slug>                         "needs a build": set on every new photo, cleared by a successful build
// Bucket otonus-gallery (public, binding PUB), written only with a ticket, each file only once:
//   gallery/<slug>/e/thumb-<id>.bin, full-<id>.bin   locked copies made on the sender's page (same names as the build's)
//   gallery/<slug>/e/add/<id>.bin                    marker; its custom metadata "r" holds the locked record {id,w,h,group,by}
// Counting (Durable Object "Limits", one per album): exact per-device, per-address and whole-album daily limits.

const ENC_RE = /^(thumb|full|rec)-([a-z0-9][a-z0-9_-]{0,79})$/, ID_RE = /^[a-z0-9][a-z0-9_-]{0,79}$/;
const FAST_KINDS = new Set(["jpg", "jpeg", "png", "webp", "heic", "heif"]), TICKET_MS = 6 * 3600000;
// the id the gallery build gives a photo: "<year>-<stored name>" lower case, other characters to "-" (same as build_locked.photo_id)
export const photoId = n => n.replace(/\.[^.]+$/, "").toLowerCase().replace(/[^a-z0-9_-]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 80) || "photo";
const SLUG_RE = /^[a-z0-9][a-z0-9-]{1,60}$/, TOK_RE = /^[0-9a-f]{64}$/, KEY_RE = /^[0-9]{14}-[0-9a-f]{6}\.[a-z0-9]{2,5}$/, DEV_RE = /^[0-9a-f]{16,32}$/;
export const TYPES = { jpg: "image/jpeg", jpeg: "image/jpeg", png: "image/png", webp: "image/webp", heic: "image/heic", heif: "image/heif",
  mp4: "video/mp4", mov: "video/quicktime", m4v: "video/mp4", "3gp": "video/3gpp", webm: "video/webm" };
const VIDEO = new Set(["mp4", "mov", "m4v", "3gp", "webm"]);

export function magicOk(ext, b) {
  const s = (o, n) => String.fromCharCode(...b.slice(o, o + n));
  if (ext === "jpg" || ext === "jpeg") return b[0] === 0xff && b[1] === 0xd8 && b[2] === 0xff;
  if (ext === "png") return b[0] === 0x89 && s(1, 3) === "PNG";
  if (ext === "webp") return s(0, 4) === "RIFF" && s(8, 4) === "WEBP";
  if (ext === "webm") return b[0] === 0x1a && b[1] === 0x45 && b[2] === 0xdf && b[3] === 0xa3;
  return s(4, 4) === "ftyp";  // heic, heif, mp4, mov, m4v, 3gp
}
export const cleanName = s => String(s || "").normalize("NFC").replace(/[\u0000-\u001f\/\\:*?"<>|]+/g, " ").replace(/\s+/g, " ").trim().slice(0, 40);
export function fileKind(filename) {
  const ext = (String(filename).toLowerCase().match(/\.([a-z0-9]{2,5})$/) || [])[1] || "";
  return TYPES[ext] ? { kind: VIDEO.has(ext) ? "video" : "photo", ext, type: TYPES[ext] } : null;
}
async function sha(s) { return [...new Uint8Array(await crypto.subtle.digest("SHA-256", new TextEncoder().encode(s)))].map(b => b.toString(16).padStart(2, "0")).join(""); }


function cors(req, env) {
  const o = req.headers.get("origin") || "", ok = env.ALLOWED_ORIGINS.split(",").includes(o);
  return ok ? { "access-control-allow-origin": o, "access-control-allow-methods": "GET,POST,PUT,OPTIONS",
    "access-control-allow-headers": "content-type,x-name,x-file,x-org,x-w,x-t,x-dev", "access-control-max-age": "86400", vary: "origin" } : {};
}
const out = (req, env, data, status = 200) => new Response(JSON.stringify(data), { status, headers: { "content-type": "application/json; charset=utf-8", "cache-control": "no-store", "x-content-type-options": "nosniff", ...cors(req, env) } });
const hex = b => [...new Uint8Array(b)].map(x => x.toString(16).padStart(2, "0")).join("");
const yearOf = alb => (String(alb.into).match(/(?:19|20)\d\d/) || [])[0];

// small per-isolate caches (a Worker isolate lives minutes; that's all we need)
const HEART = new Map(), ORGV = new Map();
async function heartOf(env, slug) {
  const c = HEART.get(slug); if (c && c.until > Date.now()) return c.heart;
  const r = await fetch(`${env.SITE}${slug}/lock.json`, { headers: { accept: "application/json", "user-agent": "Mozilla/5.0 (compatible; OtonusGalleryUpload/1.0)" } });
  if (!r.ok) throw new Error("lock " + r.status);
  const d = await r.json(); if (!TOK_RE.test(d.heart || "")) throw new Error("lock has no heart");
  HEART.set(slug, { heart: d.heart, until: Date.now() + 300000 }); return d.heart;
}
async function orgOk(env, slug, t, org) {
  const code = String(org || "").toLowerCase().replace(/[^0-9a-f]/g, "");
  if (code.length < 24) return false;
  const h = await sha(code);
  if ((env.ORG_HASHES || "").split(",").includes(h)) return true;
  const k = slug + "|" + h, c = ORGV.get(k); if (c && c.until > Date.now()) return c.ok;
  let ok = false;
  try {
    const r = await fetch(`${env.SITE}shows.php?a=${slug}&t=${t}`, { headers: { "x-org": code, accept: "application/json", "user-agent": "Mozilla/5.0 (compatible; OtonusGalleryUpload/1.0)" } });
    const d = r.ok ? await r.json() : {}; ok = d && d.admin === true;
  } catch {}
  ORGV.set(k, { ok, until: Date.now() + 600000 }); return ok;
}

export default {
  async fetch(req, env) {
    if (req.method === "OPTIONS") return new Response(null, { status: 204, headers: cors(req, env) });
    try { return await handle(req, env); }
    catch (e) { return out(req, env, { error: "The photo service had a problem. Please try again.", detail: String(e).slice(0, 120) }, 502); }
  },
  // every 15 minutes: start the gallery build when an album has new photos and no build is running.
  // The build clears the mark only when it succeeds, so a failed build is tried again.
  async scheduled(ev, env, ctx) { ctx.waitUntil(kick(env)); },
};

export async function kick(env) {
  if (!env.GH_TOKEN || !env.GH_WORKFLOW) return { skipped: "no GitHub key" };
  const l = await env.ORIG.list({ prefix: "_state/dirty-" }); if (!l.objects.length) return { skipped: "nothing new" };
  const gh = (path, o = {}) => fetch(`https://api.github.com/repos/${env.GH_WORKFLOW}${path}`, { ...o, headers: { authorization: `Bearer ${env.GH_TOKEN}`,
    accept: "application/vnd.github+json", "user-agent": "otonus-gallery-upload", "x-github-api-version": "2022-11-28", ...(o.headers || {}) } });
  for (const st of ["queued", "in_progress"]) { const r = await gh(`/runs?status=${st}&per_page=1`); if (!r.ok) return { error: `GitHub ${r.status}` };
    if ((await r.json()).total_count) return { skipped: "a build is already running" }; }
  // a build that ran after the newest photo but didn't clear the mark failed for that album: try at most 3 times,
  // then wait for a person (the next new photo starts the count again)
  let newest = 0; for (const o of l.objects) { const g = await env.ORIG.get(o.key); newest = Math.max(newest, Date.parse(g ? await g.text() : "") || 0); }
  const r0 = await gh(`/runs?per_page=10`); if (!r0.ok) return { error: `GitHub ${r0.status}` };
  const tries = ((await r0.json()).workflow_runs || []).filter(x => Date.parse(x.created_at) > newest).length;
  if (tries >= 3) return { skipped: "3 builds since the last new photo did not finish it; needs a look" };
  const r = await gh("/dispatches", { method: "POST", headers: { "content-type": "application/json" }, body: JSON.stringify({ ref: "main" }) });
  return r.status === 204 ? { started: l.objects.map(o => o.key.slice(13)) } : { error: `GitHub ${r.status}` };
}

// exact counting: one Durable Object per album; requests to it run one at a time, so parallel sends can't slip past
export class Limits {
  constructor(state) { this.s = state.storage; }
  async fetch(req) {
    const d = await req.json(), day = new Date().toISOString().slice(0, 10);
    if (d.op === "take") {
      const keys = [`a|${day}`, `i|${day}|${d.ip}`, `d|${day}|${d.dev}`], got = await this.s.get(keys);
      const [a, i, v] = keys.map(k => got.get(k) || { n: 0, b: 0 }), L = d.limits;
      const no = a.n >= L.albumFiles || a.b + d.bytes > L.albumBytes ? "album" : i.n >= L.ipFiles || i.b + d.bytes > L.ipBytes ? "place" : v.n >= L.devFiles || v.b + d.bytes > L.devBytes ? "device" : "";
      if (no) return Response.json({ ok: false, no });
      const put = {}; for (const [k, x] of [[keys[0], a], [keys[1], i], [keys[2], v]]) put[k] = { n: x.n + 1, b: x.b + d.bytes };
      await this.s.put(put); return Response.json({ ok: true });
    }
    if (d.op === "added") { const t = (await this.s.get("total")) || 0, k = `added|${day}`, n = (await this.s.get(k)) || 0;
      await this.s.put({ total: t + d.n, [k]: n + d.n }); return Response.json({ total: t + d.n, today: n + d.n }); }
    if (d.op === "counts") return Response.json({ total: (await this.s.get("total")) || 0, today: (await this.s.get(`added|${day}`)) || 0 });
    return new Response("bad", { status: 400 });
  }
}
const limits = (env, slug, body) => env.LIMITS.get(env.LIMITS.idFromName(slug)).fetch("https://limits/", { method: "POST", body: JSON.stringify(body) }).then(r => r.json());

async function handle(req, env) {
  const url = new URL(req.url), p = url.pathname, q = url.searchParams;
  const albums = JSON.parse(env.ALBUMS || "{}"), slug = q.get("a") || "", alb = albums[slug];
  if (!SLUG_RE.test(slug) || !alb) return out(req, env, { error: "no uploads for this album" }, 404);
  const base = `${alb.group}/uploads`, pend = `${base}/pending/${slug}/`;
  const closed = async () => !!(await env.ORIG.head(`${base}/closed-${slug}`));
  // the member token travels in a header (addresses end up in logs); the old ?t= is still read for pages opened before the change
  const t = req.headers.get("x-t") || q.get("t") || "";
  if (!TOK_RE.test(t) || (await sha(t)) !== (await heartOf(env, slug))) return out(req, env, { error: "locked" }, 403);
  const admin = await orgOk(env, slug, t, req.headers.get("x-org"));

  if (p === "/status") {
    const res = { open: !(await closed()), admin, atOnce: alb.show === "at-once", photoMB: +env.PHOTO_MB, videoMB: +env.VIDEO_MB };
    if (admin) Object.assign(res, await counts(env, pend, slug));
    return out(req, env, res);
  }

  if (p === "/up" && req.method === "PUT") {
    // organisers can always add (even while closed for members), and their photos skip the waiting list
    if (!admin && (await closed())) return out(req, env, { error: "Adding photos is closed for now." }, 403);
    const name = cleanName(decodeURIComponent(req.headers.get("x-name") || ""));
    const fname = cleanName(decodeURIComponent(req.headers.get("x-file") || "")).slice(-40);
    if (name.length < 2) return out(req, env, { error: "Please type your name." }, 400);
    const k = fileKind(fname);
    if (!k) return out(req, env, { error: "Only photos and videos, please." }, 415);
    const max = (k.kind === "video" ? +env.VIDEO_MB : +env.PHOTO_MB) * 1048576, len = +(req.headers.get("content-length") || 0);
    if (!len || len > max) return out(req, env, { error: `Too big: ${k.kind}s can be up to ${max / 1048576} MB.` }, 413);
    const direct = admin || alb.show === "at-once", year = yearOf(alb), meta = { name, file: fname, kind: k.kind, when: new Date().toISOString() };
    // a photo is read whole (25 MB at most) so its id can come from its bytes; videos stream straight through
    let buf = null, id = null;
    if (k.kind === "photo") {
      buf = new Uint8Array(await req.arrayBuffer());
      if (buf.length !== len) return out(req, env, { error: "The photo didn't arrive whole. Please try again." }, 400);
      if (buf.length < 12 || !magicOk(k.ext, buf.subarray(0, 16))) return out(req, env, { error: "That file isn't a real photo or video." }, 415);
      id = year ? photoId(`${year}-m-${hex(await crypto.subtle.digest("SHA-256", buf)).slice(0, 20)}`) : null;
      // the same photo again (a retry, a double tap, two people with the same picture): nothing new is stored or counted
      if (direct && id && (await env.ORIG.head(`${base}/ids/${slug}/${id}`))) {
        const shown = !!(await env.PUB.head(`gallery/${slug}/e/add/${id}.bin`)) || !!(await env.PUB.head(`gallery/${slug}/e/full-${id}.bin`));
        return out(req, env, { ok: true, direct: true, again: true, into: alb.into, id, ...(shown ? {} : await ticket(env, base, slug, id, name, k.ext)) });
      }
    }
    if (!admin) {
      const ip = (await sha((req.headers.get("cf-connecting-ip") || "") + "|" + slug)).slice(0, 16);
      const dv = req.headers.get("x-dev") || "", dev = DEV_RE.test(dv) ? dv : "ip-" + ip;
      const M = 1048576, L = { devFiles: +env.PER_DAY, devBytes: +env.MB_PER_DAY * M, ipFiles: +env.IP_PER_DAY, ipBytes: +env.IP_MB_PER_DAY * M,
        albumFiles: +env.ALBUM_PER_DAY, albumBytes: +env.ALBUM_MB_PER_DAY * M };
      const r = await limits(env, slug, { op: "take", ip, dev, bytes: len, limits: L });
      if (!r.ok) return out(req, env, { error: r.no === "album" ? "The album has had all the photos it can take today. Please try again tomorrow." : "That's the most from you today. Thank you!" }, 429);
    }
    const stamp = new Date().toISOString().replace(/[-:T]/g, "").slice(0, 14), rnd = crypto.randomUUID().slice(0, 6);
    const key = !direct ? `${pend}${stamp}-${rnd}.${k.ext}` : id ? `${alb.group}/inbox/${alb.into}/m-${id.slice(year.length + 3)}.${k.ext}` : `${alb.group}/inbox/${alb.into}/v-${stamp}-${rnd}.${k.ext}`;
    await env.ORIG.put(key, buf || req.body, { httpMetadata: { contentType: k.type }, customMetadata: { ...meta, ...(id ? { id } : {}) } });
    if (!buf) {  // a video: check its first bytes now that it is stored
      const h = await env.ORIG.get(key, { range: { offset: 0, length: 16 } });
      const b = h ? new Uint8Array(await new Response(h.body).arrayBuffer()) : new Uint8Array();
      if (b.length < 12 || !magicOk(k.ext, b)) { await env.ORIG.delete(key); return out(req, env, { error: "That file isn't a real photo or video." }, 415); }
    }
    if (!direct) return out(req, env, { ok: true });
    await env.ORIG.put(`_state/dirty-${slug}`, meta.when);
    await limits(env, slug, { op: "added", n: 1 });
    if (!id) return out(req, env, { ok: true, direct: true, into: alb.into });
    await env.ORIG.put(`${base}/ids/${slug}/${id}`, meta.when, { customMetadata: { name } });
    return out(req, env, { ok: true, direct: true, into: alb.into, id, ...(await ticket(env, base, slug, id, name, k.ext)) });
  }

  // ---- a photo that went straight in: its sender's page sends the locked copies, then the record (top of this file)
  if (p === "/enc" && req.method === "PUT") {
    const m = ENC_RE.exec(q.get("k") || ""); if (!m) return out(req, env, { error: "bad" }, 400);
    const [, part, id] = m, len = +(req.headers.get("content-length") || 0);
    if (!len || len > (part === "rec" ? 1200 : 8 * 1048576)) return out(req, env, { error: "too big" }, 413);
    // only the device that sent this photo, within a few hours, and only until its record is out (the ticket then goes)
    const tkey = `${base}/fast/${slug}/${id}`, tk = await env.ORIG.get(tkey), tj = tk ? JSON.parse(await tk.text() || "{}") : {};
    if (!tj.w || tj.w !== (req.headers.get("x-w") || "") || Date.now() - Date.parse(tj.when) > TICKET_MS) return out(req, env, { error: "not yours" }, 403);
    const b = new Uint8Array(await req.arrayBuffer()); if (b.length !== len) return out(req, env, { error: "bad" }, 400);
    const E = `gallery/${slug}/e/`;
    if (part === "rec") {
      // a record only once both copies are online, so nobody ever sees an empty square
      if (!(await env.PUB.head(`${E}full-${id}.bin`)) || !(await env.PUB.head(`${E}thumb-${id}.bin`))) return out(req, env, { error: "copies missing" }, 409);
      const put = await env.PUB.put(`${E}add/${id}.bin`, "1", { onlyIf: new Headers({ "if-none-match": "*" }), httpMetadata: { contentType: "text/plain", cacheControl: "no-store" },
        customMetadata: { r: b64(b), by: "enc" } });
      await env.ORIG.delete(tkey);
      return out(req, env, { ok: true, again: !put });
    }
    // each copy is written once: never over a copy the build made, never replaced after it is out
    const put = await env.PUB.put(`${E}${part}-${id}.bin`, b, { onlyIf: new Headers({ "if-none-match": "*" }),
      httpMetadata: { contentType: "application/octet-stream", cacheControl: "public, max-age=604800" }, customMetadata: { by: "enc" } });
    return out(req, env, put ? { ok: true } : { ok: true, again: true });
  }
  // ---- the records of photos shown at once, a page at a time (each is locked; only the ids are readable)
  if (p === "/added" && req.method === "GET") {
    const pre = `gallery/${slug}/e/add/`, l = await env.PUB.list({ prefix: pre, cursor: q.get("cursor") || undefined, limit: 500, include: ["customMetadata"] });
    const items = l.objects.map(o => ({ id: o.key.slice(pre.length, -4), data: o.customMetadata?.r || "" })).filter(x => ID_RE.test(x.id) && x.data);
    return out(req, env, { items, cursor: l.truncated ? l.cursor : null });
  }

  if (!admin) return out(req, env, { error: "organisers only" }, 403);

  if (p === "/pending") {
    const items = []; let cur;
    do { const l = await env.ORIG.list({ prefix: pend, cursor: cur, include: ["customMetadata"] });
      for (const o of l.objects) items.push({ key: o.key.slice(pend.length), size: o.size, ...o.customMetadata });
      cur = l.truncated ? l.cursor : null; } while (cur && items.length < 2000);
    return out(req, env, { items, open: !(await closed()), into: alb.into, atOnce: alb.show === "at-once", ...(await counts(env, null, slug)) });
  }
  if (p === "/file") {
    const k = q.get("k") || ""; if (!KEY_RE.test(k)) return out(req, env, { error: "bad" }, 400);
    const kind = fileKind(k); if (!kind) return out(req, env, { error: "bad" }, 400);
    const o = await env.ORIG.get(pend + k); if (!o) return out(req, env, { error: "gone" }, 404);
    return new Response(o.body, { headers: { "content-type": kind.type, "x-content-type-options": "nosniff",
      "content-security-policy": "sandbox; default-src 'none'", "content-disposition": "inline", "cache-control": "private, max-age=600", ...cors(req, env) } });
  }
  if (p === "/decide" && req.method === "POST") {
    const d = await req.json().catch(() => ({})), keys = Array.isArray(d.keys) ? d.keys.slice(0, 200) : [];
    if (d.op !== "approve" && d.op !== "reject") return out(req, env, { error: "bad" }, 400);
    const approve = d.op === "approve", moved = [], year = yearOf(alb); let done = 0;
    for (const k of keys) {
      if (!KEY_RE.test(k)) continue;
      const o = await env.ORIG.get(pend + k); if (!o) continue;
      const m = o.customMetadata || {}, ext = k.split(".").pop(), kind = fileKind(k);
      const buf = new Uint8Array(await o.arrayBuffer());
      const id = approve && kind.kind === "photo" && year ? photoId(`${year}-m-${hex(await crypto.subtle.digest("SHA-256", buf)).slice(0, 20)}`) : null;
      const to = !approve ? `${base}/rejected/${slug}/${k}` : id ? `${alb.group}/inbox/${alb.into}/m-${id.slice(year.length + 3)}.${ext}` : `${alb.group}/inbox/${alb.into}/v-${k}`;
      const again = id && !!(await env.ORIG.head(`${base}/ids/${slug}/${id}`));
      if (!again) await env.ORIG.put(to, buf, { httpMetadata: o.httpMetadata, customMetadata: { ...m, ...(id ? { id } : {}), decided: new Date().toISOString(), op: d.op } });
      await env.ORIG.delete(pend + k); done++;
      if (id && !again) { await env.ORIG.put(`${base}/ids/${slug}/${id}`, new Date().toISOString(), { customMetadata: { name: m.name || "Member" } });
        // the organiser's page already holds the photo (it showed it for ticking), so it can show it at once too
        moved.push({ k, id, name: m.name || "Member", ...(await ticket(env, base, slug, id, m.name || "Member", ext)) }); }
    }
    if (approve && done) { await env.ORIG.put(`_state/dirty-${slug}`, new Date().toISOString()); await limits(env, slug, { op: "added", n: done }); }
    return out(req, env, { ok: true, done, moved });
  }
  if (p === "/open" && req.method === "POST") {
    const d = await req.json().catch(() => ({}));
    if (d.open === true) await env.ORIG.delete(`${base}/closed-${slug}`);
    else if (d.open === false) {
      await env.ORIG.put(`${base}/closed-${slug}`, new Date().toISOString());
      // closing also cancels every open write ticket, so nothing more can be sent to the album
      let c; do { const l = await env.ORIG.list({ prefix: `${base}/fast/${slug}/`, cursor: c }); for (const o of l.objects) await env.ORIG.delete(o.key); c = l.truncated ? l.cursor : null; } while (c);
    }
    else return out(req, env, { error: "bad" }, 400);
    return out(req, env, { ok: true, open: d.open });
  }
  return out(req, env, { error: "not found" }, 404);
}

async function counts(env, pend, slug) {
  let n = 0;
  if (pend) { let c; do { const l = await env.ORIG.list({ prefix: pend, cursor: c }); n += l.objects.length; c = l.truncated ? l.cursor : null; } while (c); }
  const a = await limits(env, slug, { op: "counts" });
  return { ...(pend ? { pending: n } : {}), addedToday: a.today, addedTotal: a.total };
}

function b64(b) { let s = ""; for (let i = 0; i < b.length; i += 32768) s += String.fromCharCode(...b.subarray(i, i + 32768)); return btoa(s); }
// a write ticket for one photo that went straight in (photos only; videos show after the next build)
async function ticket(env, base, slug, id, name, ext) {
  if (!FAST_KINDS.has(String(ext).toLowerCase())) return {};
  const w = crypto.randomUUID().replace(/-/g, "");
  await env.ORIG.put(`${base}/fast/${slug}/${id}`, JSON.stringify({ w, when: new Date().toISOString(), name }));
  return { w };
}
