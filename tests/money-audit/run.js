// Money audit scenarios. Each prints what the list says, what the page promised, and what was saved.
const L = require('./lib');
const out = [];
function check(id, title, ok, detail) { out.push({ id, title, ok, detail }); console.log(`${ok ? 'PASS' : 'FAIL'} ${id} ${title}\n     ${detail}`); }
const sumList = t => t.split('\n').map(l => (l.match(/([0-9][0-9,]*(?:\.[0-9]+)?)\s*$/) || [])[1]).filter(Boolean).reduce((a, x) => a + +x.replace(/,/g, ''), 0);

// Made-up guests: registration names in normal case, list names in capitals and often longer/shorter.
const REG = ['Raj Kumar', 'Priya Selvam', 'Siva Kumar', 'Sivakumaran Nadarajah', 'Anitha Ravi', 'Ravi Shankar', 'Kavitha Ravi', 'Mohan Das',
  'Lakshmi Mohan', 'Arun Prakash', 'Prakash Arun', 'Nirmala Devi', 'Devi Kannan', 'Kannan Thambi', 'Thambi Rajah', 'Bala Murugan',
  'Murugan Balan', 'Selvi Arumugam', 'Arumugam Selvan', 'Vijay Anand', 'Anand Vijay', 'Geetha Krishnan', 'Krishnan Gopal', 'Gopal Sami',
  'Saminathan Pillai', 'Pillai Raman', 'Raman Iyer', 'Iyer Suresh', 'Ganesh Moorthy', 'Moorthy Ganesan', 'Ganesan Rao', 'Rao Kumaran',
  'Kumaran Siva', 'Uma Mahesh', 'Mahesh Uma', 'Shanthi Ram', 'Ram Shanthan', 'Jeya Kumar', 'Kumar Jeyaraj', 'Nalini Sekar', 'Sekar Nalin',
  'Vasanthi Raj', 'Rajan Vasanth', 'Dinesh Babu', 'Babu Dinesh'];
async function seed() {
  L.reset();
  for (let i = 0; i < REG.length; i++) await L.register(REG[i], '416555' + String(1000 + i));
  await L.admin('settings', { fee: 70, fee_per: 'person' });
}

