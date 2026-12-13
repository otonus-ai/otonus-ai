// Otonus Gallery "Add your photos" worker. See wrangler.toml for what it is for.
//
// Who may do what (checked by asking the album's own shows.php, which knows the album and the organiser codes):
//   member    = a device that unlocked the album (sends t = the album's hearts token)  -> may upload
//   organiser = member + the organiser code (#org=CODE on the album page)               -> may list, look, approve, reject, open/close
//
// R2 layout (bucket otonus-originals):
//   <group>/uploads/pending/<slug>/<file>     waiting for an organiser (custom metadata: name, when, type)
//   <group>/uploads/rejected/<slug>/<file>    turned down (kept, never deleted)
//   <group>/uploads/closed-<slug>             present = uploads closed for that album
//   <group>/uploads/count/<day>/<who>         per-person daily counter
//   <group>/inbox/<into>/<name> - <file>      approved: the gallery build sorts it like any other drop

const J = { "content-type": "application/json; charset=utf-8", "cache-control": "no-store" };
const SLUG_RE = /^[a-z0-9][a-z0-9-]{1,60}$/, TOK_RE = /^[0-9a-f]{64}$/;
const PHOTO_EXT = ["jpg", "jpeg", "png", "heic", "heif", "webp", "gif"], VIDEO_EXT = ["mp4", "mov", "m4v", "3gp", "webm"];

function cors(req, env) {
  const o = req.headers.get("origin") || "", ok = env.ALLOWED_ORIGINS.split(",").includes(o);
  return ok ? { "access-control-allow-origin": o, "access-control-allow-methods": "GET,POST,PUT,OPTIONS",
    "access-control-allow-headers": "content-type,x-name,x-file", "access-control-max-age": "86400", vary: "origin" } : {};
}
const out = (req, env, data, status = 200) => new Response(JSON.stringify(data), { status, headers: { ...J, ...cors(req, env) } });

