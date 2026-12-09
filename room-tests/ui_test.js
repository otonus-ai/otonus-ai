// Two-phone browser test for the private room (public/room/), against a real Apache + PHP server.
// Usage: node room-tests/ui_test.js http://localhost:8080/room/ ORGANISER_CODE MEDIA_DIR
// MEDIA_DIR holds big.jpg (a large phone photo) and clip.webm / clip.mp4 (short videos).
const { chromium, devices } = require('playwright');
const path = require('path');
const [BASE, ORG, MEDIA] = process.argv.slice(2);
const results = [];
const check = (name, ok, extra = '') => { results.push([name, !!ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name + (ok ? '' : '  ' + extra)); };

(async () => {
  const browser = await chromium.launch();
  const orgCtx = await browser.newContext();
  const orgPage = await orgCtx.newPage();
  await orgPage.goto(BASE + 'org.html#org=' + ORG);
  await orgPage.fill('#invLabel', 'WhatsApp group');
  await orgPage.click('#invNew');
  const link = await orgPage.locator('#newInv .link').textContent();
  check('organiser page makes an invite link with a QR code', link.includes('#i=') && await orgPage.locator('#newInv canvas').count() === 1);
  await orgPage.screenshot({ path: '/tmp/w/shot-org.png', fullPage: true });

  const phones = [];
  for (const [dev, name] of [['iPhone 13', 'Anitha'], ['Pixel 7', 'Bala']]) {
    const ctx = await browser.newContext({ ...devices[dev] });
    const p = await ctx.newPage();
    const errors = [];
    p.on('pageerror', e => errors.push(e.message));
    p.on('console', m => { if (m.type() === 'error' && !/favicon|fonts|Failed to load resource/.test(m.text())) errors.push(m.text()); });
    await p.goto(link);
    await p.fill('#nm', name);
    await p.click('#joinBtn');
    await p.waitForSelector('#room:not(.hide)');
    phones.push({ p, ctx, errors, name });
  }
  const [A, B] = phones;
  check('both phones are in the room', await A.p.isVisible('#tx') && await B.p.isVisible('#tx'));
  check('invite token is removed from the address bar after joining', !A.p.url().includes('#i='));

  // chat round trip (phones poll every 4 s)
  let t = Date.now();
  await A.p.fill('#tx', 'Merry Christmas everyone!');
  await A.p.click('#send');
  await B.p.waitForSelector('text=Merry Christmas everyone!', { timeout: 10000 });
  const chatMs = Date.now() - t;
  check('chat message reaches the other phone (' + chatMs + ' ms)', chatMs < 9000);
  t = Date.now();
  await B.p.fill('#tx', 'Same to you 🎄');
  await B.p.click('#send');
  await A.p.waitForSelector('text=Same to you 🎄', { timeout: 10000 });
  check('reply comes back (' + (Date.now() - t) + ' ms)', true);

  // photo upload with two dropped connections, then retry succeeds
  let drops = 2;
  await A.p.route('**/api.php?a=up_part*', route => { if (drops > 0) { drops--; return route.abort('connectionreset'); } return route.continue(); });
  t = Date.now();
  await A.p.setInputFiles('#files', path.join(MEDIA, 'big.jpg'));
  await A.p.waitForSelector('.job .t:has-text("Shared")', { timeout: 60000 });
  const photoMs = Date.now() - t;
  check('11 MB photo shrunk and shared after 2 dropped connections (' + photoMs + ' ms)', drops === 0);
  await A.p.unroute('**/api.php?a=up_part*');
  await B.p.waitForSelector('.b .media img', { timeout: 10000 });
  const nat = await B.p.$eval('.b .media img', i => [i.naturalWidth, i.complete]);
  check('photo thumbnail appears on the other phone', nat[0] > 0 && nat[0] <= 480, nat);

  // video upload
  t = Date.now();
  await B.p.setInputFiles('#files', path.join(MEDIA, 'clip.webm'));
  await B.p.waitForSelector('.job .t:has-text("Shared")', { timeout: 60000 });
  check('video shared (' + (Date.now() - t) + ' ms)', true);
  await A.p.waitForSelector('.b .media .play', { timeout: 10000 });
  check('video shows a poster frame and play button on the other phone', await A.p.$eval('.b:has(.play) img', i => i.naturalWidth > 0).catch(() => false));
  await A.p.click('.b .media .play');
  await A.p.waitForFunction(() => { const v = document.querySelector('#view video'); return v && v.readyState >= 2; }, null, { timeout: 10000 }).catch(() => {});
  check('video plays on the other phone', await A.p.$eval('#view video', v => v.readyState >= 2).catch(() => false));
  await A.p.screenshot({ path: '/tmp/w/shot-video.png' });
  await A.p.click('#viewX');

  await A.p.screenshot({ path: '/tmp/w/shot-phoneA.png' });
  await B.p.screenshot({ path: '/tmp/w/shot-phoneB.png' });

  // stranger without invite
  const s = await (await browser.newContext({ ...devices['Pixel 7'] })).newPage();
  await s.goto(BASE);
  check('a stranger without the invite sees only "this room is private"', await s.isVisible('#gateNo') && !(await s.isVisible('#room')));
  const mediaUrl = await B.p.$eval('.b .media img', i => i.src);
  const st = await s.evaluate(u => fetch(u).then(r => r.status), mediaUrl);
  check('a stranger cannot open a photo address (403)', st === 403, st);

  // big-screen slideshow, oldest first
  const tv = await (await browser.newContext({ viewport: { width: 1280, height: 720 } })).newPage();
  await tv.goto(link);
  await tv.fill('#nm', 'Big screen');
  await tv.click('#joinBtn');
  await tv.waitForSelector('#room:not(.hide)');
  await tv.click('#openShow');
  await tv.waitForSelector('#show .sl.on');
  const first = await tv.$eval('#show .sl.on', d => d.textContent);
  check('slideshow starts with the first post', first.includes('Merry Christmas everyone!'), first);
  check('slideshow shows position', (await tv.textContent('#showPos')).startsWith('1 of 4'));
  await tv.screenshot({ path: '/tmp/w/shot-show.png' });

  // organiser hides the photo: it leaves both phones
  await orgPage.click('#refresh');
  await orgPage.waitForSelector('.it');
  const hideBtn = orgPage.locator('.it:has(img) >> nth=1').locator('button');
  await orgPage.locator('.it', { hasText: 'Anitha' }).filter({ has: orgPage.locator('img') }).locator('button').click();
  await B.p.waitForFunction(() => document.querySelectorAll('.b .media img').length === 1, null, { timeout: 10000 }).catch(() => {});
  check('organiser hides a photo and it leaves the other phone', await B.p.$$eval('.b .media', l => l.length) === 1);

  // organiser removes Bala: Bala's phone is shut out
  await orgPage.click('#refresh');
  await orgPage.waitForTimeout(500);
  const row = orgPage.locator('#guests tr', { hasText: 'Bala' });
  await row.locator('button').click();
  await row.locator('button').click();
  await B.p.waitForSelector('#gateNo:not(.hide)', { timeout: 15000 }).catch(() => {});
  check('removed guest is shut out on their phone', await B.p.isVisible('#gateNo'));

  // health check confirms media protection through the web server
  await orgPage.click('#health');
  await orgPage.waitForFunction(() => /Media protected/.test(document.querySelector('#healthOut').textContent), null, { timeout: 10000 });
  check('organiser health check reports media protected', /Media protected: YES/.test(await orgPage.textContent('#healthOut')));

  for (const ph of phones) check('no page errors on ' + ph.name + "'s phone", ph.errors.length === 0, ph.errors.join(' | '));
  await browser.close();
  const bad = results.filter(r => !r[1]).length;
  console.log(`\n${results.length - bad} passed, ${bad} failed`);
  process.exit(bad ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
