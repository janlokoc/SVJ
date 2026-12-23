// Video „Shromáždění“ (úvodní stránka služby): snímky obrazovek ze skutečného průchodu webem.
//
//   node tools/video/snimky.js <složka>
//
// Stejně jako tools/napoveda/overit.js spustí web nad dočasnou složkou (SVJ_STORAGE – skutečná data se nepoužijí),
// založí ukázkové společenství, projde shromáždění od svolání po zápis a do <složky> uloží snímky pro video
// a fakta.json s čísly, která video ukazuje. Každé tvrzení komentáře se tu zároveň ověřuje; když kontrola selže,
// skript skončí chybou a video se nesestaví.
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const http = require('http');
const https = require('https');

const ROOT = path.resolve(__dirname, '../..');
const OUT = path.resolve(process.argv[2] || path.join(os.tmpdir(), 'svj-video'));
fs.mkdirSync(OUT, { recursive: true });
const PORT = 8790 + Math.floor(Math.random() * 100);
const STORE = fs.mkdtempSync(path.join(os.tmpdir(), 'svj-video-'));
const DOMAIN = 'spolecnyweb.cz';
const TLS_PORT = PORT + 100;
const BASE = `https://${DOMAIN}`;
const T = `https://dum.${DOMAIN}`;
const LAUNCH = { args: [`--host-resolver-rules=MAP ${DOMAIN} 127.0.0.1:${TLS_PORT}, MAP *.${DOMAIN} 127.0.0.1:${TLS_PORT}, MAP * ~NOTFOUND, EXCLUDE localhost, EXCLUDE 127.0.0.1`, '--ignore-certificate-errors', '--proxy-server=direct://'] };
const env = { ...process.env, SVJ_STORAGE: STORE };
const sql = (q) => execFileSync('php', ['-r', '$f = glob(getenv("SVJ_STORAGE") . "/tenants/dum/*.sqlite")[0]; $p = new PDO("sqlite:$f"); echo $p->query(getenv("Q"))->fetchColumn();'], { env: { ...env, Q: q } }).toString().trim();
const run = (q) => execFileSync('php', ['-r', '$f = glob(getenv("SVJ_STORAGE") . "/tenants/dum/*.sqlite")[0]; $p = new PDO("sqlite:$f"); $p->exec(getenv("Q"));'], { env: { ...env, Q: q } });
const failures = [];
const check = (ok, what) => { if (!ok) failures.push(what); };
const facts = {};
// Snímek bez plovoucích prvků (záhlaví, pruh bez připojení), ať nepřekrývají obsah.
const unstick = (page) => page.evaluate(() => document.querySelectorAll('body *').forEach((el) => { const p = getComputedStyle(el).position; if ((p === 'sticky' || p === 'fixed') && !el.closest(innerWidth <= 1000 ? '.presence-bar, .app-bar, .app-sheet, .site-header' : '.presence-bar, .app-sheet')) el.style.position = 'static'; }));
const snap = (page, file, opts = {}) => page.screenshot({ path: path.join(OUT, file), ...opts });

