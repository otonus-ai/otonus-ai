// Otonus Events live room: the one small server piece.
// It never touches photo or video bytes. It only:
//  - lets a guest join with a name (gives their phone a private token),
//  - hands out short-lived upload permissions straight to Cloudflare R2 (photos, voice, posters)
//    and Bunny Stream (videos),
//  - records each item in the database and publishes the newest items as one small file
//    (rooms/<slug>/latest.json in R2) that every phone checks every few seconds.
// Runs on Supabase Edge Functions (Deno) and, for tests, on Node 22. No dependencies.

export type Env = { [k: string]: string | undefined };
export type Row = { [k: string]: any };
export interface Store {
  eventBySlug(slug: string): Promise<Row | null>;
  eventById(id: string): Promise<Row | null>;
  insertEvent(r: Row): Promise<Row>;
  insertGuest(r: Row): Promise<Row>;
  guestByHash(h: string): Promise<Row | null>;
  insertItem(r: Row): Promise<Row>;
  itemById(id: string): Promise<Row | null>;
  itemByVideo(videoId: string): Promise<Row | null>;
  updateItem(id: string, patch: Row): Promise<Row>;
  feed(eventId: string, before: string | null, limit: number): Promise<Row[]>; // rows carry guest_name
  countGuestSince(guestId: string, sinceIso: string): Promise<number>;
}

