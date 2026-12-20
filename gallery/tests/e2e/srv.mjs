import http from "node:http"; import fs from "node:fs"; import { createHash } from "node:crypto";
import W from "../../upload-worker/worker.js";
import { bucket, durable } from "./fakes.mjs";
const ORIG = bucket(), PUB = bucket(), SITE = "/tmp/e3/site";
for (const f of fs.readdirSync(`${SITE}/rep2/e`)) if (f !== "album.bin") PUB.m.set(`gallery/rep2/e/${f}`, { body: fs.readFileSync(`${SITE}/rep2/e/${f}`), etag: "x" });
const env = { ORIG, PUB, LIMITS: durable(), SITE: "http://localhost:8301/", ALLOWED_ORIGINS: "http://localhost:8301", ALBUMS: '{"rep2":{"group":"g","into":"Holidays 2026","show":"at-once"}}',
  PHOTO_MB: "25", VIDEO_MB: "95", PER_DAY: "300", MB_PER_DAY: "4000", IP_PER_DAY: "2500", IP_MB_PER_DAY: "25000", ALBUM_PER_DAY: "3000", ALBUM_MB_PER_DAY: "30000",
  ORG_HASHES: createHash("sha256").update("6".repeat(32)).digest("hex") };
const S = { hidden: [], showsFail: false, workerDown: false, failPub: new Set(), urls: [] };
const body = async req => { const c = []; for await (const x of req) c.push(x); return c.length ? Buffer.concat(c) : null; };
// the site: static files + a small shows.php / hearts.php stand-in
http.createServer(async (req, res) => {
  S.urls.push(req.url);
  if (req.url.startsWith("/shows.php")) {
    if (S.showsFail) { res.writeHead(500); return res.end("{}"); }
    const admin = req.headers["x-org"] === "6".repeat(32);
    if (req.method === "POST") { const d = JSON.parse(await body(req)); if (!admin) { res.writeHead(403); return res.end("{}"); }
      S.hidden = d.op === "hide" ? [...new Set([...S.hidden, ...d.ids])] : S.hidden.filter(i => !d.ids.includes(i)); }
    res.writeHead(200, { "content-type": "application/json" }); return res.end(JSON.stringify({ shows: [], admin, hidden: S.hidden }));
  }
  if (req.url.startsWith("/hearts.php")) { res.writeHead(200, { "content-type": "application/json" }); return res.end('{"counts":{}}'); }
  let f = SITE + decodeURIComponent(req.url.split("?")[0]); if (f.endsWith("/")) f += "index.html";
  if (!fs.existsSync(f)) { res.writeHead(404); return res.end(); }
  res.writeHead(200, { "content-type": f.endsWith(".html") ? "text/html" : f.endsWith(".json") ? "application/json" : "application/octet-stream" }); res.end(fs.readFileSync(f));
}).listen(8301);
// the upload service + the public bucket + test controls
http.createServer(async (req, res) => {
  S.urls.push(req.url);
  if (req.url.startsWith("/pub/")) {
    const k = decodeURIComponent(req.url.slice(5).split("?")[0]), x = PUB.m.get(k);
    if (S.failPub.has(k)) { res.writeHead(500, { "access-control-allow-origin": "*" }); return res.end(); }
    res.writeHead(x ? 200 : 404, { "access-control-allow-origin": "*" }); return res.end(x ? Buffer.from(x.body) : "");
  }
  if (req.url.startsWith("/ctl")) { const d = JSON.parse(await body(req) || "{}");
    if ("showsFail" in d) S.showsFail = d.showsFail; if ("workerDown" in d) S.workerDown = d.workerDown; if (d.failPub) d.failPub.forEach(k => S.failPub.add(k));
    if (d.clearFail) S.failPub.clear(); if (d.put) for (const [k, b64, meta] of d.put) PUB.m.set(k, { body: Buffer.from(b64, "base64"), etag: "y", m: meta });
    if (d.urls === "reset") S.urls = [];
    res.writeHead(200, { "content-type": "application/json" });
    return res.end(JSON.stringify({ hidden: S.hidden, urls: S.urls, orig: [...ORIG.m.keys()], pub: [...PUB.m.keys()] })); }
  if (S.workerDown) { req.socket.destroy(); return; }
  const b = await body(req);
  const r = await W.fetch(new Request("http://w" + req.url, { method: req.method, headers: req.headers, body: ["GET", "HEAD", "OPTIONS"].includes(req.method) ? null : b }), env);
  res.writeHead(r.status, Object.fromEntries(r.headers)); res.end(Buffer.from(await r.arrayBuffer()));
}).listen(8192);
