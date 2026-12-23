// Video „Založení webu“: snímky obrazovek ze skutečného průchodu webem.
//
//   node tools/video/snimky-zalozeni.js <složka>
//
// Návštěvník na úvodní stránce napíše ulici a obec, web najde společenství v rejstříku, ukáže náhled s výborem,
// návštěvník vyplní e-mail a heslo a má hotový web domu. Veřejný rejstřík (ARES) tu zastupuje zkušební služba
// se stejným tvarem odpovědí a se smyšleným domem a smyšlenými jmény – skutečný rejstřík se nevolá.
// Každé tvrzení videa se tu zároveň ověřuje; když kontrola selže, skript skončí chybou a video se nesestaví.
const fs = require('fs');
const os = require('os');
const path = require('path');
const http = require('http');
const withWeb = require('./web');

const OUT = path.resolve(process.argv[2] || path.join(os.tmpdir(), 'svj-video-zalozeni'));
const DEBUG = process.env.PRUZKUM === '1';
// Smyšlený dům (IČO s platnou kontrolní číslicí, ale nikomu nepatří).
const HOUSE = { ico: '12345679', obchodniJmeno: 'Společenství vlastníků jednotek Lipová 8, Brno', pravniForma: '145', datumVzniku: '2009-03-12',
  sidlo: { textovaAdresa: 'Lipová 240/8, Pisárky, 60300 Brno' } };
const person = (jmeno, prijmeni, funkce) => ({ fyzickaOsoba: { jmeno, prijmeni }, nazevAngazma: 'člen statutárního orgánu', clenstvi: { funkce: { nazev: funkce, vznikFunkce: '2024-05-20' } }, datumZapisu: '2024-06-03' });
const VR = { icoId: HOUSE.ico, zaznamy: [{ primarniZaznam: true, ico: HOUSE.ico, obchodniJmeno: [{ hodnota: HOUSE.obchodniJmeno }], stavSubjektu: 'AKTIVNI',
  statutarniOrgany: [{ nazevOrganu: 'Výbor', zpusobJednani: [{ hodnota: 'Za společenství jedná předseda výboru společně s dalším členem výboru.' }],
    clenoveOrganu: [person('Hana', 'Dvořáková', 'předseda výboru'), person('Milan', 'Kratochvíl', 'místopředseda výboru'), person('Tereza', 'Malá', 'člen výboru')] }] }] };

