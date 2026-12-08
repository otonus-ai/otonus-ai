/* Otonus Events: phone-side media pipeline for the live room.
 * - shrinkPhoto: makes a ~2048 px photo and a 480 px thumbnail on the phone (turns 5-12 MB into ~0.3-0.6 MB).
 * - videoInfo: reads length, size and a poster frame from a video on the phone, without uploading it.
 * - UploadQueue: sends a few files at a time, straight to storage, retries by itself, reports progress.
 * Storage is pluggable: the queue asks `signer(item)` for where to put each file, so the same code
 * works with Cloudflare R2 pre-signed URLs, Bunny Stream, Supabase Storage or the local dev server.
 * No library, no build step. */
(function (g) {
  "use strict";
  const PHOTO_MAX = 2048, THUMB_MAX = 480;

  async function decode(file) {
    if (g.createImageBitmap) {
      try { return await createImageBitmap(file, { imageOrientation: "from-image" }); } catch (_) {}
    }
    return await new Promise((res, rej) => {
      const url = URL.createObjectURL(file), im = new Image();
      im.onload = () => { URL.revokeObjectURL(url); res(im); };
      im.onerror = () => { URL.revokeObjectURL(url); rej(new Error("This photo type can't be opened on this phone.")); };
      im.src = url;
    });
  }
  let webpOK = null;
  function canWebp() {
    if (webpOK === null) { const c = document.createElement("canvas"); c.width = c.height = 1; webpOK = c.toDataURL("image/webp").startsWith("data:image/webp"); }
    return webpOK;
  }
  function encode(src, max, q) {
    const w0 = src.videoWidth || src.naturalWidth || src.width, h0 = src.videoHeight || src.naturalHeight || src.height, k = Math.min(1, max / Math.max(w0, h0));
    const c = document.createElement("canvas");
    c.width = Math.max(1, Math.round(w0 * k)); c.height = Math.max(1, Math.round(h0 * k));
    const x = c.getContext("2d");
    x.fillStyle = "#fff"; x.fillRect(0, 0, c.width, c.height);
    x.imageSmoothingQuality = "high";
    x.drawImage(src, 0, 0, c.width, c.height);
    const type = canWebp() ? "image/webp" : "image/jpeg";
    return new Promise((res, rej) => c.toBlob(b => b ? res({ blob: b, w: c.width, h: c.height }) : rej(new Error("Couldn't prepare this photo.")), type, q));
  }
  async function shrinkPhoto(file) {
    const im = await decode(file);
    const full = await encode(im, PHOTO_MAX, 0.8);
    const thumb = await encode(im, THUMB_MAX, 0.72);
    if (im.close) im.close();
    // A photo already smaller than our copy (a screenshot, a WhatsApp photo) is sent as it is.
    const keep = full.blob.size >= file.size && /^image\/(jpeg|webp|png)$/.test(file.type);
    return { full: keep ? file : full.blob, thumb: thumb.blob, w: full.w, h: full.h, before: file.size };
  }

  function videoInfo(file, maxSec) {
    return new Promise((res, rej) => {
      const v = document.createElement("video"), url = URL.createObjectURL(file);
      let done = false;
      const end = (err, val) => { if (done) return; done = true; URL.revokeObjectURL(url); v.removeAttribute("src"); v.load(); err ? rej(err) : res(val); };
      v.muted = true; v.playsInline = true; v.preload = "auto";
      v.onerror = () => end(null, { sec: 0, w: 0, h: 0, poster: null }); // can't read it here (e.g. HEVC on Android); the video service still can
      v.onloadedmetadata = () => {
        if (maxSec && v.duration > maxSec + 1) return end(new Error(`This video is ${Math.round(v.duration / 60 * 10) / 10} minutes. Please pick one under ${Math.round(maxSec / 60)} minutes.`));
        v.currentTime = Math.min(1, (v.duration || 2) / 2);
      };
      v.onseeked = async () => {
        // Wait until the frame is really painted; drawing too early gives a blank grey poster on some phones.
        if (v.requestVideoFrameCallback) await Promise.race([new Promise(r => v.requestVideoFrameCallback(r)), new Promise(r => setTimeout(r, 1500))]);
        try { end(null, { sec: v.duration, w: v.videoWidth, h: v.videoHeight, poster: (await encode(v, THUMB_MAX, 0.72)).blob }); }
        catch (_) { end(null, { sec: v.duration, w: v.videoWidth, h: v.videoHeight, poster: null }); }
      };
      setTimeout(() => end(null, { sec: v.duration || 0, w: v.videoWidth || 0, h: v.videoHeight || 0, poster: null }), 8000);
      v.src = url;
    });
  }

  // PUT one blob to a URL with progress. A plain XHR so phones report upload progress (fetch can't).
  function put(url, blob, headers, onProgress, signal) {
    return new Promise((res, rej) => {
      const x = new XMLHttpRequest();
      x.open("PUT", url);
      for (const k in headers || {}) x.setRequestHeader(k, headers[k]);
      x.upload.onprogress = e => e.lengthComputable && onProgress(e.loaded);
      x.onload = () => (x.status >= 200 && x.status < 300 ? res(x) : rej(Object.assign(new Error("Upload refused (" + x.status + ")"), { status: x.status })));
      x.onerror = () => rej(new Error("Network dropped"));
      x.ontimeout = () => rej(new Error("Network too slow"));
      if (signal) signal.addEventListener("abort", () => x.abort());
      x.send(blob);
    });
  }

  // Resumable upload (tus 1.0), the way Bunny Stream takes videos: if the Wi-Fi drops, it carries on
  // from the last byte the server has instead of starting again.
  async function tusUpload(t, blob, onProgress) {
    const b64 = s => btoa(unescape(encodeURIComponent(s)));
    const base = { "Tus-Resumable": "1.0.0", ...t.headers };
    let loc = t.location;
    if (!loc) {
      const r = await fetch(t.endpoint, { method: "POST", headers: { ...base, "Upload-Length": String(blob.size),
        "Upload-Metadata": Object.entries(t.metadata || {}).map(([k, v]) => k + " " + b64(v)).join(",") } });
      if (r.status !== 201) throw Object.assign(new Error("Video upload refused (" + r.status + ")"), { status: r.status });
      loc = t.location = new URL(r.headers.get("Location"), t.endpoint).href;
    }
    const h = await fetch(loc, { method: "HEAD", headers: base });
    let off = Number(h.headers.get("Upload-Offset") || 0);
    const STEP = 8 << 20;
    while (off < blob.size) {
      const piece = blob.slice(off, off + STEP), from = off;
      await new Promise((res, rej) => {
        const x = new XMLHttpRequest();
        x.open("PATCH", loc);
        for (const k in base) x.setRequestHeader(k, base[k]);
        x.setRequestHeader("Upload-Offset", String(from));
        x.setRequestHeader("Content-Type", "application/offset+octet-stream");
        x.upload.onprogress = e => e.lengthComputable && onProgress(from + e.loaded);
        x.onload = () => { if (x.status === 204) { off = Number(x.getResponseHeader("Upload-Offset")); res(); } else rej(Object.assign(new Error("Video upload stopped (" + x.status + ")"), { status: x.status })); };
        x.onerror = () => rej(new Error("Network dropped"));
        x.send(piece);
      });
      onProgress(off);
    }
  }

  /* One queue per page. add(file) prepares it on the phone, then uploads.
   * signer(item) -> {parts:[{key, url, headers}], done: async () => feedItem}
   * Events: onchange(item) whenever an item's state or progress changes. */
  class UploadQueue {
    constructor({ signer, parallel = 2, maxVideoSec = 180, onchange = () => {} }) {
      Object.assign(this, { signer, parallel, maxVideoSec, onchange });
      this.items = []; this.running = 0; this.seq = 0;
      g.addEventListener && g.addEventListener("online", () => this.pump());
    }
    add(file, meta = {}) {
      const kind = /^video\//.test(file.type) ? "video" : /^audio\//.test(file.type) ? "audio" : /^image\//.test(file.type) || /\.hei[cf]$/i.test(file.name) ? "photo" : "";
      const it = { id: ++this.seq, file, kind, meta, state: kind ? "waiting" : "failed", error: kind ? "" : "Please pick a photo, video or voice note.", sent: 0, total: file.size, tries: 0 };
      this.items.push(it); this.onchange(it); this.pump();
      return it;
    }
    retry(it) { if (it.state === "failed") { it.state = "waiting"; it.error = ""; it.tries = 0; this.onchange(it); this.pump(); } }
    get busy() { return this.items.some(i => i.state === "waiting" || i.state === "preparing" || i.state === "sending"); }
    pump() {
      while (this.running < this.parallel) {
        const it = this.items.find(i => i.state === "waiting");
        if (!it) return;
        this.running++;
        this.run(it).finally(() => { this.running--; this.pump(); });
      }
    }
    async run(it) {
      try {
        if (!it.blobs) {
          it.state = "preparing"; this.onchange(it);
          if (it.kind === "photo") {
            const p = await shrinkPhoto(it.file);
            it.blobs = { full: p.full, thumb: p.thumb }; Object.assign(it.meta, { w: p.w, h: p.h });
          } else if (it.kind === "video") {
            const v = await videoInfo(it.file, this.maxVideoSec);
            it.blobs = { full: it.file }; if (v.poster) it.blobs.thumb = v.poster;
            Object.assign(it.meta, { w: v.w, h: v.h, sec: v.sec });
          } else it.blobs = { full: it.file };
          it.total = Object.values(it.blobs).reduce((n, b) => n + b.size, 0);
        }
        for (;;) {
          it.state = "sending"; it.sent = 0; this.onchange(it);
          try {
            const plan = it.plan || (it.plan = await this.signer(it));
            const done = {};
            for (const p of plan.parts) {
              const blob = it.blobs[p.which];
              if (!blob) continue;
              const prog = n => { it.sent = Object.values(done).reduce((a, b) => a + b, 0) + n; this.onchange(it); };
              if (p.tus) await tusUpload(it.tus || (it.tus = p.tus), blob, prog); else await put(p.url, blob, p.headers, prog);
              done[p.which] = blob.size;
            }
            it.result = await plan.done();
            delete it.plan; delete it.tus;
            it.state = "done"; it.sent = it.total; delete it.blobs; this.onchange(it);
            return;
          } catch (e) {
            it.tries++;
            if (e.status === 413 || e.status === 415 || e.final || it.tries >= 6) throw e;
            if (e.status === 403 && !it.tus) delete it.plan; // an upload link ran out: ask for a fresh one
            it.state = "retrying"; it.error = "Connection dropped. Trying again..."; this.onchange(it);
            if (!navigator.onLine) await new Promise(r => g.addEventListener("online", r, { once: true }));
            await new Promise(r => setTimeout(r, Math.min(20000, 1500 * 2 ** it.tries)));
          }
        }
      } catch (e) {
        it.state = "failed"; it.error = e.message || "Didn't go through."; this.onchange(it);
      }
    }
  }

  g.OtonusMedia = { shrinkPhoto, videoInfo, UploadQueue, put, tusUpload };
})(typeof window !== "undefined" ? window : globalThis);
