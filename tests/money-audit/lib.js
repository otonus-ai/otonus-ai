// Test helpers for the money audit. Made-up data only.
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = 'http://127.0.0.1:8765';
const CODE = 'aaaabbbbccccddddeeeeffff00001111';
const DATA = (process.env.AUDIT_SITE || '/tmp/money-audit/site') + '/otonus-events-data/tamils-xmas26';

function reset() { fs.rmSync(DATA, { recursive: true, force: true }); }
async function post(path, body) {
  const r = await fetch(BASE + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  return r.json();
}
const admin = (a, body) => body ? post(`/admin.php?a=${a}&org=${CODE}`, body) : fetch(`${BASE}/admin.php?a=${a}&org=${CODE}`).then(r => r.json());
const register = (name, phone) => post('/api.php?a=register', { name, phone, email: '' });
async function state() { return admin('state'); }
async function totals() {
  const s = await state();
  const paid = s.guests.filter(g => g.paid);
  return {
    money: paid.reduce((a, g) => a + (+g.amount || 0), 0),
    paidPeople: paid.reduce((a, g) => a + (g.party || 1), 0),
    coming: s.guests.filter(g => g.status === 'coming').reduce((a, g) => a + (g.party || 1), 0),
    guests: s.guests.length,
    removed: s.removed.length,
  };
}

let browser, page;
async function open() {
  browser = await chromium.launch();
  page = await browser.newPage();
  await page.goto(`${BASE}/admin.html?org=${CODE}`);
  await page.waitForSelector('#payT', { state: 'attached' });
  await page.waitForFunction(() => window.__T && __T.S);
}
async function reload() { await page.evaluate(() => __T.load()); await page.waitForTimeout(150); }
// Paste a list exactly as SURESH would: check, read what the page promises, save, read the result line.
async function paste(text, { price = 70, edit } = {}) {
  await reload();
  await page.fill('#payT', text);
  await page.fill('#payP', String(price));
  await page.click('#payC');
  const promised = await page.evaluate(() => {
    const rows = __T.payRows.map(r => ({ name: r.name, amount: r.amount, people: r.people, pick: r.pick === 'new' ? 'new' : (__T.S.guests.find(g => g.tok === r.pick) || {}).name, twin: !!r.twin, sure: r.sure }));
    return { rows, full: document.getElementById('payR').innerText, text: document.getElementById('payR').innerText.split('\n').slice(0, 4).join(' | ') };
  });
  if (edit) await page.evaluate(edit);
  const has = await page.$('#payS');
  if (!has) return { promised, saved: null };
  await page.click('#payS');
  await page.waitForFunction(() => /Saved|Didn/.test(document.getElementById('payM').textContent));
  const saved = await page.textContent('#payM');
  await page.waitForTimeout(200);
  return { promised, saved };
}
async function close() { if (browser) await browser.close(); }
module.exports = { reset, admin, register, state, totals, open, paste, close, reload, post, BASE, CODE, DATA, page: () => page };
