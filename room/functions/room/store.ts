// Two stores with the same methods: Supabase (PostgREST, used live) and memory (used by the tests).
import type { Row, Store } from "./core.ts";

export function supabaseStore(url: string, serviceKey: string, http: typeof fetch = fetch): Store {
  const h = { apikey: serviceKey, authorization: `Bearer ${serviceKey}`, "content-type": "application/json", prefer: "return=representation" };
  async function q(path: string, init: RequestInit = {}) {
    const r = await http(`${url}/rest/v1/${path}`, { ...init, headers: { ...h, ...(init.headers || {}) } });
    if (!r.ok) throw new Error(`db ${r.status} ${await r.text()}`);
    return r.status === 204 ? [] : r.json();
  }
  const one = async (p: string) => ((await q(p)) as Row[])[0] || null;
  const e = encodeURIComponent;
  const flat = (r: Row) => { const { guests, ...x } = r; return { ...x, guest_name: guests?.name || "" }; };
  return {
    eventBySlug: s => one(`events?slug=eq.${e(s)}&limit=1`),
    eventById: id => one(`events?id=eq.${e(id)}&limit=1`),
    insertEvent: async r => (await q("events", { method: "POST", body: JSON.stringify(r) }))[0],
    insertGuest: async r => (await q("guests", { method: "POST", body: JSON.stringify(r) }))[0],
    guestByHash: hh => one(`guests?token_hash=eq.${e(hh)}&limit=1`),
    insertItem: async r => (await q("items", { method: "POST", body: JSON.stringify(r) }))[0],
    itemById: async id => /^[0-9a-f-]{36}$/i.test(id) ? one(`items?id=eq.${e(id)}&limit=1`) : null,
    itemByVideo: v => one(`items?video_id=eq.${e(v)}&limit=1`),
    updateItem: async (id, p) => (await q(`items?id=eq.${e(id)}`, { method: "PATCH", body: JSON.stringify(p) }))[0],
    feed: async (ev, before, limit) => ((await q(`items?select=*,guests(name)&event_id=eq.${e(ev)}&status=in.(ready,processing)`
      + (before ? `&ready_at=lt.${e(before)}` : "") + `&order=ready_at.desc&limit=${limit}`)) as Row[]).map(flat),
    countGuestSince: async (g, since) => {
      const r = await http(`${url}/rest/v1/items?select=id&guest_id=eq.${e(g)}&created_at=gte.${e(since)}`, { method: "HEAD", headers: { ...h, prefer: "count=exact" } });
      return Number((r.headers.get("content-range") || "*/0").split("/")[1]) || 0;
    },
  };
}

export function memoryStore(): Store & { db: { events: Row[]; guests: Row[]; items: Row[] } } {
  const db = { events: [] as Row[], guests: [] as Row[], items: [] as Row[] };
  const add = (t: Row[], r: Row) => { const x = { id: crypto.randomUUID(), created_at: new Date().toISOString(), body: "", full_key: "", thumb_key: "", video_id: "", w: 0, h: 0, sec: 0, state: "open", ...r }; t.push(x); return x; };
  return {
    db,
    eventBySlug: async s => db.events.find(x => x.slug === s) || null,
    eventById: async id => db.events.find(x => x.id === id) || null,
    insertEvent: async r => add(db.events, r),
    insertGuest: async r => add(db.guests, r),
    guestByHash: async h => db.guests.find(x => x.token_hash === h) || null,
    insertItem: async r => add(db.items, r),
    itemById: async id => db.items.find(x => x.id === id) || null,
    itemByVideo: async v => db.items.find(x => x.video_id === v) || null,
    updateItem: async (id, p) => Object.assign(db.items.find(x => x.id === id)!, p),
    feed: async (ev, before, limit) => db.items.filter(x => x.event_id === ev && ["ready", "processing"].includes(x.status) && (!before || x.ready_at < before))
      .sort((a, b) => (a.ready_at < b.ready_at ? 1 : -1)).slice(0, limit).map(x => ({ ...x, guest_name: db.guests.find(g => g.id === x.guest_id)?.name || "" })),
    countGuestSince: async (g, since) => db.items.filter(x => x.guest_id === g && x.created_at >= since).length,
  };
}
