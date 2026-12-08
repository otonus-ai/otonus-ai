// End-to-end check on the local stand-in: two phones, photos + video + voice + text, live updates.
// Run: node --experimental-strip-types dev/e2e.mjs <folder with p0.jpg p1.jpg p2.jpg v.webm>
import { createRequire } from "node:module";
const { chromium } = createRequire(import.meta.url)("playwright");
import path from "node:path";
const { BASE, objects, videos, stats, server } = await import("./server.mjs");
const dir = process.argv[2];
const browser = await chromium.launch({ args: ["--use-fake-ui-for-media-stream", "--use-fake-device-for-media-stream"] });
const phone = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true };
const a = await (await browser.newContext({ ...phone, permissions: ["microphone"] })).newPage();
const b = await (await browser.newContext(phone)).newPage();
const errs = []; for (const p of [a, b]) p.on("pageerror", e => errs.push(e.message));
const ok = (c, m) => { console.log((c ? "PASS " : "FAIL ") + m); if (!c) process.exitCode = 1; };

for (const [p, n] of [[a, "Asha"], [b, "Bala's cousin"]]) {
  await p.goto(`${BASE}/?e=test-party`);
  await p.fill("#name", n); await p.click("#joinBtn");
  await p.waitForSelector("#room:not([hidden])");
}
ok(await a.textContent("#title") === "Test Party", "guest joins with only a name and sees the event title");

const t0 = Date.now();
await a.setInputFiles("#files", ["p0.jpg", "p1.jpg", "p2.jpg", "v.webm"].map(f => path.join(dir, f)));
await a.waitForFunction(() => document.querySelectorAll("#list article[data-id]").length >= 4 && !document.querySelector("#list .bar"), null, { timeout: 60000 });
console.log(`  3 photos (40 MB as picked) + 1 video sent in ${((Date.now() - t0) / 1000).toFixed(1)} s`);
const photos = [...objects].filter(([k]) => /\/f\.(webp|jpg)$/.test(k)).map(([, o]) => o.body.length);
const thumbs = [...objects].filter(([k]) => /\/t\.(webp|jpg)$/.test(k)).map(([, o]) => o.body.length);
ok(photos.length === 3 && photos.every(n => n < 3.5e6), `photos shrunk on the phone: ${photos.map(n => (n / 1e6).toFixed(2) + " MB").join(", ")} (from 13-14 MB each)`);
ok(thumbs.length >= 3 && thumbs.every(n => n < 300e3), `thumbnails made: ${thumbs.map(n => Math.round(n / 1e3) + " KB").join(", ")}`);
const v = [...videos.values()][0];
ok(v && v.got === v.size && v.size > 0, `video went to the video service by resumable upload (${v && (v.size / 1e6).toFixed(2)} MB)`);

await a.fill("#text", "Happy birthday! 🎉"); await a.click("#send");
await a.click("#mic"); await a.waitForTimeout(2500); await a.click("#mic");
await a.waitForFunction(() => document.querySelectorAll("#list article[data-id]").length >= 6, null, { timeout: 20000 });
ok(true, "written wish and voice wish sent");

const t1 = Date.now();
await b.waitForFunction(() => document.querySelectorAll("#list article[data-id]").length >= 6, null, { timeout: 15000 }).catch(() => {});
const seen = await b.$$eval("#list article[data-id]", x => x.length);
ok(seen >= 6, `second phone saw all ${seen} posts appear by itself within ${((Date.now() - t1) / 1000).toFixed(1)} s, no refresh`);
const vidReady = await b.waitForSelector(".media[data-hls]", { timeout: 10000 }).then(() => true).catch(() => false);
ok(vidReady, "video turns playable on other phones once the video service finishes");
const lazy = await b.$$eval("#list img", x => x.every(i => i.loading === "lazy"));
ok(lazy, "feed loads thumbnails lazily, full photo only when tapped");
await b.screenshot({ path: path.join(dir, "room-phone.png") });
const fullBefore = stats.r2get;
await b.click(".media[data-full]"); await b.waitForSelector("#viewer:not([hidden]) img");
await b.waitForTimeout(500);
ok(stats.r2get > fullBefore, "tapping a photo opens the full-size copy");
await b.screenshot({ path: path.join(dir, "room-viewer.png") });
ok(errs.length === 0, "no page errors" + (errs.length ? ": " + errs.join(" | ") : ""));
console.log("  server calls:", JSON.stringify(stats));
await browser.close(); server.close();
