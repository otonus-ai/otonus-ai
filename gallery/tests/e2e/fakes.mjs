import { Limits } from "../../upload-worker/worker.js";
export function bucket() {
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
export function durable() {
  const objs = new Map();
  const store = () => { const d = new Map(); return { async get(k) { return Array.isArray(k) ? new Map(k.filter(x => d.has(x)).map(x => [x, d.get(x)])) : d.get(k); },
    async put(o) { for (const [k, v] of Object.entries(o)) d.set(k, v); } }; };
  return { idFromName: n => n, get(n) { if (!objs.has(n)) objs.set(n, { o: new Limits({ storage: store() }), q: Promise.resolve() }); const x = objs.get(n);
    return { fetch: (u, init) => { const r = x.q.then(() => x.o.fetch(new Request(u, init))); x.q = r.catch(() => {}); return r; } }; } };
}

