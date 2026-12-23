// Video „Závada“: snímky obrazovek ze skutečného průchodu webem.
//
//   node tools/video/snimky-zavada.js <složka>
//
// Obyvatel nahlásí závadu z telefonu, výbor o ní dostane e-mail a jedním tlačítkem ji označí za vyřešenou,
// obyvatel vidí výsledek na webu domu.
// Každé tvrzení videa se tu zároveň ověřuje; když kontrola selže, skript skončí chybou a video se nesestaví.
const fs = require('fs');
const os = require('os');
const path = require('path');
const withWeb = require('./web');

const OUT = path.resolve(process.argv[2] || path.join(os.tmpdir(), 'svj-video-zavada'));
const TEXT = 'Nesvítí světlo u vchodu B. Zářivka nad dveřmi bliká od pondělí a večer je tam tma.';

withWeb(OUT, async ({ admin, owner, who, T, MAIL, sql, check, facts, snap, unstick, text }) => {
  const mailLen = () => (fs.existsSync(MAIL) ? fs.readFileSync(MAIL, 'utf8').length : 0);
  const mailsSince = (n) => fs.readFileSync(MAIL, 'utf8').slice(n);
  // 1) Obyvatel v telefonu: popíše závadu a odešle.
  await owner.goto(T + '/zavady'); await unstick(owner);
  const dum = owner.locator('#nova input[name=kde][value=dum]');
  if (await dum.count()) await dum.check();
  await owner.fill('#nova [name=body]', TEXT);
  await owner.locator('#nova').scrollIntoViewIfNeeded(); await owner.evaluate(() => window.scrollBy(0, -90));
  await snap(owner, 'mobil-formular.png');
  const m0 = mailLen();
  await Promise.all([owner.waitForNavigation(), owner.click('#nova button[type=submit]')]);
  const id = sql('SELECT MAX(id) FROM tickets');
  check(sql(`SELECT body FROM tickets WHERE id = ${id}`).includes('Nesvítí světlo u vchodu B'), 'hlášení je uložené');
  const toAdmin = mailsSince(m0);
  check(toAdmin.includes('To: ' + who.admin) || new RegExp('To: .*' + who.admin.replace(/[.]/g, '\\.')).test(toAdmin), 'správci webu přišel e-mail o novém hlášení');
  await owner.goto(T + '/zavady'); await unstick(owner);
  const st1 = await text(owner, '.fault-open');
  check(st1.includes('Nesvítí světlo') && st1.includes('Nová'), 'obyvatel vidí své hlášení ve stavu Nová: ' + st1.slice(0, 200));
  // 2) Výbor: hlášení je nahoře v seznamu, jedno tlačítko ho uzavře.
  await admin.goto(T + '/admin/zavady'); await unstick(admin);
  const card = admin.locator('#z' + id);
  const ct = await card.innerText();
  check(ct.includes('Nesvítí světlo') && ct.includes('Nová') && ct.includes('Vyřešeno'), 'výbor vidí nové hlášení s tlačítkem Vyřešeno: ' + ct.slice(0, 200));
  await card.evaluate((el) => el.querySelectorAll('details').forEach((d) => { d.open = false; }));
  await card.scrollIntoViewIfNeeded();
  await snap(card, 'sprava-nova.png');
  // Kam ve videu klepne kroužek: střed tlačítka Vyřešeno uvnitř karty (v násobcích šířky a výšky karty).
  const cb = await card.boundingBox(); const bb = await card.locator('form.ticket-done button').boundingBox();
  facts.tap = { x: +((bb.x + bb.width / 2 - cb.x) / cb.width).toFixed(4), y: +((bb.y + bb.height / 2 - cb.y) / cb.height).toFixed(4), ratio: +(cb.height / cb.width).toFixed(4) };
  const m1 = mailLen();
  await Promise.all([admin.waitForNavigation(), card.locator('form.ticket-done button').click()]);
  check(sql(`SELECT status FROM tickets WHERE id = ${id}`) === 'done', 'jedno klepnutí označilo závadu za vyřešenou');
  // Změna stavu se obyvateli neposílá e-mailem (jen upozornění do telefonu, má-li ho zapnuté) – video proto tvrdí jen to,
  // že výsledek vidí na webu. E-mail odchází, když mu výbor napíše zprávu.
  check(!new RegExp('To: .*' + who.owner.replace(/[.]/g, '\\.')).test(mailsSince(m1)), 'tlačítko Vyřešeno samo e-mail obyvateli neposílá (kdyby začalo, doplňte to do videa)');
  await admin.goto(T + '/admin/zavady?f=all').catch(() => {}); await unstick(admin);
  const done = admin.locator('#z' + id);
  if (!(await done.count())) { await admin.click('main a:has-text("Všechna")'); await unstick(admin); }
  check((await admin.locator('#z' + id).innerText()).includes('Vyřešeno'), 'v seznamu všech hlášení je závada vyřešená');
  await admin.locator('#z' + id).evaluate((el) => el.querySelectorAll('details').forEach((d) => { d.open = false; }));
  await admin.evaluate(() => document.querySelectorAll('[data-flash]').forEach((el) => { el.style.display = 'none'; }));
  await snap(admin.locator('#z' + id), 'sprava-vyreseno.png');
  // 3) Obyvatel: vidí, jak to dopadlo.
  await owner.goto(T + '/zavady'); await unstick(owner);
  const st2 = await text(owner, 'main');
  check(/Nesvítí světlo[^]*Vyřešeno/.test(st2), 'obyvatel vidí, že je závada vyřešená: ' + st2.slice(0, 300));
  const mine = owner.locator('.ticket-list article').filter({ hasText: 'Nesvítí světlo u vchodu B' }).first();
  await mine.scrollIntoViewIfNeeded(); await owner.evaluate(() => window.scrollBy(0, -160));
  await snap(owner, 'mobil-vyreseno.png');
});
