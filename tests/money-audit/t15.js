// Two admins saving at once, and a double tap on Save, with the v3 payments protocol (batch id + rev).
const { chromium } = require('playwright'); const L = require('./lib');
(async () => {
  L.reset();
  for (const [n, p] of [['Raj Kumar', '4165551000'], ['Priya Selvam', '4165551001']]) await L.register(n, p);
  await L.admin('settings', { fee: 70, fee_per: 'person' });
  const b = await chromium.launch(); const url = `${L.BASE}/admin.html?org=${L.CODE}`;
  const mk = async () => { const p = await b.newPage(); await p.goto(url); await p.waitForFunction(() => window.__T && __T.S); return p; };
  const A = await mk(), B = await mk();
  const list = 'RAJ KUMAR $140\nPRIYA SELVAM $70\nNEW PERSON THREE $140';
  for (const p of [A, B]) { await p.fill('#payT', list); await p.click('#payC'); }
  await Promise.all([A.click('#payS'), B.click('#payS')]);
  await A.waitForTimeout(1500);
  let t = await L.totals();
  console.log('15a two admins at once:', t.money === 350 && t.guests === 3 ? 'PASS' : 'FAIL', `$${t.money}, ${t.guests} guests`, '| A:', (await A.textContent('#payM')).slice(0, 100), '| B:', (await B.textContent('#payM')).slice(0, 100));
  L.reset(); await L.register('Raj Kumar', '4165551000'); await L.admin('settings', { fee: 70, fee_per: 'person' });
  await A.evaluate(() => __T.load()); await A.waitForTimeout(300);
  await A.fill('#payT', 'NEW PERSON FOUR $70\nRAJ KUMAR $70'); await A.click('#payC');
  await A.evaluate(() => { const s = document.getElementById('payS'); s.click(); s.disabled = false; s.click(); });
  await A.waitForTimeout(1500); t = await L.totals();
  console.log('15b double tap on Save:', t.money === 140 && t.guests === 2 ? 'PASS' : 'FAIL', `$${t.money}, ${t.guests} guests`);
  await b.close();
})();