(async () => {
  await seed(); await L.open();

  // 1. His kind of list: 49 lines, capitals, longer names, 70/140, two transfers from one person, two near-identical names, 4 not registered.
  const list1 = [
    'RAJ KUMAR $140', 'PRIYA SELVAM $70', 'PRIYA SELVAM $70', 'SIVA KUMAR $140', 'SIVAKUMARAN NADARAJAH $70', 'ANITHA RAVI $70', 'RAVI SHANKAR $140',
    'KAVITHA RAVI $70', 'MOHAN DAS $140', 'LAKSHMI MOHAN $70', 'ARUN PRAKASH $140', 'PRAKASH ARUN $70', 'NIRMALA DEVI $140', 'DEVI KANNAN $70',
    'KANNAN THAMBI $140', 'THAMBI RAJAH $70', 'BALA MURUGAN $140', 'MURUGAN BALAN $70', 'SELVI ARUMUGAM $140', 'ARUMUGAM SELVAN $70',
    'VIJAY ANAND $140', 'ANAND VIJAY $70', 'GEETHA KRISHNAN $140', 'KRISHNAN GOPAL $70', 'GOPAL SAMI $140', 'SAMINATHAN PILLAI $70',
    'PILLAI RAMAN $140', 'RAMAN IYER $70', 'IYER SURESH $140', 'GANESH MOORTHY $70', 'MOORTHY GANESAN $140', 'GANESAN RAO $70',
    'RAO KUMARAN $140', 'KUMARAN SIVA $70', 'UMA MAHESH $140', 'MAHESH UMA $70', 'SHANTHI RAM $140', 'RAM SHANTHAN $70', 'JEYA KUMAR $140',
    'KUMAR JEYARAJ $70', 'NALINI SEKAR $140', 'SEKAR NALIN $70', 'VASANTHI RAJ $140', 'RAJAN VASANTH $70',
    'THARSHINI PARAM $140', 'PARAM THARSHAN $70', 'NEW PERSON ONE $70', 'NEW PERSON ONE $70', 'KUMAR $70'].join('\n');
  const want = sumList(list1);
  let r = await L.paste(list1);
  let t = await L.totals();
  check('1', `49-line list ($${want}) saved in full`, t.money === want,
    `list $${want}; page said: ${r.promised.text}; saved: ${r.saved}; admin now $${t.money}, ${t.paidPeople} paid people`);
  const twins = r.promised.rows.filter(x => x.twin).map(x => x.name + '→new');
  console.log('     lines moved to "new" because another line matched the same guest:', twins.join(', ') || 'none');
  console.log('     matches:', r.promised.rows.filter(x => x.pick && x.pick.toLowerCase() !== x.name.toLowerCase()).map(x => `${x.name}=${x.pick}`).join('; '));

  // 2. Re-paste the same list: nothing should double, nothing should change.
  r = await L.paste(list1);
  const t2 = await L.totals();
  check('2', 'Re-pasting the same list changes nothing', t2.money === t.money && t2.guests === t.guests,
    `before $${t.money}/${t.guests} guests, after $${t2.money}/${t2.guests} guests; saved: ${r.saved}`);

  // 3. Lines in other common formats.
  await seed(); await L.reload();
  const fmt = ['Raj Kumar 140 (2 people)', 'Priya Selvam $70 x2', 'Siva Kumar 70.00 CAD', 'Anitha Ravi 70 Dec 5', 'Ravi Shankar - $70', 'Mohan Das  $ 140', 'Dec 5 Kavitha Ravi $70', 'Arun Prakash\t140', 'Lakshmi Mohan $1,400'].join('\n');
  r = await L.paste(fmt);
  check('3', 'Every pasted line is read or flagged as unread', r.promised.rows.length === 9,
    `9 lines pasted, ${r.promised.rows.length} read: ${r.promised.rows.map(x => `"${x.name}" $${x.amount}`).join(', ')}; page said: ${r.promised.text}`);

  // 3b. A pasted markdown table with a totals table above it, and the same as tab-separated.
  const md = ['| Total paid | $350 |', '| People | 5 |', '', '| # | Name | Paid | People |', '|---|---|---|---|',
    '| 1 | RAJ KUMAR | $140 | 2 |', '| 2 | PRIYA SELVAM | $70 | 1 |', '| 3 | NEW PERSON SIX | $140 | 2 |'].join('\n');
  const tabs = ['#\tName\tPaid\tPeople', '1\tRAJ KUMAR\t140\t2', '2\tPRIYA SELVAM\t70\t1', '3\tNEW PERSON SIX\t140\t2'].join('\n');
  for (const [label, txt] of [['markdown', md], ['tabs', tabs]]) {
    await seed(); await L.reload();
    r = await L.paste(txt); t = await L.totals();
    check('3b-' + label, `Table pasted as ${label}: 3 payments, $350, 5 people`, t.money === 350 && t.paidPeople === 5 && r.promised.rows.length === 3,
      `read ${r.promised.rows.map(x => `"${x.name}" $${x.amount}`).join(', ')}; admin now $${t.money}, ${t.paidPeople} people`);
  }

  // 4. Cash paid by hand ($140), then the e-transfer list shows only $70 for the same person (split payment).
  await seed(); await L.reload();
  let s = await L.state(); let g = s.guests.find(x => x.name === 'Mohan Das');
  await L.admin('guest', { tok: g.tok, set: { paid: true, amount: 140, method: 'cash', party: 2 } });
  r = await L.paste('MOHAN DAS $70');
  t = await L.totals();
  check('4', 'Cash $140 by hand + list $70 for the same person keeps $210 or keeps $140 and flags it', t.money === 210 || (t.money === 140 && /match/i.test(r.promised.full || '')),
    `admin now $${t.money}. Page said: ${r.promised.text}. Saved: ${r.saved}`);

  // 5. Second list with only NEW transfers (a person paid $70 more later).
  await seed(); await L.reload();
  await L.paste('PRIYA SELVAM $70');
  r = await L.paste('PRIYA SELVAM $70');
  t = await L.totals();
  check('5', 'A second $70 on a later list is added, or the page tells him to paste the full running list', t.money === 140 || /full list|whole list|every payment so far|running/i.test(await L.page().textContent('#t-guests')),
    `admin now $${t.money}. Saved: ${r.saved}`);

  // 6. Hand tick "Paid" with no amount and no price set.
  await seed(); await L.admin('settings', { fee: 0 }); await L.reload();
  s = await L.state(); g = s.guests[0];
  await L.admin('guest', { tok: g.tok, set: { paid: true } });
  t = await L.totals();
  check('6', 'Ticking Paid with no amount is flagged', false, `guest marked paid with $${t.money}; nothing on the page says the amount is missing (manual check of admin.html)`);

  // 7. Paid guest added from the list later registers on the party page with their mobile.
  await seed(); await L.reload();
  await L.paste('THARSHINI PARAM $140');
  await L.register('Tharshini Param', '6475550000');
  t = await L.totals(); s = await L.state();
  const tw = s.guests.filter(x => x.name.toLowerCase().includes('tharshini'));
  check('7', 'Same person from the list and from the page counted once', tw.length === 1,
    `${tw.length} guest records for her; people coming ${t.coming} (should be 2 for her)`);

  // 8. Price changed in Settings after payments are in.
  await seed(); await L.reload();
  await L.paste('RAJ KUMAR $140\nPRIYA SELVAM $70');
  await L.admin('settings', { fee: 35 }); await L.state();
  await L.admin('settings', { fee: 70 }); t = await L.totals();
  check('8', 'Changing the price and back leaves head counts as they were', t.paidPeople === 3,
    `paid people after 70→35→70: ${t.paidPeople} (was 3)`);

  // 9. Amount lowered by hand after the head count was raised.
  await seed(); await L.reload();
  await L.paste('RAJ KUMAR $140');
  s = await L.state(); g = s.guests.find(x => x.name === 'Raj Kumar');
  await L.admin('guest', { tok: g.tok, set: { amount: 70 } }); t = await L.totals();
  check('9', 'Correcting $140 down to $70 is reflected or flagged in the head count', t.paidPeople === 1,
    `paid people now ${t.paidPeople}; amount $${t.money}`);

  // 10. $100 payment at $70 a person.
  await seed(); await L.reload();
  r = await L.paste('RAJ KUMAR $100\nPRIYA SELVAM $105');
  t = await L.totals();
  const flag10 = /multiple/i.test(r.promised.full || '');
  check('10', 'Amounts that are not a multiple of the price are flagged', flag10,
    `$100 → ${r.promised.rows[0].people} person, $105 → ${r.promised.rows[1].people} people; no warning on the page`);

  // 11. Paid guest says "can't come" on their own link.
  await seed(); await L.reload();
  await L.paste('RAJ KUMAR $140');
  s = await L.state(); g = s.guests.find(x => x.name === 'Raj Kumar');
  await L.post('/api.php?a=rsvp', { t: g.tok, status: 'cant' });
  t = await L.totals();
  check('11', 'Paid guest who answers "can\'t come" is flagged (refund?)', false,
    `money $${t.money} still counted, people coming ${t.coming}; no refund flag anywhere`);

  // 12. Paid guest lowers their own head count on their link.
  await L.post('/api.php?a=rsvp', { t: g.tok, status: 'coming', party: 1 });
  const raw = JSON.parse(require('fs').readFileSync(L.DATA + '/db.json')).guests.find(x => x.tok === g.tok).party;
  t = await L.totals();
  check('12', 'Guest cannot drop below what they paid for', t.paidPeople === 2, `stored party after guest says 1: ${raw}; after admin opens: ${t.paidPeople}`);

  // 13. Remove a paid guest, then Put back.
  await seed(); await L.reload();
  await L.paste('RAJ KUMAR $140\nPRIYA SELVAM $70');
  s = await L.state(); g = s.guests.find(x => x.name === 'Raj Kumar');
  await L.admin('guest_remove', { tok: g.tok }); const tr = await L.totals();
  await L.admin('guest_restore', { tok: g.tok }); const tb = await L.totals();
  check('13', 'Remove + Put back restores money and people exactly', tb.money === 210 && tb.paidPeople === 3,
    `after remove $${tr.money} (the $140 leaves the total; removed list shows "Paid" but not the amount); after put back $${tb.money}, ${tb.paidPeople} people`);

  // 14. Old organiser list page (api.php?a=list) Remove button on guests who have no mobile.
  await seed(); await L.reload();
  await L.paste('NEW PERSON ONE $70\nNEW PERSON TWO $140');
  s = await L.state();
  const before = s.guests.filter(x => !x.phone).map(x => x.name);
  const fd = new URLSearchParams({ phone: '' });
  await fetch(`${L.BASE}/api.php?a=remove&org=${L.CODE}`, { method: 'POST', body: fd, redirect: 'manual' });
  s = await L.state(); t = await L.totals();
  const after = s.guests.filter(x => !x.phone).map(x => x.name);
  check('14', 'Old list page Remove on a no-mobile guest never deletes the wrong guest', after.length === before.length,
    `no-mobile guests before: ${before.join(', ')}; after tapping Remove on "NEW PERSON TWO": ${after.join(', ')}; removed list: ${s.removed.length}; money now $${t.money}`);

  // 15. Two admins paste the same list at the same moment.
  await seed(); await L.reload();
  const st = await L.state();
  const rows = ['Raj Kumar', 'Priya Selvam', 'Siva Kumar'].map(n => ({ name: n.toUpperCase(), amount: 70, tok: st.guests.find(x => x.name === n).tok, fix: true }));
  rows.push({ name: 'NEW PERSON THREE', amount: 140, tok: '', fix: true });
  const both0 = await Promise.all([L.admin('pay_import', { price: 70, rows }), L.admin('pay_import', { price: 70, rows })]);
  const both = both0.map(b => b.skipped ? b : { updated: 0, added: 0, skipped: [], refused: b.error });
  if (both0.some(b => b.error === 'reload')) console.log('     (v3 page protocol: run TEST_SCRIPT=t15.js for the two-admin test)');
  t = await L.totals();
  if (both0.some(b => b.error === 'reload')) console.log('SKIP 15 (see t15.js below)'); else check('15', 'Two admins saving the same list at once does not double', t.money === 350,
    `admin now $${t.money} (list $350); answers: ${both.map(b => `${b.updated} updated/${b.added} added/${b.skipped.length} skipped`).join(' and ')}`);

  // 16. Two admins: one ticks a hand payment while the other saves a list (stale screen).
  await seed(); await L.reload();
  s = await L.state(); g = s.guests.find(x => x.name === 'Anitha Ravi');
  await L.page().evaluate(() => __T.load());
  await L.admin('guest', { tok: g.tok, set: { paid: true, amount: 140, method: 'cash', party: 2 } }); // helper on another phone
  r = await L.paste('ANITHA RAVI $70');
  t = await L.totals();
  check('16', 'A cash payment ticked on another phone is not overwritten by a list', t.money === 210 || (t.money === 140 && /match|changed|Check/i.test((r.promised.full || '') + (r.saved || ''))),
    `admin now $${t.money}; page said: ${r.promised.text}; saved: ${r.saved}`);

  // 17. Budget remove leaves a trace.
  await seed();
  await L.admin('budget_add', { item: 'Hall', amount: 1500, paid_by: 'Someone' });
  s = await L.state(); await L.admin('budget_remove', { id: s.budget[0].id });
  const log = require('fs').readFileSync(L.DATA + '/changes.log', 'utf8');
  check('17', 'Budget add/remove is logged', /budget|Hall/i.test(log), `change log mentions budget: ${/budget|Hall/i.test(log)}`);

  await L.close();
  require('fs').writeFileSync((process.env.AUDIT_SITE || '/tmp/money-audit/site') + '/../results.json', JSON.stringify(out, null, 1));
})().catch(e => { console.error(e); L.close(); process.exit(1); });
