// Otonus Gallery "Add your photos" worker. See wrangler.toml for what it is for.
//
// Who may do what:
//   member    = a device that unlocked the album: sends t = the album's hearts token; the Worker checks
//               sha256(t) against "heart" in the album's public lock.json (cached 5 minutes)      -> may upload
//   organiser = member + an organiser code in the X-Org header (never in the address): the owner's code is
//               checked here by its fingerprint (ORG_HASHES); helper codes are asked of the album's shows.php
//               (verdict cached 10 minutes per code)                                                -> may list, look, approve, turn down, open/close
//
// R2 layout (bucket otonus-originals):
//   <group>/uploads/pending/<slug>/<file>     waiting for an organiser (custom metadata: name, file, kind, when)
//   <group>/uploads/rejected/<slug>/<file>    turned down (kept, never deleted)
//   <group>/uploads/closed-<slug>             present = uploads closed for that album
//   <group>/uploads/count/<day>/<ip hash>     per-address daily files and bytes (approximate under heavy parallel use)
//   <group>/uploads/added/<slug>/<day>        how many an organiser added that day (shown in the box)
//   <group>/inbox/<into>/<name> - <file>      approved: the gallery build sorts it like any other drop
//   <group>/uploads/fast/<slug>/<id>          write ticket for one photo that shows at once (secret w, time); kept 2 days
// Photos that show at once (no rebuild): every album's "show" setting in ALBUMS says whose photos go straight in:
//   "after-ok" (default): members' photos wait for an organiser; organisers' own photos go straight in
//   "at-once": members' photos go straight into the inbox too; organisers can take any photo out on the page
// A photo that goes straight in gets a write ticket. With it, the sender's page (which holds the album key, since only
// unlocked devices do) sends a locked small copy, large copy and record to bucket otonus-gallery (binding PUB):
//   gallery/<slug>/e/thumb-<id>.bin, full-<id>.bin   same names as the build's; never replaces a file the build made
//   gallery/<slug>/e/add/<id>.bin                    locked record {id,w,h,group,by}; every page merges these in;
//                                                    the build deletes a record once the live album has that photo

const ENC_RE = /^(thumb|full|rec)-([a-z0-9][a-z0-9_-]{0,79})$/, ID_RE = /^[a-z0-9][a-z0-9_-]{0,79}$/;
const FAST_KINDS = new Set(["jpg", "jpeg", "png", "webp", "heic", "heif"]), TICKET_MS = 6 * 3600000;
// the id the gallery build gives a photo: "<year>-<stored name>" lower case, other characters to "-" (same as build_locked.photo_id)
export const photoId = n => n.replace(/\.[^.]+$/, "").toLowerCase().replace(/[^a-z0-9_-]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 80) || "photo";
const SLUG_RE = /^[a-z0-9][a-z0-9-]{1,60}$/, TOK_RE = /^[0-9a-f]{64}$/, KEY_RE = /^[0-9]{14}-[0-9a-f]{6}\.[a-z0-9]{2,5}$/;
// the type of a file comes from its extension only (the sender's own type is ignored), then its first bytes are checked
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
    "access-control-allow-headers": "content-type,x-name,x-file,x-org,x-w", "access-control-max-age": "86400", vary: "origin" } : {};
}
const out = (req, env, data, status = 200) => new Response(JSON.stringify(data), { status, headers: { "content-type": "application/json; charset=utf-8", "cache-control": "no-store", "x-content-type-options": "nosniff", ...cors(req, env) } });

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
};