export const cleanName = s => String(s || "").normalize("NFC").replace(/[\u0000-\u001f\/\\:*?"<>|]+/g, " ").replace(/\s+/g, " ").trim().slice(0, 40);
export function fileKind(filename, type) {
  const ext = (String(filename).toLowerCase().match(/\.([a-z0-9]{2,5})$/) || [])[1] || "";
  if (PHOTO_EXT.includes(ext) && (!type || type.startsWith("image/") || type === "application/octet-stream")) return { kind: "photo", ext };
  if (VIDEO_EXT.includes(ext) && (!type || type.startsWith("video/") || type === "application/octet-stream")) return { kind: "video", ext };
  return null;
}
async function sha(s) { return [...new Uint8Array(await crypto.subtle.digest("SHA-256", new TextEncoder().encode(s)))].map(b => b.toString(16).padStart(2, "0")).join(""); }

// ask the album's shows.php who this is (cached a few minutes per token+org)
async function who(env, slug, t, org) {
  if (!SLUG_RE.test(slug) || !TOK_RE.test(t || "")) return { member: false, admin: false };
  const u = `${env.SITE}shows.php?a=${slug}&t=${t}` + (org ? `&org=${encodeURIComponent(org)}` : "");
  const r = await fetch(u, { cf: { cacheTtl: 0 }, headers: { "user-agent": "Mozilla/5.0 (compatible; OtonusGalleryUpload/1.0)", accept: "application/json" } });
  if (!r.ok) return { member: false, admin: false, why: r.status };
  const d = await r.json().catch(() => ({}));
  // the owner's code is also checked here against its public fingerprint (same as the event's api.php ADMIN_HASH)
  const own = org && (env.ORG_HASHES || "").split(",").includes(await sha(org.toLowerCase().replace(/[^0-9a-f]/g, "")));
  return { member: true, admin: !!d.admin || !!own };
}

export default {
  async fetch(req, env) {
    if (req.method === "OPTIONS") return new Response(null, { status: 204, headers: cors(req, env) });
    const url = new URL(req.url), p = url.pathname, q = url.searchParams;
    const albums = JSON.parse(env.ALBUMS || "{}"), slug = q.get("a") || "", alb = albums[slug];
    if (!alb) return out(req, env, { error: "no uploads for this album" }, 404);
    const base = `${alb.group}/uploads`, pend = `${base}/pending/${slug}/`;
    if (p === "/ping") { // health check: can this worker reach the album's shows.php? (expects 403 "locked" for a dummy token)
      try { const r = await fetch(`${env.SITE}shows.php?a=${slug}&t=${"0".repeat(64)}`); return out(req, env, { upstream: r.status, body: (await r.text()).slice(0, 200) }); }
      catch (e) { return out(req, env, { upstream: 0, body: String(e).slice(0, 200) }); } }
    const closed = async () => !!(await env.ORIG.head(`${base}/closed-${slug}`));
    const id = await who(env, slug, q.get("t"), q.get("org"));
    if (!id.member) return out(req, env, { error: "locked", why: id.why || 0 }, 403);

    if (p === "/status") {
      const res = { open: !(await closed()), admin: id.admin, photoMB: +env.PHOTO_MB, videoMB: +env.VIDEO_MB };
      if (id.admin) { let n = 0, c; do { const l = await env.ORIG.list({ prefix: pend, cursor: c }); n += l.objects.length; c = l.truncated ? l.cursor : null; } while (c); res.pending = n; }
      return out(req, env, res);
    }

    if (p === "/up" && req.method === "PUT") {
      if (await closed()) return out(req, env, { error: "Uploads are closed for now." }, 403);
      const name = cleanName(decodeURIComponent(req.headers.get("x-name") || ""));
      const fname = cleanName(decodeURIComponent(req.headers.get("x-file") || "")).slice(-40);
      if (name.length < 2) return out(req, env, { error: "Please type your name." }, 400);
      const k = fileKind(fname, req.headers.get("content-type") || "");
      if (!k) return out(req, env, { error: "Only photos and videos, please." }, 415);
      const max = (k.kind === "video" ? +env.VIDEO_MB : +env.PHOTO_MB) * 1024 * 1024;
      const len = +(req.headers.get("content-length") || 0);
      if (!len || len > max) return out(req, env, { error: `Too big: ${k.kind}s can be up to ${max / 1048576} MB.` }, 413);
      // per person per day (name + address, so a shared hall Wi-Fi still lets many people send)
      const day = new Date().toISOString().slice(0, 10), whoKey = (await sha(name.toLowerCase() + "|" + (req.headers.get("cf-connecting-ip") || ""))).slice(0, 16);
      const ck = `${base}/count/${day}/${whoKey}`, cur = await env.ORIG.get(ck), n = cur ? +(await cur.text()) || 0 : 0;
      if (n >= +env.PER_DAY) return out(req, env, { error: "That's the most for one person today. Thank you!" }, 429);
      const stamp = new Date().toISOString().replace(/[-:T]/g, "").slice(0, 14), rnd = crypto.randomUUID().slice(0, 6);
      const key = `${pend}${stamp}-${rnd}.${k.ext}`;
      await env.ORIG.put(key, req.body, { httpMetadata: { contentType: req.headers.get("content-type") || "application/octet-stream" },
        customMetadata: { name, file: fname, kind: k.kind, when: new Date().toISOString() } });
      await env.ORIG.put(ck, String(n + 1));
      return out(req, env, { ok: true });
    }

    if (!id.admin) return out(req, env, { error: "organisers only" }, 403);

    if (p === "/pending") {
      const items = []; let c;
      do { const l = await env.ORIG.list({ prefix: pend, cursor: c, include: ["customMetadata"] });
        for (const o of l.objects) items.push({ key: o.key.slice(pend.length), size: o.size, ...o.customMetadata });
        c = l.truncated ? l.cursor : null; } while (c && items.length < 2000);
      return out(req, env, { items, open: !(await closed()) });
    }
    if (p === "/file") {
      const k = q.get("k") || ""; if (!/^[0-9]{14}-[0-9a-f]{6}\.[a-z0-9]{2,5}$/.test(k)) return out(req, env, { error: "bad" }, 400);
      const o = await env.ORIG.get(pend + k); if (!o) return out(req, env, { error: "gone" }, 404);
      return new Response(o.body, { headers: { "content-type": o.httpMetadata?.contentType || "application/octet-stream", "cache-control": "private, max-age=3600", ...cors(req, env) } });
    }
    if (p === "/decide" && req.method === "POST") {
      const d = await req.json().catch(() => ({})), keys = Array.isArray(d.keys) ? d.keys.slice(0, 200) : [];
      const approve = d.op === "approve"; let done = 0;
      for (const k of keys) {
        if (!/^[0-9]{14}-[0-9a-f]{6}\.[a-z0-9]{2,5}$/.test(k)) continue;
        const o = await env.ORIG.get(pend + k); if (!o) continue;
        const m = o.customMetadata || {}, nice = cleanName(`${m.name || "Member"} - ${(m.file || k).replace(/\.[^.]+$/, "")}`) + "-" + k.slice(15, 21) + "." + k.split(".").pop();
        const to = approve ? `${alb.group}/inbox/${alb.into}/${nice}` : `${base}/rejected/${slug}/${k}`;
        await env.ORIG.put(to, o.body, { httpMetadata: o.httpMetadata, customMetadata: { ...m, decided: new Date().toISOString(), op: d.op } });
        await env.ORIG.delete(pend + k); done++;
      }
      return out(req, env, { ok: true, done });
    }
    if (p === "/open" && req.method === "POST") {
      const d = await req.json().catch(() => ({}));
      if (d.open) await env.ORIG.delete(`${base}/closed-${slug}`); else await env.ORIG.put(`${base}/closed-${slug}`, new Date().toISOString());
      return out(req, env, { ok: true, open: !!d.open });
    }
    return out(req, env, { error: "not found" }, 404);
  },
};
