// Video „Měsíční informace o spotřebě“: snímky obrazovek ze skutečného průchodu webem.
//
//   node tools/video/snimky-spotreba.js <složka>
//
// Správce nahraje soubor od odečtové firmy, web ho zkontroluje a uloží, obyvatelům odejde upozornění,
// obyvatel vidí svou spotřebu po měsících a výbor má doklad, komu a kdy informace odešla.
// Každé tvrzení videa se tu zároveň ověřuje; když kontrola selže, skript skončí chybou a video se nesestaví.
const fs = require('fs');
const os = require('os');
const path = require('path');
const withWeb = require('./web');

const OUT = path.resolve(process.argv[2] || path.join(os.tmpdir(), 'svj-video-spotreba'));

withWeb(OUT, async ({ admin, owner, who, T, STORE, MAIL, sql, rows, check, facts, snap, unstick, text }) => {
  const units = rows("SELECT id, entrance || '/' || number FROM units ORDER BY id");
  check(units.length >= 8, 'ukázkový dům má jednotky: ' + units.length);
  const endOf = (back) => { const d = new Date(); const x = new Date(d.getFullYear(), d.getMonth() - back + 1, 0); return `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`; };
  // Stavy teplé vody a indikátorů topení: každá jednotka trochu jiná, v topné sezoně indikátory rostou rychleji.
  const TV = [0, 1.15, 1.05, .92, .8, .7, .85, 1, 1.1], ITN = [0, 150, 120, 20, 5, 5, 10, 60, 110];   // podle měsíce zpět: 1 = minulý měsíc
  const upTo = (m, f) => [8, 7, 6, 5, 4, 3, 2, 1].filter((x) => x >= m).reduce((sum, x) => sum + f(x), 0);
  const csv = (months) => 'jednotka;číslo měřidla;druh;stav;datum odečtu\n' + months.flatMap((m) => units.flatMap(([id, name], i) => {
    const tv = (20 + i * 1.7 + upTo(m, (x) => TV[x] * (1.7 + (i % 4) * .3))).toFixed(2).replace('.', ',');
    const itn = Math.round(900 + i * 37 + upTo(m, (x) => ITN[x] * (1 + (i % 3) * .12)));
    return [`${name};TV-${1000 + Number(id)};teplá voda;${tv};${endOf(m)}`, `${name};ITN-${5000 + Number(id)};indikátor;${itn};${endOf(m)}`];
  })).join('\n') + '\n';
  const upload = async (file) => { await admin.goto(T + '/admin/odecty/dalkove'); await admin.setInputFiles('#import input[type=file]', file); await admin.click('#import form:has([type=file]) button'); await admin.waitForLoadState(); };

  // Dřívější měsíce (nejsou ve videu): ať má obyvatel graf spotřeby za půl roku.
  const old = path.join(STORE, 'starsi.csv'); fs.writeFileSync(old, csv([8, 7, 6, 5, 4, 3, 2]));
  await upload(old); await admin.click('#import form:has([name=do][value=save]) button'); await admin.waitForLoadState();
  check(Number(sql('SELECT COUNT(*) FROM readings')) >= units.length * 14, 'starší stavy uložené: ' + sql('SELECT COUNT(*) FROM readings'));

  // 1) Soubor od odečtové firmy za minulý měsíc: kontrola a uložení.
  await admin.goto(T + '/admin/odecty/dalkove'); await unstick(admin);
  const before = await text(admin, 'main section.card');
  check(before.includes(`0 z ${units.length}`), 'před nahráním nemá data za minulý měsíc nikdo: ' + before.slice(0, 160));
  await admin.locator('#import').scrollIntoViewIfNeeded(); await snap(admin.locator('#import'), 'nahrat-1.png');
  const last = path.join(STORE, 'odecty.csv'); fs.writeFileSync(last, csv([1]));
  await upload(last); await unstick(admin);
  const pv = await text(admin, '#import');
  facts.rows = units.length * 2;
  check(pv.includes(`V souboru je ${facts.rows} řádků`) && pv.includes(`${facts.rows} v pořádku`) && !pv.includes('s chybou'), 'web soubor zkontroloval řádek po řádku: ' + pv.slice(0, 300));
  await snap(admin.locator('#import'), 'nahrat-2.png');
  await admin.click('#import form:has([name=do][value=save]) button'); await admin.waitForLoadState(); await unstick(admin);
  const after = await text(admin, 'main section.card');
  check(after.includes(`${units.length} z ${units.length}`), 'po uložení mají data všechny jednotky: ' + after.slice(0, 160));
  facts.units = units.length;
  facts.month = (await admin.textContent('main section.card h2')).replace('Stav za', '').trim();
  await snap(admin.locator('main section.card').first(), 'stav.png');

  // 2) Upozornění obyvatelům.
  const mailBefore = fs.existsSync(MAIL) ? fs.readFileSync(MAIL, 'utf8').length : 0;
  await admin.$eval('#upozorneni details', (d) => { d.open = true; });
  await admin.click('#upozorneni form:has([name=do][value=notice]) button'); await admin.waitForLoadState(); await unstick(admin);
  const up = await text(admin, '#upozorneni');
  const m = (await admin.textContent('#upozorneni table tbody tr td:nth-child(2)')).match(/(\d+) e-mailů/);
  check(!!m && Number(m[1]) >= 1 && up.includes('doklad o doručení'), 'upozornění odesláno a je k němu doklad: ' + up.slice(-200));
  facts.mails = m ? Number(m[1]) : 0;
  const sent = fs.readFileSync(MAIL, 'utf8').slice(mailBefore);
  check(sent.includes(who.owner), 'e-mail s upozorněním odešel i vlastníkovi z videa');
  await admin.evaluate(() => document.querySelectorAll('[data-flash]').forEach((el) => { el.style.display = 'none'; }));
  await snap(admin.locator('#upozorneni table'), 'odeslano.png');

  // 3) Obyvatel: spotřeba po měsících v telefonu.
  await owner.goto(T + '/odecty'); await unstick(owner);
  const ot = await text(owner, '.meter-monthly');
  check(ot.includes('Spotřeba po měsících') || /Za posledních 6 měsíců celkem/.test(ot), 'obyvatel vidí spotřebu po měsících: ' + ot.slice(0, 200));
  check(await owner.locator('.meter-monthly svg.meter-chart').count() >= 1, 'obyvatel vidí graf spotřeby');
  await owner.locator('.meter-monthly').scrollIntoViewIfNeeded(); await owner.evaluate(() => window.scrollBy(0, -70));
  await snap(owner, 'mobil-spotreba.png');

  // 4) Doklad o doručení: komu a kdy, a kdo si informaci otevřel.
  const ym = await admin.getAttribute('#upozorneni table a[href*="/protokol/"]', 'href');
  await admin.goto(ym.startsWith('http') ? ym : T + ym); await unstick(admin);
  const pr = await text(admin, 'main');
  const pm = pr.match(/(\d+) z (\d+) jednotek s daty/);
  check(!!pm && Number(pm[1]) >= 1 && Number(pm[2]) === units.length, 'doklad: jednotky s daty a u kolika je doložené upozornění (bez účtu s e-mailem doklad není): ' + pr.slice(0, 400));
  check(/Informaci otevřel/.test(pr) && new RegExp(who.owner.replace(/[.]/g, '\\.')).test(pr), 'doklad uvádí příjemce a kdo informaci otevřel');
  const opened = await admin.evaluate(() => [...document.querySelectorAll('.print-table tbody tr')].filter((tr) => tr.cells.length === 4 && tr.cells[3].textContent.trim() !== '–').length);
  check(opened >= 1, 'u vlastníka z videa je zapsáno, kdy informaci otevřel');
  facts.proof = pm ? `${pm[1]} z ${pm[2]}` : '';
  // E-maily ukázkových obyvatel do videa nepatří (jména stačí) a tabulka jen prvních pár řádků.
  await admin.evaluate(() => { document.querySelectorAll('.print-table small.muted, .no-print').forEach((x) => x.remove()); [...document.querySelectorAll('.print-table tbody tr')].slice(7).forEach((x) => x.remove()); document.querySelectorAll('.print-doc > .hint').forEach((x) => x.remove()); });
  await snap(admin.locator('.print-doc'), 'doklad.png');
});