async function handle(req, env) {
  const url = new URL(req.url), p = url.pathname, q = url.searchParams;
  const albums = JSON.parse(env.ALBUMS || "{}"), slug = q.get("a") || "", alb = albums[slug];
  if (!SLUG_RE.test(slug) || !alb) return out(req, env, { error: "no uploads for this album" }, 404);
  const base = `${alb.group}/uploads`, pend = `${base}/pending/${slug}/`, day = new Date().toISOString().slice(0, 10);
  const closed = async () => !!(await env.ORIG.head(`${base}/closed-${slug}`));
  const t = q.get("t") || "";
  if (!TOK_RE.test(t) || (await sha(t)) !== (await heartOf(env, slug))) return out(req, env, { error: "locked" }, 403);
  const admin = await orgOk(env, slug, t, req.headers.get("x-org"));

  if (p === "/status") {
    const res = { open: !(await closed()), admin, atOnce: alb.show === "at-once", photoMB: +env.PHOTO_MB, videoMB: +env.VIDEO_MB };
    if (admin) Object.assign(res, await counts(env, pend, base, slug, day));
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
    // per address per day: files and bytes (names are free text, so they don't count)
    if (!admin) {
    const ip = (await sha((req.headers.get("cf-connecting-ip") || "") + "|" + slug)).slice(0, 16), ck = `${base}/count/${day}/${ip}`;
    const cur = await env.ORIG.get(ck), c = cur ? JSON.parse(await cur.text() || "{}") : {};
    const n = +(c.n || 0), bytes = +(c.b || 0);
    if (n >= +env.PER_DAY || bytes + len > +env.MB_PER_DAY * 1048576) return out(req, env, { error: "That's the most from one place today. Thank you!" }, 429);
    await env.ORIG.put(ck, JSON.stringify({ n: n + 1, b: bytes + len }));  // counted before the upload, so parallel sends see it sooner
    }
    const stamp = new Date().toISOString().replace(/[-:T]/g, "").slice(0, 14), rnd = crypto.randomUUID().slice(0, 6);
    const direct = admin || alb.show === "at-once";
    const key = direct ? `${alb.group}/inbox/${alb.into}/${cleanName(`${name} - ${fname.replace(/\.[^.]+$/, "")}`)}-${rnd}.${k.ext}` : `${pend}${stamp}-${rnd}.${k.ext}`;
    await env.ORIG.put(key, req.body, { httpMetadata: { contentType: k.type }, customMetadata: { name, file: fname, kind: k.kind, when: new Date().toISOString() } });
    const head = await env.ORIG.get(key, { range: { offset: 0, length: 16 } });
    const b = head ? new Uint8Array(await new Response(head.body).arrayBuffer()) : new Uint8Array();
    if (b.length < 12 || !magicOk(k.ext, b)) { await env.ORIG.delete(key); return out(req, env, { error: "That file isn't a real photo or video." }, 415); }
    if (direct) { const ak = `${base}/added/${slug}/${day}`, a = await env.ORIG.get(ak); await env.ORIG.put(ak, String((a ? +(await a.text()) || 0 : 0) + 1));
      const stored = key.slice(key.lastIndexOf("/") + 1);
      return out(req, env, { ok: true, direct: true, into: alb.into, stored, ...(await ticket(env, base, slug, alb, stored, k.ext, name)) }); }
    return out(req, env, { ok: true });
  }

  // ---- a photo that went straight in: its sender's page sends the locked copies and record (see the top of this file)
  if (p === "/enc" && req.method === "PUT") {
    const m = ENC_RE.exec(q.get("k") || ""); if (!m) return out(req, env, { error: "bad" }, 400);
    const [, part, id] = m, len = +(req.headers.get("content-length") || 0);
    if (!len || len > (part === "rec" ? 4096 : 8 * 1048576)) return out(req, env, { error: "too big" }, 413);
    // only the device that sent this photo, within a few hours (the ticket's secret came back only to it)
    const tk = await env.ORIG.get(`${base}/fast/${slug}/${id}`), tj = tk ? JSON.parse(await tk.text() || "{}") : {};
    const w = req.headers.get("x-w") || "";
    if (!tj.w || tj.w !== w || Date.now() - Date.parse(tj.when) > TICKET_MS) return out(req, env, { error: "not yours" }, 403);
    const b = new Uint8Array(await req.arrayBuffer()); if (b.length !== len) return out(req, env, { error: "bad" }, 400);
    const path = part === "rec" ? `gallery/${slug}/e/add/${id}.bin` : `gallery/${slug}/e/${part}-${id}.bin`;
    // never replace a copy the build made; a copy sent with this ticket may be sent again (a retry)
    const was = await env.PUB.head(path);
    if (was && was.customMetadata?.by !== "enc") return out(req, env, { error: "exists" }, 409);
    await env.PUB.put(path, b, { httpMetadata: { contentType: "application/octet-stream", cacheControl: part === "rec" ? "no-cache" : "public, max-age=604800" }, customMetadata: { by: "enc" } });
    return out(req, env, { ok: true });
  }
  // ---- the records of photos shown at once, for every unlocked page (they are locked; only the ids are readable)
  if (p === "/added" && req.method === "GET") {
    const pre = `gallery/${slug}/e/add/`, items = []; let cur;
    do { const l = await env.PUB.list({ prefix: pre, cursor: cur });
      for (const o of l.objects) { if (items.length >= 400) break; const id = o.key.slice(pre.length, -4); if (!ID_RE.test(id)) continue;
        const g = await env.PUB.get(o.key); if (g) items.push({ id, data: b64(new Uint8Array(await new Response(g.body).arrayBuffer())) }); }
      cur = l.truncated && items.length < 400 ? l.cursor : null; } while (cur);
    return out(req, env, { items });
  }

  if (!admin) return out(req, env, { error: "organisers only" }, 403);

  if (p === "/pending") {
    const items = []; let cur;
    do { const l = await env.ORIG.list({ prefix: pend, cursor: cur, include: ["customMetadata"] });
      for (const o of l.objects) items.push({ key: o.key.slice(pend.length), size: o.size, ...o.customMetadata });
      cur = l.truncated ? l.cursor : null; } while (cur && items.length < 2000);
    const a = await env.ORIG.get(`${base}/added/${slug}/${day}`);
    return out(req, env, { items, open: !(await closed()), addedToday: a ? +(await a.text()) || 0 : 0, into: alb.into });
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
    const approve = d.op === "approve", moved = []; let done = 0;
    for (const k of keys) {
      if (!KEY_RE.test(k)) continue;
      const o = await env.ORIG.get(pend + k); if (!o) continue;
      const m = o.customMetadata || {};
      const nice = cleanName(`${m.name || "Member"} - ${(m.file || k).replace(/\.[^.]+$/, "")}`) + "-" + k.slice(15, 21) + "." + k.split(".").pop();
      const to = approve ? `${alb.group}/inbox/${alb.into}/${nice}` : `${base}/rejected/${slug}/${k}`;
      await env.ORIG.put(to, o.body, { httpMetadata: o.httpMetadata, customMetadata: { ...m, decided: new Date().toISOString(), op: d.op } });
      await env.ORIG.delete(pend + k); done++;
      // the organiser's page already holds the photo (it showed it for ticking), so it can show it at once too
      if (approve) moved.push({ k, stored: nice, name: m.name || "Member", ...(await ticket(env, base, slug, alb, nice, k.split(".").pop(), m.name || "Member")) });
    }
    if (approve && done) { const ak = `${base}/added/${slug}/${day}`, a = await env.ORIG.get(ak); await env.ORIG.put(ak, String((a ? +(await a.text()) || 0 : 0) + done)); }
    return out(req, env, { ok: true, done, moved });
  }
  if (p === "/open" && req.method === "POST") {
    const d = await req.json().catch(() => ({}));
    if (d.open === true) await env.ORIG.delete(`${base}/closed-${slug}`);
    else if (d.open === false) await env.ORIG.put(`${base}/closed-${slug}`, new Date().toISOString());
    else return out(req, env, { error: "bad" }, 400);
    return out(req, env, { ok: true, open: d.open });
  }
  return out(req, env, { error: "not found" }, 404);
}

async function counts(env, pend, base, slug, day) {
  let n = 0, c; do { const l = await env.ORIG.list({ prefix: pend, cursor: c }); n += l.objects.length; c = l.truncated ? l.cursor : null; } while (c);
  const a = await env.ORIG.get(`${base}/added/${slug}/${day}`);
  return { pending: n, addedToday: a ? +(await a.text()) || 0 : 0 };
}

function b64(b) { let s = ""; for (let i = 0; i < b.length; i += 32768) s += String.fromCharCode(...b.subarray(i, i + 32768)); return btoa(s); }
// a write ticket for one photo that went straight into the inbox (photos only; videos show after the next build)
async function ticket(env, base, slug, alb, stored, ext, name) {
  const year = (String(alb.into).match(/(?:19|20)\d\d/) || [])[0];
  if (!year || !FAST_KINDS.has(String(ext).toLowerCase())) return {};
  const id = photoId(`${year}-${stored}`), w = crypto.randomUUID().replace(/-/g, "");
  await env.ORIG.put(`${base}/fast/${slug}/${id}`, JSON.stringify({ w, when: new Date().toISOString(), name }));
  return { id, w };
}