withWeb(OUT, async ({ b, T, BASE, STORE, MAIL, check, facts, snap, unstick, text }) => {
  const port = 8990 + Math.floor(Math.random() * 100);
  const fake = http.createServer((req, res) => { let body = ''; req.on('data', (d) => { body += d; }); req.on('end', () => {
    const json = (o) => { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(o)); };
    if (req.url === '/ekonomicke-subjekty/vyhledat') return json({ pocetCelkem: 1, ekonomickeSubjekty: [HOUSE] });
    if (req.url === '/ekonomicke-subjekty/' + HOUSE.ico) return json(HOUSE);
    if (req.url === '/ekonomicke-subjekty-vr/' + HOUSE.ico) return json(VR);
    res.writeHead(404, { 'Content-Type': 'application/json' }); res.end('{}');
  }); }).listen(port, '127.0.0.1');
  try {
    fs.writeFileSync(path.join(STORE, 'config.php'), `<?php\nreturn ['platform' => ['domain' => 'spolecnyweb.cz'], 'ares' => ['base_url' => 'http://127.0.0.1:${port}']];\n`);
    const php = require('child_process').execFileSync;
    php('php', ['-r', 'chdir(getenv("R")); require "app/lib.php"; pset_save("signup_open", "1");'], { env: { ...process.env, SVJ_STORAGE: STORE, R: path.resolve(__dirname, '../..') } });
    const v = await (await b.newContext({ viewport: { width: 1180, height: 820 }, deviceScaleFactor: 2, locale: 'cs-CZ', colorScheme: 'light' })).newPage(); v.setDefaultTimeout(10000);
    await v.goto(BASE + '/vzhled/bez-ozdob').catch(() => {}); await v.goto(BASE + '/');
    // 1) Úvodní stránka: ulice a obec → náhled webu s výborem z rejstříku.
    await v.fill('[data-try-q]', 'Lipová Brno'); await unstick(v);
    await snap(v.locator('.uv-try'), 'hledani.png');
    await v.click('[data-try-go]');
    await v.waitForSelector('[data-try-preview]:not([hidden]) [data-try-signup]');
    const pv = await v.locator('[data-try-preview]').innerText();
    check(pv.includes('SVJ Lipová 8, Brno') && pv.includes('Hana Dvořáková') && pv.includes('předseda výboru') && pv.includes('lipova-8-brno.'), 'náhled s názvem, adresou webu a výborem z rejstříku: ' + pv.slice(0, 300));
    check((await text(v, '[data-try-status]').catch(() => '')).length >= 0 && !(await v.locator('[data-try-results]:not([hidden]) li').count()), 'jediný nalezený dům se rovnou ukáže');
    await v.locator('[data-try-preview]').scrollIntoViewIfNeeded(); await snap(v.locator('[data-try-preview] .uv-win'), 'nahled.png');
    facts.name = 'SVJ Lipová 8, Brno'; facts.web = (await v.textContent('[data-try-web]')).trim(); facts.officers = await v.locator('[data-try-officers] li').count();
    check(facts.officers === 3, 'tři členové výboru z rejstříku');
    // 2) Registrace: dům je předvyplněný, zbývá jméno, e-mail a heslo.
    const t0 = Date.now();
    await Promise.all([v.waitForNavigation(), v.click('[data-try-signup]')]);
    const rt = await text(v, 'main');
    check(v.url().includes('/registrace') && rt.includes('SVJ Lipová 8, Brno') && rt.includes('IČO 12345679') && rt.includes('edici Zdarma'), 'registrace má dům předvyplněný a běží v edici Zdarma: ' + rt.slice(0, 200));
    check((await v.inputValue('[name=slug]')) === 'lipova-8-brno', 'adresa webu navržená podle názvu');
    await v.click('main button:has-text("Hana Dvořáková")');
    check((await v.inputValue('[name=person]')).includes('Hana Dvořáková'), 'klepnutí na člena výboru doplní jméno');
    await v.fill('[name=email]', 'hana.dvorakova@example.cz'); await v.fill('[name=password]', 'Lipova-osm-2027'); await v.check('[name=agree]');
    await unstick(v);
    // Do videa jen pole formuláře (bez druhé cesty „připravte za mě“ a bez dotazníku pod ním).
    await v.evaluate(() => { const f = document.querySelector('main form:has([name=password])'); f.querySelectorAll('button[value=priprava]').forEach((x) => { const box = x.closest('div, section, fieldset') || x; if (box !== f) box.style.display = 'none'; }); });
    check(await v.locator('main button[name=mode][value=sam]').isVisible(), 'tlačítko Založit web hned je vidět');
    await snap(v.locator('main form:has([name=password])'), 'ucet.png');
    await Promise.all([v.waitForNavigation({ timeout: 60000 }), v.click('main button[name=mode][value=sam]')]);
    await v.waitForLoadState();
    facts.seconds = Math.round((Date.now() - t0) / 1000);
    const ht = await text(v, 'main');
    check(v.url().endsWith('/registrace/hotovo') && ht.includes('Web je založen') && ht.includes('lipova-8-brno.spolecnyweb.cz') && ht.includes('zdarma bez časového omezení'), 'web je založen: ' + ht.slice(0, 200));
    check(facts.seconds <= 60, 'založení trvalo do minuty: ' + facts.seconds + ' s');
    await unstick(v); await snap(v.locator('main'), 'hotovo.png');
    // E-mail s potvrzením: bez něj web vidí jen zakladatel.
    const mail = fs.readFileSync(MAIL, 'utf8');
    const decoded = mail.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (m, h) => String.fromCharCode(parseInt(h, 16)));
    const link = (decoded.match(/https:\/\/lipova-8-brno\.spolecnyweb\.cz\/overit-email\/[A-Za-z0-9_-]+/) || [])[0];
    check(!!link, 'zakladateli přišel e-mail s potvrzovacím odkazem');
    // Do administrace tlačítkem ze stránky (přihlásí zakladatele), potom potvrzení e-mailu odkazem z pošty.
    await Promise.all([v.waitForNavigation(), v.click('main a:has-text("Otevřít administraci")')]); await v.waitForLoadState();
    if (link) { await v.goto(link); if (DEBUG) console.log('POTVRZENÍ', v.url(), (await text(v, 'body')).slice(0, 300)); }
    await v.goto('https://lipova-8-brno.spolecnyweb.cz/admin'); await v.waitForLoadState();
    if (DEBUG) { console.log('ADMIN', v.url(), (await text(v, 'main')).slice(0, 900)); }
    const at = await text(v, 'body');
    check(v.url().includes('/admin') && at.includes('Lipová 8'), 'zakladatel je přihlášený v administraci svého domu: ' + v.url());
    await unstick(v); await snap(v, 'administrace.png');
    // 3) Veřejný web domu v telefonu.
    const ph = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, locale: 'cs-CZ', isMobile: true, hasTouch: true, colorScheme: 'light' })).newPage();
    await ph.goto('https://lipova-8-brno.spolecnyweb.cz/vzhled/bez-ozdob').catch(() => {}); await ph.goto('https://lipova-8-brno.spolecnyweb.cz/');
    const pt = await text(ph, 'body');
    check(pt.includes('Lipová 8') && !pt.includes('Web se připravuje'), 'veřejný web domu běží: ' + pt.slice(0, 200));
    if (DEBUG) console.log('TELEFON', pt.slice(0, 600));
    await unstick(ph); await snap(ph, 'mobil-web.png');
  } finally { fake.close(); }
});
