// Local stand-in for the whole room: serves the page, runs the real "room" function code with an
// in-memory database, and fakes Cloudflare R2 (checks every signature exactly like R2 would) and
// Bunny Stream (create video, tus upload with signature check). Run: node --experimental-strip-types dev/server.mjs
import http from "node:http";
import { readFile } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import path from "node:path";
import { makeRoom, presign, sha256 } from "../functions/room/core.ts";
import { memoryStore } from "../functions/room/store.ts";

const ROOT = path.join(path.dirname(fileURLToPath(import.meta.url)), "..");
const PORT = Number(process.env.PORT || 8787);
const BASE = `http://localhost:${PORT}`;
const KEYS = { accessKey: "devkey", secretKey: "devsecret" };
const env = { R2_ENDPOINT: `${BASE}/r2`, R2_BUCKET: "otonus-events", R2_ACCESS_KEY_ID: KEYS.accessKey, R2_SECRET_ACCESS_KEY: KEYS.secretKey,
  BUNNY_API_BASE: `${BASE}/bunny`, BUNNY_LIBRARY_ID: "12345", BUNNY_API_KEY: "devbunny", BUNNY_CDN_BASE: `${BASE}/cdn`, ADMIN_HASH: await sha256("dev-admin") };
export const store = memoryStore();
export const objects = new Map(); // key -> {type, body}
export const videos = new Map();  // guid -> {status, size, got, chunks[]}
export const stats = { fn: 0, r2put: 0, r2get: 0, tus: 0 };
const room = makeRoom(env, store);

const cors = { "access-control-allow-origin": "*", "access-control-allow-methods": "GET, PUT, HEAD, POST, PATCH, OPTIONS",
  "access-control-allow-headers": "*", "access-control-expose-headers": "Location, Upload-Offset, Upload-Length, ETag" };
const body = req => new Promise(r => { const c = []; req.on("data", d => c.push(d)); req.on("end", () => r(Buffer.concat(c))); });

// Check an R2 pre-signed URL the way R2 does: rebuild it from its own date and expiry and compare signatures.
async function r2ok(req, url, key) {
  const q = url.searchParams, d = q.get("X-Amz-Date") || "";
  const date = new Date(`${d.slice(0, 4)}-${d.slice(4, 6)}-${d.slice(6, 8)}T${d.slice(9, 11)}:${d.slice(11, 13)}:${d.slice(13, 15)}Z`);
  const exp = Number(q.get("X-Amz-Expires"));
  if (isNaN(date) || Date.now() > date.getTime() + exp * 1000) return false;
  const headers = {};
  for (const h of (q.get("X-Amz-SignedHeaders") || "").split(";")) if (h !== "host") headers[h] = req.headers[h] || "";
  const again = await presign({ ...KEYS, method: req.method, endpoint: env.R2_ENDPOINT, bucket: env.R2_BUCKET, key, date, expires: exp, headers });
  return new URL(again).searchParams.get("X-Amz-Signature") === q.get("X-Amz-Signature");
}

const server = http.createServer(async (req, res) => {
  const url = new URL(req.url, BASE);
  const send = (code, data, h = {}) => { res.writeHead(code, { ...cors, ...h }); res.end(data); };
  try {
    if (req.method === "OPTIONS") return send(204, "");
    if (url.pathname === "/fn") {
      stats.fn++;
      const r = await room(new Request(BASE + req.url, { method: req.method, headers: { "content-type": "application/json" }, body: req.method === "POST" ? await body(req) : undefined }));
      return send(r.status, await r.text(), { "content-type": "application/json" });
    }
    if (url.pathname.startsWith("/r2/")) {
      const key = decodeURIComponent(url.pathname.slice(`/r2/${env.R2_BUCKET}/`.length));
      if (!(await r2ok(req, url, key))) return send(403, "SignatureDoesNotMatch");
      if (req.method === "PUT") { stats.r2put++; objects.set(key, { type: req.headers["content-type"], body: await body(req) }); return send(200, ""); }
      const o = objects.get(key);
      if (!o) return send(404, "NoSuchKey");
      if (req.method === "HEAD") return send(200, null, { "content-length": o.body.length, "content-type": o.type });
      stats.r2get++;
      return send(200, o.body, { "content-type": o.type, "cache-control": "private, max-age=3600" });
    }
    if (url.pathname === `/bunny/library/${env.BUNNY_LIBRARY_ID}/videos` && req.method === "POST") {
      if (req.headers.accesskey !== env.BUNNY_API_KEY) return send(401, "");
      const guid = crypto.randomUUID(); videos.set(guid, { status: 0, size: 0, got: 0, chunks: [] });
      return send(200, JSON.stringify({ guid }), { "content-type": "application/json" });
    }
    const vm = url.pathname.match(/^\/bunny\/library\/\d+\/videos\/([0-9a-f-]{36})$/);
    if (vm) { const v = videos.get(vm[1]); return v ? send(200, JSON.stringify({ guid: vm[1], status: v.status, width: 1280, height: 720, length: 12 })) : send(404, ""); }
    if (url.pathname === "/bunny/tusupload" && req.method === "POST") {
      const h = req.headers, v = videos.get(h.videoid);
      const sig = await sha256(`${h.libraryid}${env.BUNNY_API_KEY}${h.authorizationexpire}${h.videoid}`);
      if (!v || sig !== h.authorizationsignature || Number(h.authorizationexpire) * 1000 < Date.now()) return send(401, "bad signature");
      v.size = Number(h["upload-length"]);
      return send(201, "", { Location: `/bunny/tus/${h.videoid}`, "Tus-Resumable": "1.0.0" });
    }
    const tm = url.pathname.match(/^\/bunny\/tus\/([0-9a-f-]{36})$/);
    if (tm) {
      const v = videos.get(tm[1]); if (!v) return send(404, "");
      if (req.method === "HEAD") return send(200, null, { "Upload-Offset": String(v.got), "Upload-Length": String(v.size), "Cache-Control": "no-store" });
      if (req.method === "PATCH") {
        stats.tus++;
        if (Number(req.headers["upload-offset"]) !== v.got) return send(409, "");
        const b = await body(req); v.chunks.push(b); v.got += b.length;
        if (v.got >= v.size) { v.status = 4; // "finished": tell the room like Bunny's webhook would
          setTimeout(() => room(new Request(`${BASE}/fn?hook=bunny`, { method: "POST", body: JSON.stringify({ VideoLibraryId: 12345, VideoGuid: tm[1], Status: 3 }) })), 300); }
        return send(204, null, { "Upload-Offset": String(v.got) });
      }
    }
    const cm = url.pathname.match(/^\/cdn\/([0-9a-f-]{36})\/(playlist\.m3u8|thumbnail\.jpg)$/);
    if (cm) return send(404, "");
    const file = path.join(ROOT, url.pathname === "/" ? "index.html" : url.pathname);
    if (!file.startsWith(ROOT)) return send(403, "");
    const types = { ".html": "text/html; charset=utf-8", ".js": "text/javascript" };
    return send(200, await readFile(file), { "content-type": types[path.extname(file)] || "application/octet-stream" });
  } catch (e) { if (e.code !== "ENOENT") console.error(e); send(404, "not found"); }
});
await new Promise(r => server.listen(PORT, r));
// A ready-made test event.
await room(new Request(`${BASE}/fn`, { method: "POST", body: JSON.stringify({ a: "event_new", org: "dev-admin", slug: "test-party", title: "Test Party" }) }));
console.log(`Room running at ${BASE}/?e=test-party`);
export { server, BASE };
