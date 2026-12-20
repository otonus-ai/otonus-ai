const { chromium } = require('playwright'); const crypto = require('crypto'); const fs = require('fs');
const U = '/mnt/user-data/uploads/', ORGC = '6'.repeat(32);
const ctl = d => fetch('http://localhost:8192/ctl', { method: 'POST', body: JSON.stringify(d) }).then(r => r.json());
const tiles = p => p.$$eval('.folders .folder', l => l.map(x => x.querySelector('b').textContent + ' ' + x.querySelector('small').textContent));
const log = (...a) => console.log(...a); const fails = [];
const check = (ok, what) => { log((ok ? 'PASS ' : 'FAIL ') + what); if (!ok) fails.push(what); };
async function open(b, { org = false, ctx = null, label = 'page' } = {}) {
  ctx = ctx || await b.newContext({ viewport: { width: 412, height: 900 } }); const p = await ctx.newPage(); p.errs = [];
  p.on('pageerror', e => p.errs.push(label + ': ' + e.message));
  if (org) await p.addInitScript(c => localStorage.setItem('g-org:/rep2/', c), ORGC);
  await p.goto('http://localhost:8301/rep2/'); await p.waitForTimeout(600);
  if (!(await p.isVisible('.folders'))) { await p.fill('input', 'TestPass123 '); await p.keyboard.press('Enter'); }
  await p.waitForTimeout(2200); return p;
}
async function send(p, name, files) {
  await p.click('#addPh'); await p.fill('#upName', name); await p.setInputFiles('#upFiles', files);
  await p.click('#upSend');
  await p.waitForFunction(() => /Thank|added|saved|sent|of \d/.test(document.querySelector('#upSend').textContent), null, { timeout: 60000 });
  const r = { cells: await p.$$eval('#upList li span', l => l.map(x => x.textContent)), btn: await p.textContent('#upSend') };
  await p.click('#upSheet [data-x]').catch(() => {}); return r;
}
const groupCount = async (p, g) => { const t = await tiles(p); const x = t.find(s => s.startsWith(g)); return x ? +x.match(/(\d+) photo/)[1] : 0; };
(async () => {
  const b = await chromium.launch(); const pages = [];
  await ctl({ urls: 'reset' });
  // 1) three members at once
  const [a, c, d] = await Promise.all([open(b, { label: 'A' }), open(b, { label: 'C' }), open(b, { label: 'D' })]); pages.push(a, c, d);
  const before = await groupCount(a, 'Holidays 2026');
  const t0 = Date.now();
  const rs = await Promise.all([send(a, 'Ann Lee', [U + '3d49ad45-1000011908.jpg', U + 'b96004a0-1000011909.jpg']), send(c, 'Cat Raj', [U + '1aa102e2-1000011910.jpg']), send(d, 'Dev Kumar', [U + '59ec5f86-1000011911.jpg'])]);
  log('  3 members sent 4 photos in', ((Date.now() - t0) / 1000).toFixed(1), 's:', rs.map(r => r.btn).join(' | '));
  const v = await open(b, { label: 'viewer' }); pages.push(v);
  check(await groupCount(v, 'Holidays 2026') === before + 4, `a fourth member sees all 4 new photos (${before} -> ${await groupCount(v, 'Holidays 2026')})`);
  // same photo again: nothing new
  const again = await send(a, 'Ann Lee', [U + '3d49ad45-1000011908.jpg']);
  check(/already in the album/.test(again.cells[0]), `sending the same photo again says "${again.cells[0]}"`);
  const v2 = await open(b, { label: 'v2' }); pages.push(v2);
  check(await groupCount(v2, 'Holidays 2026') === before + 4, 'and it does not show twice');
  // names in the viewer
  await v2.click('.folders .folder >> nth=1'); await v2.waitForTimeout(1200);
  const n = await v2.$$eval('#grid .tile', l => l.length); let names = [];
  for (let i = 0; i < n; i++) { await v2.click(`#grid .tile >> nth=${i}`); await v2.waitForTimeout(300); names.push(await v2.textContent('#lbBy')); await v2.keyboard.press('Escape'); await v2.waitForTimeout(200); }
  check(['Added by Ann Lee', 'Added by Cat Raj', 'Added by Dev Kumar'].every(x => names.includes(x)), 'each new photo says who added it: ' + [...new Set(names)].filter(Boolean).join(', '));
  // 2) 600 records: all listed
  const key = Buffer.from(fs.readFileSync('/tmp/e3/album.key', 'utf8').trim(), 'base64');
  const thumb = fs.readFileSync('/tmp/e3/site/rep2/e/thumb-2025-old-1.bin').toString('base64'), full = fs.readFileSync('/tmp/e3/site/rep2/e/full-2025-old-1.bin').toString('base64');
  const put = [];
  for (let i = 0; i < 600; i++) { const id = '2026-m-' + crypto.createHash('sha256').update('x' + i).digest('hex').slice(0, 20);
    const iv = crypto.randomBytes(12), ci = crypto.createCipheriv('aes-256-gcm', key, iv); const enc = Buffer.concat([ci.update(JSON.stringify({ id, w: 800, h: 600, group: 'Holidays 2026', by: 'Bulk Test' })), ci.final(), ci.getAuthTag()]);
    put.push([`gallery/rep2/e/add/${id}.bin`, 'MQ==', { r: Buffer.concat([iv, enc]).toString('base64') }], [`gallery/rep2/e/thumb-${id}.bin`, thumb], [`gallery/rep2/e/full-${id}.bin`, full]); }
  await ctl({ put });
  const v3 = await open(b, { label: 'v3' }); pages.push(v3);
  check(await groupCount(v3, 'Holidays 2026') === before + 604, `604 waiting photos all show (${await groupCount(v3, 'Holidays 2026')} in Holidays 2026)`);
  // 3) organiser: remove all from one person, then the hidden list fails to load
  const o = await open(b, { org: true, label: 'organiser' }); pages.push(o);
  log('  organiser box:', (await o.textContent('#upState')).slice(0, 140));
  await o.click('.folders .folder >> nth=1'); await o.waitForTimeout(1000);
  const openBy = async (pg, who) => { await pg.click('#grid .tile >> nth=0'); await pg.waitForTimeout(300);
    for (let i = 0; i < 700; i++) { if ((await pg.textContent('#lbBy')) === 'Added by ' + who) return true; await pg.keyboard.press('ArrowRight'); }
    return false; };
  const found = await openBy(o, 'Dev Kumar');
  check(found, 'organiser finds a photo by its sender');
  check(await o.isHidden('#lbDelBy'), 'one photo from that person: no "remove all" button');
  await o.click('#lbDel'); await o.click('#lbDel'); await o.waitForTimeout(800); await o.click('#lbClose');
  // Bulk Test sent 600: remove all
  const ocx = o.context(); const o2 = await open(b, { org: true, ctx: ocx, label: 'organiser2' }); pages.push(o2);
  await o2.click('.folders .folder >> nth=1'); await o2.waitForTimeout(1200);
  await openBy(o2, 'Bulk Test');
  const bt = await o2.textContent('#lbDelBy'); check(/Remove all 600 from Bulk Test/.test(bt), `button reads "${bt}"`);
  await o2.click('#lbDelBy'); await o2.click('#lbDelBy'); await o2.waitForTimeout(3000);
  const st = await ctl({}); check(st.hidden.length === 601, `601 photos hidden for everyone (${st.hidden.length})`);
  const v4 = await open(b, { label: 'v4' }); pages.push(v4);
  check(await groupCount(v4, 'Holidays 2026') === before + 3, `members now see ${await groupCount(v4, 'Holidays 2026')} in Holidays 2026`);
  // the list fails to load: a device that saw it keeps hiding them
  await ctl({ showsFail: true });
  const v5 = await open(b, { ctx: v4.context(), label: 'v5' }); pages.push(v5);
  check(await groupCount(v5, 'Holidays 2026') === before + 3, 'removed photos stay hidden when the list fails to load (same phone)');
  await ctl({ showsFail: false });
  // 4) close and reopen from the organiser box
  await o2.goto('http://localhost:8301/rep2/'); await o2.waitForTimeout(2500);
  await o2.click('#upToggle'); await o2.click('#upToggle'); await o2.waitForTimeout(1500);
  check(!(await o2.isHidden('#upAdmin')) && /Open adding photos/.test(await o2.textContent('#upToggle')), 'closed: the organiser box stays, with "Open adding photos"');
  const m = await open(b, { label: 'member-closed' }); pages.push(m);
  check(await m.isHidden('#addPh'), 'closed: members have no Add button');
  await o2.click('#upToggle'); await o2.waitForTimeout(1500);
  check(/Close adding photos/.test(await o2.textContent('#upToggle')), 'reopened from the page');
  // 5) failures say so
  const f = await open(b, { label: 'fail' }); pages.push(f);
  await ctl({ workerDown: true });
  const fr = await send(f, 'Eve', [U + 'ecc1f4ed-1000011869.jpg']);
  check(/no connection/.test(fr.cells[0]) && /0 of 1/.test(fr.btn), `service down mid-send: "${fr.cells[0]}" / "${fr.btn}"`);
  await ctl({ workerDown: false });
  const id9 = null;
  // a tile that won't load offers a retry
  const g = await open(b, { label: 'retry' }); pages.push(g);
  const st2 = await ctl({}); const someThumb = st2.pub.filter(k => /thumb-2026-m-/.test(k));
  await ctl({ failPub: someThumb });
  const g2 = await open(b, { label: 'retry2' }); pages.push(g2);
  await g2.click('.folders .folder >> nth=1'); await g2.waitForTimeout(2500);
  const retries = await g2.$$eval('.retry', l => l.length); check(retries >= 1, `a picture that didn't load says so (${retries} retry button)`);
  await ctl({ clearFail: true }); for (const r of await g2.$$('.retry')) await r.click(); await g2.waitForTimeout(1500);
  check((await g2.$$eval('.retry', l => l.length)) === 0, 'tap to retry loads it');
  // 6) no token or organiser code in any address
  const urls = (await ctl({})).urls.filter(u => /[?&]t=|6{32}/.test(u));
  check(urls.length === 0, 'no member token or organiser code in any address' + (urls.length ? ': ' + urls.slice(0, 3).join(' ') : ''));
  const errs = pages.flatMap(p => p.errs); check(errs.length === 0, 'no page errors' + (errs.length ? ': ' + errs.slice(0, 3).join(' | ') : ''));
  log(fails.length ? `\n${fails.length} FAILED` : '\nALL PASSED'); await b.close();
})();