const enc = new TextEncoder();
const hex = (b: ArrayBuffer) => [...new Uint8Array(b)].map(x => x.toString(16).padStart(2, "0")).join("");
export const sha256 = async (s: string) => hex(await crypto.subtle.digest("SHA-256", enc.encode(s)));
async function hmac(key: ArrayBuffer | Uint8Array, s: string) {
  const k = await crypto.subtle.importKey("raw", key, { name: "HMAC", hash: "SHA-256" }, false, ["sign"]);
  return crypto.subtle.sign("HMAC", k, enc.encode(s));
}
const rfc3986 = (s: string) => encodeURIComponent(s).replace(/[!'()*]/g, c => "%" + c.charCodeAt(0).toString(16).toUpperCase());
export const randomToken = (n = 24) => hex(crypto.getRandomValues(new Uint8Array(n)).buffer);

// ---- AWS Signature V4 query-string pre-signing (what R2 accepts) ----
export async function presign(o: {
  method: string; endpoint: string; bucket: string; key: string; accessKey: string; secretKey: string;
  region?: string; date: Date; expires: number; headers?: { [k: string]: string }; pathStyle?: boolean;
}) {
  const region = o.region || "auto";
  const u = new URL(o.endpoint);
  const host = o.pathStyle === false ? `${o.bucket}.${u.host}` : u.host;
  const path = u.pathname.replace(/\/$/, "") + (o.pathStyle === false ? "" : "/" + rfc3986(o.bucket)) + "/" + o.key.split("/").map(rfc3986).join("/");
  const amzDate = o.date.toISOString().replace(/[-:]/g, "").replace(/\.\d{3}/, "");
  const day = amzDate.slice(0, 8);
  const scope = `${day}/${region}/s3/aws4_request`;
  const hdrs: { [k: string]: string } = { host };
  for (const k in o.headers || {}) hdrs[k.toLowerCase()] = String(o.headers![k]).trim();
  const signed = Object.keys(hdrs).sort();
  const q: [string, string][] = [
    ["X-Amz-Algorithm", "AWS4-HMAC-SHA256"], ["X-Amz-Credential", `${o.accessKey}/${scope}`], ["X-Amz-Date", amzDate],
    ["X-Amz-Expires", String(o.expires)], ["X-Amz-SignedHeaders", signed.join(";")],
  ];
  const qs = q.map(([k, v]) => [rfc3986(k), rfc3986(v)]).sort((a, b) => (a[0] < b[0] ? -1 : 1)).map(p => p.join("=")).join("&");
  const canon = [o.method, path, qs, signed.map(k => `${k}:${hdrs[k]}\n`).join(""), signed.join(";"), "UNSIGNED-PAYLOAD"].join("\n");
  const sts = ["AWS4-HMAC-SHA256", amzDate, scope, await sha256(canon)].join("\n");
  let k: ArrayBuffer = await hmac(enc.encode("AWS4" + o.secretKey), day);
  k = await hmac(k, region); k = await hmac(k, "s3"); k = await hmac(k, "aws4_request");
  const sig = hex(await hmac(k, sts));
  return `${u.protocol}//${host}${path}?${qs}&X-Amz-Signature=${sig}`;
}

// Signed GET links are made for a fixed 6-hour window, so a photo keeps the same link for hours
// and phones can cache it instead of downloading it again.
const WINDOW = 6 * 3600 * 1000;
const windowStart = (now: number) => new Date(Math.floor(now / WINDOW) * WINDOW);

const MB = 1048576;
const LIMITS: { [k: string]: { mime: RegExp; full: number; thumb: number } } = {
  photo: { mime: /^image\/(jpeg|webp|png)$/, full: 15 * MB, thumb: 1 * MB },
  voice: { mime: /^audio\/(webm|ogg|mp4|x-m4a|aac|mpeg)$/, full: 25 * MB, thumb: 0 },
  video: { mime: /^video\/(mp4|quicktime|webm|3gpp|x-matroska)$/, full: 2048 * MB, thumb: 1 * MB },
};
const EXT: { [k: string]: string } = { "image/jpeg": "jpg", "image/webp": "webp", "image/png": "png", "audio/webm": "webm", "audio/ogg": "ogg",
  "audio/mp4": "m4a", "audio/x-m4a": "m4a", "audio/aac": "aac", "audio/mpeg": "mp3" };
const PER_HOUR = 300; // per guest; a whole family on one phone still fits

export class Fail extends Error { status: number; constructor(msg: string, status = 400) { super(msg); this.status = status; } }

export function makeRoom(env: Env, store: Store, http: typeof fetch = fetch, now: () => number = Date.now) {
  const r2 = () => ({
    endpoint: env.R2_ENDPOINT || `https://${env.R2_ACCOUNT_ID}.r2.cloudflarestorage.com`,
    bucket: env.R2_BUCKET || "otonus-events", accessKey: env.R2_ACCESS_KEY_ID || "", secretKey: env.R2_SECRET_ACCESS_KEY || "",
  });
  const bunnyApi = env.BUNNY_API_BASE || "https://video.bunnycdn.com";
  const getUrl = (key: string) => key ? presign({ ...r2(), method: "GET", key, date: windowStart(now()), expires: 12 * 3600 }) : Promise.resolve("");
  const putUrl = (key: string, mime: string) => presign({ ...r2(), method: "PUT", key, date: new Date(now()), expires: 3600, headers: { "content-type": mime } });

  async function publicItem(i: Row) {
    const o: Row = { id: i.id, kind: i.kind, name: i.guest_name || "", body: i.body, w: i.w, h: i.h, sec: i.sec, at: i.ready_at || i.created_at, status: i.status };
    if (i.thumb_key) o.thumb = await getUrl(i.thumb_key);
    if (i.full_key) o.full = await getUrl(i.full_key);
    const cdn = env.BUNNY_CDN_BASE || (env.BUNNY_CDN_HOST ? `https://${env.BUNNY_CDN_HOST}` : "");
    if (i.video_id && cdn) {
      o.hls = `${cdn}/${i.video_id}/playlist.m3u8`;
      if (!o.thumb) o.thumb = `${cdn}/${i.video_id}/thumbnail.jpg`;
    }
    return o;
  }
  // The small file every phone checks: newest 40 items with their links.
  async function publish(ev: Row) {
    const rows = await store.feed(ev.id, null, 40);
    const body = JSON.stringify({ v: now(), title: ev.title, state: ev.state, items: await Promise.all(rows.map(publicItem)) });
    const url = await presign({ ...r2(), method: "PUT", key: `rooms/${ev.slug}/latest.json`, date: new Date(now()), expires: 600,
      headers: { "content-type": "application/json", "cache-control": "no-cache" } });
    const r = await http(url, { method: "PUT", headers: { "content-type": "application/json", "cache-control": "no-cache" }, body });
    if (!r.ok) console.error("publish failed", r.status, await r.text());
  }
  async function guest(token: unknown) {
    if (typeof token !== "string" || token.length < 32) throw new Fail("Please join the room again.", 401);
    const g = await store.guestByHash(await sha256(token));
    if (!g) throw new Fail("Please join the room again.", 401);
    const ev = await store.eventById(g.event_id);
    if (!ev) throw new Fail("This event is no longer here.", 404);
    return { g, ev };
  }
  async function event(slug: unknown) {
    const ev = typeof slug === "string" && /^[a-z0-9-]{3,40}$/.test(slug) ? await store.eventBySlug(slug) : null;
    if (!ev || ev.state === "closed") throw new Fail("This event link isn't open.", 404);
    return ev;
  }
  const clean = (s: unknown, max: number) => String(s ?? "").replace(/\r\n?/g, "\n").replace(/[^\P{C}\n]/gu, "").replace(/\n{3,}/g, "\n\n").trim().slice(0, max);
  const num = (x: unknown, max: number) => Math.max(0, Math.min(max, Number(x) || 0));

  async function head(key: string) {
    const url = await presign({ ...r2(), method: "HEAD", key, date: new Date(now()), expires: 300 });
    const r = await http(url, { method: "HEAD" });
    return r.ok ? Number(r.headers.get("content-length") || 0) : -1;
  }
  async function bunny(path: string, init: RequestInit = {}) {
    const r = await http(`${bunnyApi}/library/${env.BUNNY_LIBRARY_ID}${path}`, { ...init,
      headers: { AccessKey: env.BUNNY_API_KEY || "", accept: "application/json", "content-type": "application/json", ...(init.headers || {}) } });
    if (!r.ok) throw new Fail("The video service didn't answer. Please try again.", 502);
    return r.json();
  }

  const actions: { [a: string]: (b: Row) => Promise<Row> } = {
    async join(b) {
      const ev = await event(b.slug);
      const name = clean(b.name, 60).replace(/\s+/g, " ");
      if (!name) throw new Fail("Type your name so everyone knows who shared it.");
      const token = randomToken();
      await store.insertGuest({ event_id: ev.id, name, token_hash: await sha256(token) });
      return { token, name, title: ev.title, state: ev.state };
    },
    async feed(b) {
      const { ev } = await guest(b.token);
      const before = typeof b.before === "string" && !isNaN(Date.parse(b.before)) ? b.before : null;
      const rows = await store.feed(ev.id, before, 30);
      return { title: ev.title, state: ev.state, items: await Promise.all(rows.map(publicItem)),
        more: rows.length === 30 ? rows[rows.length - 1].ready_at : null, live: await getUrl(`rooms/${ev.slug}/latest.json`) };
    },
    async sign(b) {
      const { g, ev } = await guest(b.token);
      if (ev.state !== "open") throw new Fail("The room isn't taking new posts right now.", 403);
      if ((await store.countGuestSince(g.id, new Date(now() - 3600e3).toISOString())) >= PER_HOUR) throw new Fail("That's a lot at once! Please wait a few minutes.", 429);
      const kind = String(b.kind || "");
      const body = clean(b.body, 1500);
      const base = { event_id: ev.id, guest_id: g.id, kind, body, w: num(b.w, 20000), h: num(b.h, 20000), sec: num(b.sec, 36000) };
      if (kind === "text") {
        if (!body) throw new Fail("Write something first.");
        const it = await store.insertItem({ ...base, status: "ready", ready_at: new Date(now()).toISOString() });
        await publish(ev);
        return { item: await publicItem({ ...it, guest_name: g.name }), parts: [] };
      }
      const lim = LIMITS[kind];
      const mime = String(b.mime || "").split(";")[0].trim().toLowerCase();
      const size = Number(b.size) || 0;
      if (!lim || !lim.mime.test(mime)) throw new Fail(kind === "video" ? "This video type can't be shared. Try another video." : "Please share a photo, video or voice note.", 415);
      if (size < 100 || size > lim.full) throw new Fail(kind === "video" ? "This video is too big. Please trim it." : "This file is too big.", 413);
      const tmime = String(b.thumb_mime || "");
      const tsize = Number(b.thumb_size) || 0;
      const wantThumb = lim.thumb > 0 && /^image\/(jpeg|webp)$/.test(tmime) && tsize > 0 && tsize <= lim.thumb;
      const id = crypto.randomUUID();
      const dir = `rooms/${ev.slug}/${id}`;
      const row: Row = { ...base, id, mime, bytes: size, status: "uploading" };
      const parts: Row[] = [];
      if (wantThumb) { row.thumb_key = `${dir}/t.${tmime === "image/webp" ? "webp" : "jpg"}`; parts.push({ which: "thumb", url: await putUrl(row.thumb_key, tmime), headers: { "content-type": tmime } }); }
      if (kind === "video") {
        const v = await bunny("/videos", { method: "POST", body: JSON.stringify({ title: `${ev.slug} ${g.name}`.slice(0, 100) }) });
        row.video_id = String(v.guid);
        const expire = Math.floor(now() / 1000) + 24 * 3600;
        parts.push({ which: "full", tus: { endpoint: `${bunnyApi}/tusupload`, headers: {
          AuthorizationSignature: await sha256(`${env.BUNNY_LIBRARY_ID}${env.BUNNY_API_KEY}${expire}${row.video_id}`),
          AuthorizationExpire: String(expire), VideoId: row.video_id, LibraryId: String(env.BUNNY_LIBRARY_ID) },
          metadata: { filetype: mime, title: row.video_id } } });
      } else {
        row.full_key = `${dir}/f.${EXT[mime] || "bin"}`;
        parts.push({ which: "full", url: await putUrl(row.full_key, mime), headers: { "content-type": mime } });
      }
      await store.insertItem(row);
      return { item: { id }, parts };
    },
    async done(b) {
      const { g, ev } = await guest(b.token);
      const it = await store.itemById(String(b.item || ""));
      if (!it || it.guest_id !== g.id) throw new Fail("That post wasn't found.", 404);
      if (it.status !== "uploading") return { item: await publicItem({ ...it, guest_name: g.name }) };
      const lim = LIMITS[it.kind];
      if (it.full_key) { const n = await head(it.full_key); if (n < 0 || n > lim.full) throw Object.assign(new Fail("The upload didn't finish. Please send it again."), { final: true }); }
      if (it.thumb_key && (await head(it.thumb_key)) < 0) it.thumb_key = "";
      const patch: Row = { status: it.kind === "video" ? "processing" : "ready", ready_at: new Date(now()).toISOString(), thumb_key: it.thumb_key };
      const up = await store.updateItem(it.id, patch);
      await publish(ev);
      return { item: await publicItem({ ...up, guest_name: g.name }) };
    },
    async del(b) {
      const { g, ev } = await guest(b.token);
      const it = await store.itemById(String(b.item || ""));
      if (!it || it.guest_id !== g.id) throw new Fail("Only the person who shared it can remove it.", 403);
      await store.updateItem(it.id, { status: "hidden" });
      await publish(ev);
      return { ok: true };
    },
    // Bunny calls this when a video changes state. We don't trust the message: we ask Bunny ourselves.
    async bunny_hook(b) {
      const guid = String(b.VideoGuid || "");
      if (!/^[0-9a-f-]{36}$/i.test(guid) || String(b.VideoLibraryId) !== String(env.BUNNY_LIBRARY_ID)) return { ok: true };
      const it = await store.itemByVideo(guid);
      if (!it || it.status !== "processing") return { ok: true };
      const v = await bunny(`/videos/${guid}`, { method: "GET" });
      if (v.status === 4 || v.status === 3) { // 3 = playable in some sizes, 4 = finished
        await store.updateItem(it.id, { status: "ready", w: v.width || it.w, h: v.height || it.h, sec: v.length || it.sec });
        const ev = await store.eventById(it.event_id); if (ev) await publish(ev);
      } else if (v.status === 5 || v.status === 6) {
        await store.updateItem(it.id, { status: "failed" });
        const ev = await store.eventById(it.event_id); if (ev) await publish(ev);
      }
      return { ok: true };
    },
    // Organiser: make an event. Needs the admin code (only its hash is in the ADMIN_HASH secret).
    async event_new(b) {
      if (!env.ADMIN_HASH || typeof b.org !== "string" || (await sha256(b.org)) !== env.ADMIN_HASH) throw new Fail("Not allowed.", 403);
      const slug = String(b.slug || "").toLowerCase();
      if (!/^[a-z0-9-]{3,40}$/.test(slug)) throw new Fail("Use 3 to 40 small letters, numbers or dashes.");
      if (await store.eventBySlug(slug)) throw new Fail("That link name is taken.");
      const ev = await store.insertEvent({ slug, title: clean(b.title, 80) || slug, starts_at: b.starts_at || null });
      await publish(ev);
      return { ok: true, slug: ev.slug };
    },
  };

  return async function handle(req: Request): Promise<Response> {
    const cors = { "access-control-allow-origin": "*", "access-control-allow-headers": "content-type, authorization, apikey, x-client-info",
      "access-control-allow-methods": "POST, OPTIONS", "content-type": "application/json" };
    if (req.method === "OPTIONS") return new Response("ok", { headers: cors });
    try {
      if (req.method !== "POST") throw new Fail("method", 405);
      const url = new URL(req.url);
      const b = await req.json().catch(() => ({}));
      const a = url.searchParams.get("hook") === "bunny" ? "bunny_hook" : String(b.a || "");
      if (!actions[a]) throw new Fail("unknown", 404);
      return new Response(JSON.stringify({ ok: true, ...(await actions[a](b)) }), { headers: cors });
    } catch (e: any) {
      const status = e instanceof Fail ? e.status : 500;
      if (!(e instanceof Fail)) console.error(e);
      return new Response(JSON.stringify({ ok: false, error: e instanceof Fail ? e.message : "Something went wrong. Please try again.", final: !!e.final }), { status, headers: cors });
    }
  };
}