(async () => {
  fs.writeFileSync(path.join(STORE, 'config.php'), `<?php\nreturn ['platform' => ['domain' => '${DOMAIN}']];\n`);
  fs.writeFileSync(path.join(STORE, 'mail.sh'), `#!/bin/sh\ncat >> '${path.join(STORE, 'mail.log')}'\n`, { mode: 0o755 });
  const server = spawn('php', ['-d', 'opcache.enable=0', '-d', `sendmail_path=${path.join(STORE, 'mail.sh')}`, '-S', `127.0.0.1:${PORT}`, 'index.php'], { cwd: ROOT, env, stdio: 'ignore' });
  execFileSync('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', `/CN=${DOMAIN}`, '-addext', `subjectAltName=DNS:${DOMAIN},DNS:*.${DOMAIN}`,
    '-keyout', path.join(STORE, 'tls.key'), '-out', path.join(STORE, 'tls.crt')], { stdio: 'ignore' });
  const tls = https.createServer({ key: fs.readFileSync(path.join(STORE, 'tls.key')), cert: fs.readFileSync(path.join(STORE, 'tls.crt')) }, (req, res) => {
    const up = http.request({ host: '127.0.0.1', port: PORT, path: req.url, method: req.method, headers: { ...req.headers, 'x-forwarded-proto': 'https' } }, (r) => { res.writeHead(r.statusCode, r.headers); r.pipe(res); });
    up.on('error', () => { res.writeHead(502); res.end(); }); req.pipe(up);
  }).listen(TLS_PORT, '127.0.0.1');
  const b = await chromium.launch(LAUNCH);
  // Uvítání po přihlášení (.uvitani) by na snímcích zakrylo stránku; ve videích se nepoužívá.
  { const nove = b.newContext.bind(b); b.newContext = async (o) => { const c = await nove(o); await c.addInitScript(() => document.addEventListener('DOMContentLoaded', () => { if (!window.name.includes('s-uvitanim')) document.querySelector('.uvitani')?.remove(); })); return c; }; }
  try {
    for (let i = 0; i < 50; i++) { try { await new Promise((ok, ko) => http.get(`http://127.0.0.1:${PORT}/`, (r) => { r.resume(); ok(); }).on('error', ko)); break; } catch (e) { await new Promise((r) => setTimeout(r, 100)); } }
    const s = await b.newPage(); await s.goto(BASE + '/sprava');
    const code = fs.readFileSync(path.join(STORE, fs.readdirSync(STORE).find((f) => f.startsWith('instalacni-kod-platformy-'))), 'utf8').trim();
    await s.fill('#p-code', code); await s.fill('[name=name]', 'Provozovatel'); await s.fill('[name=email]', 'provoz@example.cz'); await s.fill('[name=password]', 'Konzole-video-2027'); await Promise.all([s.waitForNavigation(), s.click('.form button[type=submit]')]);
    const who = JSON.parse(execFileSync('php', [path.join(ROOT, 'tools/napoveda/priprava.php')], { env, cwd: ROOT }).toString());
    const login = async (page, email) => { await page.goto(T + '/prihlaseni'); await page.fill('[name=email]', email); await page.fill('[name=password]', who.password); await page.click('main form:has([name=password]) button[type=submit]'); await page.waitForLoadState(); };
    // Správce na tabletu na šířku, vlastník v telefonu.
    const admin = await (await b.newContext({ viewport: { width: 1180, height: 820 }, deviceScaleFactor: 2, locale: 'cs-CZ' })).newPage(); admin.on('dialog', (d) => d.accept()); admin.setDefaultTimeout(10000);
    const owner = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, locale: 'cs-CZ', isMobile: true, hasTouch: true })).newPage(); owner.setDefaultTimeout(10000);
    await login(admin, who.admin); await login(owner, who.owner);
    const text = async (page, sel = 'main') => (await page.textContent(sel)).replace(/\s+/g, ' ');

    // Svolání: shromáždění s programem (dnes – hlasování mobilem jde jen v den konání).
    const today = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
    await admin.goto(T + '/admin/shromazdeni');
    await admin.click('header a:has-text("Jen zapsat termín")');   // „Svolat shromáždění“ vede do průvodce po krocích; tady stačí termín s programem
    check(admin.url().includes('/admin/terminy/novy?druh=shromazdeni'), 'Jen zapsat termín otevře formulář shromáždění: ' + admin.url());
    await admin.fill('[name=title]', 'Řádné shromáždění vlastníků'); await admin.fill('[name=event_date]', today); await admin.fill('[name=event_time]', '18:00'); await admin.fill('[name=place]', 'Kočárkárna');
    await admin.fill('[name=program]', '- Zahájení shromáždění\n- Schválení účetní závěrky za rok 2026\n- Výměna oken ve společných prostorách\n- Ukončení shromáždění');
    await admin.click('main form button[type=submit]');
    const evId = sql("SELECT MAX(id) FROM events WHERE title = 'Řádné shromáždění vlastníků'");
    check(!!evId, 'shromáždění uloženo');
    await admin.goto(T + `/admin/shromazdeni/${evId}/program`);   // v den konání je příprava sbalená
    const points = admin.locator('fieldset.assembly-point');
    for (let i = 0; i < await points.count(); i++) await points.nth(i).locator('input[name^=vote]').uncheck();   // ve videu se hlasuje jen o oknech
    const okna = points.nth(2);
    await okna.locator('input[name^=vote]').check();
    await okna.locator('input[name^=motion]').fill('Shromáždění schvaluje výměnu oken ve společných prostorách za 480 000 Kč z fondu oprav.');
    await admin.click('main form.assembly-program button[type=submit]');

    // Prezence: kdo přijde, jedním klepnutím (stop-motion snímky po každém klepnutí).
    const ownerUnit = sql(`SELECT uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.email = '${who.owner}' LIMIT 1`);
    await admin.goto(T + `/admin/shromazdeni/${evId}`);
    await admin.goto(T + (await admin.getAttribute('#na-miste a:has-text("Prezence a hlasování")', 'href')));
    await unstick(admin);
    const rows = await admin.$$('.presence-row');
    const ids = [];
    for (const r of rows) ids.push(await r.getAttribute('id'));
    const want = Math.ceil(ids.length * 0.75);
    const order = ['j' + ownerUnit, ...ids.filter((x) => x !== 'j' + ownerUnit)].slice(0, want);
    await admin.evaluate(() => window.scrollTo(0, 0));
    await snap(admin, 'prezence-00.png');
    let n = 0;
    const percents = [(await admin.textContent('[data-p=percent]')).trim()];
    for (const id of order) {
      await admin.click(`#${id} input[name=mode][value=self] + span`);
      await admin.waitForFunction((x) => document.querySelector('#' + x + ' .presence-state').textContent === 'uloženo', id);
      if (id === 'j' + ownerUnit) {
        await admin.evaluate((x) => { document.querySelector('#' + x + ' .presence-state').textContent = ''; }, id);
        await admin.check(`#${id} .presence-phone input`);
        await admin.waitForFunction((x) => document.querySelector('#' + x + ' .presence-state').textContent === 'uloženo', id);
      }
      n++;
      if (n <= 6 || n === order.length) {
        await admin.evaluate(() => window.scrollTo(0, 0)); await snap(admin, `prezence-${String(n).padStart(2, '0')}.png`);
        percents.push((await admin.textContent('[data-p=percent]')).trim());   // číslo ve videu = číslo na snímku
      }
    }
    facts.presenceFrames = fs.readdirSync(OUT).filter((f) => /^prezence-\d+\.png$/.test(f)).sort();
    facts.percent = (await admin.textContent('[data-p=percent]')).trim();
    facts.presencePercents = percents;
    const verdictP = await admin.textContent('[data-p=verdict]');
    check(verdictP.includes('je usnášeníschopné'), 'prezence: usnášeníschopné (' + verdictP + ')');
    facts.quorum = verdictP.replace(/\s+/g, ' ').trim();
    await admin.locator('.presence-bar').screenshot({ path: path.join(OUT, 'prezence-soucet.png') });

    // Hlasování: návrh z programu, na mobily a kartami.
    await admin.click('.motion-program button'); await admin.waitForURL('**#navrhy');
    const titles = await admin.locator('.motion').allTextContents();
    const idx = titles.findIndex((t) => t.includes('výměnu oken'));
    let card = admin.locator('.motion').nth(Math.max(0, idx));
    check((await card.textContent()).includes('výměnu oken'), 'návrh o výměně oken');
    await card.locator('.assembly-phone button[name=seconds][value="120"]').click(); await admin.waitForURL('**#m*');
    await owner.goto(T + `/shromazdeni/${evId}`);
    const ot = await text(owner);
    check(ot.includes('Hlasujete v sále mobilem'), 'vlastník vidí výzvu k hlasování mobilem: ' + ot.slice(0, 500));
    await owner.click('a:has-text("Otevřít hlasování")');
    await unstick(owner);
    await owner.locator('.hybrid-motion').first().scrollIntoViewIfNeeded();
    await owner.evaluate(() => window.scrollBy(0, -80));
    await snap(owner, 'mobil-hlasovani.png');
    // Kam ve videu klepne kroužek: střed tlačítka „Pro“ na právě pořízeném snímku, v násobcích šířky obrazovky telefonu.
    const pro = await owner.locator('.hybrid-motion button[value=yes]').first().boundingBox();
    facts.tap = { x: +((pro.x + pro.width / 2) / 390).toFixed(4), y: +((pro.y + pro.height / 2) / 390).toFixed(4) };
    check(facts.tap.x > 0 && facts.tap.x < 1 && facts.tap.y > 0 && facts.tap.y < 844 / 390, 'tlačítko Pro je na snímku telefonu: ' + JSON.stringify(facts.tap));
    await owner.click('.hybrid-motion button[value=yes]');
    check((await text(owner)).includes('Váš hlas: Pro'), 'hlas mobilem zaznamenán');
    await unstick(owner);
    await owner.locator('.hybrid-motion').first().scrollIntoViewIfNeeded();
    await owner.evaluate(() => window.scrollBy(0, -80));
    await snap(owner, 'mobil-hlas.png');
    await admin.reload();
    card = admin.locator('.motion').nth(idx);
    await card.locator('button[value=cards-on]').click(); await admin.waitForURL('**#m*');
    card = admin.locator('.motion').nth(idx);
    const groups = await card.locator('tr[data-card-group]').count();
    for (let i = 0; i < groups; i++) {
      const row = card.locator('tr[data-card-group]').nth(i);
      const g = Number(await row.getAttribute('data-card-group'));
      const no = i === 0 && g >= 2 ? 1 : 0;   // jeden hlas proti – výsledek jako ze skutečného sálu
      await row.locator('input[name$="[yes]"]').fill(String(g - no)); await row.locator('input[name$="[no]"]').fill(String(no)); await row.locator('input[name$="[abstain]"]').fill('0');
    }
    await unstick(admin);
    await card.screenshot({ path: path.join(OUT, 'karty.png') });
    await card.locator('button[value=cards-save]').click(); await admin.waitForURL('**#m*');
    card = admin.locator('.motion').nth(idx);
    facts.verdict = (await card.locator('[data-m=verdict]').textContent()).replace(/\s+/g, ' ').trim();
    check(facts.verdict.includes('Návrh prošel'), 'návrh prošel: ' + facts.verdict);
    check((await card.textContent()).includes('mobilem v sále pro 1'), 'výsledek počítá hlas mobilem');
    await unstick(admin);
    await admin.evaluate(() => document.querySelectorAll('[data-flash]').forEach((el) => { el.style.display = 'none'; }));   // hláška „Počty karet jsou uložené“ do videa nepatří
    await card.screenshot({ path: path.join(OUT, 'vysledek.png') });
    const stopPhones = card.locator('button:has-text("Ukončit hlasování na mobilech")');
    if (await stopPhones.count()) { await stopPhones.first().click(); await admin.waitForLoadState(); }
    while (await admin.$('.motion button[value=motion-close]')) { await admin.click('.motion button[value=motion-close]'); await admin.waitForLoadState(); }

    // Zápis: výsledky se propíšou samy.
    await admin.goto(T + `/admin/terminy/${evId}/zapis`);
    const z = await text(admin);
    check(z.includes('Hlasování na shromáždění') && z.includes('výměnu oken'), 'výsledky v zápisu');
    await unstick(admin);
    await admin.setViewportSize({ width: 760, height: 900 });   // užší sloupec = čitelnější písmo ve videu
    // Jen nadpis a usnesení s výsledkem (podrobnosti o kartách po skupinách by ve videu byly nečitelné).
    await admin.evaluate(() => { const h = [...document.querySelectorAll('.minutes h2')].find((x) => x.textContent.includes('Hlasování na shromáždění')); const w = document.createElement('div'); w.id = 'zv'; w.style.background = 'var(--surface)'; w.style.padding = '24px'; h.before(w); let el = h; const parts = []; while (el && !(el !== h && el.tagName === 'H2') && !el.textContent.includes('Hlasovalo se zvednutím')) { parts.push(el); el = el.nextElementSibling; } parts.forEach((x) => w.appendChild(x)); });
    await admin.locator('#zv').screenshot({ path: path.join(OUT, 'zapis.png') });

    // Vlastníci vidí výsledky na webu domu (po zveřejnění zápisu).
    await admin.goto(T + `/admin/shromazdeni/${evId}`);
    await admin.$eval('#po', (d) => { d.open = true; });
    const pdf = path.join(STORE, 'zapis.pdf'); fs.writeFileSync(pdf, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
    await admin.setInputFiles('#po input[type=file]', pdf); await admin.click('#po form.assembly-publish button');
    await owner.goto(T + `/shromazdeni/${evId}`);
    const vt = await text(owner);
    check(vt.includes('Výsledky') && vt.includes('Přijato: Shromáždění schvaluje výměnu oken') && !vt.includes('Nepřijato'), 'vlastník vidí výsledky na webu domu');
    await unstick(owner);
    // Výřez o pixel níž: na horní hraně se jinak objeví proužek sousedního prvku (poloha není na celé pixely).
    await owner.locator('.assembly-results').scrollIntoViewIfNeeded();
    const rb = await owner.locator('.assembly-results').boundingBox();
    await owner.evaluate(() => { document.querySelector('.app-bar').style.display = 'none'; });   // výřez karty, lišta by ji překryla
    await snap(owner, 'mobil-vysledky.png', { clip: { x: rb.x, y: Math.ceil(rb.y) + 1, width: rb.width, height: rb.y + rb.height - Math.ceil(rb.y) - 1 } });

    fs.writeFileSync(path.join(OUT, 'fakta.json'), JSON.stringify(facts, null, 2));
  } catch (e) {
    failures.push('chyba běhu: ' + e.message);
  } finally {
    await b.close(); server.kill(); tls.close();
    fs.rmSync(STORE, { recursive: true, force: true });
  }
  if (failures.length) { console.error('KONTROLY SELHALY:\n- ' + failures.join('\n- ')); process.exit(1); }
  console.log('Snímky a fakta: ' + OUT);
})();
