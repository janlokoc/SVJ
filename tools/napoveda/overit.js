// Ověření návodů v nápovědě a pořízení snímků obrazovky.
//
//   node tools/napoveda/overit.js
//
// Spustí web nad dočasnou složkou (proměnná SVJ_STORAGE – skutečná data se nepoužijí), založí ukázkové
// společenství, projde každý návod krok za krokem jako člověk v prohlížeči, ověří výsledky a uloží
// snímky do assets/help/. Do assets/help/overeno.json zapíše datum a počet kontrol; když některá
// kontrola selže, soubor nepřepíše a skončí chybou – návod pak neplatí a je potřeba ho opravit.
// Potřebuje PHP a Playwright (npm i playwright; npx playwright install chromium).
const { chromium, devices } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const http = require('http');
const https = require('https');

const ROOT = path.resolve(__dirname, '../..');
const PORT = 8790 + Math.floor(Math.random() * 100);
const STORE = fs.mkdtempSync(path.join(os.tmpdir(), 'svj-napoveda-'));
// OVERIT_ONLY=slug[,slug]: jen vybrané části. Snímky jdou do OVERIT_SNIMKY (jinak do dočasné složky, která se na konci smaže)
// a overeno.json se nepřepisuje – neověřily se všechny návody.
const ONLY = (process.env.OVERIT_ONLY || '').split(',').map((x) => x.trim()).filter(Boolean);
const OUT = ONLY.length ? (process.env.OVERIT_SNIMKY || path.join(STORE, 'snimky')) : path.join(ROOT, 'assets/help');
if (ONLY.length) fs.mkdirSync(OUT, { recursive: true });
// Snímky mají ukazovat skutečné adresy služby: prohlížeč chodí na https://spolecnyweb.cz a https://dum.spolecnyweb.cz,
// které se přes pravidlo pro DNS a malý HTTPS prostředník (samopodepsaný certifikát) dostanou na místní PHP server.
const DOMAIN = 'spolecnyweb.cz';
const TLS_PORT = PORT + 100;
const BASE = `https://${DOMAIN}`;
const T = `https://dum.${DOMAIN}`;
// Jiné adresy než web služby prohlížeč nenajde (MAP * ~NOTFOUND) – ověřovací běh nikdy nevolá cizí weby.
const LAUNCH = { args: [`--host-resolver-rules=MAP ${DOMAIN} 127.0.0.1:${TLS_PORT}, MAP *.${DOMAIN} 127.0.0.1:${TLS_PORT}, MAP * ~NOTFOUND, EXCLUDE localhost, EXCLUDE 127.0.0.1`, '--ignore-certificate-errors', '--proxy-server=direct://'] };
const results = {};
const failures = [];
let current = null;

const check = (ok, what) => { results[current].checks++; if (!ok) failures.push(`${current}: ${what}`); };
const step = (text) => results[current].steps.push(text);
const begin = (slug, note = '') => { current = slug; results[slug] = { date: new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' }), checks: 0, steps: [], note }; };
const env = { ...process.env, SVJ_STORAGE: STORE, SVJ_PUSH_TEST: '1' };
const crypto = require('crypto');
const sql = (q) => { try { return execFileSync('php', ['-r', '$f = glob(getenv("SVJ_STORAGE") . "/tenants/dum/*.sqlite")[0]; $p = new PDO("sqlite:$f"); echo $p->query(getenv("Q"))->fetchColumn();'], { env: { ...env, Q: q } }).toString().trim(); } catch (e) { throw new Error("SQL: " + q + " " + e.stderr); } };
const run = (q) => execFileSync('php', ['-r', '$f = glob(getenv("SVJ_STORAGE") . "/tenants/dum/*.sqlite")[0]; $p = new PDO("sqlite:$f"); $p->exec(getenv("Q"));'], { env: { ...env, Q: q } });
// Databáze služby (platformy) a její nastavení – např. zapnutí funkcí beta programu jen pro tento běh.
const psql = (q) => execFileSync('php', ['-r', '$f = glob(getenv("SVJ_STORAGE") . "/platform-*.sqlite")[0]; $p = new PDO("sqlite:$f"); echo $p->query(getenv("Q"))->fetchColumn();'], { env: { ...env, Q: q } }).toString().trim();
const prun = (q) => execFileSync('php', ['-r', '$f = glob(getenv("SVJ_STORAGE") . "/platform-*.sqlite")[0]; $p = new PDO("sqlite:$f"); $p->exec(getenv("Q"));'], { env: { ...env, Q: q } });
const pset = (k, v) => execFileSync('php', ['-r', 'require "app/lib.php"; pset_save(getenv("K"), getenv("V"));'], { env: { ...env, K: k, V: v }, cwd: ROOT });
// Nastavení serveru (storage/config.php): doména a přístupy ke zkušebním protějškům cizích služeb.
const cfg = {};
const writeConfig = () => fs.writeFileSync(path.join(STORE, 'config.php'), `<?php\nreturn json_decode(<<<'JSON'\n${JSON.stringify({ platform: { domain: DOMAIN }, ...cfg })}\nJSON, true);\n`);
const setCfg = (k, v) => { cfg[k] = v; writeConfig(); };
// Zachycené e-maily (mail.log): adresát, předmět a text po dekódování (quoted-printable, MIME hlavička).
const MAILFILE = path.join(STORE, 'mail.log');
const mailLen = () => (fs.existsSync(MAILFILE) ? fs.readFileSync(MAILFILE, 'utf8').length : 0);
const qpDecode = (s) => Buffer.from(s.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, h) => String.fromCharCode(parseInt(h, 16))), 'latin1').toString('utf8');
const mailsSince = (since = 0, to = '') => (fs.existsSync(MAILFILE) ? fs.readFileSync(MAILFILE, 'utf8').slice(since) : '').split(/^(?=To: )/m).filter((m) => m.startsWith('To: ' + to)).map((m) => {
  const subject = ((/^Subject: (.*(?:\r?\n[ \t].*)*)/m.exec(m) || [])[1] || '').replace(/\r?\n[ \t]+/g, '').replace(/=\?UTF-8\?B\?([^?]*)\?=/gi, (_, b) => Buffer.from(b, 'base64').toString('utf8'));
  return { to: (/^To: (.*)$/m.exec(m) || [])[1].trim(), subject, body: qpDecode(m) };
});
const post = (url, body, type, extra = {}) => new Promise((resolve, reject) => {
  const u = new URL(url);
  const req = http.request({ host: '127.0.0.1', port: PORT, path: u.pathname, method: 'POST', headers: { Host: u.host, 'X-Forwarded-Proto': 'https', 'Content-Type': type, 'Content-Length': Buffer.byteLength(body), ...extra } }, (res) => {
    let d = ''; res.on('data', (c) => { d += c; }); res.on('end', () => resolve({ status: res.statusCode, body: d }));
  });
  req.on('error', reject); req.end(body);
});
// Snímek prvku; vysoké prvky (tabulky, celé stránky) se oříznou na horní část – víc v návodu není potřeba.
const shot = async (locator, file, maxHeight = 900, dir = OUT) => {
  // Plovoucí záhlaví webu by na snímku překrylo horní okraj – pro snímek se ukotví na místě.
  // Po kliknutí, které otevřelo další stránku, se čeká na její styly – jinak by záhlaví ještě nebylo plovoucí, neukotvilo by se a překrylo horní okraj snímku.
  await locator.page().waitForLoadState('load');
  await locator.page().waitForFunction(() => document.getAnimations().every((a) => a.playState !== 'running' || a.effect?.getComputedTiming().endTime === Infinity), null, { timeout: 5000 });
  // Plynulé posouvání stránky (scroll-behavior: smooth) se pro snímek vypíná: výřez by se jinak změřil uprostřed posunu a uřízl horní okraj.
  await locator.page().evaluate(() => { document.documentElement.style.scrollBehavior = 'auto'; });
  await locator.page().evaluate(() => document.querySelectorAll('body *').forEach((el) => { const p = getComputedStyle(el).position; if ((p === 'sticky' || p === 'fixed') && !el.closest('.presence-bar')) el.style.position = 'static'; }));
  await locator.scrollIntoViewIfNeeded();
  const box = await locator.boundingBox();
  const page = locator.page();
  if (box.height <= maxHeight) { await locator.screenshot({ path: path.join(dir, file), type: 'jpeg', quality: 72 }); return; }
  const y = await page.evaluate((top) => { window.scrollTo(0, top + window.scrollY - 10); return window.scrollY; }, box.y);
  const b2 = await locator.boundingBox();
  await page.screenshot({ path: path.join(dir, file), type: 'jpeg', quality: 72, clip: { x: b2.x, y: b2.y, width: b2.width, height: maxHeight } });
};

(async () => {
  writeConfig();
  // E-maily se neposílají ven – zapíšou se do souboru, ať jde ověřit i jejich obsah.
  const MAIL = path.join(STORE, 'mail.log'); fs.writeFileSync(path.join(STORE, 'mail.sh'), `#!/bin/sh\ncat >> '${MAIL}'\n`, { mode: 0o755 });
  const server = spawn('php', ['-d', 'opcache.enable=0', '-d', `sendmail_path=${path.join(STORE, 'mail.sh')}`, '-S', `127.0.0.1:${PORT}`, 'index.php'], { cwd: ROOT, env, stdio: 'ignore' });
  execFileSync('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', `/CN=${DOMAIN}`, '-addext', `subjectAltName=DNS:${DOMAIN},DNS:*.${DOMAIN}`,
    '-keyout', path.join(STORE, 'tls.key'), '-out', path.join(STORE, 'tls.crt')], { stdio: 'ignore' });
  const tls = https.createServer({ key: fs.readFileSync(path.join(STORE, 'tls.key')), cert: fs.readFileSync(path.join(STORE, 'tls.crt')) }, (req, res) => {
    const up = http.request({ host: '127.0.0.1', port: PORT, path: req.url, method: req.method, headers: { ...req.headers, 'x-forwarded-proto': 'https' } }, (r) => { res.writeHead(r.statusCode, r.headers); r.pipe(res); });
    up.on('error', () => { res.writeHead(502); res.end(); }); req.pipe(up);
  }).listen(TLS_PORT, '127.0.0.1');
  const b = await chromium.launch(LAUNCH);
  // Uvítání po přihlášení (.uvitani) by na snímcích zakrylo stránku; kontroluje se zvlášť níž.
  // Pohyb je vypnutý (reducedMotion): snímek pořízený uprostřed přechodu stránky by byl vybledlý nebo prázdný. Kde se zkouší pohyb, zapne se výslovně.
  { const nove = b.newContext.bind(b); b.newContext = async (o) => { const c = await nove({ reducedMotion: 'reduce', ...o }); await c.addInitScript(() => document.addEventListener('DOMContentLoaded', () => { if (!window.name.includes('s-uvitanim')) document.querySelector('.uvitani')?.remove(); })); return c; }; }
  let fake = null;
  try {
    for (let i = 0; i < 50; i++) { try { await new Promise((ok, ko) => http.get(`http://127.0.0.1:${PORT}/`, (r) => { r.resume(); ok(); }).on('error', ko)); break; } catch (e) { await new Promise((r) => setTimeout(r, 100)); } }
    // Platforma a ukázkové společenství
    const s = await b.newPage(); await s.goto(BASE + '/sprava');
    const code = fs.readFileSync(path.join(STORE, fs.readdirSync(STORE).find((f) => f.startsWith('instalacni-kod-platformy-'))), 'utf8').trim();
    await s.fill('#p-code', code); await s.fill('[name=name]', 'Provozovatel'); await s.fill('[name=email]', 'provoz@example.cz'); await s.fill('[name=password]', 'Konzole-overeni-2027'); await Promise.all([s.waitForNavigation(), s.click('.form button[type=submit]')]);
    const who = JSON.parse(execFileSync('php', [path.join(__dirname, 'priprava.php')], { env, cwd: ROOT }).toString());
    const login = async (page, email) => { await page.goto(T + '/prihlaseni'); await page.fill('[name=email]', email); await page.fill('[name=password]', who.password); await page.click('main form:has([name=password]) button[type=submit]'); };   // nad heslem je formulář přihlášení otiskem (12/2026)
    const admin = await (await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, locale: 'cs-CZ' })).newPage(); admin.on('dialog', (d) => d.accept()); admin.setDefaultTimeout(10000);
    await login(admin, who.admin);
    const owner = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ' })).newPage(); owner.on('dialog', (d) => d.accept()); owner.setDefaultTimeout(10000);
    await login(owner, who.owner);
    const text = async (page, sel = 'main') => (await page.textContent(sel)).replace(/\s+/g, ' ');

    // ---------- Upozornění do telefonu ----------
    // Samostatná funkce, aby šla spustit i sama: OVERIT_ONLY=upozorneni-do-telefonu node tools/napoveda/overit.js
    const overitUpozorneni = async () => {
      begin('upozorneni-do-telefonu', 'Přidání webu na plochu a číslo na ikoně na skutečném iPhonu a telefonu s Androidem jsme ověřit nemohli – ověřovací běh nemá skutečný telefon. Ověřeno je zapnutí na webu, šifrování a doručení zprávy přes zkušební push službu a zobrazení upozornění v prohlížeči.');
      // Zkušební push služba: přijme zprávu, ověří podpis VAPID a rozšifruje ji tak jako skutečný prohlížeč.
      const ua = crypto.createECDH('prime256v1'); ua.generateKeys(); const authSecret = crypto.randomBytes(16);
      const got = [];
      const pushSrv = http.createServer((req, res) => { const chunks = []; req.on('data', (c) => chunks.push(c)); req.on('end', () => {
        try {
          const body = Buffer.concat(chunks); const m = /vapid t=([^,]+), k=(.+)/.exec(req.headers.authorization || '');
          const [h, p, sig] = m[1].split('.'); const pub = Buffer.from(m[2], 'base64url');
          const vk = crypto.createPublicKey({ key: { kty: 'EC', crv: 'P-256', x: pub.subarray(1, 33).toString('base64url'), y: pub.subarray(33).toString('base64url') }, format: 'jwk' });
          const okSig = crypto.verify('sha256', Buffer.from(h + '.' + p), { key: vk, dsaEncoding: 'ieee-p1363' }, Buffer.from(sig, 'base64url'));
          const salt = body.subarray(0, 16), idlen = body[20], asPub = body.subarray(21, 21 + idlen), ct = body.subarray(21 + idlen);
          const secret = ua.computeSecret(asPub);
          const ikm = Buffer.from(crypto.hkdfSync('sha256', secret, authSecret, Buffer.concat([Buffer.from('WebPush: info\0'), ua.getPublicKey(), asPub]), 32));
          const cek = Buffer.from(crypto.hkdfSync('sha256', ikm, salt, Buffer.from('Content-Encoding: aes128gcm\0'), 16));
          const nonce = Buffer.from(crypto.hkdfSync('sha256', ikm, salt, Buffer.from('Content-Encoding: nonce\0'), 12));
          const d = crypto.createDecipheriv('aes-128-gcm', cek, nonce); d.setAuthTag(ct.subarray(ct.length - 16));
          const plain = Buffer.concat([d.update(ct.subarray(0, ct.length - 16)), d.final()]);
          got.push({ okSig, enc: req.headers['content-encoding'], msg: JSON.parse(plain.subarray(0, plain.length - 1).toString('utf8')) });
          res.writeHead(201); res.end();
        } catch (e) { got.push({ error: e.message }); res.writeHead(400); res.end(); }
      }); });
      await new Promise((r) => pushSrv.listen(0, '127.0.0.1', r));
      const endpoint = `http://127.0.0.1:${pushSrv.address().port}/push/${crypto.randomBytes(6).toString('hex')}`;
      let b2Err = '';
      const b2 = await chromium.launch({ channel: 'chromium', ...LAUNCH }).catch((e) => { b2Err = e.message.split('\n')[0]; return b; });   // starý režim bez okna oznámení nepovoluje
      { const nove2 = b2.newContext.bind(b2); b2.newContext = (o) => nove2({ reducedMotion: 'reduce', ...o }); }
      const mobCtx = await b2.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ', colorScheme: 'light' }); await mobCtx.grantPermissions(['notifications'], { origin: new URL(T).origin });
      const mob = await mobCtx.newPage(); mob.setDefaultTimeout(10000);
      await login(mob, who.owner); await mob.goto(T + '/muj-ucet#upozorneni');
      await mob.waitForFunction(() => document.querySelector('.push-state').textContent !== '');
      check(await mob.isVisible('[data-push-on]'), 'tlačítko Zapnout upozornění'); step('V „Můj účet“ je část Upozornění do telefonu s tlačítkem „Zapnout upozornění na tomto zařízení“.');
      await shot(mob.locator('#upozorneni'), 'push-1-zapnout.jpg');
      // Tentýž přepínač pod ozubeným kolem (telefon). Přihlášení k push službě Googlu nahrazují klíče zkušební služby, zbytek dělá web.
      await mob.evaluate(([ep, p256dh, auth]) => { let s = null; PushManager.prototype.getSubscription = async () => s;
        PushManager.prototype.subscribe = async () => (s = { endpoint: ep, toJSON: () => ({ endpoint: ep, keys: { p256dh, auth } }), unsubscribe: async () => { s = null; return true; } }); },
        [endpoint, ua.getPublicKey().toString('base64url'), authSecret.toString('base64url')]);
      await mob.click('[popovertarget="app-nastaveni"]'); await mob.waitForTimeout(500);
      const subs = () => sql('SELECT COUNT(*) FROM push_subs'); const swOn = (v) => mob.waitForSelector(`[data-push-switch][aria-checked="${v}"]:not([aria-busy])`);
      check(await mob.getAttribute('[data-push-switch]', 'aria-checked') === 'false', 'přepínač v Nastavení je vypnutý');
      await mob.click('[data-push-switch]'); await swOn('true'); check(subs() === '1', 'přepínač zapnul upozornění na tomto telefonu');
      await mob.waitForTimeout(400); await shot(mob.locator('#app-nastaveni'), 'push-3-nastaveni.jpg');
      await mob.click('[data-push-switch]'); await swOn('false'); check(subs() === '0', 'přepínač upozornění zase vypnul');
      step('Na telefonu pod ozubeným kolem vpravo nahoře je přepínač Upozornění do telefonu: zapnul upozornění na tomto telefonu a druhým klepnutím je vypnul.');
      await mob.goto(T + '/muj-ucet#upozorneni');
      // Headless prohlížeč nemá spojení na push službu Googlu – přihlášení zařízení proto pošleme sami, s klíči zkušební služby.
      const subRes = await mob.evaluate(async ([url, ep, p256dh, auth]) => { const box = document.querySelector('[data-push]'); const f = new FormData(); f.append('_csrf', box.dataset.csrf); f.append('subscription', JSON.stringify({ endpoint: ep, keys: { p256dh, auth } })); const r = await fetch(url, { method: 'POST', body: f }); return r.json(); },
        [T + '/push/prihlasit', endpoint, ua.getPublicKey().toString('base64url'), authSecret.toString('base64url')]);
      check(subRes.ok === true, 'zařízení přihlášeno');
      const bad = await mob.evaluate(async (url) => { const box = document.querySelector('[data-push]'); const f = new FormData(); f.append('_csrf', box.dataset.csrf); f.append('subscription', JSON.stringify({ endpoint: 'https://example.com/x', keys: { p256dh: 'x', auth: 'y' } })); return (await fetch(url, { method: 'POST', body: f })).status; }, T + '/push/prihlasit');
      check(bad === 422, 'cizí adresa push služby odmítnuta'); step('Web přijme jen adresy skutečných push služeb (Google, Mozilla, Apple, Microsoft); jinou adresu odmítne.');
      await mob.reload();
      await mob.click('button:has-text("Poslat zkušební upozornění")');
      check((await text(mob, '.flash')).includes('odešlo na 1 zařízení'), 'zkušební upozornění odešlo');
      const g1 = got.shift() || {};
      check(g1.okSig === true && g1.enc === 'aes128gcm' && /funguje/.test(g1.msg?.body || ''), 'zpráva podepsaná, zašifrovaná a rozšifrovaná: ' + JSON.stringify(g1));
      step('Zkušební upozornění: push služba ověřila podpis webu a rozšifrovala zprávu „' + (g1.msg?.body || '') + '“.');
      await mob.evaluate(() => { const h = [...document.querySelectorAll('#upozorneni .h-small')].pop(); const w = document.createElement('div'); w.id = 'push-zarizeni'; w.style.padding = '12px'; h.before(w); let n = h; const parts = []; while (n) { parts.push(n); n = n.nextElementSibling; } parts.forEach((x) => w.appendChild(x)); });
      await shot(mob.locator('#push-zarizeni'), 'push-2-zapnuto.jpg');
      // Nová aktualita od výboru → upozornění obyvateli
      await admin.goto(T + '/admin/aktuality/nova'); await admin.fill('[name=title]', 'Odstávka vody ve čtvrtek'); await admin.fill('[name=body]', 'Ve čtvrtek od 8 do 12 hodin nepoteče voda.'); await admin.click('main form button[type=submit]');
      const g2 = got.shift() || {};
      check(/Nová aktualita: Odstávka vody/.test(g2.msg?.body || '') && /\/aktuality\/\d+$/.test(g2.msg?.url || ''), 'upozornění na novou aktualitu: ' + JSON.stringify(g2));
      step('Po zveřejnění aktuality přišlo obyvateli upozornění „' + (g2.msg?.body || '') + '“ s odkazem na aktualitu.');
      // Kdo si upozornění do telefonu v účtu vypne, tomu nechodí – zkušební ano.
      run(`UPDATE users SET push_notify = 0 WHERE email = '${who.owner}'`);
      await admin.goto(T + '/admin/aktuality/nova'); await admin.fill('[name=title]', 'Úklid sklepů'); await admin.fill('[name=body]', 'V sobotu.'); await admin.click('main form button[type=submit]');
      check(got.length === 0, 'vypnutá upozornění se neposílají'); got.length = 0;
      run(`UPDATE users SET push_notify = 1 WHERE email = '${who.owner}'`);
      step('Když si obyvatel v účtu upozornění do telefonu vypne, nová aktualita mu nepřijde.');
      // Přijetí pozvánky v telefonu → první obrazovka je uvítání s upozorněními a volbou, jak dávat vědět.
      const token = crypto.randomBytes(32).toString('hex'); const tokHash = crypto.createHash('sha256').update(token).digest('hex');
      run(`INSERT INTO users (name, email, role, kind, password_hash, invite_hash, invite_expires) VALUES ('Lucie Malá', 'lucie.mala@example.cz', 'resident', 'owner', '!', '${tokHash}', datetime('now', '+7 day'))`);
      const nuCtx = await b2.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ', colorScheme: 'light' }); await nuCtx.grantPermissions(['notifications'], { origin: new URL(T).origin });
      const nu = await nuCtx.newPage(); nu.setDefaultTimeout(10000);
      await nu.goto(T + '/pozvanka/' + token); await nu.fill('[name=password]', 'Navod-pozvanka-2027'); await nu.fill('[name=password2]', 'Navod-pozvanka-2027'); await nu.click('main form button[type=submit]');
      await nu.waitForURL('**/vitejte'); await nu.waitForFunction(() => document.querySelector('.push-state') && document.querySelector('.push-state').textContent !== '');
      check(await nu.isVisible('[data-push-on]') && (await text(nu)).includes('Jak Vám máme dávat vědět'), 'uvítání po pozvánce s upozorněními');
      step('Po nastavení hesla z pozvánky se jako první otevře uvítání: zapnutí upozornění do telefonu a volba „e-mailem / do telefonu“.');
      await shot(nu.locator('main'), 'push-0-uvitani.jpg', 1300);
      await nu.uncheck('[name=email_notify]'); await nu.click('button:has-text("Hotovo, pokračovat na web")');
      check(sql("SELECT email_notify || push_notify FROM users WHERE email = 'lucie.mala@example.cz'") === '01', 'volba způsobu upozorňování uložena'); step('Volba „jen do telefonu“ se uložila a web pokračoval na úvodní stránku.');
      await nuCtx.close();
      // Zobrazení upozornění službou v prohlížeči (service worker): doručíme push přímo přes nástroje prohlížeče.
      const pcCtx = await b2.newContext({ viewport: { width: 1280, height: 800 }, locale: 'cs-CZ' }); await pcCtx.grantPermissions(['notifications'], { origin: new URL(T).origin }); const pc = await pcCtx.newPage(); await login(pc, who.owner); await pc.goto(T + '/muj-ucet#upozorneni');
      // Zprávu z nástrojů prohlížeče dostane jen aktivovaný service worker. Web ho registruje při otevření stránky; zpráva
      // doručená dřív (registrace teprve instaluje) se tiše zahodí a upozornění se neukáže – proto se čeká na stav
      // „activated“ ve stránce (navigator.serviceWorker.ready) i v prohlížeči (CDP), a teprve pak se zpráva doručí.
      const cdp = await pc.context().newCDPSession(pc);
      const regs = new Map(), vers = new Map();
      cdp.on('ServiceWorker.workerRegistrationUpdated', (e) => e.registrations.forEach((r) => (r.isDeleted ? regs.delete(r.registrationId) : regs.set(r.registrationId, r.scopeURL))));
      cdp.on('ServiceWorker.workerVersionUpdated', (e) => e.versions.forEach((v) => vers.set(v.versionId, v)));
      await cdp.send('ServiceWorker.enable');
      const scope = await pc.evaluate(async () => {
        const later = (ms) => new Promise((r) => setTimeout(() => r(null), ms));
        const reg = await Promise.race([navigator.serviceWorker.ready, later(15000)]);
        if (!reg || !reg.active) return '';
        const w = reg.active;
        if (w.state !== 'activated') await Promise.race([new Promise((r) => w.addEventListener('statechange', () => { if (w.state === 'activated') r(); })), later(15000)]);
        return w.state === 'activated' ? reg.scope : '';
      });
      let regId = null;
      for (let i = 0; scope && !regId && i < 100; i++) {
        regId = [...regs].find(([id, url]) => url === scope && [...vers.values()].some((v) => v.registrationId === id && v.status === 'activated'))?.[0] || null;
        if (!regId) await new Promise((r) => setTimeout(r, 100));
      }
      if (regId) {
        // Service worker webu: záznam volání showNotification (titulek, text, výsledek) – důkaz, že přijatou zprávu zobrazil.
        const swk = pcCtx.serviceWorkers().find((w) => w.url().startsWith(T + '/')) || await pcCtx.waitForEvent('serviceworker', { timeout: 10000 });
        await swk.evaluate(() => {
          self.__shown = [];
          const show = self.registration.showNotification.bind(self.registration);
          self.registration.showNotification = (title, o = {}) => show(title, o).then(
            (x) => { self.__shown.push({ title, body: o.body, ok: true }); return x; },
            (e) => { self.__shown.push({ title, body: o.body, ok: false, error: e.message }); throw e; });
        });
        // Headless Chromium občas upozornění hned po zobrazení vyřadí ze seznamu zobrazených (getNotifications je prázdné,
        // i když showNotification uspěl; v ověřovacím běhu asi 1× ze 7). Zpráva se proto doručí nejvýš třikrát.
        let shown = '', calls = [];
        for (let attempt = 1; attempt <= 3 && !shown; attempt++) {
          await cdp.send('ServiceWorker.deliverPushMessage', { origin: new URL(T).origin, registrationId: regId, data: JSON.stringify({ title: 'Zahradní 12', body: 'Zkouška zobrazení', url: T + '/' }) });
          calls = await swk.evaluate(async (n) => { for (let i = 0; i < 50 && self.__shown.length < n; i++) await new Promise((r) => setTimeout(r, 100)); return self.__shown; }, attempt);
          shown = await pc.evaluate(async () => { for (let i = 0; i < 20; i++) { const n = await (await navigator.serviceWorker.ready).getNotifications(); if (n.length) return n[0].title + ' | ' + n[0].body; await new Promise((r) => setTimeout(r, 100)); } return ''; });
        }
        check(calls.length > 0 && calls.every((c) => c.ok && c.title === 'Zahradní 12' && c.body === 'Zkouška zobrazení'), 'service worker na přijatou zprávu zavolal showNotification se správným textem: ' + JSON.stringify(calls));
        check(shown === 'Zahradní 12 | Zkouška zobrazení', 'service worker zobrazil upozornění: ' + shown + (b2Err ? ' (prohlížeč, který upozornění povoluje, se nespustil: ' + b2Err + ')' : '')); if (shown) step('Service worker webu přijatou zprávu zobrazil jako upozornění („' + shown + '“).');
      } else { check(false, 'service worker se nezaregistroval nebo neaktivoval (stránka: ' + (scope || 'neaktivní') + ', prohlížeč: ' + JSON.stringify([...vers.values()].map((v) => v.status)) + ')'); }
      pushSrv.close(); if (b2 !== b) await b2.close();
    };

    // ---------- Výpočet vyúčtování ----------
    // Samostatná funkce (OVERIT_ONLY=vypocet-vyuctovani); založené vyúčtování na konci smaže, aby nerušilo další části.
    const overitVypocet = async () => {
      begin('vypocet-vyuctovani', 'Běh počítá s vymyšlenými náklady a odečty. Čtení dokumentů se zkouší s náhradní službou AI, která vrací připravenou odpověď; jak přesně AI přečte Vaše doklady, proto ověřené není. Skutečný dokument odečtové firmy a otevření tabulky v Excelu jsme ověřit nemohli; tabulka se vyplnila a nahrála jako CSV.');
      const go = (sel) => Promise.all([admin.waitForNavigation(), admin.click(sel)]); const fl = async () => (await admin.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
      await admin.goto(T + '/admin/vyuctovani'); await go('button:has-text("Založit vyúčtování")'); const S = admin.url().replace(/[?#].*/, '');
      await go('a:has-text("Spočítat vyúčtování")'); await go('button:has-text("Začít výpočet")');
      // Podklady z dokumentů: službu AI zastupuje místní server s připravenou odpovědí.
      const units = +sql('SELECT COUNT(*) FROM units'); const names = sql("SELECT group_concat(entrance || '/' || number, ';') FROM (SELECT * FROM units ORDER BY id)").split(';'); const asked = [];
      const aiSrv = http.createServer((req, res) => { let q = ''; req.on('data', (c) => { q += c; }); req.on('end', () => { asked.push(q);
        const d = q.includes('application/pdf') ? { kind: 'faktura', number: 'U-118', costs: [{ service: 5, name: 'Úklid společných prostor', amount: 36000 }] }
          : { kind: 'teplo', cols: ['castka-1'], rows: names.map((n) => [n, 18000]), totals: { 'castka-1': 18000 * units } };
        res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ id: 'msg_1', type: 'message', role: 'assistant', model: 'zkouska', content: [{ type: 'text', text: JSON.stringify(d) }], stop_reason: 'end_turn', stop_sequence: null, usage: { input_tokens: 900, output_tokens: 200 } })); }); });
      await new Promise((ok) => aiSrv.listen(0, '127.0.0.1', ok)); const aiCfg = cfg.ai; setCfg('ai', { api_key: 'zkouska', base_url: `http://127.0.0.1:${aiSrv.address().port}` });
      await s.goto(BASE + '/sprava/kredit'); await s.selectOption('form:has([value=fix]) [name=tenant]', 'dum'); await s.fill('form:has([value=fix]) [name=amount]', '20'); await s.fill('form:has([value=fix]) [name=note]', 'ověření návodu'); await Promise.all([s.waitForNavigation(), s.click('form:has([value=fix]) button[type=submit]')]);
      await admin.goto(S + '/vypocet'); check((await text(admin, '#doklady')).includes('AI z nich opíše čísla'), 'web nabídne nahrání podkladů');
      const doklad = path.join(STORE, 'uklid-faktura.pdf'); fs.writeFileSync(doklad, '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF');
      await admin.setInputFiles('#doklady input[type=file]', [{ name: 'uklid-faktura.pdf', mimeType: 'application/pdf', buffer: fs.readFileSync(doklad) }, { name: 'rozuctovani-tepla.csv', mimeType: 'text/csv', buffer: Buffer.from('Byt;Kč\n' + names.map((n) => n + ';18000').join('\n')) }]);
      await go('button:has-text("Nahrát a přečíst")'); await admin.waitForFunction(() => !location.search.includes('cteni') && document.readyState === 'complete'); const nav = await text(admin);
      check(asked.length === 2 && nav.includes('Podklady z dokumentů') && nav.includes(`${units} z ${units} jednotek`), 'dva dokumenty přečtené, jednotky spárované: ' + await fl());
      check((await admin.locator('select[name^="cost["] option:checked').textContent()) === 'Úklid společných prostor' && await admin.locator('input[name="col[]"]').isChecked(), 'faktura přiřazená ke službě a údaj jednotek předvybraný');
      await admin.waitForTimeout(900); await shot(admin.locator('.rzd-form'), 'vypocet-4-doklady.jpg', 620); await go('button:has-text("Vložit vybrané do výpočtu")');
      check((await fl()).includes(`náklady služeb 1, údaje jednotek ${units}`), 'vloženo do výpočtu: ' + await fl()); check((await admin.locator('.rzu-service', { has: admin.locator('legend:text-is("Úklid společných prostor")') }).locator('input[inputmode=decimal]').inputValue()).replace(/\s/g, ' ') === '36 000,00', 'náklad úklidu je ve výpočtu');
      aiSrv.close(); delete cfg.ai; if (aiCfg) cfg.ai = aiCfg; writeConfig();
      step('Dva nahrané dokumenty přečtené, faktura přiřazená ke službě, částky tepla spárované s jednotkami a po potvrzení vložené do výpočtu.');
      const service = (n) => admin.locator('.rzu-service', { has: admin.locator(`legend:text-is("${n}")`) });
      const costs = { 'Teplo': '216 000', 'Voda v teplé vodě': '24 000', 'Ohřev teplé vody': '80 000', 'Studená voda': '60 000', 'Úklid společných prostor': '36 000', 'Odvoz odpadu': '18 000', 'Elektřina společných prostor': '7 200', 'Správa domu': '60 000' };
      check((await admin.locator('.rzu-service:not(.is-new)').count()) === 8, 'web nabídne osm obvyklých služeb');
      check(/^Opsat částky jednotek/.test(await service('Teplo').locator('select[name$="[method]"] option:checked').textContent()), 'u tepla je předvolené opsání částek od firmy');
      for (const [n, c] of Object.entries(costs)) await service(n).locator('input[inputmode=decimal]').fill(c);
      await shot(admin.locator('#sluzby'), 'vypocet-1-sluzby.jpg', 620); await go('button:has-text("Uložit služby")');
      check((await text(admin, '#vysledek')).includes('Než web vytvoří vyúčtování, doplňte'), 'web vypíše, co chybí');
      step('Vyúčtování založené, výpočet začatý, u osmi služeb zapsané náklady domu; web vypsal chybějící podklady.');
      await go('#podklady tr:has-text("Podlahová plocha") a');
      const fill = async (f) => { for (let j = 0; j < units; j++) await admin.locator('input[name^="v["]').nth(j).fill(String(f(j))); };
      await fill((j) => 48 + (j % 4) * 9); await go('button:has-text("Uložit a pokračovat")'); check((await text(admin, 'h1')).includes('Počet osob'), 'po uložení se otevře další údaj');
      await fill((j) => 1 + (j % 4)); await shot(admin.locator('main .page'), 'vypocet-2-sloupec.jpg', 760); await go('button:has-text("Uložit a pokračovat")');
      // Zbytek tabulkou: stáhnout, doplnit, nahrát.
      await admin.goto(S + '/vypocet'); const csv = await admin.evaluate(async (u) => (await fetch(u)).text(), await admin.locator('a:has-text("Stáhnout tabulku")').evaluate((a) => a.href));
      const lines = csv.replace(/^\uFEFF/, '').trim().split(/\r?\n/).map((l) => l.split(';').map((x) => x.replace(/^"|"$/g, ''))); const H = lines[0];
      check(lines.length === units + 1 && H.some((h) => h.startsWith('Odečet: teplá voda')), 'tabulka má řádek pro každou jednotku: ' + H.join(' | '));
      const val = (h, j) => h.startsWith('Odečet: studená') ? 24 + j * 3 : h.startsWith('Odečet: teplá') ? 12 + j * 2 : h.startsWith('Náklad jednotky') ? 216000 / units : h.startsWith('Zálohy') ? [21600, 9600, 5400, 3000, 1500, 600, 5000][H.filter((x) => x.startsWith('Zálohy')).indexOf(h)] : '';
      const out = [H, ...lines.slice(1).map((l, j) => l.map((c, i) => (c === '' ? String(val(H[i], j)) : c)))].map((l) => l.map((c) => '"' + c + '"').join(';')).join('\r\n');
      await admin.setInputFiles('#podklady input[type=file]', { name: 'podklady.csv', mimeType: 'text/csv', buffer: Buffer.from('\uFEFF' + out) }); await go('button:has-text("Nahrát tabulku")');
      const res = await text(admin, '#vysledek'); check(res.includes('součet jednotek sedí s náklady domu') && !res.includes('Než web vytvoří'), 'tabulka doplnila vše a součet sedí: ' + await fl() + ' ' + res.slice(0, 200));
      check(res.includes('přeplatek') && res.includes('nedoplatek') && res.includes('Návrh měsíční zálohy'), 'výsledek má přeplatky, nedoplatky a návrh záloh');
      await admin.waitForTimeout(900);   // doběhne prolnutí stránek, jinak je snímek vybledlý
      await shot(admin.locator('#vysledek'), 'vypocet-3-vysledek.jpg', 720);
      step('Plocha a osoby vyplněné na webu, zbytek přes staženou a nahranou tabulku; web ukázal přeplatky, nedoplatky a návrh záloh.');
      const n0 = +sql("SELECT COUNT(*) FROM modf_settlement_items"); await go('button:has-text("Vytvořit vyúčtování jednotek")');
      check(+sql("SELECT COUNT(*) FROM modf_settlement_items") === n0 + units, 'PDF pro každou jednotku: ' + await fl()); check((await admin.locator('button:has-text("Zveřejnit")').count()) === 1, 'vlastníci je dostanou až po zveřejnění');
      step('Web vytvořil PDF pro každou jednotku; vlastníkům se doručí až tlačítkem Zveřejnit.');
      await admin.locator('details:has(button:has-text("Smazat vyúčtování"))').evaluateAll((d) => d.forEach((x) => { x.open = true; })); await go('button:has-text("Smazat vyúčtování")');
      check(+sql('SELECT COUNT(*) FROM modf_settlement_items') === n0, 'nezveřejněné vyúčtování jde smazat i s PDF');
    };

    // ---------- Úřední pošta ----------
    // Samostatná funkce (OVERIT_ONLY=uredni-posta); nahrané zprávy na konci smaže.
    const overitPostu = async () => {
      begin('uredni-posta', 'Běh pracuje se smyšlenou zprávou, kterou si sám podepsal ve stejném formátu, jaký popisuje dokumentace datových schránek; se skutečnou zprávou ze schránky vyzkoušené to není. Názvy tlačítek v datové schránce ověřené nejsou. Čtení se zkouší s náhradní službou AI, která vrací připravenou odpověď.');
      const go = (sel) => Promise.all([admin.waitForNavigation(), admin.click(sel)]); const fl = async () => (await admin.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
      const day = (n) => new Date(Date.now() + n * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
      const cz = (iso) => iso.split('-').reverse().map(Number).join('. ');
      const quote = 'Námitky lze uplatnit do 10 dnů ode dne doručení tohoto oznámení.'; const priloha = Buffer.from(`Oznámení o zahájení řízení o nástavbě sousedního domu.\n${quote}\nK pozdějším námitkám úřad nepřihlédne.\n`);
      const xml = `<?xml version="1.0" encoding="UTF-8"?><q:MessageDownloadResponse xmlns:q="http://isds.czechpoint.cz/v20/message"><q:dmReturnedMessage><p:dmDm xmlns:p="http://isds.czechpoint.cz/v20"><p:dmID>1234567</p:dmID><p:dmSender>Městský úřad Vzorov</p:dmSender><p:dmAnnotation>Oznámení o zahájení řízení</p:dmAnnotation><p:dmSenderRefNumber>MUV/77</p:dmSenderRefNumber><p:dmFiles><p:dmFile dmMimeType="text/csv" dmFileMetaType="main" dmFileDescr="oznameni.csv"><p:dmEncodedContent>${priloha.toString('base64')}</p:dmEncodedContent></p:dmFile></p:dmFiles></p:dmDm><q:dmDeliveryTime>${day(-3)}T09:00:00.000+01:00</q:dmDeliveryTime><q:dmAcceptanceTime>${day(-2)}T10:00:00.000+01:00</q:dmAcceptanceTime></q:dmReturnedMessage></q:MessageDownloadResponse>`;
      const f = (n) => path.join(STORE, n); fs.writeFileSync(f('zprava.xml'), xml);
      execFileSync('openssl', ['cms', '-sign', '-binary', '-nodetach', '-in', f('zprava.xml'), '-signer', f('tls.crt'), '-inkey', f('tls.key'), '-outform', 'DER', '-out', f('zprava.zfo')], { stdio: 'ignore' });
      const aiSrv = http.createServer((req, res) => { req.resume(); req.on('end', () => { const d = { sender: 'Městský úřad Vzorov', subject: 'Nástavba sousedního domu', ref_no: 'MUV/77', summary: 'Stavební úřad oznamuje řízení o nástavbě sousedního domu a ptá se, jestli má společenství námitky.', steps: ['Nahlédněte do dokumentace stavby na úřadu.', 'Rozhodněte ve výboru, zda podáte námitky.'], risk: 'K pozdějším námitkám úřad nepřihlédne.', deadlines: [{ what: 'Podat námitky', date: '', count: 10, unit: 'd', from: 'doruceni', quote }] };
        res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ id: 'msg_1', type: 'message', role: 'assistant', model: 'zkouska', content: [{ type: 'text', text: JSON.stringify(d) }], stop_reason: 'end_turn', stop_sequence: null, usage: { input_tokens: 900, output_tokens: 200 } })); }); });
      await new Promise((ok) => aiSrv.listen(0, '127.0.0.1', ok)); const aiCfg = cfg.ai; setCfg('ai', { api_key: 'zkouska', base_url: `http://127.0.0.1:${aiSrv.address().port}` });
      await s.goto(BASE + '/sprava/kredit'); await s.selectOption('form:has([value=fix]) [name=tenant]', 'dum'); await s.fill('form:has([value=fix]) [name=amount]', '20'); await s.fill('form:has([value=fix]) [name=note]', 'ověření návodu'); await Promise.all([s.waitForNavigation(), s.click('form:has([value=fix]) button[type=submit]')]);
      await admin.goto(T + '/admin/uredni-posta'); await admin.waitForTimeout(600); await shot(admin.locator('#nova'), 'posta-1-nahrat.jpg', 620);
      await admin.setInputFiles('#nova [type=file]', { name: 'zprava.zfo', mimeType: 'application/octet-stream', buffer: fs.readFileSync(f('zprava.zfo')) }); await admin.click('#nova button[type=submit]');
      await admin.waitForSelector('text=Hlídat tento termín'); const id = sql('SELECT MAX(id) FROM upo_msgs'); const U = T + '/admin/uredni-posta/' + id; const t = await text(admin);
      check(t.includes('Oznámení o zahájení řízení') && t.includes('Městský úřad Vzorov') && t.includes('MUV/77') && t.includes('doručeno ' + cz(day(-2))) && t.includes('oznameni.csv'), 'ze souboru zfo web přečetl odesílatele, číslo jednací, den doručení a přílohu: ' + t.slice(0, 300));
      step('Ze souboru .zfo web sám přečetl odesílatele, předmět, číslo jednací, den doručení a vyjmul přílohu.');
      check(await admin.inputValue('[name=deadline] >> nth=0') === day(8) && t.includes(quote) && !t.includes('ve zprávě nenašel'), 'lhůta 10 dnů od doručení s ověřenou citací: ' + await admin.inputValue('[name=deadline] >> nth=0'));
      check(sql(`SELECT deadline FROM upo_msgs WHERE id = ${id}`) === '', 'bez potvrzení se termín nehlídá');
      await admin.goto(U); await admin.waitForTimeout(900); await shot(admin.locator('main'), 'posta-2-zprava.jpg', 820);
      await go('button:has-text("Hlídat tento termín")'); check(sql(`SELECT deadline FROM upo_msgs WHERE id = ${id}`) === day(8), 'potvrzený termín: ' + await fl());
      step('AI našla lhůtu 10 dnů, web k ní dopočítal datum od doručení a začal ji hlídat až po potvrzení.');
      await admin.goto(T + '/admin/uredni-posta'); check((await text(admin)).includes('Odpovědět do ' + cz(day(8))), 'termín je v seznamu');
      await admin.setInputFiles('#nova [type=file]', { name: 'znovu.zfo', mimeType: 'application/octet-stream', buffer: fs.readFileSync(f('zprava.zfo')) }); await go('#nova button[type=submit]'); check((await fl()).includes('už tu máte') && sql('SELECT MAX(id) FROM upo_msgs') === id, 'stejná zpráva se nezaloží dvakrát');
      await go('button:has-text("Označit jako vyřízené")'); check((await text(admin)).includes('Vyřízené (') && sql(`SELECT status FROM upo_msgs WHERE id = ${id}`) === 'done', 'vyřízená zpráva se přesunula');
      step('Stejná zpráva se podruhé nezaložila a vyřízená se přesunula mezi Vyřízené.');
      await owner.goto(U); check(!(await text(owner, 'body')).includes('Městský úřad Vzorov'), 'obyvatel bez správy zprávu nevidí');
      await admin.goto(U); await admin.locator('details:has([name=note])').evaluate((d) => { d.open = true; }); await go('button:has-text("Smazat zprávu")'); check(sql(`SELECT COUNT(*) FROM upo_files WHERE msg_id = ${id}`) === '0', 'smazaná zpráva i soubory');
      aiSrv.close(); delete cfg.ai; if (aiCfg) cfg.ai = aiCfg; writeConfig();
    };

    // ---------- Papíry domu ----------
    // Samostatná funkce (OVERIT_ONLY=papiry-domu); co z papírů vznikne, na konci smaže.
    const overitPapiry = async () => {
      begin('papiry-domu', 'Čtení papírů se zkouší s náhradní službou AI, která vrací připravenou odpověď; jak přesně AI přečte Vaše papíry, proto ověřené není. Fotoaparát telefonu a mobilní aplikaci běh nezkouší, soubory vybírá v prohlížeči.');
      const go = (sel) => Promise.all([admin.waitForNavigation(), admin.click(sel)]); const fl = async () => (await admin.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
      const day = (n) => new Date(Date.now() + n * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
      const papir = async (lines) => { const p = await admin.context().newPage(); await p.setViewportSize({ width: 700, height: 950 }); await p.setContent(`<body style="font:22px serif;padding:60px;background:#fff">${lines.map((l) => `<p>${l}</p>`).join('')}</body>`); const b = await p.screenshot({ type: 'jpeg' }); await p.close(); return b; };
      const D = [{ files: [1, 2], kind: 'smlouva', title: 'Smlouva o úklidu', category: 'zakladni', doc_date: day(-700), summary: 'Úklid společných prostor dvakrát týdně, okna čtyřikrát ročně.', firm: { name: 'Čistý vchod s.r.o.', field: 'Úklid', email: 'uklid@example.com' }, smlouva: { subject: 'Úklid chodeb a schodiště', number: 'U-17', start_date: day(-700), end_date: day(200), notice_value: 3, notice_unit: 'm', auto_renew: true, renew_months: 12, price: 4500, price_period: 'month', price_vat: 'net' } },
        { files: [3], kind: 'revize', title: 'Zpráva o revizi hromosvodu', category: 'technicke', doc_date: day(-400), summary: 'Hromosvod je schopný provozu.', firm: { name: 'Revize Vzorek' }, revize: { key: '', subject: 'Zkušební revize hromosvodu', done_date: day(-400), next_date: day(900), findings: ['Uvolněná svorka na svodu č. 2'] }, unsure: ['číslo zprávy'] },
        { files: [4], kind: 'faktura', title: 'Faktura za opravu čerpadla', category: 'oznameni', doc_date: day(-300), summary: 'Výměna oběhového čerpadla.', firm: { name: 'Topení Příklad s.r.o.' }, terms: [{ title: 'Končí záruka na oběhové čerpadlo', date: day(300) }] }];
      let asked = 0; const aiSrv = http.createServer((req, res) => { req.on('data', () => {}); req.on('end', () => { if (req.url.startsWith('/ares')) { res.writeHead(200, { 'Content-Type': 'application/json' }); return res.end(JSON.stringify({ ico: '00000019', obchodniJmeno: 'SVJ Zahradní 12', pravniForma: '145' })); } asked++; res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ id: 'msg_1', type: 'message', role: 'assistant', model: 'zkouska', content: [{ type: 'text', text: JSON.stringify({ docs: D }) }], stop_reason: 'end_turn', stop_sequence: null, usage: { input_tokens: 9000, output_tokens: 900 } })); }); });
      await new Promise((ok) => aiSrv.listen(0, '127.0.0.1', ok)); const aiCfg = cfg.ai; setCfg('ai', { api_key: 'zkouska', base_url: `http://127.0.0.1:${aiSrv.address().port}` });
      await admin.goto(T + '/admin/papiry'); /* v celém běhu už má dům kredit z dřívějších částí */ if (ONLY.length) check((await text(admin)).includes('AI přečte staré papíry domu') && !(await admin.locator('[data-papiry]').count()), 'dům bez kreditu vidí, co AI udělá, a nahrávat nemůže');
      const ico = sql("SELECT value FROM settings WHERE key = 'ico'"); const aresCfg = cfg.ares; setCfg('ares', { base_url: `http://127.0.0.1:${aiSrv.address().port}/ares` });
      check((await text(admin)).includes('platné IČO'), 'bez IČO web řekne, proč zdarma nečte'); run("DELETE FROM settings WHERE key = 'ico'"); run("INSERT INTO settings (key, value) VALUES ('ico', '00000019')");
      await admin.goto(T + '/admin/papiry');
      check((await text(admin)).includes('Prvních 20 stránek přečteme zdarma, zbývá 20'), 'dům s IČO čte prvních 20 stránek zdarma');
      const F = [['smlouva-1.jpg', ['SMLOUVA O ÚKLIDU č. U-17', 'Čistý vchod s.r.o.']], ['smlouva-2.jpg', ['Cena 4 500 Kč měsíčně bez DPH', 'Podpisy']], ['hromosvod.jpg', ['ZPRÁVA O REVIZI HROMOSVODU']], ['faktura.jpg', ['FAKTURA', 'oběhové čerpadlo']]];
      const pick = []; for (const [name, l] of F) pick.push({ name, mimeType: 'image/jpeg', buffer: await papir(l) });
      await admin.setInputFiles('.pap-drop input', pick.slice(0, 1)); await admin.setInputFiles('.pap-drop input', pick.slice(1)); check((await admin.locator('[data-pap-list] li').count()) === 4, 'fotky vybrané nadvakrát se sbírají do jednoho seznamu');
      await shot(admin.locator('#nahrat'), 'papiry-1-nahrani.jpg', 700);
      await Promise.all([admin.waitForNavigation({ timeout: 30000 }), admin.click('[data-pap-send] button')]); check(asked === 1 && (await admin.locator('.pap-doc').count()) === 3, `čtyři fotky přečtené jedním čtením jako tři papíry: ${asked}, ${await admin.locator('.pap-doc').count()}`);
      check(+sql("SELECT COUNT(*) FROM modf_contracts WHERE number = 'U-17'") === 0, 'bez potvrzení se nic neuloží'); check((await admin.locator('.pap-doc.is-check .pap-warn').textContent()).includes('číslo zprávy'), 'nejistý údaj je zvýrazněný');
      step('Čtyři vyfocené stránky, vybrané nadvakrát, se nahrály a přečetly jako tři papíry; do potvrzení se neuložilo nic.');
      const doc = admin.locator('.pap-doc').first(); await doc.locator('summary').click(); await shot(doc, 'papiry-2-navrh.jpg', 900);
      const typ = await doc.locator('a:has-text("Zobrazit papír")').evaluate(async (a) => (await fetch(a.href)).headers.get('content-type')); check(typ === 'application/pdf', 'dvě stránky smlouvy jsou jedno PDF: ' + typ);
      await admin.click('.pap-all button'); const okBtn = admin.locator('dialog[open] button.btn:not(.btn-ghost)'); if (await okBtn.count()) await okBtn.first().click(); await admin.waitForSelector('.flash:has-text("uložených papírů: 2")'); check((await admin.locator('.pap-doc').count()) === 1, 'papír s upozorněním čeká na kontrolu: ' + await fl());
      check(sql("SELECT price_vat || price FROM modf_contracts WHERE number = 'U-17'").startsWith('net4500') && +sql("SELECT COUNT(*) FROM tasks WHERE title = 'Končí záruka na oběhové čerpadlo'") === 1, 'smlouva s cenou a termín záruky jsou uložené');
      await admin.locator('.pap-doc button[value=apply]').click(); await admin.waitForSelector('.flash:has-text("revize")'); check(sql("SELECT next_date FROM maintenance WHERE title = 'Zkušební revize hromosvodu'") === day(900), 'revize s příštím termínem: ' + await fl());
      await admin.locator('.pap details').evaluateAll((x) => x.forEach((y) => { y.open = true; })); await shot(admin.locator('section:has(h2:text-is("Uložené papíry"))'), 'papiry-3-ulozene.jpg', 700);
      step('Dva papíry bez upozornění se uložily najednou, třetí po kontrole. Vznikla smlouva, dodavatel, revize se závadou a termín záruky; faktura zůstala u výboru.');
      run("DELETE FROM modf_contracts WHERE number = 'U-17'"); run("DELETE FROM suppliers WHERE name = 'Čistý vchod s.r.o.'"); run("DELETE FROM tasks WHERE title = 'Končí záruka na oběhové čerpadlo'"); run("DELETE FROM maintenance WHERE title = 'Zkušební revize hromosvodu'"); run('DELETE FROM pap_docs'); run('DELETE FROM pap_files'); run("DELETE FROM settings WHERE key = 'ico'"); run(`INSERT INTO settings (key, value) VALUES ('ico', '${ico}')`);
      check(psql('SELECT pages FROM ai_free') === '4', 'čtyři stránky odečtené ze čtení zdarma'); step('Čtení šlo nejdřív zdarma: ze dvaceti stránek ubyly čtyři.');
      aiSrv.close(); delete cfg.ai; if (aiCfg) cfg.ai = aiCfg; delete cfg.ares; if (aresCfg) cfg.ares = aresCfg; writeConfig();
    };

    // ---------- Hledání ve skenech ----------
    // Samostatná funkce (OVERIT_ONLY=hledani-ve-skenech); nahrané dokumenty na konci smaže. Čte skutečná knihovna z assets/vendor/cteni-skenu.
    const overitSkeny = async () => {
      begin('hledani-ve-skenech', 'Čtení se zkouší skutečně, v prohlížeči Chromium na smyšlené smlouvě vytištěné písmem počítače, mírně pootočené a uložené jako obrázek. Safari, Firefox, skutečný telefon ani mobilní aplikaci běh nezkouší. Jak dobře se přečte Váš sken, záleží na jeho kvalitě.');
      const sken = async (lines) => { const p = await admin.context().newPage(); await p.setViewportSize({ width: 800, height: 1130 }); await p.setContent(`<body style="margin:0;background:#f4f2ec"><div style="font:19px/1.7 serif;padding:80px 90px;color:#222;transform:rotate(.5deg)">${lines.map((x) => `<p>${x}</p>`).join('')}</div>`); const buf = await p.screenshot({ type: 'jpeg', quality: 70 }); await p.close(); return buf; };
      // Sken jako ze skeneru: PDF, ve kterém je na každé stránce jen obrázek a žádný text.
      const pdf = (imgs) => { const parts = [Buffer.from('%PDF-1.4\n')], at = []; const obj = (n, head, data) => { at[n] = parts.reduce((a, x) => a + x.length, 0); parts.push(Buffer.from(`${n} 0 obj\n${head}`), ...(data ? [Buffer.from('\nstream\n'), data, Buffer.from('\nendstream')] : []), Buffer.from('\nendobj\n')); };
        obj(1, '<</Type/Catalog/Pages 2 0 R>>'); obj(2, `<</Type/Pages/Count ${imgs.length}/Kids[${imgs.map((_, i) => `${3 + i * 3} 0 R`).join(' ')}]>>`);
        imgs.forEach((im, i) => { const n = 3 + i * 3, c = Buffer.from('q 595 0 0 842 0 0 cm /I Do Q'); obj(n, `<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents ${n + 1} 0 R/Resources<</XObject<</I ${n + 2} 0 R>>>>>>`); obj(n + 1, `<</Length ${c.length}>>`, c); obj(n + 2, `<</Type/XObject/Subtype/Image/Width 1600/Height 2260/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length ${im.length}>>`, im); });
        const x = parts.reduce((a, y) => a + y.length, 0); parts.push(Buffer.from(`xref\n0 ${at.length}\n0000000000 65535 f \n${at.slice(1).map((o) => String(o).padStart(10, '0') + ' 00000 n \n').join('')}trailer<</Size ${at.length}/Root 1 0 R>>\nstartxref\n${x}\n%%EOF`)); return Buffer.concat(parts); };
      const nahraj = async (page, title, file) => { await page.goto(T + '/admin/dokumenty/novy'); await page.setInputFiles('main form input[type=file]', file); await page.fill('main form [name=title]', title); await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]); return +sql('SELECT MAX(id) FROM documents'); };
      const aiCfg = cfg.ai; delete cfg.ai; writeConfig(); const chyby = []; admin.on('pageerror', (e) => chyby.push(String(e))); admin.on('console', (m) => { if (m.type() === 'error') chyby.push(m.text()); });
      const s1 = await sken(['SMLOUVA O ÚKLIDU', 'Společenství vlastníků Zahradní 12 a Čistý vchod s.r.o. uzavírají tuto smlouvu o pravidelném úklidu společných prostor.', 'Úklid schodiště proběhne každý čtvrtek, mytí oken čtyřikrát ročně.']);
      const s2 = await sken(['Závěrečná ustanovení', 'Výpovědní lhůta činí tři měsíce a začíná prvním dnem následujícího měsíce.', 'Příloha: ceník mimořádných prací.']);
      // Prohlížeč, který soubor nahraje, ho hned nečte: seznam se otevře až po nahrání všech.
      await admin.route('**/admin/dokumenty/skeny*', (r) => r.fulfill({ json: { ok: true, docs: [] } }));
      // V celém běhu zůstaly v domě dokumenty bez textu z dřívějších částí: označí se jako přečtené, ať se počítají jen ty nahrané tady.
      await admin.goto(T + '/admin/dokumenty'); run("INSERT INTO doc_scans (document_id, file_key, read_at) SELECT id, filename, '2000-01-01 00:00:00' FROM documents WHERE filename <> '' AND id NOT IN (SELECT document_id FROM doc_scans)");
      const id1 = await nahraj(admin, 'Smlouva 2019', { name: 'sken0001.pdf', mimeType: 'application/pdf', buffer: pdf([s1, s2]) });
      const id2 = await nahraj(admin, 'Vyhláška ve výtahu', { name: 'foto.jpg', mimeType: 'image/jpeg', buffer: await sken(['UPOZORNĚNÍ', 'Kočárky odkládejte pouze do kočárkárny vedle sklepa.', 'Děkujeme, výbor společenství.']) });
      const id3 = await nahraj(admin, 'Fotka domu', { name: 'dum.jpg', mimeType: 'image/jpeg', buffer: await (async () => { const p = await admin.context().newPage(); await p.setContent('<body style="margin:0;height:700px;background:linear-gradient(#9cf,#4a7)">'); const x = await p.screenshot({ type: 'jpeg' }); await p.close(); return x; })() });
      await admin.unroute('**/admin/dokumenty/skeny*');
      const hledej = async (page, q) => { await page.goto(T + '/hledat?q=' + encodeURIComponent(q)); return text(page); };
      check(!(await hledej(admin, 'výpovědní lhůta tři měsíce')).includes('Smlouva 2019'), 'před čtením hledání sken nenajde');
      // Telefon: samo nezačne, čeká na klepnutí.
      const tel = await (await b.newContext({ ...devices['iPhone 13'], defaultBrowserType: undefined, locale: 'cs-CZ', storageState: await admin.context().storageState() })).newPage();
      await tel.goto(T + '/admin/dokumenty'); await tel.waitForSelector('#skeny:not([hidden])'); await tel.waitForTimeout(800);
      check(await tel.isVisible('[data-scan-start]') && (await tel.textContent('[data-scan-status]')).includes('3 dokumenty'), 'na telefonu čeká na klepnutí'); await tel.context().close();
      const t0 = Date.now(); await admin.goto(T + '/admin/dokumenty'); await admin.waitForFunction(() => document.querySelector('[data-scan-status]').textContent.startsWith('Hotovo') || document.querySelector('[data-scan-status]').textContent.includes('nepovedlo'), null, { timeout: 90000 });
      const stav = await admin.textContent('[data-scan-status]'); console.log('  čtení 4 stránek: ' + Math.round((Date.now() - t0) / 1000) + ' s; ' + stav);
      check(stav.includes('Přečtené dokumenty: 2. Bez čitelného textu: 1.'), 'přečetl dva skeny: ' + stav); await shot(admin.locator('#skeny'), 'skeny-1-cteni.jpg', 500);
      const c1 = sql('SELECT content FROM documents WHERE id = ' + id1), c2 = sql('SELECT content FROM documents WHERE id = ' + id2); if (process.env.SKENY_VYPIS) console.log(c1 + '\n---\n' + c2);
      check(/Výpovědní lhůta činí tři měsíce/.test(c1) && /Čistý vchod s\.r\.o\./.test(c1) && /každý čtvrtek/.test(c1), 'obě stránky smlouvy s háčky a čárkami'); check(/kočárkárny vedle sklepa/.test(c2), 'fotka vyhlášky'); check(sql('SELECT content FROM documents WHERE id = ' + id3) === '', 'z fotky bez textu nic nevzniklo');
      check((await hledej(admin, 'výpovědní lhůta tři měsíce')).includes('Smlouva 2019'), 'hledání najde sken podle slov uvnitř'); await shot(admin.locator('main'), 'skeny-2-hledani.jpg', 620);
      await admin.goto(T + '/admin/dokumenty'); await admin.waitForLoadState('networkidle'); check(!(await admin.locator('#skeny:visible').count()), 'podruhé už se nic nečte'); check(!chyby.length, 'bez chyb skriptu: ' + chyby.join(' | '));
      step('Dvoustránková naskenovaná smlouva a fotka vyhlášky se přečetly v prohlížeči a hledání je našlo podle slov uvnitř. Fotka bez textu nic nepřidala. Na telefonu čtení čeká na klepnutí.');
      for (const id of [id1, id2, id3]) { run('DELETE FROM documents WHERE id = ' + id); run('DELETE FROM doc_scans WHERE document_id = ' + id); } run("DELETE FROM doc_scans WHERE read_at = '2000-01-01 00:00:00'"); if (aiCfg) cfg.ai = aiCfg; writeConfig();
    };

    // ---------- Sdílení elektřiny ----------
    // Samostatná funkce (OVERIT_ONLY=sdileni-elektriny); data o sdílení na konci smaže.
    const overitSdileni = async () => {
      begin('sdileni-elektriny', 'Běh zkouší nahrání na smyšleném souboru, který jsme sestavili podle veřejných popisů. Skutečný soubor z portálu EDC jsme neměli, jeho podoba proto ověřená není. Kroky v portálu EDC vycházejí z jeho uživatelského manuálu ze září 2026, běh je nezkouší.');
      const go = (sel) => Promise.all([admin.waitForNavigation(), admin.click(sel)]); const fl = async () => (await admin.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
      const now = new Date(); const y = now.getMonth() ? now.getFullYear() : now.getFullYear() - 1, m = now.getMonth() || 12; const ym = `${y}-${String(m).padStart(2, '0')}`; const dni = new Date(y, m, 0).getDate();
      const V = '859182400900000801', O = ['859182400900000811', '859182400900000812', '859182400900000813']; const cz = (v) => v.toFixed(2).replace('.', ',');
      const csv = (chyba = 1) => { const r = ['Datum;Cas od;Cas do;' + [[V, 'D'], ...O.map((x) => [x, 'O'])].map(([e, k]) => `IN-${e}-${k};OUT-${e}-${k}`).join(';')];
        for (let d = 1; d <= dni; d++) for (let q = 0; q < 96; q++) { const t = (n) => `${String(Math.floor(n / 4) % 24).padStart(2, '0')}:${String((n % 4) * 15).padStart(2, '0')}`; const s = q > 36 && q < 60 ? [.1, .05, .08] : [0, 0, 0]; const c = s.reduce((a, x) => a + x, 0);
          r.push([`${String(d).padStart(2, '0')}.${String(m).padStart(2, '0')}.${y}`, t(q), t(q + 1), cz(c * chyba * 1.2), cz(c * chyba * .2), ...s.flatMap((x) => [cz(-.15), cz(-.15 + x)])].join(';')); } return { name: 'sdileni.csv', mimeType: 'text/csv', buffer: Buffer.from('\uFEFF' + r.join('\r\n')) }; };
      const nahraj = async (f) => { await admin.goto(T + '/admin/odecty/sdileni'); await admin.setInputFiles('#nahrat input[type=file]', f); await go('#nahrat button'); return fl(); };
      await admin.goto(T + '/admin/odecty'); check(await admin.isVisible('.page-head a[href$="/admin/odecty/sdileni"]'), 'odkaz z odečtů');
      let z = await nahraj({ name: 'platby.csv', mimeType: 'text/csv', buffer: Buffer.from('Datum;Platba\n01.01.2026;500') }); check(z.includes('nenašli sloupce'), 'cizí soubor odmítne: ' + z);
      z = await nahraj(csv(3)); check(z.includes('Uloženo') && z.includes('Obyvatelům zatím neukazujeme') && z.includes('přiřaďte'), 'součty nesedí, web je neukáže: ' + z);
      z = await nahraj(csv()); check(z.includes('Uloženo') && !z.includes('neukazujeme'), 'opravený soubor sedí: ' + z);
      const unit = sql("SELECT uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.role = 'admin' LIMIT 1") || sql('SELECT MIN(id) FROM units'); const dalsi = sql(`SELECT MIN(id) FROM units WHERE id <> ${unit}`);
      const pridal = +sql(`SELECT COUNT(*) FROM user_units WHERE unit_id = ${unit} AND user_id = (SELECT MIN(id) FROM users WHERE role = 'admin')`) === 0; if (pridal) run(`INSERT INTO user_units (user_id, unit_id) VALUES ((SELECT MIN(id) FROM users WHERE role = 'admin'), ${unit})`);
      await admin.goto(T + '/admin/odecty/sdileni'); await admin.selectOption(`[name="unit[${O[0]}]"]`, unit); await admin.selectOption(`[name="unit[${O[1]}]"]`, dalsi); await admin.selectOption(`[name="unit[${O[2]}]"]`, '0'); await admin.fill('[name=price]', '5,20');
      await shot(admin.locator('#mista'), 'sdileni-1-mista.jpg', 700); await go('#mista button[type=submit]'); check((await fl()).includes('Uloženo'), 'byty uložené');
      check((await text(admin)).includes('součty sedí') && (await text(admin)).includes('Společné prostory'), 'měsíc sedí a byty mají čísla'); await shot(admin.locator('section[aria-labelledby=byty]'), 'sdileni-2-byty.jpg', 700);
      const ceka = (.1 * 23 * dni).toFixed(1).replace('.', ','); await admin.goto(T + '/odecty'); const byt = (await text(admin, '#elektrina')).replace(/\s/g, ' '); check(byt.includes(ceka + ' kWh') && byt.includes('Odhad úspory'), `obyvatel vidí ${ceka} kWh: ` + byt.slice(0, 200));
      step('Cizí soubor web odmítl. Soubor, kde součty nesedí, uložil, ale obyvatelům ho neukázal. Po nahrání správného souboru se místa přiřadila k bytům a obyvatel uviděl svůj podíl s odhadem úspory.');
      for (const t of ['sdi_eans', 'sdi_months', 'sdi_ok']) run('DELETE FROM ' + t); run("DELETE FROM settings WHERE key = 'sdi_price'"); if (pridal) run(`DELETE FROM user_units WHERE unit_id = ${unit} AND user_id = (SELECT MIN(id) FROM users WHERE role = 'admin')`);
    };

    // ---------- Velká oprava ----------
    // Samostatná funkce (OVERIT_ONLY=velka-oprava); založenou opravu, shromáždění a aktualitu na konci smaže.
    const overitOpravu = async () => {
      begin('velka-oprava', 'Běh pracuje s vymyšlenou opravou a třemi smyšlenými nabídkami. Čtení a srovnání nabídek se zkouší s náhradní službou AI, která vrací připravenou odpověď; jak přesně AI přečte Vaše nabídky, proto ověřené není. Limit výboru, působnost shromáždění a pravidla pro převzetí jsou výklad předpisů uvedených v článku, běh je neověřuje. Připomenutí konce záruky a termínů vad hlídá unit test.');
      const go = (sel) => Promise.all([admin.waitForNavigation(), admin.click(sel)]); const fl = async () => (await admin.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
      const day = (n) => new Date(Date.now() + n * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
      const krok = async (t) => (await admin.locator('.opr-kroky > li', { has: admin.locator(`strong:text-is("${t}")`) }).getAttribute('class')); const naRade = async () => (await admin.locator('#postup > p strong').first().textContent()).trim();
      await admin.goto(T + '/admin/opravy/nova'); await admin.fill('[name=title]', 'Oprava střechy nad vchodem A'); await admin.fill('main [name=description]', 'Zatéká u komína. Výměna krytiny a oplechování.'); await admin.fill('[name=estimate]', '300000'); await go('button:has-text("Uložit opravu")');
      const id = sql("SELECT MAX(id) FROM opr_repairs"); const O = T + '/admin/opravy/' + id; await admin.goto(O);
      const limit = +sql('SELECT COUNT(*) FROM units') * 1000; const postup = (await text(admin, '#postup')).replace(/\s/g, ' ');
      check(postup.includes(`Výbor smí sám rozhodnout do ${limit.toLocaleString('cs-CZ').replace(/\s/g, ' ')} Kč`) && await krok('Schválení shromážděním') !== null, 'web spočítal limit výboru a přidal krok shromáždění: ' + postup.slice(0, 400));
      await shot(admin.locator('#postup'), 'oprava-1-postup.jpg', 760);
      step(`Oprava s odhadem 300 000 Kč založená; web spočítal limit výboru ${limit.toLocaleString('cs-CZ')} Kč a ukázal, že rozhoduje shromáždění.`);
      // Službu AI zastupuje místní server: podle textu nabídky vrátí připravené údaje, na srovnání tabulku.
      const N = { 'Střechy Vzor': [285000, ['lešení', 'odvoz suti'], [], 60], 'Klempířství Ukázka': [262000, ['oplechování'], ['lešení'], 36], 'Tesařství Příklad': [310000, ['lešení', 'výměna latí'], [], 84] }; const asked = [];
      const aiSrv = http.createServer((req, res) => { let q = ''; req.on('data', (c) => { q += c; }); req.on('end', () => { asked.push(q); let d;
        if (q.includes('id nabídky')) { const ids = sql(`SELECT group_concat(id, ';') FROM (SELECT id FROM opr_offers WHERE repair_id = ${id} ORDER BY id)`).split(';'); const row = (item, v) => ({ item, values: Object.fromEntries(ids.map((x, i) => [x, v[i]])) });
          d = { rows: [row('Lešení', ['ano', 'ne', 'ano']), row('Odvoz suti', ['ano', 'neuvedeno', 'neuvedeno']), row('Výměna latí', ['neuvedeno', 'neuvedeno', 'ano'])], questions: [{ id: +ids[1], text: 'Kolik bude stát lešení a odvoz suti?' }] };
        } else { const f = Object.keys(N).find((x) => q.includes('Nabídka firmy ' + x)); const [price, inc, exc, w] = N[f]; d = { supplier: f, price_net: price, price_gross: Math.round(price * 1.12), vat_rate: 12, firm: 'pevna', items: [{ name: 'Krytina', amount: price - 80000 }, { name: 'Práce', amount: 80000 }], includes: inc, excludes: exc, deadline: day(120), term: '', warranty_months: w, valid_until: day(60), advance_percent: 30, payment: '', note: '' }; }
        res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ id: 'msg_1', type: 'message', role: 'assistant', model: 'zkouska', content: [{ type: 'text', text: JSON.stringify(d) }], stop_reason: 'end_turn', stop_sequence: null, usage: { input_tokens: 900, output_tokens: 200 } })); }); });
      await new Promise((ok) => aiSrv.listen(0, '127.0.0.1', ok)); const aiCfg = cfg.ai; setCfg('ai', { api_key: 'zkouska', base_url: `http://127.0.0.1:${aiSrv.address().port}` });
      await s.goto(BASE + '/sprava/kredit'); await s.selectOption('form:has([value=fix]) [name=tenant]', 'dum'); await s.fill('form:has([value=fix]) [name=amount]', '20'); await s.fill('form:has([value=fix]) [name=note]', 'ověření návodu'); await Promise.all([s.waitForNavigation(), s.click('form:has([value=fix]) button[type=submit]')]);
      await admin.goto(O); await admin.setInputFiles('#vyber input[name="doc[]"]', Object.keys(N).map((f, i) => ({ name: `nabidka-${i + 1}.csv`, mimeType: 'text/csv', buffer: Buffer.from(`Nabídka firmy ${f}\nPoložka;Kč\nKrytina;${N[f][0] - 80000}\nPráce;80000\n`) })));
      await go('button:has-text("Nahrát a přečíst")'); await admin.waitForFunction(() => !location.search.includes('cteni') && document.readyState === 'complete'); check(asked.length === 3 && (await admin.locator('.opr-navrhy fieldset').count()) === 3, 'tři nabídky přečtené: ' + await fl());
      check(+sql(`SELECT COUNT(*) FROM opr_offers WHERE repair_id = ${id}`) === 0, 'bez potvrzení se nic neuloží');
      await admin.waitForTimeout(900); await shot(admin.locator('.opr-navrhy fieldset').nth(1), 'oprava-2-nabidky.jpg', 760); await go('button:has-text("Uložit vybrané nabídky")');
      check((await admin.locator('#vyber table').first().locator('tbody tr').count()) === 3 && +sql(`SELECT price FROM opr_offers WHERE repair_id = ${id} AND supplier_name = 'Klempířství Ukázka'`) === 262000, 'nabídky uložené s cenou bez DPH: ' + await fl());
      step('Tři nahrané nabídky přečtené, zkontrolované a uložené; do potvrzení se neuložilo nic.');
      await go('button:has-text("Srovnat rozsah nabídek")'); const sr = await text(admin, '#srovnani'); check(sr.includes('Lešení') && sr.includes('Kolik bude stát lešení a odvoz suti?'), 'srovnání rozsahu a otázka pro firmu: ' + sr.slice(0, 200));
      await admin.waitForTimeout(900); await shot(admin.locator('#srovnani'), 'oprava-3-srovnani.jpg', 760); aiSrv.close(); delete cfg.ai; if (aiCfg) cfg.ai = aiCfg; writeConfig();
      const firma = await admin.locator('#vyber [name=offer_id] option', { hasText: 'Střechy Vzor' }).getAttribute('value'); await admin.selectOption('#vyber [name=offer_id]', firma); await admin.fill('#vyber [name=reason]', 'Pevná cena včetně lešení a odvozu suti.'); await go('button:has-text("Vybrat dodavatele")');
      check((await text(admin, '#vyber')).includes('Vybraná firma: Střechy Vzor') && await naRade() === 'Schválení shromážděním', 'po výběru je na řadě shromáždění: ' + await naRade());
      step('Srovnání ukázalo, že v nejlevnější nabídce chybí lešení; vybraná firma a cena se převzaly do opravy.');
      await admin.goto(T + '/admin/terminy/novy?druh=shromazdeni'); await admin.fill('[name=title]', 'Shromáždění k opravě střechy'); await admin.fill('[name=event_date]', day(45)); await admin.fill('[name=event_time]', '18:00'); await admin.fill('[name=place]', 'Kočárkárna'); await admin.fill('[name=program]', '- Zahájení\n- Diskuze\n- Závěr'); await go('main form button[type=submit]');
      const ev = sql("SELECT id FROM events WHERE title = 'Shromáždění k opravě střechy'"); await admin.goto(O); await admin.selectOption('#postup [name=event_id]', ev); const motion = await admin.inputValue('#postup [name=motion]'); await go('button:has-text("Přidat bod k hlasování")');
      check(motion.includes('Střechy Vzor') && (await fl()).includes('Bod je v programu'), 'bod v programu s firmou a cenou: ' + motion); await admin.goto(T + '/admin/shromazdeni/' + ev); check((await text(admin, '#program')).includes('Oprava domu: Oprava střechy nad vchodem A'), 'bod je na stránce shromáždění');
      await admin.goto(O); await admin.locator('#postup details:has([name=approved_on])').last().evaluate((d) => { d.open = true; }); await admin.fill('#postup [name=approved_on]', day(0)); await go('#postup form[action$="/schvaleno"] button'); check((await krok('Schválení shromážděním')).includes('is-hotovo'), 'schválení zapsané');
      step('Oprava se přidala do programu shromáždění jako bod k hlasování s návrhem usnesení; datum schválení šlo zapsat i ručně.');
      await admin.goto(O); await go('#sousede a:has-text("Zeptat se sousedů anketou")'); check((await admin.inputValue('[name=title]')).includes('kdy by Vám práce vyhovovaly') && (await admin.inputValue('[name=options]')).split('\n').length >= 3, 'anketa předvyplněná'); await go('button:has-text("Uložit anketu")');
      const sv = sql(`SELECT survey_id FROM opr_links WHERE repair_id = ${id}`); check(+sv > 0 && (await text(admin, '#sousede')).includes('Anketa:'), 'anketa patří k opravě: ' + await text(admin, '#sousede'));
      const O2 = await (async () => { await admin.goto(T + '/admin/opravy/nova'); await admin.fill('[name=title]', 'Výměna vchodových dveří'); await admin.fill('[name=estimate]', '280000'); await go('button:has-text("Uložit opravu")'); return sql('SELECT MAX(id) FROM opr_repairs'); })();
      await admin.goto(T + '/admin/opravy/' + O2); await go('#postup a:has-text("Hlasovat mimo zasedání")'); check((await admin.inputValue('[name=items]')).includes('Výměna vchodových dveří'), 'návrh usnesení předvyplněný'); await admin.uncheck('[name=announce]'); await go('button:has-text("Uložit a spustit hlasování")');
      check((await text(admin)).includes('Doplňte místa označená [doplnit]') && +sql(`SELECT COUNT(*) FROM opr_links WHERE repair_id = ${O2} AND poll_id > 0`) === 0, 'nedoplněný návrh web nespustí');
      await admin.fill('[name=body]', 'Dveře jsou v havarijním stavu. Podklady jsou k nahlédnutí v Dokumentech.'); await admin.fill('[name=items]', 'Shromáždění schvaluje výměnu vchodových dveří za cenu nejvýše 280 000 Kč bez DPH.'); await admin.uncheck('[name=announce]'); await admin.check('[name=online]'); await admin.check('[name=rollam_statutes]'); await admin.fill('[name=rollam_statutes_ref]', 'čl. 9'); await go('button:has-text("Uložit a spustit hlasování")');
      const pl = sql(`SELECT poll_id FROM opr_links WHERE repair_id = ${O2}`); await admin.goto(T + '/admin/opravy/' + O2); check(+pl > 0 && (await text(admin, '#postup')).includes('Hlasuje se mimo zasedání do'), 'hlasování běží a oprava to ví');
      run(`INSERT INTO poll_votes (item_id, unit_id, choice) SELECT i.id, u.id, 'yes' FROM poll_items i, units u WHERE i.poll_id = ${pl}`); run(`UPDATE polls SET opens_at = '${day(-20)}', closes_at = '${day(-1)}' WHERE id = ${pl}`); await admin.goto(T + '/admin/opravy/' + O2); check((await krok('Schválení shromážděním')).includes('is-hotovo'), 'výsledek hlasování převzatý');
      run(`DELETE FROM polls WHERE id = ${pl}`); await go('button:has-text("Smazat opravu")');
      step('Anketa i hlasování mimo zasedání se založily z opravy předvyplněné; s nedoplněným návrhem se hlasování nespustilo a po jeho konci si oprava výsledek převzala.');
      await admin.goto(T + '/opravy'); check(!(await text(admin)).includes('Oprava střechy nad vchodem A'), 'bez zapnutí sousedé opravu nevidí'); await admin.goto(O); await go('button:has-text("Ukázat postup sousedům")'); await admin.goto(T + '/opravy');
      const dum = await text(admin, 'main'); check(dum.includes('Oprava střechy nad vchodem A') && !dum.includes('Kč') && !dum.includes('Klempířství') && !dum.includes('Zatéká'), 'sousedé vidí kroky bez cen, nabídek a popisu: ' + dum.slice(0, 300)); await admin.waitForTimeout(900); await shot(admin.locator('main .opr-postup').first(), 'oprava-5-sousede.jpg', 760);
      run(`DELETE FROM surveys WHERE id = ${sv}`); step('Postup se sousedům ukázal až po zapnutí, bez cen, nabídek a popisu.'); await admin.goto(O);
      await go('button:has-text("Označit jako objednané")'); check(sql(`SELECT status FROM opr_repairs WHERE id = ${id}`) === 'objednano', 'objednáno'); await go('a:has-text("Dát vědět domu")'); check((await admin.inputValue('[name=title]')).length > 5 && !(await admin.inputValue('[name=body]')).includes('Kč'), 'předvyplněná aktualita bez ceny');
      step('Po objednání web připravil aktualitu pro dům, bez ceny; nic se samo nezveřejnilo.');
      await admin.goto(O + '/prevzeti'); check(await admin.inputValue('[name=warranty_months]') === '60', 'záruka předvyplněná z nabídky'); await admin.fill('[name=cost]', '285000'); await admin.fill('[name="defect[0]"]', 'Chybí mřížka v okapovém svodu'); await admin.fill('[name="due[0]"]', day(14)); await admin.locator('[name="due[0]"]').blur();
      await admin.waitForTimeout(900); await shot(admin.locator('main form[action$="/prevzeti"]'), 'oprava-4-prevzeti.jpg', 760); await go('button:has-text("Zapsat převzetí")');
      check(sql(`SELECT status FROM opr_repairs WHERE id = ${id}`) === 'hotovo' && (await text(admin, '#postup')).includes('Záruka'), 'převzato: ' + await fl()); await admin.goto(O + '/protokol'); check((await text(admin)).includes('Chybí mřížka v okapovém svodu'), 'vada je v protokolu');
      await admin.goto(O + '/prevzeti'); await go('#vady button:text-is("odstraněno")'); check((await text(admin, '#vady')).includes('odstraněno '), 'vada odstraněná');
      step('Převzetí s jednou vadou zapsané, oprava je hotová, vada je v protokolu k tisku a po opravě šla označit jako odstraněná.');
      run(`DELETE FROM events WHERE id = ${ev}`); await admin.goto(O); await go('button:has-text("Smazat opravu")'); run("INSERT INTO modf_repairs (title, year, cost, priority, status, note) VALUES ('Výměna oken na schodišti', 2030, 640000, 2, 'planned', '')");
      await admin.goto(T + '/admin/plan-oprav'); await go('#opravy a:has-text("Začít opravu")'); check(await admin.inputValue('main [name=title]') === 'Výměna oken na schodišti' && (await admin.inputValue('[name=estimate]')).replace(/\s/g, '') === '640000', 'oprava předvyplněná z Plánu oprav'); run("DELETE FROM modf_repairs WHERE title = 'Výměna oken na schodišti'");
      step('Tlačítko Začít opravu v Plánu oprav předvyplnilo název a odhad ceny.');
      check(+sql(`SELECT COUNT(*) FROM opr_offer_docs WHERE repair_id = ${id}`) === 0, 'oprava smazaná i s nabídkami');
    };

    // ---------- Dopisy poštou ----------
    // Samostatná funkce (OVERIT_ONLY=dopisy-postou); shromáždění, vyúčtování i dopisy na konci smaže.
    const overitDopisy = async () => {
      begin('dopisy-postou', 'Místo České pošty odpovídá místní server ve tvaru odpovědí jejího zkušebního prostředí. Skutečný tisk, doručení a účet u pošty tím ověřené nejsou. Stav doručení vrací stejný místní server ve tvaru veřejné služby pošty, na skutečném dopise ověřený není. Odkaz na sledování zásilky vede na web pošty, běh ho neotevírá.');
      const go = (sel) => Promise.all([admin.waitForNavigation(), admin.click(sel)]); const fl = async () => (await admin.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
      const day = (n) => new Date(Date.now() + n * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' }); const got = []; let reject = '', state = '91', text2 = 'Dodání zásilky.';
      const credit = () => Number(psql("SELECT COALESCE(SUM(delta_h), 0) FROM credit_ledger WHERE tenant = 'dum'")); const led = psql("SELECT COALESCE(MAX(id), 0) FROM credit_ledger");
      const posta = http.createServer((req, res) => { const parts = []; req.on('data', (c) => parts.push(c)); req.on('end', () => { const body = Buffer.concat(parts).toString('utf8');
        if (req.url.startsWith('/stav?')) { res.writeHead(200, { 'Content-Type': 'application/json' }); return res.end(JSON.stringify(new URL(req.url, 'http://x').searchParams.get('idParcel').split(';').map((id, i) => ({ id, attributes: {}, states: { state: [{ id: '21', date: day(0), text: 'Podání.' }, i ? { id: '96', date: day(0), text: 'Adresát neznámý.' } : { id: state, date: day(0), text: text2 }] } })))); }
        if (req.url.endsWith('/podlist.php')) { res.writeHead(200, { 'Content-Type': 'application/pdf' }); return res.end('%PDF-1.4\n% podaci listek'); }
        const tag = (t) => (new RegExp(`<${t}>([^<]*)`).exec(body) || [])[1] || ''; got.push({ name: tag('adrosoba'), type: tag('typvyplatneho'), from: tag('odsulice') + ' ' + tag('odspsc'), body });
        const bad = reject !== '' && tag('adrosoba') === reject; res.writeHead(bad ? 400 : 200, { 'Content-Type': 'text/xml; charset=utf-8' });
        res.end(bad ? '<zakazka><chyby stav="1"><prenos stav="1"><chyba kod="-28"><popis>PSČ není validní</popis></chyba></prenos></chyby><kod_objednavky></kod_objednavky></zakazka>'
          : `<zakazka><chyby stav="0"></chyby><kod_objednavky>zk_${got.length}</kod_objednavky><podaci_cislo>${tag('typvyplatneho') === '100195' ? '' : 'RR27005609' + (10 + got.length) + 'F'}</podaci_cislo><datum_podani>${day(0)}</datum_podani></zakazka>`); }); });
      await new Promise((ok) => posta.listen(0, '127.0.0.1', ok));
      const before = psql("SELECT COALESCE((SELECT value FROM platform_settings WHERE key = 'beta_dopisy'), 'off')"); const addr = sql("SELECT value FROM settings WHERE key = 'address'");
      check((await admin.goto(T + '/admin/dopisy')).status() === 404, 'bez účtu u pošty stránka není');
      setCfg('dopisonline', { user: 'zkouska', password: 'zkouska', url: `http://127.0.0.1:${posta.address().port}`, track_url: `http://127.0.0.1:${posta.address().port}/stav` }); pset('beta_dopisy', 'on');
      await s.goto(BASE + '/sprava/kredit'); await s.selectOption('form:has([value=fix]) [name=tenant]', 'dum'); await s.fill('form:has([value=fix]) [name=amount]', '1000'); await s.fill('form:has([value=fix]) [name=note]', 'ověření návodu'); await Promise.all([s.waitForNavigation(), s.click('form:has([value=fix]) button[type=submit]')]);
      // Dvě jednotky bez e-mailu vlastníka: jedna s úplnou adresou, druhá bez ní.
      const free = sql("SELECT group_concat(id, ';') FROM (SELECT id FROM units WHERE id NOT IN (SELECT uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.kind = 'owner' AND u.active = 1 AND u.email <> '') ORDER BY id)").split(';').filter(Boolean);
      check(free.length >= 2, 'ukázkový dům má jednotky bez e-mailu: ' + free.length); const [u1, u2] = free; const old = [u1, u2].map((u) => [u, sql(`SELECT owner_contact FROM units WHERE id = ${u}`), sql(`SELECT owner_note FROM units WHERE id = ${u}`)]);
      run(`UPDATE units SET owner_note = 'Marie Vzorová', owner_contact = 'Marie Vzorová: Zkušební 5, 602 00 Brno' WHERE id = ${u1}`); run(`UPDATE units SET owner_note = 'Josef Příklad', owner_contact = '' WHERE id = ${u2}`);
      // Korespondenční adresa: vlastník ji zadá sám, výbor ji vidí a chybějící zapíše. Funguje i bez dopisů.
      pset('beta_dopisy', 'off'); await owner.goto(T + '/muj-ucet'); const A = '#korespondencni-adresa ';
      await owner.fill(A + '[name=street]', 'Lesní 7'); await owner.fill(A + '[name=city]', 'Brno'); await Promise.all([owner.waitForNavigation(), owner.click(A + 'button:has-text("Uložit adresu")')]); check((await text(owner)).includes('602 00 Brno“') && +sql('SELECT COUNT(*) FROM owner_addresses') === 0, 'adresu bez PSČ web neuloží');
      await owner.fill(A + '[name=city]', '616 00 Brno'); await Promise.all([owner.waitForNavigation(), owner.click(A + 'button:has-text("Uložit adresu")')]); check((await owner.inputValue(A + '[name=city]')) === '616 00 Brno', 'vlastník svou adresu vidí');
      await admin.goto(T + '/admin/adresy'); check((await text(admin)).includes('Lesní 7, 616 00 Brno'), 'výbor adresu vidí'); const miss = () => sql("SELECT COUNT(*) FROM owner_addresses WHERE source = 'vybor'");
      const jp = admin.locator('#adresy-table tr', { hasText: 'Josef Příklad' }); await jp.locator('summary').click(); await jp.locator('[name=street]').fill('Vzorová 8'); await jp.locator('[name=city]').fill('616 00 Brno'); await Promise.all([admin.waitForNavigation(), jp.locator('button:text-is("Uložit adresu")').click()]);
      check(miss() === '1' && (await jp.textContent()).includes('zapsal výbor'), 'výbor adresu zapsal'); if (process.env.OVERIT_ADRESY) { await shot(admin.locator('main .page'), 'korespondencni-adresy.jpg'); await shot(owner.locator('#korespondencni-adresa'), 'korespondencni-vlastnik.jpg'); for (const [w, t] of [[390, 'light'], [390, 'dark'], [1280, 'dark']]) { await admin.setViewportSize({ width: w, height: 900 }); await admin.evaluate((x) => document.documentElement.setAttribute('data-theme', x), t); check(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'adresy bez vodorovného posunu ' + w); await admin.screenshot({ path: path.join(OUT, 'x-' + w + t + '.png') }); } await admin.setViewportSize({ width: 1280, height: 900 }); }
      run('DELETE FROM owner_addresses'); pset('beta_dopisy', 'on');
      step('Vlastník zadal v části Můj účet korespondenční adresu, výbor ji viděl na stránce Korespondenční adresy a jinému vlastníkovi ji zapsal sám.');
      await admin.goto(T + '/admin/terminy/novy?druh=shromazdeni'); await admin.fill('[name=title]', 'Shromáždění vlastníků'); await admin.fill('[name=event_date]', day(45)); await admin.fill('[name=event_time]', '18:00'); await admin.fill('[name=place]', 'společenská místnost'); await go('main form button[type=submit]');
      const ev = sql("SELECT MAX(id) FROM events"); run(`INSERT INTO meeting_points (event_id, sort, title, body, vote, motion) VALUES (${ev}, 1, 'Zpráva výboru za rok 2026', '', 0, ''), (${ev}, 2, 'Rozpočet na rok 2027', '', 1, 'Shromáždění schvaluje rozpočet na rok 2027.')`);
      const S = T + '/admin/shromazdeni/' + ev; await admin.goto(S); check((await text(admin, '#pozvanka')).includes('pošlete dopisem'), 'shromáždění nabízí dopis: ' + (await text(admin, '#pozvanka')).slice(0, 300));
      await go('#pozvanka a:has-text("Poslat dopisem")'); check((await text(admin)).includes('Doplňte jeho adresu'), 'bez PSČ v adrese domu web upozorní'); run("UPDATE settings SET value = 'Zahradní 12, 602 00 Brno' WHERE key = 'address'"); await admin.reload();
      const row = (u) => admin.locator('.dopis-rows tbody tr', { has: admin.locator(`[name="r[${u}-0][name]"]`) });
      check((await row(u1).locator('label:has([type=radio]:checked)').textContent()).includes('Zkušební 5, 602 00 Brno') && await row(u1).locator('[name$="[on]"]').isChecked(), 'adresa předvyplněná a vybraná');
      check(!(await row(u2).locator('[name$="[on]"]').isChecked()) && (await row(u2).textContent()).includes('chybí ulice'), 'neúplná adresa není vybraná a web řekne, co chybí');
      const txt = await admin.inputValue('[name=body]'); check(txt.includes('Rozpočet na rok 2027') && txt.includes('společenská místnost') && !txt.includes('kliknutí'), 'text pozvánky pro papír');
      check((await admin.locator('.dopis-rows tbody tr').count()) === free.length, 'předvybrané jen jednotky bez e-mailu'); await go('a:has-text("Vybrat i z ostatních jednotek")'); check((await admin.locator('.dopis-rows tbody tr').count()) >= +sql('SELECT COUNT(*) FROM units'), 'jde vybrat i z ostatních'); await go('a:has-text("Zobrazit jen bez e-mailu")');
      for (const u of free) { if (u !== u1 && u !== u2) await admin.uncheck(`[name="r[${u}-0][on]"]`); }
      step('Od shromáždění vede tlačítko Poslat dopisem. Web vybral jednotky bez e-mailu, předvybral adresu z evidence a u neúplné řekl, co chybí. Text pozvánky je upravený pro papír.');
      await admin.check(`[name="r[${u2}-0][on]"]`); await go('button:has-text("Pokračovat na souhrn")'); check((await text(admin, '.flash, .errors, main')).includes('chybí ulice a číslo'), 'neúplnou adresu web nepustí');
      check(await admin.isVisible(`[name="r[${u2}-0][street]"]`) && !(await admin.isVisible(`[name="r[${u1}-0][street]"]`)), 'pole pro jinou adresu jsou vidět jen tam, kde jsou potřeba');
      await admin.fill(`[name="r[${u2}-0][street]"]`, 'Vzorová 8'); await admin.fill(`[name="r[${u2}-0][city]"]`, '616 00 Brno'); await admin.check('[name=type][value=dop]'); await admin.waitForTimeout(400); await shot(admin.locator('main form.card'), 'dopisy-1-adresy.jpg', 1000);
      const bytes = Buffer.from(await admin.evaluate(async (u) => Array.from(new Uint8Array(await (await fetch(u)).arrayBuffer())), T + '/admin/dopisy/plna-moc/' + ev)); check(bytes.subarray(0, 4).toString() === '%PDF' && await admin.isChecked('[name=proxy]'), 'plná moc je předvybraná a jde otevřít');
      await admin.setInputFiles('[name="pdf[]"]', { name: 'dopis.docx', mimeType: 'application/octet-stream', buffer: Buffer.from('x') }); await go('button:has-text("Pokračovat na souhrn")'); check((await text(admin)).includes('přiložit jde jen PDF'), 'jiný soubor než PDF web odmítne');
      await admin.setInputFiles('[name="pdf[]"]', { name: 'informace-od-spravce.pdf', mimeType: 'application/pdf', buffer: bytes }); await admin.waitForTimeout(300); await shot(admin.locator('#obalka'), 'dopisy-4-obalka.jpg');
      await go('button:has-text("Pokračovat na souhrn")'); let sum = (await text(admin, '#souhrn')).replace(/\s/g, ' '); check(sum.includes('2 dopisy za 202 Kč') && sum.includes('informace-od-spravce.pdf') && sum.includes('plná moc k vyplnění') && sum.includes('616 00 Brno') && sum.includes('Doporučený'), 'souhrn: ' + sum);
      check(got.length === 0 && +sql('SELECT COUNT(*) FROM letters') === 0, 'před potvrzením nic neodešlo'); await shot(admin.locator('#souhrn'), 'dopisy-2-souhrn.jpg');
      await go('button:text-is("Upravit")'); await admin.selectOption(`[name="r[${u1}-0][type]"]`, 'obyc'); await go('button:has-text("Pokračovat na souhrn")'); sum = (await text(admin, '#souhrn')).replace(/\s/g, ' '); check(sum.includes('Obyčejný 1×, Doporučený 1×') && sum.includes('2 dopisy za 146 Kč'), 'jiný druh u jednoho vlastníka: ' + sum); await go('button:text-is("Upravit")'); check(await admin.inputValue(`[name="r[${u1}-0][type]"]`) === 'obyc', 'Upravit drží druh'); await admin.selectOption(`[name="r[${u1}-0][type]"]`, ''); check(await admin.inputValue(`[name="r[${u2}-0][street]"]`) === 'Vzorová 8' && await admin.isChecked('[name="att[]"]') && await admin.isChecked('[name=proxy]'), 'Upravit vrátí vyplněné údaje i přílohy'); await go('button:has-text("Pokračovat na souhrn")');
      step('Souhrn ukázal adresy na obálkách a obsah obálky (dopis, vlastní PDF, plná moc) a cenu 2 × 101 Kč. Do potvrzení se nic neodeslalo ani nestrhlo, tlačítko Upravit vrátilo vyplněný formulář. Jednomu vlastníkovi šel zvolit jiný druh dopisu a cena se přepočítala.');
      const g3 = (a) => a.every((g) => g.body.split('<dataSoubor>').length === 4); const c0 = credit(); await go('#souhrn button:has-text("Odeslat 2 dopisy")'); check((await fl()).includes('Poště jsme předali 2 dopisy'), 'odesláno: ' + await fl());
      check(got.length === 2 && got.every((g) => g.type === '100169' && g.from === 'Zahradní 12 60200' && g.body.includes('JVBERi')) && g3(got) && credit() === c0 - 20200, 'pošta dostala dva doporučené dopisy po třech PDF, strženo 202 Kč: ' + (c0 - credit()));
      const list = await text(admin); check(list.includes('Marie Vzorová') && list.includes('RR27005609'), 'přehled s podacím číslem');
      check(sql('SELECT COUNT(DISTINCT type) FROM letters') === '1', 'společný druh pro celou zásilku');
      const lid = sql('SELECT MAX(id) FROM letters'); const pdf = (p) => admin.evaluate(async (u) => (await (await fetch(u)).text()).startsWith('%PDF'), T + p);
      check(await pdf(`/admin/dopisy/${lid}/podaci-listek`) && await pdf(`/admin/dopisy/${lid}/dopis/0`), 'podací lístek i dopis jdou otevřít'); check((await owner.goto(T + '/admin/dopisy')).status() !== 200 || !(await owner.content()).includes('Marie Vzorová'), 'vlastník dopisy nevidí');
      await admin.goto(S); check((await text(admin, '#pozvanka')).includes('Dopisem předáno poště'), 'shromáždění ví o dopisech'); await admin.goto(T + '/admin/dopisy/pozvanka/' + ev); check(!(await row(u1).locator('[name$="[on]"]').isChecked()) && (await row(u1).textContent()).includes('dopis už má'), 'podruhé se dopis sám nenabídne');
      step('Pošta převzala dva doporučené dopisy, z kreditu se strhlo 202 Kč. Na webu je den předání, podací číslo, podací lístek i samotný dopis; shromáždění o dopisech ví a podruhé je samo nenabízí.');
      await admin.goto(T + '/admin/dopisy'); await go('button:has-text("Zjistit stav u pošty")'); const st = await text(admin); check(st.includes('doručeno') && st.includes('vráceno') && st.includes('Adresát neznámý') && st.includes('dopis se vrátil'), 'stav doručení: ' + await fl()); await shot(admin.locator('section.card', { hasText: 'Odeslané dopisy' }), 'dopisy-3-prehled.jpg');
      await admin.goto(T + '/admin/adresy'); check((await text(admin)).includes('dopis se odtud vrátil'), 'přehled adres ví o vráceném dopise'); run("UPDATE letters SET delivery = '', delivery_on = '', delivery_text = ''");
      step('Podle odpovědi pošty web u jednoho dopisu ukázal doručeno, u druhého vráceno s důvodem, a na vrácený upozornil.');
      // Vyúčtování: soubor jednotky, doporučený dopis předvybraný; druhý dopis pošta odmítne.
      await admin.goto(T + '/admin/vyuctovani'); run(`INSERT INTO modf_settlements (title, period_from, period_to, published_at, delivery_date, note, created_at) VALUES ('Vyúčtování služeb 2026', '2026-01-01', '2026-12-31', '${day(0)} 10:00:00', '${day(0)}', '', '${day(0)}')`); const vy = sql('SELECT MAX(id) FROM modf_settlements'); const f0 = JSON.parse(sql(`SELECT files FROM letters WHERE id = ${lid}`))[0];
      [u1, u2].forEach((u) => run(`INSERT INTO modf_settlement_items (settlement_id, unit_id, filename, original_name, size, uploaded_at, delivered_on) VALUES (${vy}, ${u}, '${f0}', 'vyuctovani.pdf', 1000, '${day(0)}', '${day(0)}')`));
      await admin.goto(T + '/admin/vyuctovani/' + vy); await go('a:has-text("Poslat dopisem")'); check(await admin.isChecked('[name=type][value=dop]') && (await text(admin)).includes('§ 7 zákona č. 67/2013') && (await admin.locator('main [name=body]').count()) === 0, 'vyúčtování: předvybraný doporučený, bez textu: ' + await admin.isChecked('[name=type][value=dop]') + (await admin.locator('main [name=body]').count()) + await text(admin));
      check((await row(u2).locator('label:has([type=radio]:checked)').textContent()).includes('Vzorová 8'), 'jiná adresa se uložila jako korespondenční'); await admin.check(`[name="r[${u2}-0][on]"]`); await admin.check('[name=type][value=obyc]'); await go('button:has-text("Pokračovat na souhrn")'); reject = 'Josef Příklad'; const c1 = credit(); await go('#souhrn button:has-text("Odeslat 2 dopisy")');
      check((await fl()).includes('Neodesláno: 1') && (await fl()).includes('PSČ není validní') && credit() === c1 - 3900, 'odmítnutý dopis se vrátil do kreditu: ' + await fl());
      step('U vyúčtování je předvybraný doporučený dopis. Dopis, který pošta odmítla, web nahlásil i s důvodem a jeho cenu vrátil do kreditu.');
      // Vlastní dopis z předlohy, potom jen hotové PDF.
      await admin.goto(T + '/admin/dopisy'); await go('a:text-is("Revize v bytech")'); check((await admin.inputValue('[name=subject]')) === 'Oznámení o revizi', 'předloha vyplní předmět a text');
      for (const u of free) { if (u !== u1) await admin.uncheck(`[name="r[${u}-0][on]"]`); } await go('button:has-text("Pokračovat na souhrn")'); check((await text(admin)).includes('[doplnit'), 'nedoplněnou předlohu web nepustí');
      await admin.fill('[name=body]', ''); await admin.setInputFiles('[name="pdf[]"]', { name: 'dopis-druzstva.pdf', mimeType: 'application/pdf', buffer: bytes });
      reject = ''; await go('button:has-text("Pokračovat na souhrn")'); check((await text(admin, '#souhrn')).replace(/\s/g, ' ').includes('1 dopis za 39 Kč'), 'jen hotové PDF, 1 list'); await go('#souhrn button:has-text("Odeslat 1 dopis")'); check(got.at(-1).body.split('<dataSoubor>').length === 2, 'pošta dostala jen vlastní PDF');
      step('Předloha revize předvyplnila text a s nedoplněným místem ji web nepustil. Hotové PDF jde poslat i bez textu z webu.');
      // Úklid
      run('DELETE FROM letters'); run('DELETE FROM owner_addresses'); run(`DELETE FROM modf_settlement_items WHERE settlement_id = ${vy}`); run(`DELETE FROM modf_settlements WHERE id = ${vy}`); run(`DELETE FROM meeting_points WHERE event_id = ${ev}`); run(`DELETE FROM events WHERE id = ${ev}`); run("DELETE FROM settings WHERE key = 'dopisy_used'"); run(`UPDATE settings SET value = '${addr}' WHERE key = 'address'`);
      // Hlídání cen pošty: návrh v konzoli, potvrzení a oznámení budoucí ceny domům i v ceníku služeb z kreditu.
      pset('dopis_cost_new', JSON.stringify({ obyc: { h: 3427, on: day(0) } })); await s.goto(BASE + '/sprava/ceny-posty'); check((await s.inputValue('[name=price_obyc]')) === '44' && (await text(s)).replace(/\s/g, ' ').includes('Pošta teď účtuje 34,27 Kč'), 'konzole navrhne novou cenu dopisu');
      if (process.env.OVERIT_CENY) await s.screenshot({ path: path.join(OUT, 'konzole-ceny-posty.png'), fullPage: true });
      await s.click('button:has-text("Potvrdit ceny")'); const okBtn = s.locator('dialog[open] button:not(.btn-ghost), .confirm button:not(.btn-ghost)').first(); if (await okBtn.isVisible().catch(() => false)) await okBtn.click(); await s.waitForSelector('text=Ohlášená změna'); check((await text(s)).includes('Nová cena začne platit'), 'zdražení se ohlásí předem');
      await s.goto(BASE + '/cenik#sluzby'); check((await text(s)).includes('Dopis poštou') && (await text(s)).replace(/\s/g, ' ').includes('se cena mění podle ceníku České pošty: obyčejný 44 Kč'), 'dopis je v ceníku služeb z kreditu i s ohlášenou cenou');
      prun("DELETE FROM platform_settings WHERE key IN ('dopis_cost_new', 'dopis_price_next', 'dopis_cost_obyc_h')");
      if (process.env.OVERIT_CENY) { await s.reload(); await s.locator('#sluzby').scrollIntoViewIfNeeded(); await s.locator('table.price-table', { hasText: 'Dopis poštou' }).screenshot({ path: path.join(OUT, 'cenik-sluzby.png') }); const v = s.viewportSize(); await s.setViewportSize({ width: 390, height: 844 }); await s.goto(BASE + '/sprava/ceny-posty'); check(await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'ceny pošty bez posunu na telefonu'); await s.screenshot({ path: path.join(OUT, 'konzole-ceny-posty-telefon.png') }); await s.setViewportSize(v); }
      step('Provozovatel v konzoli potvrdil návrh nové ceny. Domy ji vidí předem a do dne platnosti platí dosavadní.');
      old.forEach(([u, c, n]) => run(`UPDATE units SET owner_contact = '${c}', owner_note = '${n}' WHERE id = ${u}`)); prun(`DELETE FROM credit_ledger WHERE id > ${led}`); pset('beta_dopisy', before); posta.close(); delete cfg.dopisonline; writeConfig();
    };

    // ---------- Účetní deník ----------
    // Samostatná funkce (OVERIT_ONLY=ucetni-denik); založené platby a faktury na konci smaže.
    const overitDenik = async () => {
      begin('ucetni-denik', 'Platby a faktury běh vložil přímo do databáze (smyšlené), stažení z banky ověřují návody Fio banka a Účet u jiné banky. Správnost účtů pro konkrétní dům běh neověřuje, tu musí potvrdit účetní; vyhláška č. 504/2002 Sb. určuje jen účtové skupiny. Import tabulky do účetního programu jsme nezkoušeli. Návrh AI se zkouší s náhradní službou, která vrací připravenou odpověď; jak přesně ji navrhne skutečná AI, ověřené není.');
      const go = (sel) => Promise.all([admin.waitForNavigation(), admin.click(sel)]); const y = new Date().getFullYear(); const day = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' }); const D = T + '/admin/vydaje/denik?rok=' + y;
      await admin.goto(T + '/admin/vydaje'); await admin.goto(T + '/admin/banka');   // založí tabulky
      const maxTx = sql('SELECT COALESCE(MAX(id), 0) FROM bank_tx'); const maxInv = sql('SELECT COALESCE(MAX(id), 0) FROM vyd_invoices');
      const inv = (sup, no, amount, cat) => run(`INSERT INTO vyd_invoices (supplier_name, number, issued_on, due_on, amount, category, status, created_at) VALUES ('${sup}', '${no}', '${day}', '${day}', ${amount}, '${cat}', 'unpaid', '${day} 08:00:00')`);
      const tx = (amount, name, msg, acc = '') => run(`INSERT INTO bank_tx (tx_id, tx_date, amount, counter_account, counter_name, message, source, created_at) VALUES ('denik-${Math.random()}', '${day}', ${amount}, '${acc}', '${name}', '${msg}', 'test', '${day} 08:00:00')`);
      inv('Úklid Vzorový s.r.o.', 'U-118', 6800, 'uklid'); inv('Výtahy Příklad a.s.', 'V-2041', 3630, 'revize');
      tx(-6800, 'Úklid Vzorový', 'faktura U-118', '19-2000145399/0800'); tx(-59, '', 'Poplatek za vedení účtu'); tx(-3630, 'V. Příklad', 'servis'); tx(-1450, 'Jan Zkušební', 'dle dohody', '2000145399/0800'); tx(12.4, '', 'Připsaný úrok');
      await admin.goto(T + '/admin/vydaje'); await go('a:text-is("Účetní deník")'); await admin.goto(D);
      check(await admin.$('main .page-head a.help-link[href$="/admin/napoveda/ucetni-denik"]') !== null, 'odkaz na nápovědu');
      const row = (t) => admin.locator('.ucd-open tbody tr', { hasText: t }); const picked = (t) => row(t).locator('select').evaluate((e) => e.selectedOptions[0].textContent.trim());
      check((await picked('U-118')).includes('U-118'), 'návrh faktury'); check((await picked('Poplatek za vedení')) === 'Poplatek banky' && (await picked('Připsaný úrok')) === 'Úrok od banky', 'návrh podle textu'); check((await picked('dle dohody')) === 'Vyberte', 'co web nepozná, nehádá');
      check((await admin.$('button[value=ai]')) === null, 'AI je vypnutá, tlačítko není');
      await shot(admin.locator('#zaradit'), 'denik-1-zarazeni.jpg', 1000); step('Faktury a výdaje → Účetní deník: web navrhl fakturu, poplatek a úrok s důvodem návrhu a u platby, kterou nepoznal, nechal výběr prázdný.');
      if (process.env.OVERIT_DENIK) for (const [n, w, dark] of [['pocitac', 1280, 0], ['pocitac-tmavy', 1280, 1], ['telefon', 390, 0], ['telefon-tmavy', 390, 1]]) {
        const errs = []; const c = await b.newContext({ viewport: { width: w, height: 844 }, deviceScaleFactor: 2, isMobile: w < 500, hasTouch: w < 500, locale: 'cs-CZ', colorScheme: dark ? 'dark' : 'light', storageState: await admin.context().storageState() }); const pg = await c.newPage(); pg.on('pageerror', (e) => errs.push(e.message));
        await pg.goto(D); await pg.evaluate(() => { document.querySelector('#ucty').open = true; });
        const over = await pg.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); check(over <= 0 && !errs.length, n + ': posun ' + over + ', chyby ' + errs.join()); await pg.screenshot({ path: path.join(OUT, n + '.png'), fullPage: true }); await c.close(); }
      await row('V. Příklad').locator('select').selectOption({ label: 'Výtahy Příklad a.s., č. V-2041' }); await row('dle dohody').locator('select').selectOption({ label: 'Opravy' }); await go('button[value=confirm]');
      check((await text(admin)).includes('jsou zařazené'), 'vše zařazeno'); check(sql("SELECT status FROM vyd_invoices WHERE number = 'V-2041'") === 'paid', 'faktura zaplacená'); step('Po výběru zbylých druhů a kliknutí na Potvrdit zařazení byly zařazené všechny platby a vybraná faktura se označila jako zaplacená.');
      const jt = await text(admin, '.ucd-journal'); check(jt.includes('518') && jt.includes('321') && jt.includes('221') && jt.includes('549'), 'zápisy s účty'); await shot(admin.locator('#denik'), 'denik-2-zapisy.jpg', 900);
      const csv = await admin.evaluate(async (u) => (await fetch(u)).text(), '/admin/vydaje/denik/export?rok=' + y); check(csv.includes('U-118') && csv.includes('6800,00') && !csv.includes('NEZAŘAZENO'), 'CSV pro účetní'); step('Část Zápisy ukázala Má dáti a Dal za měsíc a tlačítko Stáhnout pro účetní (CSV) vydalo tytéž zápisy.');
      tx(-1450, 'Jan Zkušební', 'únor', '2000145399/0800'); await admin.goto(D); check((await picked('únor')) === 'Opravy', 'zapamatovaný protiúčet'); step('Další platbu na stejný protiúčet web navrhl stejně.');
      await Promise.all([admin.waitForNavigation(), admin.locator('.ucd-journal tr', { hasText: 'dle dohody' }).locator('button:has-text("Změnit druh")').click()]); check((await row('dle dohody').count()) === 1, 'platba se vrátila k zařazení'); step('Změnit druh vrátil platbu mezi nezařazené.');
      // Změna smlouvy kvůli AI: oznámení z konzole, znění před účinností a po ní.
      pset('dpa', '## 1. Strany\r\nStrany.\r\n\r\n## 2. Rozsah zpracování\r\nStarý rozsah.\r\n\r\n## 3. Povinnosti\r\nPovinnosti.\r\n\r\n## 4. Další zpracovatelé\r\nPoskytovatel serverů.\r\nÚdaje jsou uloženy na serverech v Evropské unii.\r\n\r\n## 5. Skončení\r\nSkončení.'); const mark = mailLen(); const SM = BASE + '/sprava/nastaveni/smlouva-ai'; await s.goto(BASE + '/sprava/zarizeni'); check((await s.$('#smlouva-ai a[href$="/nastaveni/smlouva-ai"]')) !== null, 'úkol odkazuje na oznámení'); await s.goto(SM);
      const snap = async (n) => { if (!process.env.OVERIT_DENIK) return; for (const [k, w, dark] of [['', 1280, 0], ['-telefon', 390, 0], ['-telefon-tmavy', 390, 1]]) { const errs = []; const c = await b.newContext({ viewport: { width: w, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ', colorScheme: dark ? 'dark' : 'light', storageState: await s.context().storageState() }); const pg = await c.newPage(); pg.on('pageerror', (e) => errs.push(e.message)); await pg.goto(SM); await pg.evaluate(() => document.querySelectorAll('main details').forEach((d) => { d.open = true; })); check((await pg.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)) <= 0 && !errs.length, 'smlouva' + k + ' bez posunu a chyb'); await pg.screenshot({ path: path.join(OUT, n + k + '.png'), fullPage: true }); await c.close(); } };
      await snap('smlouva-pred'); s.once('dialog', (d) => d.accept().catch(() => {})); await Promise.all([s.waitForNavigation(), s.click('main button:has-text("Odeslat oznámení")')]); check((await text(s)).includes('Změna začne platit'), 'oznámení odesláno'); check(mailsSince(mark).some((m) => m.subject.includes('Změna smlouvy')), 'e-mail domu'); await snap('smlouva-po');
      const pub = async () => { await s.goto(BASE + '/zpracovani-udaju'); return text(s); }; check((await pub()).includes('Změna od'), 'smlouva změnu předem ohlašuje'); const old = new Date(Date.now() - 31 * 864e5).toISOString().slice(0, 10); pset('dpaz_from', day); pset('dpaz_sent', JSON.stringify({ dum: old })); pset('dpaz_r2_from', day); pset('dpaz_r2_sent', JSON.stringify({ dum: old })); pset('dpaz_zneni_from', day); pset('dpaz_zneni_sent', JSON.stringify({ dum: old })); const now = await pub(); check(now.includes('text odchozích plateb') && now.includes('Cloudflare') && now.includes('Česká pošta') && !now.includes('Starý rozsah') && !now.includes('Změna od'), 'smlouva po účinnosti');
      prun("DELETE FROM platform_settings WHERE key LIKE 'dpaz_%' OR key = 'dpa'"); step('Provozovatel v konzoli odeslal oznámení o změně smlouvy, správce domu dostal e-mail, smlouva změnu předem ohlásila a po 30 dnech ji obsahovala.');
      // Dům nečeká: správce odsouhlasí doplnění smlouvy v deníku a AI (náhradní služba) hned navrhne druh.
      const seen = []; const aiSrv = http.createServer((req, res) => { let d = ''; req.on('data', (c) => { d += c; }); req.on('end', () => { seen.push(d); res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ id: 'msg_1', type: 'message', role: 'assistant', model: 'zkouska', content: [{ type: 'text', text: '{"items":[{"i":1,"kind":"opravy","why":"práce v domě"}]}' }], stop_reason: 'end_turn', stop_sequence: null, usage: { input_tokens: 500, output_tokens: 60 } })); }); });
      await new Promise((ok) => aiSrv.listen(0, '127.0.0.1', ok)); const aiCfg = cfg.ai; setCfg('ai', { api_key: 'zkouska', base_url: `http://127.0.0.1:${aiSrv.address().port}` });
      const led = psql('SELECT COALESCE(MAX(id), 0) FROM credit_ledger'); prun(`INSERT INTO credit_ledger (tenant, delta_h, kind, note, at) VALUES ('dum', 2000, 'fix', 'ověření návodu', '${day} 08:00:00')`);
      tx(-777, 'Vzorek s.r.o.', 'dle objednávky', '2000145399/0100'); await admin.goto(D); check((await admin.$('button[value=ai]')) === null && (await admin.$('.ucd-souhlas a[href$="/admin/data-domu/souhlas#ai"]')) !== null, 'před souhlasem jen odkaz na souhlas výboru');
      const aid = sql("SELECT id FROM users WHERE email = '" + who.admin + "'"); const pos = sql(`SELECT position FROM users WHERE id = ${aid}`); run(`UPDATE users SET position = 'predseda' WHERE id = ${aid}`); await go('.ucd-souhlas a'); await shot(admin.locator('#ai'), 'data-3-souhlas.jpg', 900); await shot(admin.locator('#ai'), 'souhlas-hned.jpg', 900, ONLY.length ? OUT : path.join(ROOT, 'assets/novinky')); const mk = mailLen(); await admin.check('#ai [name=jednani][value=sam]'); await go('#ai button[value=souhlas]'); check(seen.length === 0, 'souhlas sám nic neposílá'); run(`UPDATE users SET position = '${pos}' WHERE id = ${aid}`);
      check((await text(admin)).includes('smlouva je doplněná') && mailsSince(mk).some((m) => m.subject.includes('Potvrzení změny smlouvy')), 'souhlas uložený a potvrzený e-mailem'); await admin.goto(T + '/admin/data-domu/smlouva'); check((await admin.textContent('body')).includes('text odchozích plateb'), 'smlouva domu je doplněná');
      await admin.goto(D); await go('button[value=ai]'); check((await row('dle objednávky').locator('select').inputValue()) === 'opravy' && (await row('dle objednávky').textContent()).includes('Návrh'), 'AI navrhla druh'); check(seen.length === 1 && seen[0].includes('Vzorek s.r.o.') && !seen[0].includes('777') && !seen[0].includes('2000145399'), 'AI dostala jen příjemce a text'); step('Předseda přes odkaz v deníku odsouhlasil doplnění smlouvy, dostal potvrzení e-mailem, smlouva domu se hned doplnila a AI navrhla druh platby. Dostala jen příjemce a text, bez částky a čísla účtu.');
      aiSrv.close(); delete cfg.ai; if (aiCfg) cfg.ai = aiCfg; writeConfig(); prun(`DELETE FROM credit_ledger WHERE id > ${led}`); prun("DELETE FROM platform_settings WHERE key LIKE 'dpaz_%'");
      await admin.locator('#ucty summary').click(); await admin.fill('[name="acc[uklid]"]', '400'); await go('button[value=accounts]'); check((await text(admin)).includes('v účtové osnově není'), 'neplatný účet'); await admin.locator('#ucty').evaluate((d) => { d.open = true; }); await admin.fill('[name="acc[uklid]"]', '518.100'); await go('button[value=accounts]'); check((await text(admin, '.ucd-journal')).includes('518.100'), 'vlastní účet'); step('Číslo účtu mimo účtovou osnovu web odmítl, vlastní číslo 518.100 v zápisech použil.');
      run(`DELETE FROM bank_tx WHERE id > ${maxTx}`); run(`DELETE FROM vyd_invoices WHERE id > ${maxInv}`); run('DELETE FROM ucd_tx'); run('DELETE FROM ucd_rules'); run("DELETE FROM settings WHERE key = 'ucd_accounts'");
    };

    // ---------- Změna smlouvy se souhlasem výboru ----------
    // Samostatná funkce (OVERIT_ONLY=souhlas-smlouvy): dopisy poštou čekají na souhlas, kontrolní komise ho jen vidí, kde jednají dva, jsou potřeba oba. V celém běhu patří k návodu Data domu a smlouva (snímek k němu pořizuje Účetní deník).
    const overitSouhlas = async (sama = true) => {
      if (sama) begin('souhlas-smlouvy', 'Účet u České pošty je jen zkušební údaj v nastavení, žádný dopis neodchází. Způsob jednání z veřejného rejstříku běh vložil přímo do databáze.');
      const go = (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]); const fl = async (p) => (await p.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
      const S = T + '/admin/data-domu/souhlas'; const ico = sql("SELECT value FROM settings WHERE key = 'ico'"); const aid = sql("SELECT id FROM users WHERE email = '" + who.admin + "'"); const pos = sql(`SELECT position FROM users WHERE id = ${aid}`);
      const reg = (how) => { run("DELETE FROM settings WHERE key = 'souhlas_rejstrik'"); run(`INSERT INTO settings (key, value) VALUES ('souhlas_rejstrik', '${JSON.stringify({ ico, until: '2099-01-01', how })}')`); };
      const reset = () => prun("DELETE FROM platform_settings WHERE key LIKE 'dpaz_%' OR key LIKE 'souhlas_%'");
      pset('dpa', '## 4. Další zpracovatelé\nPoskytovatel serverů.\nÚdaje jsou uloženy na serverech v Evropské unii.\n'); pset('beta_dopisy', 'on');
      check((await admin.goto(S)).status() === 200 && (await text(admin)).includes('Teď není co odsouhlasit'), 'bez účtu u pošty se nic nenabízí');
      setCfg('dopisonline', { user: 'zkouska', password: 'zkouska' });
      run(`UPDATE users SET position = '' WHERE id = ${aid}`); reg(''); await admin.goto(S); check((await admin.$('button[value=souhlas]')) === null && (await text(admin)).includes('nastavte si funkci'), 'správce bez funkce ve výboru potvrdit nemůže'); run(`UPDATE users SET position = 'predseda' WHERE id = ${aid}`);
      const people = []; for (const [name, mail, role, position] of [['Eva Ukázková', 'eva.ukazkova@example.cz', 'admin', 'clen_vyboru'], ['Karel Kontrolní', 'karel.kontrolni@example.cz', 'kontrola', 'clen_kk']]) {
        run(`INSERT INTO users (name, email, role, kind, position, active, password_hash) SELECT '${name}', '${mail}', '${role}', 'owner', '${position}', 1, password_hash FROM users WHERE id = ${aid}`);
        const c = await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, locale: 'cs-CZ' }); const p = await c.newPage(); p.setDefaultTimeout(10000); await p.goto(T + '/prihlaseni'); await p.fill('[name=email]', mail); await p.fill('[name=password]', who.password); await go(p, 'form:has([name=password]) button[type=submit]'); people.push(p); }
      const [eva, karel] = people;
      const snap = async (from, url, n) => { if (!process.env.OVERIT_SOUHLAS) return; for (const [k, w, dark, app] of [['pocitac', 1280, 0], ['pocitac-tmavy', 1280, 1], ['telefon', 390, 0], ['telefon-tmavy', 390, 1], ['aplikace', 390, 0, 1]]) { const errs = []; const c = await b.newContext({ viewport: { width: w, height: 844 }, deviceScaleFactor: 2, isMobile: w < 500, hasTouch: w < 500, locale: 'cs-CZ', colorScheme: dark ? 'dark' : 'light', storageState: await from.context().storageState() }); const pg = await c.newPage(); pg.on('pageerror', (e) => errs.push(e.message)); if (app) await pg.goto(T + '/?aplikace=android'); await pg.goto(url); const o = await pg.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); check(o <= 0 && !errs.length, n + '-' + k + ': posun ' + o + ' ' + errs.join()); await pg.screenshot({ path: path.join(OUT, n + '-' + k + '.png'), fullPage: w < 500 }); await c.close(); } };
      reg('Za společenství jedná předseda výboru samostatně.'); await admin.goto(T + '/admin/dopisy'); check(new URL(admin.url()).pathname === '/admin/data-domu/souhlas', 'Dopisy poštou vedou na souhlas: ' + admin.url());
      await admin.goto(T + '/admin/autopilot'); check((await text(admin)).includes('Dopisy poštou: stačí souhlas výboru'), 'výbor to má v Co je potřeba'); await karel.goto(T + '/admin/autopilot'); check((await text(karel)).includes('Dopisy poštou: stačí souhlas výboru'), 'kontrolní komise také'); await snap(karel, T + '/admin/autopilot', 'ceka');
      await karel.goto(S); check((await karel.$('button[value=souhlas]')) === null && (await text(karel)).includes('Kdo údaje dostane') && (await text(karel)).includes('§ 1205'), 'kontrolní komise vidí, co se mění, ale nepotvrdí');
      const st = await karel.evaluate(async (u) => (await fetch(u, { method: 'POST', body: new URLSearchParams({ _csrf: document.querySelector('[name=_csrf]')?.value || '', zmena: 'posta', jednani: 'sam', do: 'souhlas' }) })).status, S); check(st === 403 || st === 400 || st === 419, 'podstrčený souhlas komise neprojde: ' + st); check(psql("SELECT COUNT(*) FROM platform_settings WHERE key LIKE 'dpaz_agreed_%'") === '0', 'nic se nezapsalo'); await snap(karel, S, 'komise');
      await admin.goto(S); check((await text(admin)).includes('předseda výboru samostatně'), 'způsob jednání z rejstříku'); await admin.click('button[value=souhlas]'); check(psql("SELECT COUNT(*) FROM platform_settings WHERE key LIKE 'dpaz_agreed_%'") === '0', 'bez volby prohlížeč souhlas neodešle'); await admin.goto(S);
      await snap(admin, S, 'vybor');
      const mk = mailLen(); await admin.check('[name=jednani][value=sam]'); await go(admin, 'button[value=souhlas]'); check(new URL(admin.url()).pathname === '/admin/dopisy' && (await fl(admin)).includes('smlouva je doplněná'), 'souhlas a funkce hned: ' + admin.url()); check(mailsSince(mk).some((m) => m.subject.includes('Potvrzení změny smlouvy')), 'potvrzení e-mailem');
      await admin.goto(T + '/admin/data-domu/smlouva'); check((await text(admin)).includes('Česká pošta, s. p.'), 'smlouva domu poštu uvádí'); await admin.goto(S); check((await text(admin)).includes('Už odsouhlasené'), 'seznam odsouhlasených změn'); step('Dopisy poštou čekaly na souhlas. Kontrolní komise viděla, co se mění, ale potvrdit to nemohla. Předseda souhlasil, smlouva se hned doplnila a stránka Dopisy poštou se otevřela.');
      reset(); reg('Za společenství jednají společně dva členové výboru.'); await admin.goto(S); check(await admin.isChecked('[name=jednani][value=spolu]'), 'dva podpisy předvybere rejstřík'); const m2 = mailLen(); await go(admin, 'button[value=souhlas]'); check((await text(admin)).includes('Teď to musí potvrdit ještě jiný člen výboru') && (await admin.$('button[value=souhlas]')) === null, 'první souhlas čeká'); check(mailsSince(m2, 'eva.ukazkova@example.cz').some((m) => m.subject.includes('druhý souhlas')), 'druhý člen dostal e-mail'); await admin.goto(T + '/admin/dopisy'); check(new URL(admin.url()).pathname === '/admin/data-domu/souhlas', 'dopisy zatím nejdou');
      await eva.goto(S); check((await eva.$('[name=jednani]')) === null, 'druhý člen už jen potvrdí'); await snap(eva, S, 'druhy'); await go(eva, 'button[value=souhlas]'); check(new URL(eva.url()).pathname === '/admin/dopisy', 'po druhém souhlasu dopisy fungují: ' + eva.url()); step('Kde podle stanov jednají dva, první souhlas nic nezměnil a druhý člen výboru dostal e-mail s odkazem. Po jeho souhlasu dopisy fungovaly.');
      for (const p of people) await p.context().close(); reset(); prun("DELETE FROM platform_settings WHERE key = 'dpa'"); pset('beta_dopisy', 'off'); delete cfg.dopisonline; writeConfig(); run("DELETE FROM users WHERE email IN ('eva.ukazkova@example.cz', 'karel.kontrolni@example.cz')"); run("DELETE FROM settings WHERE key LIKE 'souhlas_%'"); run(`UPDATE users SET position = '${pos}' WHERE id = ${aid}`);
    };

    // ---------- Účet pro účetní ----------
    // Jen samostatně (OVERIT_ONLY=ucet-ucetni), bez článku v nápovědě: založení účtu, první přihlášení a co účetní neotevře. Snímek pro Novinky.
    const overitUcetni = async () => {
      begin('ucet-ucetni', 'Platby a faktury běh vložil přímo do databáze (smyšlené).');
      const day = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' }); const go = (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
      await admin.goto(T + '/admin/vydaje'); await admin.goto(T + '/admin/banka'); await admin.goto(T + '/admin/platby');   // založí tabulky
      run(`INSERT INTO vyd_invoices (supplier_name, number, issued_on, due_on, amount, category, status, created_at) VALUES ('Úklid Vzorový s.r.o.', 'U-118', '${day}', '${day}', 6800, 'uklid', 'unpaid', '${day}'), ('Výtahy Příklad a.s.', 'V-2041', '${day}', '2026-01-05', 3630, 'revize', 'unpaid', '${day}')`);
      const tx = (a, n, m) => run(`INSERT INTO bank_tx (tx_id, tx_date, amount, counter_account, counter_name, message, source, created_at) VALUES ('ucetni-${Math.random()}', '${day}', ${a}, '', '${n}', '${m}', 'soubor', '${day}')`);
      tx(-6800, 'Úklid Vzorový', 'faktura U-118'); tx(-59, '', 'Poplatek za vedení účtu'); tx(3200, 'Jan Zkušební', 'záloha');
      // Výbor založí účet, účetní si z e-mailu zvolí heslo.
      const mail = 'ucetni@example.cz'; const mark = mailLen(); await admin.goto(T + '/admin/uzivatele/novy');
      await admin.fill('[name=name]', 'Marie Vzorová'); await admin.fill('[name=email]', mail); await admin.check('[name=who][value=acct]');
      check((await text(admin, '[data-who-summary]')).includes('jen účetnictví') && await admin.isHidden('[data-who-units]'), 'volba Účetní domu: přístup jen účetnictví, byt se nenabízí');
      await shot(admin.locator('.who-pick'), 'ucetni-1-ucet.jpg', 900); await go(admin, 'main form button.btn-big');
      check(sql(`SELECT role FROM users WHERE email = '${mail}'`) === 'ucetni', 'účet má roli účetní'); const link = /https?:\/\/\S+\/pozvanka\/[a-f0-9]{64}/.exec(mailsSince(mark, mail)[0]?.body || '')?.[0]; check(!!link, 'pozvánka e-mailem');
      const c = await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, locale: 'cs-CZ' }); const p = await c.newPage(); p.setDefaultTimeout(10000); p.on('dialog', (d) => d.accept());
      await p.goto(link); await p.fill('[name=password]', who.password); await p.fill('[name=password2]', who.password); await go(p, 'main form button[type=submit]');
      check(new URL(p.url()).pathname === '/admin' && (await text(p)).includes('Čeká na zpracování'), 'po zvolení hesla je na svém přehledu: ' + p.url());
      const menu = await p.$$eval('.admin-menu a', (x) => x.map((a) => new URL(a.href).pathname)); check(menu.length > 0 && menu.every((h) => /^\/admin(\/(platby|banka|ucetnictvi|vydaje|vyuctovani|hospodareni|dodavatele|smlouvy))?$/.test(h)), 'v menu jen účetnictví: ' + menu.join(' '));
      await shot(p.locator('main'), 'ucetni-2-prehled.jpg', 760); if (!process.env.OVERIT_UCETNI) await shot(p.locator('main'), 'ucet-ucetni.jpg', 760, path.join(ROOT, 'assets/novinky')); step('Výbor založil účet volbou Účetní domu, účetní si z e-mailu zvolila heslo a otevřel se jí přehled.');
      // Všechny stránky webu: co není na seznamu, skončí 403; co na seznamu je, nikdy.
      const get = (u) => p.evaluate(async (x) => { const r = await fetch(x, { redirect: 'manual', headers: { Accept: 'text/html' } }); return r.type === 'opaqueredirect' ? 'redirect' : r.status; }, u);
      const list = JSON.parse(execFileSync('php', ['-r', `require "app/lib.php"; echo json_encode([array_keys(array_filter(ACCOUNTANT_ROUTES, fn($r) => $r[0])), ACCOUNTANT_ACCOUNT_ROUTES]);`], { env, cwd: ROOT }).toString());
      const src = [...fs.readdirSync(path.join(ROOT, 'app')).filter((x) => /^routes_.*\.php$/.test(x)).map((x) => 'app/' + x), ...fs.readdirSync(path.join(ROOT, 'app/ext')).filter((x) => /^routes_.*\.php$/.test(x)).map((x) => 'app/ext/' + x)].map((x) => fs.readFileSync(path.join(ROOT, x), 'utf8')).join('\n');
      const pats = [...new Set([...src.matchAll(/\$route\('GET', '([^']+)'/g)].map((m) => m[1]))].filter((x) => !/odhlas|callback|sso|^\/admin\/hlaseni|\[a-f0-9\]\{/.test(x)); let denied = 0;
      for (const pat of pats) {
        const u = pat.replace(/\\\./g, '.').replace(/\(\\d\+\)|\(\\d\{4\}\)/g, '1').replace(/\([^)]*\)\??/g, 'x').replace(/\(\?:.*$/, ''); const st = await get(u);
        if (list[0].includes(pat)) check(st !== 403 && st !== 500, `${u} má jít otevřít: ${st}`); else if (!list[1].includes(pat) && !['/', '/vitejte'].includes(pat)) { if (st === 404 && !new RegExp('^' + pat + '$').test(u)) continue; denied++; check(st === 403, `${u} má být zavřená: ${st}`); }   // 404: zkušební adresa vzoru neodpovídá
      }
      check(denied > 150, 'zavřených stránek: ' + denied); check(await get('/') === 'redirect', 'úvod webu vede na přehled'); step(`Účetní zkusila otevřít ${denied} stránek mimo účetnictví a všechny web odmítl.`);
      const csrf = await p.getAttribute('input[name=_csrf]', 'value'); const send = (u, d) => p.evaluate(async ([x, y]) => { const r = await fetch(x, { method: 'POST', redirect: 'manual', body: new URLSearchParams(y) }); return r.type === 'opaqueredirect' ? 'redirect' : r.status; }, [u, { _csrf: csrf, ...d }]);
      const inv = sql("SELECT id FROM vyd_invoices WHERE number = 'U-118'"); const users = sql('SELECT COUNT(*) FROM users');
      for (const [u, d] of [[`/admin/vydaje/${inv}/schvalit`, {}], ['/admin/uzivatele/novy', { name: 'X', email: 'x@example.cz', who: 'admin' }], ['/admin/uzivatele/' + sql(`SELECT id FROM users WHERE email = '${mail}'`), { who: 'admin', name: 'X', email: mail, active: 1 }], ['/admin/nastaveni', { site_name: 'X' }], ['/admin/hospodareni', { do: 'publish' }], ['/admin/banka', { action: 'save', token: 'x' }], ['/admin/zpravy/nova', { subject: 'X' }], ['/admin/vydaje/denik', { do: 'souhlas', opravneni: 1 }]]) check(await send(u, d) === 403, 'odeslání má být odmítnuté: ' + u);
      check(sql('SELECT COUNT(*) FROM users') === users && sql(`SELECT role FROM users WHERE email = '${mail}'`) === 'ucetni', 'role ani účty se nezměnily'); step('Schválení faktury, změnu vlastní role, nastavení webu, zveřejnění hospodaření a napojení banky web účetní odmítl.');
      // Co dělat smí.
      await p.goto(T + '/admin/vydaje/nova'); check(await p.locator('[name=needs_approval]').count() === 0 && (await p.textContent('main')).includes('Nezaplacenou fakturu schvaluje výbor'), 'schválení výborem účetní vypnout nemůže'); await p.fill('[name=supplier_name]', 'Zahrada Zkušební'); await p.fill('[name=number]', 'Z-7'); await p.fill('[name=amount]', '900'); await go(p, 'main form button.btn-big');
      check(sql("SELECT approval FROM vyd_invoices WHERE number = 'Z-7'") === 'pending', 'nová faktura čeká na schválení'); await p.goto(T + '/admin/vydaje/denik'); await go(p, 'button[value=confirm]'); check(sql('SELECT COUNT(*) FROM ucd_tx') !== '0', 'účetní zařadila platby'); step('Účetní zapsala fakturu, která čeká na schválení výborem, a zařadila platby do deníku.');
      const errs = []; const known = new Set(); const pagesOk = ['/admin', '/admin/platby', '/admin/platby/kniha', '/admin/banka', '/admin/ucetnictvi', '/admin/vydaje', '/admin/vydaje/nova', '/admin/vydaje/' + inv, '/admin/vydaje/denik', '/admin/vyuctovani', '/admin/hospodareni', '/admin/hospodareni/rozpocet', '/admin/dodavatele', '/admin/dodavatele/novy', '/admin/smlouvy', '/muj-ucet', '/hlaseni', '/admin/uzivatele'];
      for (const [n, w, dark] of [['pocitac', 1280, 0], ['telefon', 390, 0], ['telefon-tmavy', 390, 1], ['pocitac-tmavy', 1280, 1]]) {
        const cx = await b.newContext({ viewport: { width: w, height: 844 }, deviceScaleFactor: 2, isMobile: w < 500, hasTouch: w < 500, locale: 'cs-CZ', colorScheme: dark ? 'dark' : 'light', storageState: await c.storageState() }); const pg = await cx.newPage(); pg.on('pageerror', (e) => errs.push(n + ': ' + e.message));
        for (const u of pagesOk) {
          await pg.goto(T + u); const over = await pg.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); check(over <= 0, `${n} ${u}: vodorovný posun ${over}`);
          if (!dark && w > 500 && u !== '/admin/uzivatele') for (const h of await pg.$$eval('a[href]', (x) => [...new Set(x.filter((a) => a.origin === location.origin).map((a) => a.pathname + a.search))])) { if (known.has(h) || /odhlas|vzhled|\/assets\//.test(h)) continue; known.add(h); const st = await pg.evaluate(async (x) => (await fetch(x, { redirect: 'manual' })).status, h); check(st !== 403, `${u}: odkaz na odmítnutou stránku ${h}`); }
          if (process.env.OVERIT_UCETNI) await pg.screenshot({ path: path.join(process.env.OVERIT_UCETNI, `${n}${u.replace(/\W+/g, '-')}.png`), fullPage: !process.env.OVERIT_VYREZ });
        }
        if (w < 500) for (const id of ['app-novy', 'app-vse', 'app-nastaveni']) { await pg.goto(T + '/admin'); await pg.click(`[popovertarget="${id}"]`); await pg.waitForTimeout(400); if (process.env.OVERIT_UCETNI) await pg.screenshot({ path: path.join(process.env.OVERIT_UCETNI, `${n}-${id}.png`) }); }
        await cx.close();
      }
      check(!errs.length, 'chyby skriptu: ' + errs.join(' | ')); step('Všechny stránky účetní prošly na počítači i na telefonu, světlé i tmavé, bez vodorovného posunu a bez odkazů, které by web odmítl.'); await c.close();
    };

    // ---------- Hlasování v zastoupení (plná moc) ----------
    // Samostatná funkce (OVERIT_ONLY=hlasovani-v-zastoupeni); založené hlasování i shromáždění na konci smaže.
    const overitZastoupeni = async () => {
      begin('hlasovani-v-zastoupeni', 'Právní část (§ 436, § 441 a § 1212 občanského zákoníku a stanovy) ověřovací běh neověřuje, je to výklad předpisů, ne funkce webu. Hlasování mobilem běh zkoušel v prohlížeči o šířce telefonu 390 px, skutečný telefon ani videohovor ne. Den konání je dnešek na zkušebním domě se smyšlenými vlastníky.');
      const day = (n) => new Date(Date.now() + n * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
      const fl = async (p) => (await p.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
      const uid = (u) => sql(`SELECT id FROM units WHERE entrance || '/' || number = '${u}'`);
      const go = (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
      const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ' }); const t = await ctx.newPage(); t.on('dialog', (d) => d.accept()); t.setDefaultTimeout(10000);
      await login(t, 'tomas.dvorak@example.cz');
      const pm = { name: 'plna-moc.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n') };
      const ownerId = sql(`SELECT id FROM users WHERE email = '${who.owner}'`); const a3 = uid('A/3'); const a2 = uid('A/2');

      // Mimo zasedání: vlastník jednotky A/3 zmocní Petra Nováka (A/2).
      await admin.goto(T + '/admin/hlasovani/nove'); await admin.fill('[name=title]', 'Nátěr zábradlí'); await admin.fill('[name=body]', 'Zábradlí na schodišti rezaví.');
      await admin.fill('[name=items]', 'Shromáždění schvaluje nátěr zábradlí za nejvýše 40 000 Kč z fondu oprav.'); await admin.uncheck('[name=announce]'); await admin.check('[name=online]'); await admin.check('[name=rollam_statutes]'); await admin.fill('[name=rollam_statutes_ref]', 'čl. 9'); await go(admin, 'main form button:has-text("Uložit a spustit hlasování")');
      const poll = sql("SELECT id FROM polls WHERE title = 'Nátěr zábradlí'"); const P = T + '/hlasovani/' + poll;
      await owner.goto(P); check(!(await text(owner)).includes('v zastoupení'), 'bez plné moci cizí formulář není');
      await t.goto(P); await t.click(`#zmocneni-${a3} summary`); await t.fill(`#zmocneni-${a3} [name=proxy_name]`, 'Petr Novák'); await go(t, `#zmocneni-${a3} button[type=submit]`);
      check((await fl(t)).includes('Zmocněnec je zapsaný'), 'zmocněnec zapsaný: ' + await fl(t));
      await t.goto(P + '/plna-moc?jednotka=' + a3); const print = await text(t);
      check(print.includes('Petr Novák') && print.includes('Nátěr zábradlí') && print.includes('per rollam') && print.includes('nejvýše 40 000 Kč'), 'plná moc k tisku je vyplněná: ' + print.slice(0, 300));
      await t.goto(P); await t.setInputFiles(`#zmocneni-${a3} input[type=file]`, pm); await go(t, `#zmocneni-${a3} button:has-text("Nahrát plnou moc")`);
      check((await text(t, '#zmocneni-' + a3)).includes('Čeká na potvrzení výborem'), 'čeká na výbor'); await shot(t.locator('#zmocneni-' + a3), 'zastoupeni-1-vlastnik.jpg');
      await owner.goto(P); check(!(await text(owner)).includes('v zastoupení'), 'před potvrzením zmocněnec hlasovat nemůže');
      step('Vlastník uvedl u hlasování zmocněnce, web vyplnil plnou moc s názvem, lhůtou a body a vlastník ji nahrál. Do potvrzení výborem zmocněnec hlasovat nemohl.');
      await admin.goto(T + `/admin/hlasovani/${poll}/vysledky`); const row = admin.locator('#pm' + a3);
      check(await row.locator('[name=user_id]').inputValue() === ownerId, 'účet zmocněnce předvybraný podle jména'); await shot(admin.locator('#plne-moci'), 'zastoupeni-2-vybor.jpg', 700);
      const m0 = mailLen(); await row.locator('[name=checked]').check(); await Promise.all([admin.waitForNavigation(), row.locator('button[value=confirm]').click()]);
      check((await fl(admin)).includes('může za jednotku hlasovat ze svého účtu') && mailsSince(m0, who.owner).length === 1, 'potvrzeno a zmocněnec dostal e-mail: ' + await fl(admin));
      step('Výbor otevřel Plné moci u výsledků hlasování, web předvybral účet podle jména; po potvrzení přišel zmocněnci e-mail.');
      await owner.goto(P); const form = owner.locator(`.poll-form:has(input[name=unit_id][value="${a3}"])`);
      check((await form.textContent()).includes('Hlasujete v zastoupení') && await owner.locator('.poll-form').count() === 2, 'zmocněnec má vlastní i zastoupenou jednotku'); await shot(form, 'zastoupeni-3-per-rollam.jpg');
      await form.locator('input[value=no]').check(); const m1 = mailLen(); await Promise.all([owner.waitForNavigation(), form.locator('button[type=submit]').click()]);
      const code = (/^\s{4}(\d{6})\s*$/m.exec(mailsSince(m1, who.owner).find((m) => m.subject.startsWith('Kód pro potvrzení hlasu'))?.body || '') || [])[1]; check(!!code, 'kód přišel zmocněnci');
      await owner.fill('[name=code]', code || ''); await go(owner, 'main form.form button[type=submit]');
      check(sql(`SELECT group_concat(v.unit_id || v.choice) FROM poll_votes v JOIN poll_items i ON i.id = v.item_id WHERE i.poll_id = ${poll}`) === a3 + 'no', 'hlas jen za zastoupenou jednotku: ' + await fl(owner));
      await t.goto(P); check(!(await t.$(`.poll-form:has(input[value="${a3}"]) button[type=submit]`)), 'vlastník už podruhé nehlasuje');
      await admin.goto(T + `/admin/hlasovani/${poll}/protokol`); const pr = await text(admin); check(pr.includes('Petr Novák') && /plné moci/.test(pr), 'protokol uvádí zmocněnce: ' + pr.slice(600, 1800));
      step('Zmocněnec hlasoval ze svého účtu za zastoupenou jednotku, kód přišel jemu. Vlastní jednotka zůstala bez hlasu, vlastník zastoupené jednotky už podruhé hlasovat nemohl a protokol uvádí zmocněnce.');

      // Shromáždění: hybridní, dnes. A/3 zastupuje Petr Novák online, A/2 pak Tomáš Dvořák mobilem v sále.
      await admin.goto(T + '/admin/shromazdeni-online'); await admin.check('[name=hybrid_on]'); await admin.uncheck('[name=hybrid_email_code]'); await admin.click('main form button[type=submit]');
      await admin.goto(T + '/admin/terminy/novy?druh=shromazdeni'); await admin.fill('[name=title]', 'Shromáždění se zastoupením'); await admin.fill('[name=event_date]', day(0)); await admin.fill('[name=event_time]', '18:00'); await admin.fill('[name=place]', 'Kočárkárna');
      await admin.fill('[name=program]', '- Zahájení shromáždění\n- Nátěr zábradlí\n- Oprava zvonků\n- Ukončení shromáždění'); await admin.check('input[name=hybrid_form][value=hybridni]'); await admin.fill('[name=hybrid_video_url]', 'https://meet.jit.si/Zkouska-zastoupeni');
      await admin.check('[name=hybrid_statutes]'); await admin.fill('[name=hybrid_statutes_ref]', 'čl. VIII odst. 4'); await go(admin, 'main form button[type=submit]');
      const ev = sql("SELECT id FROM events WHERE title = 'Shromáždění se zastoupením'"); const pres = T + `/admin/terminy/${ev}/prezence-na-miste`;
      const confirmPaper = async (unit, name, email) => {
        await admin.goto(T + `/admin/terminy/${ev}/ucast`); const d = admin.locator('#plne-moci details.card'); await d.locator('summary').click(); await d.locator('[name=unit_id]').selectOption(unit); await d.locator('[name=proxy_name]').fill(name);
        await d.locator('[name=user_id]').selectOption(sql(`SELECT id FROM users WHERE email = '${email}'`)); await d.locator('[name=checked]').check(); await Promise.all([admin.waitForNavigation(), d.locator('button[value=confirm]').click()]); check((await fl(admin)).includes('Potvrzeno'), 'papírová plná moc potvrzená: ' + await fl(admin));
      };
      await confirmPaper(a3, 'Petr Novák', who.owner);
      await owner.goto(T + '/shromazdeni/' + ev); check((await text(owner)).includes('Zastupujete na základě plné moci'), 'zmocněnec to vidí na stránce shromáždění');
      const online = T + '/terminy/' + ev + '/online'; await owner.goto(online); const [pop] = await Promise.all([owner.context().waitForEvent('page'), owner.click('form:has(input[name=do][value=join]) button[type=submit]')]); await pop.close(); await owner.goto(online);
      const st = await text(owner, '.hybrid-status'); check(st.includes('12A/2') && st.includes('12A/3'), 'online za vlastní i zastoupenou jednotku: ' + st);
      await admin.goto(pres); await go(admin, '.motion-program button');
      const mot = (name) => sql(`SELECT id FROM meeting_motions WHERE event_id = ${ev} AND title LIKE '%${name}%'`);
      const m1id = mot('Nátěr'); await admin.goto(pres); await go(admin, `.hybrid-live-list form:has(input[value="${m1id}"]) button[value=live-on]`); await owner.goto(online);
      check((await text(owner)).includes('V zastoupení, jednotka 12A/3'), 'hlas za zastoupenou jednotku zvlášť');
      await go(owner, `.grant-vote:has(input[name=motion_id][value="${m1id}"]) button[value=no]`); await go(owner, '.hybrid-motion form:not(.grant-vote) button[value=yes]');
      check(sql(`SELECT group_concat(unit_id || choice || method, ' ') FROM (SELECT * FROM meeting_votes WHERE motion_id = ${m1id} ORDER BY unit_id)`) === [[a2, 'yesonline'], [a3, 'nogrant']].sort((x, y) => x[0] - y[0]).map((x) => x.join('')).join(' '), 'vlastní hlas pro, zastoupený proti: ' + sql(`SELECT group_concat(unit_id || choice || method, ' ') FROM meeting_votes WHERE motion_id = ${m1id}`));
      await shot(owner.locator('.hybrid-motion').first(), 'zastoupeni-4-shromazdeni.jpg', 1100);
      step('Na shromáždění online se zmocněnec připojil za vlastní i zastoupenou jednotku a u jednoho návrhu hlasoval za každou jinak.');
      await owner.goto(online); await go(owner, 'button[value=leave]'); check(+sql(`SELECT COUNT(*) FROM event_presence WHERE event_id = ${ev}`) === 0, 'odchodem se odhlásily obě jednotky');
      await admin.goto(pres); await go(admin, `#m${m1id} button[value=motion-close]`);

      // V sále: Tomáš Dvořák zastupuje A/2 mobilem.
      await confirmPaper(a2, 'Tomáš Dvořák', 'tomas.dvorak@example.cz'); await admin.goto(pres);
      const saved = () => admin.waitForFunction((x) => document.querySelector('#j' + x + ' .presence-state').textContent === 'uloženo', a2);
      await admin.click(`#j${a2} input[name=mode][value=proxy] + span`); await saved(); await admin.evaluate((x) => { document.querySelector('#j' + x + ' .presence-state').textContent = ''; }, a2); await admin.check(`#j${a2} .presence-phone input`); await saved();
      const m2id = mot('Oprava zvonků'); await admin.goto(pres); await go(admin, `.hybrid-live-list form:has(input[value="${m2id}"]) button[value=live-on]`);
      await t.goto(T + `/shromazdeni/${ev}/hlasovat`); await go(t, `.grant-vote:has(input[name=motion_id][value="${m2id}"]) button[value=yes]`);
      check(sql(`SELECT unit_id || choice || method FROM meeting_votes WHERE motion_id = ${m2id}`) === a2 + 'yesgrant', 'hlas mobilem v sále: ' + await fl(t));
      check(await t.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'telefon bez vodorovného posunu');
      step('V sále výbor u zastoupené jednotky zaškrtl „hlasuje mobilem“ a zmocněnec na telefonu hlasoval ze svého účtu.');
      await admin.goto(pres); await go(admin, `#m${m2id} button[value=motion-close]`);
      await admin.goto(T + `/admin/terminy/${ev}/protokol-hlasovani`); const vp = await text(admin); check(vp.includes('Tomáš Dvořák') && /zmocněn/i.test(vp), 'protokol hlasování uvádí jméno zmocněnce');
      await admin.goto(T + `/admin/terminy/${ev}/zapis`); const z = await text(admin); check(z.includes('v zastoupení 1') && z.includes('zmocněnec Petr Novák') && !z.includes('Plná moc nebyla doložena'), 'zápis: počet zastoupených a zmocněnec online: ' + z.slice(1300, 2800));
      await admin.goto(T + `/admin/terminy/${ev}/prezence`); check((await text(admin)).includes('Tomáš Dvořák'), 'prezenční listina uvádí zmocněnce');
      // Vlastník přišel osobně: zmocněnec už nehlasuje.
      await admin.goto(pres); await admin.click(`#j${a2} input[name=mode][value=self] + span`); await saved(); await t.goto(T + `/shromazdeni/${ev}/hlasovat`); check(!(await t.$('.grant-vote')), 'po příchodu vlastníka zmocněnec nehlasuje');
      step('Protokol hlasování a prezenční listina uvedly jméno zmocněnce, zápis počet zastoupených jednotek a jméno zmocněnce připojeného online. Po přepnutí jednotky na „Osobně“ už zmocněnec hlasovat nemohl.');
      await admin.goto(T + `/admin/hlasovani/${poll}`); run(`DELETE FROM events WHERE id = ${ev}`); run(`DELETE FROM polls WHERE id = ${poll}`); run('DELETE FROM proxy_grants');
      await ctx.close();
    };

    // Samostatná funkce (OVERIT_ONLY=import-z-katastru); v celém běhu jde až na konci, protože jednotky domu smaže.
    const overitJednotky = async () => {
      begin('import-z-katastru', 'Kopírování ze stránky Nahlížení do KN nešlo ověřit automaticky – web katastru strojové procházení blokuje. Ověřeno je vložení textu ve stejné podobě, v jaké ho stránka katastru zkopíruje.');
      // Nové společenství zatím jednotky nemá – stejně jako při prvním importu.
      run('DELETE FROM user_units; DELETE FROM units;');
      await admin.goto(T + '/admin/jednotky');
      // Nápověda k obrazovce: rámeček je na obrazovce zavřený a nabízí tento návod.
      check(await admin.locator('details.page-help:not([open]) a[href$="/admin/napoveda/import-z-katastru"]').count() === 1, 'rámeček „Nápověda k této stránce“ s odkazem na návod');
      step('Na obrazovce Jednotky je rámeček „Nápověda k této stránce“ s odkazem na tento návod.');
      await admin.click('main a.btn:has-text("Načíst byty z katastru")');
      // Při chybě (text bez vlastníků) je „?“ u nadpisu zvýrazněné („Nepovedlo se?“) a u chyby je odkaz na návod (12/2026: nápověda se sama neotevírá, překryla by formulář).
      await admin.fill('#cadastre-text', 'Tohle není výpis z katastru.'); await admin.click('button[value=preview]');
      check(await admin.locator('details.page-help-err:not([open]) .page-help-err-text').count() === 1 && await admin.locator('.flash-error .flash-help a[href*="/admin/napoveda/"]').count() === 1, 'při chybě je nápověda zvýrazněná a u chyby je odkaz na návod');
      step('Když vložený text výpis z katastru neobsahuje, web napíše proč, nápověda „?“ u nadpisu se zvýrazní textem „Nepovedlo se?“ a u chyby je odkaz na tento návod.');
      // Na telefonu se jednotky bez klíče k API nezakládají (odkaz na počítač); na počítači stačí počet bytů a pozdější import je doplní.
      const tel = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'cs-CZ' })).newPage();
      await login(tel, who.admin); run("DELETE FROM settings WHERE key = 'site_entrances'; INSERT INTO settings (key, value) VALUES ('site_entrances', 'A')");
      run("DELETE FROM settings WHERE key IN ('launched_at', 'onb_hidden', 'start_from'); DELETE FROM mailings; INSERT INTO settings (key, value) VALUES ('start_from', 'nula')");
      const sirka = () => tel.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
      await tel.goto(T + '/admin/start');
      check(await tel.locator('#krok-jednotky .only-phone').isVisible() && await tel.locator('#krok-jednotky a.btn').isHidden() && await sirka(), 'telefon, Spuštění webu: krok Jednotky odkáže na počítač, bez tlačítka');
      await tel.goto(T + '/admin/jednotky/import');
      check(await tel.locator('#na-pocitaci').isVisible() && await tel.locator('#podle-poctu').isHidden() && await tel.locator('#z-textu').isHidden() && await tel.locator('#z-katastru').count() === 0 && await sirka(), 'telefon: jednotky se bez klíče k API nezakládají, jen odkaz na počítač');
      step('Na telefonu web u jednotek odkázal na počítač a nechal pokračovat dalšími kroky.');
      setCfg('katastr_api', { key: 'zkouska' }); await tel.goto(T + '/admin/jednotky/import');
      check(await tel.locator('#z-katastru').isVisible() && await tel.locator('#podle-poctu').isVisible() && await tel.locator('#z-textu').isHidden() && await sirka(), 'telefon s klíčem k API: načtení z katastru i počet bytů');
      setCfg('katastr_api', undefined);
      await admin.goto(T + '/admin/start/jdi/jednotky');
      check(await admin.locator('#podle-poctu [name=count]').isVisible() && await admin.locator('#na-pocitaci').isHidden(), 'počítač: počet bytů');
      await admin.fill('#podle-poctu [name=count]', '6');
      await shot(admin.locator('#podle-poctu'), 'katastr-0-pocet.jpg');
      await admin.click('#podle-poctu button[type=submit]');
      check(admin.url().includes('/admin/start?z=jednotky') && sql('SELECT COUNT(*) FROM units') === '6', '6 bytů a návrat do Spuštění webu: ' + admin.url());
      step('Na počítači ze Spuštění webu stačilo zadat počet bytů (6) a potvrdit. Web je založil a vrátil se do Spuštění webu.');
      await tel.context().close();
      await admin.goto(T + '/admin/jednotky/import');   // snímek prázdného formuláře, bez chyby
      await shot(admin.locator('#z-textu'), 'katastr-1-vlozit.jpg');
      await admin.fill('#cadastre-text', fs.readFileSync(path.join(__dirname, 'katastr-ukazka.txt'), 'utf8'));
      await admin.click('button[value=preview]');
      const pv = await text(admin);
      check(pv.includes('Nalezeno jednotek: 6') && pv.includes('100,0 %') && pv.includes('sedí'), 'náhled: 6 jednotek, podíly 100 %'); step('Náhled našel 6 jednotek a součet podílů 100 %.');
      await shot(admin.locator('main'), 'katastr-2-nahled.jpg', 1000);
      await admin.click('button[value=save]');
      const done = await text(admin, '.flash');
      check(done.includes('nových jednotek 0, aktualizovaných 6'), 'doplněno 6 bytů založených podle počtu: ' + done); step('Po uložení dostalo 6 bytů založených podle počtu vlastníky a podíly, žádný nevznikl podruhé.');
      check(sql("SELECT COUNT(*) FROM units WHERE share <> '' AND owner_note <> ''") === '6' && sql('SELECT COUNT(*) FROM units') === '6', 'jednotky v databázi: ' + sql("SELECT group_concat(entrance || '/' || number) FROM units"));
      await shot(admin.locator('main'), 'katastr-3-hotovo.jpg', 700);
      // Konec návodu: hlídání katastru je zatím vypnuté (beta „off“) – článek odkazuje na připravovanou funkci.
      await admin.goto(T + '/admin/napoveda/import-z-katastru');
      await admin.click('a:has-text("Více o připravované funkci")');
      check(admin.url().endsWith('/admin/predplatne/funkce/katastr') && (await text(admin)).includes('Dejte mi vědět'), 'odkaz na připravované hlídání katastru: ' + admin.url());
      step('Na konci návodu odkaz „Více o připravované funkci“ otevřel stránku hlídání změn v katastru, kde jde dát vědět o zájmu.');
    };

    // ---------- Koláž funkcí na úvodu webu služby ----------
    // Samostatná funkce (OVERIT_ONLY=uvod-kolaz): snímky a krátké animace do dvou velkých dlaždic, z ukázkového domu v telefonu.
    // Není to návod, do overeno.json se nezapisuje. Kreslí se jen to, co stránka opravdu ukazuje, prvky se jen postupně objeví.
    const natocitKolaz = async () => {
      const LAND = path.join(ROOT, 'assets/landing'); const AN = path.join(LAND, 'anim');
      if (ONLY.length) { await s.goto(BASE + '/sprava'); s.once('dialog', (d) => d.accept()); await Promise.all([s.waitForNavigation(), s.click('form[action$="/demo"] button')]); }   // v celém běhu už ukázka je
      const p = await (await b.newContext({ viewport: { width: 390, height: 760 }, deviceScaleFactor: 2, isMobile: true, locale: 'cs-CZ', colorScheme: 'light' })).newPage();
      await p.goto(`https://demo.${DOMAIN}/vzhled/bez-ozdob`); await p.goto(`https://demo.${DOMAIN}/vstup`);
      await Promise.all([p.waitForNavigation(), p.locator('button', { hasText: /Jako výbor/ }).first().click()]);
      await p.goto(`https://demo.${DOMAIN}/ukazka/vse`); await p.goto(`https://demo.${DOMAIN}/vzhled/barva-les`);   // zelená jako dlaždice, ve které snímek stojí
      const open = async (url) => { await p.goto(`https://demo.${DOMAIN}${url}`); await p.evaluate(() => {
        document.querySelectorAll('.demo-bar, .staging-bar, .asst, .asst-fab, [data-asst], .page-help, main .flash, .pap > .note').forEach((x) => x.remove());
        const st = document.createElement('style'); st.textContent = '*{transition:none!important;animation:none!important}'; document.head.appendChild(st); window.scrollTo(0, 0); }); };
      const still = (name) => p.screenshot({ path: path.join(LAND, name), type: 'jpeg', quality: 74 });
      const film = async (name, prvky, krok) => {
        try { execFileSync('ffmpeg', ['-version'], { stdio: 'ignore' }); } catch (e) { console.log('pozor: ffmpeg není k dispozici, animace ' + name + ' se nepřetočila'); return; }
        const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'svj-anim-')); let n = 0;
        const snap = async (k = 1) => { const f = await p.screenshot(); for (let i = 0; i < k; i++) fs.writeFileSync(path.join(dir, String(n++).padStart(3, '0') + '.png'), f); };
        await p.evaluate((q) => q.forEach((sel, i) => { const e = document.querySelector(sel); e.setAttribute('data-film', i); e.style.opacity = 0; }), prvky);
        await snap(8); if (krok) await krok(snap);
        for (let i = 0; i < prvky.length; i++) { for (const o of [0.35, 0.7, 1]) { await p.evaluate(([i, o]) => { document.querySelector(`[data-film="${i}"]`).style.opacity = o; }, [i, o]); await snap(); } await snap(9); }
        await snap(40);
        const vf = 'scale=600:-2:flags=lanczos'; const mp4 = path.join(AN, name + '.mp4');
        execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-framerate', '15', '-i', path.join(dir, '%03d.png'), '-vf', vf + ',format=yuv420p', '-c:v', 'libx264', '-crf', '27', '-preset', 'slow', '-movflags', '+faststart', mp4]);
        execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-i', path.join(dir, String(n - 1).padStart(3, '0') + '.png'), '-vf', vf, '-q:v', '4', path.join(AN, name + '.jpg')]);
        const dim = execFileSync('ffprobe', ['-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=width,height', '-of', 'csv=p=0', mp4]).toString().trim().split(',').map(Number);
        fs.writeFileSync(path.join(AN, name + '.json'), JSON.stringify({ w: dim[0], h: dim[1], snimku: n }) + '\n'); fs.rmSync(dir, { recursive: true, force: true });
        if (fs.statSync(mp4).size >= 600000) failures.push('animace ' + name + ' má přes 600 kB');
      };
      // Hlídač přeplatků: částka možné úspory naskočí od nuly, pod ní se objeví první nález.
      await open('/admin/preplatky');
      if (await p.locator('.dash-tile .dash-num').count() < 1 || await p.locator('.hlp-nalez').count() < 1) failures.push('koláž: Hlídač přeplatků ukázkového domu nemá nález');
      await still('kolaz-preplatky.jpg');
      const cil = await p.evaluate(() => { const e = document.querySelector('.dash-tile .dash-num'); window.filmText = e.textContent; e.textContent = '0\u00a0Kč'; return parseInt(window.filmText.replace(/\D/g, ''), 10); });
      await film('preplatky', ['.hlp-nalez'], async (snap) => {
        for (let i = 0; i <= 18; i++) { await p.evaluate(([v, last]) => { document.querySelector('.dash-tile .dash-num').textContent = last ? window.filmText : v.toLocaleString('cs-CZ') + '\u00a0Kč'; }, [Math.round(cil * (1 - (1 - i / 18) ** 3)), i === 18]); await snap(); }
        await snap(6);
      });
      // Papíry domu: co AI našla ve smlouvě, se objeví řádek po řádku.
      await open('/admin/papiry');
      if (await p.locator('.pap-docs .pap-doc .pap-facts').count() < 1) failures.push('koláž: Papíry domu ukázkového domu nemají přečtený papír');
      await still('kolaz-papiry.jpg');
      await film('papiry', ['.pap-docs > h2', '.pap-all', '.pap-doc', '.pap-doc .pap-facts']);
      await p.context().close();
    };

    // OVERIT_ONLY=slug[,slug]: jen vybrané samostatné části (rychlé opakované ověření); jinak celý běh.
    celyBeh: {
    if (ONLY.length) {
      const SEKCE = { 'souhlas-smlouvy': overitSouhlas, 'uvod-kolaz': natocitKolaz, 'ucet-ucetni': overitUcetni, 'uredni-posta': overitPostu, 'papiry-domu': overitPapiry, 'hledani-ve-skenech': overitSkeny, 'sdileni-elektriny': overitSdileni, 'upozorneni-do-telefonu': overitUpozorneni, 'vypocet-vyuctovani': overitVypocet, 'velka-oprava': overitOpravu, 'dopisy-postou': overitDopisy, 'ucetni-denik': overitDenik, 'hlasovani-v-zastoupeni': overitZastoupeni, 'import-z-katastru': overitJednotky };
      for (const slug of ONLY) { if (!SEKCE[slug]) throw new Error('OVERIT_ONLY: neznámá samostatná část ' + slug + ' (umí: ' + Object.keys(SEKCE).join(', ') + ')'); await SEKCE[slug](); }
      break celyBeh;
    }

    // ---------- Shromáždění ----------
    begin('shromazdeni', 'Lhůtu pozvánky (podle stanov, jinak 30 dní – § 1221 odst. 1 a § 249 odst. 1 OZ) a výklad, že vlastník osobně přítomný v sále smí hlasovat mobilem i bez ustanovení stanov o technických prostředcích, ověřovací běh neověřuje – je to právní výklad, ne funkce webu (neověřeno). Stejně tak běh neověřuje právní část oddílu o neusnášeníschopném shromáždění (§ 1206, 1209, 1210, 1211 a 1214 OZ) ani to, co k náhradnímu shromáždění říkají stanovy – zkouší jen, co web nabídne a předvyplní (neověřeno). Že k náhradnímu shromáždění nejde založit další náhradní, hlídá unit test, běh v prohlížeči to nezkoušel; hlasování mimo zasedání běh jen předvyplnil, nespouštěl. Tisk karet na barevný papír a skutečné telefony v sále jsme neověřovali; hlasování mobilem běh zkoušel v prohlížeči o šířce telefonu 390 px. Den konání běh nasimuloval změnou data shromáždění na dnešek.');
    const date = new Date(Date.now() + 10 * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
    const shToday = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
    await admin.goto(T + '/admin/shromazdeni');
    await admin.click('header a:has-text("Jen zapsat termín")');   // celé svolání s pozvánkou ověřuje návod svolat-shromazdeni
    check(admin.url().includes('/admin/terminy/novy?druh=shromazdeni') && await admin.isChecked('[name=assembly]'), 'Jen zapsat termín otevře formulář shromáždění');
    await admin.fill('[name=title]', 'Řádné shromáždění vlastníků'); await admin.fill('[name=event_date]', date); await admin.fill('[name=event_time]', '18:00'); await admin.fill('[name=place]', 'Kočárkárna');
    check(await admin.isChecked('[name=rsvp]'), 'sběr přihlášek je u shromáždění zapnutý');
    await admin.fill('[name=program]', '- Zahájení shromáždění\n- Volba zapisovatele\n- Schválení účetní závěrky za rok 2026\nPodklady jsou v Dokumentech.\n- Zvýšení příspěvku do fondu oprav na 50 Kč/m²\n- Diskuze\n- Ukončení shromáždění');
    await admin.$eval('[name=program]', (t) => { t.rows = 8; t.scrollTop = 0; t.blur(); });
    await shot(admin.locator('main form'), 'shrom-1-termin.jpg', 1150);
    await admin.click('main form button[type=submit]');
    const evId = sql("SELECT id FROM events WHERE title = 'Řádné shromáždění vlastníků'");
    check(!!evId && admin.url().endsWith('/admin/shromazdeni/' + evId), 'po uložení se otevřela stránka shromáždění: ' + admin.url());
    check(sql(`SELECT kind FROM events WHERE id = ${evId}`) === 'shromazdeni', 'uloženo jako shromáždění');
    step('Shromáždění → Jen zapsat termín: shromáždění s programem a přihlašováním se uložilo a otevřela se jeho stránka po krocích.');
    const pts = await admin.$$eval('#program .assembly-points li', (x) => x.map((y) => y.textContent.replace(/\s+/g, ' ').trim()));
    check(pts.length === 6 && pts.filter((t) => t.includes('hlasuje se')).length === 3 && !pts.some((t) => /^(Zahájení|Diskuze|Ukončení).*hlasuje se/.test(t)), 'program rozdělen na 6 bodů, 3 k hlasování: ' + pts.join(' | '));
    step('Program se rozdělil na 6 bodů; u 3 bodů, o kterých se rozhoduje, web předvyplnil „hlasuje se“.');
    await admin.click('#program a:has-text("Upravit program")');
    const zvys = admin.locator('fieldset.assembly-point').nth(3);
    check((await zvys.locator('input[name^=title]').inputValue()).startsWith('Zvýšení příspěvku'), 'čtvrtý bod je zvýšení příspěvku');
    await zvys.locator('textarea[name^=body]').fill('Fond oprav nestačí na výměnu oken v roce 2028 – podrobnosti v plánu oprav.');
    await zvys.locator('input[name^=motion]').fill('Shromáždění schvaluje zvýšení příspěvku do fondu oprav na 50 Kč/m² od 1. 1. 2027.');
    await shot(zvys, 'shrom-1b-bod-programu.jpg');
    await admin.click('main form.assembly-program button[type=submit]');
    check(admin.url().includes('/admin/shromazdeni/' + evId) && (await text(admin, '#program')).includes('Návrh usnesení: Shromáždění schvaluje zvýšení'), 'bod programu s návrhem usnesení uložen');
    step('U bodu „Zvýšení příspěvku“ jsme doplnili vysvětlení pro vlastníky a znění návrhu usnesení.');
    check((await text(admin, '#svolani')).includes('nejpozději'), 'lhůta pozvánky: nejpozději kdy rozeslat');
    await admin.click(`#svolani a[href$="/admin/zpravy/nova?termin=${evId}"]`);
    check((await admin.inputValue('[name=subject]')).includes('Řádné shromáždění vlastníků') && (await admin.inputValue('[name=body]')).includes('/shromazdeni/' + evId), 'Poslat pozvánku e-mailem předvyplní pozvánku s odkazem');
    step('Tlačítko „Poslat pozvánku e-mailem“ předvyplnilo pozvánku s odkazem na stránku shromáždění.');
    await admin.goto(T + '/admin/shromazdeni/' + evId);
    await admin.fill('#svolani [name=notice_date]', shToday); await admin.fill('#svolani [name=notice_how]', 'vyvěšeno na nástěnce u vchodu');
    await admin.click('#svolani form.assembly-notice button');
    check((await text(admin, '#svolani')).includes('Pozvánka odešla jen 10 dní předem'), 'zapsané vyvěšení se porovná s lhůtou: ' + (await text(admin, '#svolani')).slice(0, 900));
    step('Zapsali jsme vyvěšení pozvánky 10 dní předem – web upozornil, že lhůta 15 dní nebyla dodržena.');
    await admin.evaluate(() => window.scrollTo(0, 0)); await shot(admin.locator('main'), 'shrom-0-prehled.jpg', 1100);

    check(await owner.locator('#hlavni-menu .nav-group:has(summary:has-text("Hlasování")) a[href$="/shromazdeni"]').count() === 1, 'vlastník má v menu Hlasování → Shromáždění');
    await owner.goto(T + '/terminy/' + evId);
    check(owner.url().endsWith('/shromazdeni/' + evId), 'dosavadní adresa /terminy/{id} vede na stránku shromáždění');
    check(await owner.locator('details.page-help:not([open])').count() === 1 && (await owner.textContent('details.page-help .page-help-body')).includes('potvrďte účast nebo plnou moc'), 'nápověda k této stránce i pro obyvatele');
    check((await text(owner)).includes('Fond oprav nestačí na výměnu oken'), 'vlastník vidí vysvětlení k bodu programu');
    await owner.fill('.rsvp-card [name=proxy_name]', 'Marie Nováková'); await owner.click('.rsvp-card button[value=proxy]');
    const pdf = path.join(STORE, 'plna-moc.pdf'); fs.writeFileSync(pdf, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
    await owner.setInputFiles('.proxy-upload input[type=file]', pdf); await owner.click('.proxy-upload button[type=submit]');
    check((await text(owner)).includes('Nahráno: plna-moc.pdf'), 'vlastník nahrál plnou moc');
    check(!!(await owner.$('a:has-text("Vytisknout plnou moc")')), 'odkaz na předvyplněnou plnou moc'); step('Vlastník (menu Hlasování → Shromáždění) zvolil zastoupení a nahrál podepsanou plnou moc.');
    await shot(owner.locator('.rsvp-card').first(), 'shrom-2-prihlaska.jpg');
    const ownerUnit = await owner.getAttribute('.rsvp-card input[name=unit_id]', 'value');

    await admin.goto(T + `/admin/terminy/${evId}/ucast`);
    check((await text(admin)).includes('plná moc nahrána'), 'správce vidí nahranou plnou moc'); step('Správce v přihláškách vidí zastoupení i nahranou plnou moc.');
    await admin.goto(T + `/admin/terminy/${evId}/podklady?cast[]=karty&cast[]=archy-skupiny`);
    const unitCount = Number(sql('SELECT COUNT(*) FROM units'));
    check(await admin.locator('.vote-card[data-group]').count() === unitCount, 'každá karta má skupinu (písmeno a barvu)');
    check(await admin.locator('.pack-groups').count() === 3, 'sčítací arch po skupinách pro každý návrh');
    step(`Podklady k tisku: ${unitCount} hlasovacích karet s písmenem a barvou skupiny a sčítací archy po skupinách.`);
    await shot(admin.locator('.vote-card').first(), 'shrom-5b-karta.jpg', 500);

    // Den konání: shromáždění přesuneme na dnešek (hlasování mobilem jde jen v den konání).
    run(`UPDATE events SET event_date = '${shToday}' WHERE id = ${evId}`);
    await admin.goto(T + `/admin/shromazdeni/${evId}`);
    await admin.click('#na-miste a:has-text("Prezence a hlasování")');
    const rows = await admin.$$('.presence-row');
    const want = Math.ceil(rows.length * 0.6);
    for (let i = 0; i < want; i++) {
      const id = await rows[i].getAttribute('id');
      if (id === 'j' + ownerUnit) continue;
      await admin.click(`#${id} input[name=mode][value=self] + span`);
      await admin.waitForFunction((x) => document.querySelector('#' + x + ' .presence-state').textContent === 'uloženo', id);
    }
    // Vlastník nakonec přišel osobně a hlasuje mobilem.
    await admin.click(`#j${ownerUnit} input[name=mode][value=self] + span`);
    await admin.waitForFunction((x) => document.querySelector('#j' + x + ' .presence-state').textContent === 'uloženo', ownerUnit);
    check(await admin.isVisible(`#j${ownerUnit} .presence-phone`), 'u osobně přítomného je volba „hlasuje mobilem“');
    await admin.evaluate((x) => { document.querySelector('#j' + x + ' .presence-state').textContent = ''; }, ownerUnit);
    await admin.check(`#j${ownerUnit} .presence-phone input`);
    await admin.waitForFunction((x) => document.querySelector('#j' + x + ' .presence-state').textContent === 'uloženo', ownerUnit);
    const lastId = await rows[rows.length - 1].getAttribute('id');
    await admin.click(`#${lastId} input[name=mode][value=proxy] + span`);
    await admin.waitForFunction((x) => document.querySelector('#' + x + ' .presence-state').textContent === 'uloženo', lastId);
    await admin.evaluate((x) => { document.querySelector('#' + x + ' .presence-state').textContent = ''; }, lastId);   // čekáme na uložení plné moci, ne přepnutí na zmocněnce
    await admin.fill(`#${lastId} [name=proxy_name]`, 'Josef Svoboda'); await admin.check(`#${lastId} [name=proxy_ok]`);
    await admin.waitForFunction((x) => document.querySelector('#' + x + ' .presence-state').textContent === 'uloženo', lastId);
    // Jméno i zaškrtnutí se ukládají zvlášť (dvě uložení za sebou): počkáme, až je v databázi i předložená plná moc.
    for (let i = 0; i < 80 && sql(`SELECT proxy_ok FROM event_presence WHERE event_id = ${evId} AND proxy_name = 'Josef Svoboda'`) !== '1'; i++) await admin.waitForTimeout(100);
    await admin.waitForFunction((x) => document.querySelector('#' + x + ' .presence-state').textContent === 'uloženo', lastId);
    check(!(await admin.isVisible(`#${lastId} .presence-phone`)), 'zmocněnec hlasuje kartou (bez volby mobil)');
    await admin.reload();
    check(sql(`SELECT COUNT(*) FROM meeting_inroom WHERE event_id = ${evId} AND unit_id = ${ownerUnit}`) === '1', 'hlasování mobilem uloženo');
    const verdict = await admin.textContent('[data-p=verdict]');
    check(verdict.includes('je usnášeníschopné'), 'prezence: usnášeníschopnost'); check((await admin.textContent('[data-p=missing-wrap]')) !== null && await admin.$eval('[data-p=missing-wrap]', (x) => x.hidden), 'plné moci předloženy');
    step(`Prezence: přítomno ${(await admin.textContent('[data-p=percent]')).trim()} hlasů, shromáždění je usnášeníschopné; vlastník přítomný osobně hlasuje mobilem, ostatní kartou.`);
    await admin.evaluate(() => window.scrollTo(0, 0)); await shot(admin.locator('.presence-bar'), 'shrom-3-prezence-soucet.jpg');
    await shot(admin.locator('.presence-table'), 'shrom-4-prezence-tabulka.jpg', 560);

    const checked = await admin.$$eval('.motion-program input[type=checkbox]:checked', (x) => x.map((y) => y.parentElement.textContent.trim()));
    check(checked.length === 3 && !checked.some((c) => /Zahájení|Diskuze|Ukončení/.test(c)) && checked.some((c) => c.startsWith('Shromáždění schvaluje zvýšení')), 'z programu předvybrány body „hlasuje se“ se zněním návrhu: ' + checked.join(' | '));
    step('Z programu web předvybral 3 body, o kterých se hlasuje; u zvýšení příspěvku převzal znění návrhu usnesení.');
    await shot(admin.locator('.motion-program'), 'shrom-5-z-programu.jpg');
    await admin.click('.motion-program button'); await admin.waitForURL('**#navrhy');
    let card = admin.locator('.motion').nth(2);
    // Mobil: návrh puštěný na mobily, vlastník hlasuje proti.
    await card.locator('.assembly-phone button[name=seconds][value="120"]').click(); await admin.waitForURL('**#m*');
    await owner.goto(T + `/shromazdeni/${evId}`);
    check((await text(owner)).includes('Hlasujete v sále mobilem'), 'vlastník na stránce shromáždění vidí výzvu k hlasování mobilem');
    await owner.click('a:has-text("Otevřít hlasování")');
    await owner.click('.hybrid-motion button[value=no]');
    check((await text(owner)).includes('Váš hlas: Proti'), 'hlas mobilem zaznamenán');
    await shot(owner.locator('.hybrid-motion').first(), 'shrom-6b-mobil.jpg');
    step('Předsedající pustil návrh na mobily na 2 minuty; vlastník na stránce shromáždění v telefonu hlasoval proti.');
    // Karty po skupinách.
    await admin.reload();
    card = admin.locator('.motion').nth(2);
    check((await card.textContent()).includes('Hlasovalo 1 z 1'), 'výbor vidí, kolik hlasujících mobilem už hlasovalo');
    await card.locator('button[value=cards-on]').click(); await admin.waitForURL('**#m*');
    card = admin.locator('.motion').nth(2);
    const groups = await card.locator('tr[data-card-group]').count();
    check(groups >= 1, 'tabulka skupin karet');
    const first = card.locator('tr[data-card-group]').first();
    const n0 = Number(await first.getAttribute('data-card-group'));
    // Překročení: víc karet, než kolik je v sále.
    await first.locator('input[name$="[yes]"]').evaluate((i, n) => { i.removeAttribute('max'); i.value = String(n + 1); }, n0);
    await card.locator('button[value=cards-save]').click(); await admin.waitForURL('**#m*');
    check((await text(admin, '.flash-error')).includes('je víc, než kolik je v sále karet této skupiny'), 'web odmítl víc karet, než je hlasujících ve skupině');
    card = admin.locator('.motion').nth(2);
    let cardsYes = 0, cardsNo = 0;
    for (let i = 0; i < groups; i++) {
      const row = card.locator('tr[data-card-group]').nth(i);
      const n = Number(await row.getAttribute('data-card-group'));
      const no = i === 0 && n > 1 ? 1 : 0;
      const yes = Math.max(0, n - no - (i === 0 && n > 2 ? 1 : 0));
      await row.locator('input[name$="[yes]"]').fill(String(yes)); await row.locator('input[name$="[no]"]').fill(String(no)); await row.locator('input[name$="[abstain]"]').fill('0');
      cardsYes += yes; cardsNo += no;
    }
    check((await card.locator('tr[data-card-group]').first().locator('[data-card-rest]').textContent()).trim() === (n0 > 2 ? '1' : '0'), 'zbytek se ukáže jako „nehlasoval“ hned při psaní');
    await shot(card, 'shrom-6-hlasovani.jpg');
    await card.locator('button[value=cards-save]').click(); await admin.waitForURL('**#m*');
    card = admin.locator('.motion').nth(2);
    const mv = await card.locator('[data-m=verdict]').textContent();
    const ct = (await card.textContent()).replace(/\s+/g, ' ');
    check(/Návrh (prošel|neprošel)/.test(mv), 'výsledek návrhu');
    check(ct.includes('kartami po skupinách pro ' + cardsYes + ', proti ' + cardsNo), 'výsledek uvádí počty karet: ' + ct.slice(0, 600));
    check(ct.includes('mobilem v sále pro 0, proti 1'), 'výsledek uvádí hlas mobilem');
    step(`Kartami: pro ${cardsYes}, proti ${cardsNo} karet podle skupin; mobilem 1 proti. Web výsledek přepočítal podle podílů – ${mv.trim()}`);
    await card.locator('button[value=motion-close]').click(); await admin.waitForURL('**#m*');
    check((await admin.locator('.motion').nth(2).textContent()).includes('uzavřeno'), 'návrh uzavřen');
    while (await admin.$('.motion button[value=motion-close]')) { await admin.click('.motion button[value=motion-close]'); await admin.waitForLoadState(); }
    await admin.goto(T + `/admin/terminy/${evId}/zapis`);
    const z = await text(admin);
    check(z.includes('Hlasování na shromáždění') && z.includes('Shromáždění schvaluje zvýšení příspěvku') && z.includes('Hlasovalo se zvednutím hlasovacích karet') && z.includes('mobilem v sále'), 'výsledky a způsob hlasování v zápisu: ' + z.slice(0, 600));
    step('Výsledky hlasování, způsob sčítání karet po skupinách a hlasy mobilem se propsaly do zápisu.');
    await admin.evaluate(() => { const h = [...document.querySelectorAll('.minutes h2')].find((x) => x.textContent.includes('Hlasování na shromáždění')); const wrap = document.createElement('div'); wrap.id = 'zapis-hlasovani'; h.before(wrap); let n = h; const parts = []; while (n && !(n !== h && n.tagName === 'H2')) { parts.push(n); n = n.nextElementSibling; } parts.forEach((x) => wrap.appendChild(x)); });
    await shot(admin.locator('#zapis-hlasovani'), 'shrom-7-zapis.jpg');
    // Zveřejnění zápisu a výsledky pro vlastníky.
    await admin.goto(T + `/admin/shromazdeni/${evId}`);
    await admin.$eval('#po', (d) => { d.open = true; });
    const zapisPdf = path.join(STORE, 'zapis.pdf'); fs.writeFileSync(zapisPdf, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
    await admin.setInputFiles('#po input[type=file]', zapisPdf); await admin.click('#po form.assembly-publish button');
    await admin.$eval('#po', (d) => { d.open = true; });
    check((await text(admin, '#po')).includes('Zveřejněno: Zápis ze shromáždění'), 'zápis zveřejněn');
    await owner.goto(T + `/shromazdeni/${evId}`);
    const shText = await text(owner);
    check(shText.includes('Výsledky') && shText.includes('Shromáždění schvaluje zvýšení příspěvku') && shText.includes('Zápis ze shromáždění'), 'vlastník vidí výsledky a zápis');
    await shot(owner.locator('.assembly-results'), 'shrom-8-vysledky.jpg');
    step('Výbor nahrál podepsaný zápis na stránce shromáždění; vlastník u shromáždění vidí výsledky usnesení a zápis.');
    // Neusnášeníschopné shromáždění: rámeček „Co dál?“, hlasování mimo zasedání z programu a náhradní shromáždění.
    await admin.goto(T + '/admin/terminy/novy?druh=shromazdeni');
    await admin.fill('[name=title]', 'Shromáždění k účetní závěrce'); await admin.fill('[name=event_date]', date); await admin.fill('[name=event_time]', '18:30'); await admin.fill('[name=place]', 'Kočárkárna');
    await admin.fill('[name=program]', '- Zahájení shromáždění\n- Schválení účetní závěrky za rok 2026\n- Volba člena výboru\n- Ukončení shromáždění');
    await admin.click('main form button[type=submit]');
    const ev2 = sql("SELECT id FROM events WHERE title = 'Shromáždění k účetní závěrce'");
    check(!!ev2 && admin.url().endsWith('/admin/shromazdeni/' + ev2), 'druhé shromáždění založeno: ' + admin.url());
    await admin.click('#program a:has-text("Upravit program")');
    const zav = admin.locator('fieldset.assembly-point').nth(1);
    check((await zav.locator('input[name^=title]').inputValue()).startsWith('Schválení účetní závěrky'), 'druhý bod je účetní závěrka');
    await zav.locator('input[name^=motion]').fill('Shromáždění schvaluje účetní závěrku za rok 2026.');
    await admin.click('main form.assembly-program button[type=submit]');
    const votePts2 = Number(sql(`SELECT COUNT(*) FROM meeting_points WHERE event_id = ${ev2} AND vote = 1`));
    check(votePts2 >= 1, 'program druhého shromáždění má body k hlasování: ' + votePts2);
    run(`UPDATE events SET event_date = '${shToday}' WHERE id = ${ev2}`);
    await admin.goto(T + `/admin/shromazdeni/${ev2}`);
    check(await admin.locator('#co-dal').count() === 0, 'bez zapsané prezence web další postup nenabízí');
    await admin.click('#na-miste a:has-text("Prezence a hlasování")');
    const one2 = await admin.getAttribute('.presence-row', 'id');
    await admin.click(`#${one2} input[name=mode][value=self] + span`);
    await admin.waitForFunction((x) => document.querySelector('#' + x + ' .presence-state').textContent === 'uloženo', one2);
    await admin.goto(T + `/admin/shromazdeni/${ev2}`);
    const coDal = await text(admin, '#co-dal');
    check(coDal.includes('Shromáždění nebylo usnášeníschopné. Co dál?') && coDal.includes('potřeba je víc než') && coDal.includes('Připravit hlasování z programu (' + votePts2) && coDal.includes('Založit náhradní shromáždění'), 'pod hranicí účasti se ukáže rámeček s dalším postupem: ' + coDal.slice(0, 500));
    check((await admin.getAttribute('#co-dal a.help-link', 'href') || '').endsWith('/admin/napoveda/shromazdeni#neusnasenischopne'), 'odkaz z rámečku vede na oddíl návodu');
    step('Druhé shromáždění s jedinou přítomnou jednotkou: stránka shromáždění ukázala rámeček „Shromáždění nebylo usnášeníschopné. Co dál?“ s oběma cestami.');
    const subDate = new Date(Date.now() + 20 * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
    check(await admin.inputValue('#co-dal [name=time]') === '18:30', 'začátek náhradního shromáždění je předvyplněný časem původního');
    await admin.fill('#co-dal [name=date]', subDate);
    await shot(admin.locator('#co-dal'), 'shromazdeni-nahradni.jpg', 1000);
    await admin.click('#co-dal a:has-text("Připravit hlasování z programu")');
    check(admin.url().includes('/admin/hlasovani/nove?ze-shromazdeni=' + ev2), 'tlačítko otevře nové hlasování: ' + admin.url());
    const rItems = (await admin.inputValue('[name=items]')).split('\n').filter((x) => x.trim() !== '');
    const plus15 = new Date(Date.now() + 15 * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
    check(await admin.inputValue('[name=title]') === 'Rozhodnutí mimo zasedání: Shromáždění k účetní závěrce', 'název hlasování předvyplněn');
    check(rItems.length === votePts2 && rItems.includes('Shromáždění schvaluje účetní závěrku za rok 2026.') && !rItems.some((x) => /Zahájení|Ukončení/.test(x)), 'body hlasování předvyplněny z programu (návrh usnesení, jinak název bodu): ' + rItems.join(' | '));
    const rBody = await admin.inputValue('[name=body]');
    check(rBody.includes('nebylo usnášeníschopné') && rBody.includes('o týchž záležitostech rozhodli mimo zasedání'), 'úvodní text předvyplněn: ' + rBody);
    const rThreshold = await admin.inputValue('[name=threshold]');
    check(await admin.inputValue('[name=opens_at]') === shToday && await admin.inputValue('[name=closes_at]') === plus15, 'lhůta: ode dneška, konec o 15 dní později');
    check(await admin.inputValue('[name=event_id]') === String(ev2) && !(await admin.isChecked('[name=published]')), 'hlasování je navázané na shromáždění, zveřejnění výsledků vypnuté');
    check(sql(`SELECT COUNT(*) FROM polls WHERE event_id = ${ev2}`) === '0', 'předvyplněním se nic neuložilo');
    step(`Tlačítko „Připravit hlasování z programu“ otevřelo nové hlasování předvyplněné názvem, úvodním textem, ${rItems.length} body z programu a lhůtou 15 dní; nic se neuložilo (hlasování jsme nespouštěli).`);
    await admin.goto(T + '/admin/hlasovani/nove');
    check(rThreshold === '50' && await admin.inputValue('[name=threshold]') === rThreshold, 'hranice přijetí je stejná jako u běžného nového hlasování (většina všech hlasů podle § 1214): ' + rThreshold);
    await admin.goto(T + `/admin/shromazdeni/${ev2}`);
    await admin.fill('#co-dal [name=date]', subDate); await admin.check('#co-dal [name=statutes]');
    await admin.click('#co-dal button:has-text("Založit náhradní shromáždění")');
    const sub2 = sql(`SELECT event_id FROM meeting_meta WHERE substitute_of = ${ev2}`);
    check(!!sub2 && admin.url().endsWith('/admin/shromazdeni/' + sub2), 'po založení se otevře stránka náhradního shromáždění: ' + admin.url());
    const ptsOf = (id) => sql(`SELECT group_concat(x, ' | ') FROM (SELECT title || '/' || vote || '/' || COALESCE(body, '') || '/' || COALESCE(motion, '') || '/' || COALESCE(majority, '') AS x FROM meeting_points WHERE event_id = ${id} ORDER BY sort, id)`);
    check(ptsOf(sub2) !== '' && ptsOf(sub2) === ptsOf(ev2), 'náhradní shromáždění má stejný program včetně vysvětlení, návrhů usnesení a většiny: ' + ptsOf(sub2));
    check(sql(`SELECT title || ' ' || event_date || ' ' || event_time || ' ' || place FROM events WHERE id = ${sub2}`) === `Náhradní shromáždění: Shromáždění k účetní závěrce ${subDate} 18:30 Kočárkárna`, 'název, datum, čas a místo náhradního shromáždění');
    const subText = await text(admin);
    check(subText.includes('Toto je náhradní shromáždění') && subText.includes('alespoň 40 % všech hlasů') && await admin.locator('#co-dal').count() === 0, 'stránka náhradního shromáždění uvádí hranici 40 %');
    check(subText.includes('Rozešlete pozvánku podle stanov'), 'po založení web připomene rozeslání pozvánky');
    check(sql(`SELECT COUNT(*) FROM event_presence WHERE event_id = ${ev2}`) === '1' && sql(`SELECT COUNT(*) FROM event_presence WHERE event_id = ${sub2}`) === '0', 'prezence se nepřenesla');
    await admin.goto(T + `/admin/shromazdeni/${ev2}`);
    check((await text(admin, '#co-dal')).includes('Založeno: Náhradní shromáždění: Shromáždění k účetní závěrce') && await admin.locator('#co-dal [name=statutes]').count() === 0, 'původní shromáždění odkazuje na založené náhradní a formulář už nenabízí');
    step('Formulář „Svolat náhradní shromáždění“ (datum, začátek, potvrzení stanov) založil nový termín se stejným programem a návrhy usnesení; jeho stránka uvádí hranici alespoň 40 % všech hlasů.');
    // Úklid: obě zkušební shromáždění nesmí ovlivnit další návody a snímky.
    for (const t of ['meeting_points', 'meeting_meta', 'event_presence']) run(`DELETE FROM ${t} WHERE event_id IN (${ev2}, ${sub2})`);
    run(`DELETE FROM events WHERE id IN (${ev2}, ${sub2})`);
    fs.mkdirSync(path.join(ROOT, 'assets/landing'), { recursive: true });

    // ---------- Svolat shromáždění (průvodce ve čtyřech krocích) ----------
    begin('svolat-shromazdeni', 'Lhůtu a povinný obsah pozvánky (§ 1221 odst. 1, § 249 odst. 1 a § 1207 odst. 2 občanského zákoníku) jsme ověřili v textu zákona na zakonyprolidi.cz (znění od 1. 1. 2026), ne tímto během; jak se pravidla pro spolek „přiměřeně“ použijí na konkrétní společenství a co vyžadují jeho stanovy, běh neověřuje (neověřeno). AI pomocníka (uspořádání programu, napsání pozvánky) běh nezkoušel – volá cizí službu a platí se z kreditu. Doručení e-mailů do schránek běh neověřuje: zprávy se zapisují do souboru a běh kontroluje adresáty, předmět a text. Nahraný podklad je smyšlený soubor PDF.');
    const svDay = (n) => new Date(Date.now() + n * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
    const svMail0 = mailLen();
    // Horní část vysokého formuláře (celá stránka, výřez v souřadnicích stránky).
    const svShotTop = async (loc, file, h) => {
      // Pozor: tady se plynulé posouvání nevypíná – s okamžitým posunem na začátek stránky tento výřez celé stránky selhal („Clipped area is either empty“, ověřeno 12/2026).
      await loc.page().evaluate(() => window.scrollTo(0, 0));
      const bb = await loc.boundingBox();
      await loc.page().screenshot({ path: path.join(OUT, file), type: 'jpeg', quality: 72, fullPage: true, clip: { x: bb.x, y: bb.y, width: bb.width, height: Math.min(bb.height, h) } });
    };
    await admin.goto(T + '/admin/shromazdeni');
    await admin.click('header a:has-text("Svolat shromáždění")');
    check(admin.url().endsWith('/admin/shromazdeni/svolat'), 'Shromáždění → Svolat shromáždění otevře průvodce: ' + admin.url());
    check(await admin.inputValue('[name=event_date]') === svDay(30) && await admin.inputValue('[name=event_time]') === '18:00', 'datum předvyplněné 30 dní dopředu, začátek 18:00');
    check(await admin.inputValue('[name=notice_days]') === '15', 'lhůta podle stanov předvyplněná 15 dní');
    check((await text(admin, '.svolani-steps')).includes('1 Kdy a kde') && (await text(admin, '.svolani-steps')).includes('4 Pozvánka'), 'průvodce ukazuje čtyři kroky');
    step('Shromáždění → Svolat shromáždění otevřelo průvodce se čtyřmi kroky; datum je předvyplněné 30 dní dopředu, začátek 18:00 a lhůta podle stanov 15 dní.');
    await admin.fill('[name=title]', 'Shromáždění vlastníků – jaro'); await admin.fill('[name=place]', 'Společenská místnost, vchod A');
    await shot(admin.locator('main form'), 'svolat-1-kdy.jpg', 1100);
    await admin.fill('[name=event_date]', svDay(10));
    await admin.click('main form button[type=submit]');
    const svWarn = await text(admin, 'main');
    check(svWarn.includes('Krátká lhůta') && svWarn.includes('jen 10 dní') && sql("SELECT COUNT(*) FROM events WHERE title = 'Shromáždění vlastníků – jaro'") === '0', 'datum 10 dní dopředu: upozornění a nic se neuložilo');
    check(await admin.locator('[name=short_ok]').count() === 1, 'uložit jde jen s potvrzením „Rozumím“');
    await shot(admin.locator('.svolani-warn'), 'svolat-1b-lhuta.jpg');
    step('Datum 10 dní dopředu: web shromáždění neuložil a ukázal upozornění „Krátká lhůta“ s potvrzením „Rozumím, datum chci ponechat“.');
    await admin.fill('[name=event_date]', svDay(30)); await admin.check('[name=short_ok]');   // potvrzení nevadí – lhůta je teď dodržená
    await admin.click('main form button[type=submit]');
    const svId = sql("SELECT id FROM events WHERE title = 'Shromáždění vlastníků – jaro'");
    check(!!svId && admin.url().endsWith(`/admin/shromazdeni/${svId}/svolat/2`), 'po uložení pokračuje krok Program: ' + admin.url());
    check(sql(`SELECT kind || '|' || event_date || '|' || event_time || '|' || place || '|' || rsvp FROM events WHERE id = ${svId}`) === `shromazdeni|${svDay(30)}|18:00|Společenská místnost, vchod A|1`, 'uloženo jako shromáždění (events) s datem, časem, místem a přihláškami');
    step('Po opravě data na 30 dní dopředu se shromáždění uložilo (stejný záznam jako ze sekce Shromáždění) a průvodce pokračoval programem.');
    // Krok 2: obvyklé body
    const svPoint = (t) => admin.locator('fieldset.assembly-point', { has: admin.locator(`input[name^=title][value="${t}"]`) });
    check(await admin.locator('fieldset.assembly-point input[name^=include]').count() >= 6, 'obvyklé body se zaškrtávátkem Zařadit');
    check(await svPoint('Zahájení a kontrola usnášeníschopnosti').locator('input[name^=include]').isChecked() && await svPoint('Závěr').locator('input[name^=include]').isChecked() && !(await svPoint('Volba členů výboru').locator('input[name^=include]').isChecked()), 'zahájení a závěr zaškrtnuté, volba výboru ne');
    const svChair = svPoint('Volba předsedajícího, zapisovatele a ověřovatele zápisu');
    await svChair.locator('details').evaluate((d) => { d.open = true; });
    check((await svChair.locator('input[name^=motion]').inputValue()).includes('[doplnit]'), 'u volby předsedajícího je předvyplněný návrh usnesení s místy [doplnit]');
    await svChair.locator('input[name^=motion]').fill('Shromáždění volí předsedajícím Janu Novákovou, zapisovatelem Petra Malého a ověřovatelem zápisu Evu Horákovou.');
    const svBoard = svPoint('Volba členů výboru');
    await svBoard.locator('input[name^=include]').check();
    await svBoard.locator('details').evaluate((d) => { d.open = true; }); await svBoard.locator('input[name^=motion]').fill('Shromáždění volí členy výboru Janu Novákovou a Petra Malého.');
    for (const t of ['Schválení účetní závěrky za rok', 'Zpráva o hospodaření a správě domu za rok', 'Rozpočet a výše příspěvků']) {
      const f = admin.locator('fieldset.assembly-point', { has: admin.locator(`input[name^=title][value^="${t}"]`) }).locator('input[name^=include]');
      if (await f.isChecked()) await f.uncheck();
    }
    const svOwn = admin.locator('fieldset.assembly-point.is-empty').first();
    await svOwn.locator('input[name^=title]').fill('Výměna oken ve společných prostorách'); await svOwn.locator('input[name^=vote]').check();
    await svOwn.locator('details').evaluate((d) => { d.open = true; }); await svOwn.locator('input[name^=motion]').fill('Shromáždění schvaluje výměnu oken ve společných prostorách za nejvýše 240 000 Kč z fondu oprav.');
    await svShotTop(admin.locator('main form'), 'svolat-2-program.jpg', 1250);
    await admin.click('button:has-text("Uložit a pokračovat na podklady")');
    check(admin.url().endsWith(`/admin/shromazdeni/${svId}/svolat/3`), 'krok Podklady: ' + admin.url());
    const svPts = sql(`SELECT group_concat(title || '/' || vote, ' | ') FROM (SELECT title, vote FROM meeting_points WHERE event_id = ${svId} ORDER BY sort, id)`);
    check(svPts === 'Zahájení a kontrola usnášeníschopnosti/0 | Volba předsedajícího, zapisovatele a ověřovatele zápisu/1 | Volba členů výboru/1 | Výměna oken ve společných prostorách/1 | Různé a diskuze/0 | Závěr/0', 'program po bodech v meeting_points: ' + svPts);
    step('Program: obvyklé body (zahájení, volba předsedajícího, zapisovatele a ověřovatele, diskuze, závěr) byly předem zaškrtnuté; přidali jsme volbu výboru a vlastní bod, vynechali závěrku a rozpočet. Uložilo se 6 bodů, 3 k hlasování; vlastní bod se zařadil před diskuzi a závěr.');
    // Krok 3: podklady
    const svPdf = path.join(STORE, 'Nabidka_okna_2027.pdf'); fs.writeFileSync(svPdf, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
    const svDoc = await admin.locator('#svolani-docs input[name="documents[]"]').first().getAttribute('value');
    await admin.locator('#svolani-docs input[name="documents[]"]').first().check();
    await admin.setInputFiles('input[name="files[]"]', svPdf);
    check(await admin.inputValue('select[name=visibility]') === 'owners', 'nové podklady jsou předvyplněné „Jen vlastníci“');
    await shot(admin.locator('main form'), 'svolat-3-podklady.jpg', 1000);
    await admin.click('button:has-text("Uložit a pokračovat na pozvánku")');
    check(admin.url().endsWith(`/admin/shromazdeni/${svId}/svolat/4`), 'krok Pozvánka: ' + admin.url());
    const svNew = sql(`SELECT d.id || '|' || d.title || '|' || d.category || '|' || d.owners_only FROM documents d JOIN event_documents ed ON ed.document_id = d.id WHERE ed.event_id = ${svId} AND d.original_name = 'Nabidka_okna_2027.pdf'`);
    check(/\|Nabidka okna 2027\|nabidky\|1$/.test(svNew) && sql(`SELECT COUNT(*) FROM event_documents WHERE event_id = ${svId}`) === '2' && sql(`SELECT COUNT(*) FROM event_documents WHERE event_id = ${svId} AND document_id = ${svDoc}`) === '1', 'podklady připojené ke shromáždění (event_documents), nový dokument v Dokumentech: ' + svNew);
    step('Podklady: vybraný dokument a nahraný soubor se připojily ke shromáždění; soubor je v Dokumentech jako „Nabidka okna 2027“, kategorie Nabídky a projekty, Jen vlastníci.');
    // Krok 4: pozvánka
    const svBody = await admin.inputValue('textarea[name=body]');
    check(svBody.includes('Společenská místnost, vchod A') && svBody.includes('v 18:00') && svBody.includes('- Výměna oken ve společných prostorách') && svBody.includes('Návrh usnesení: Shromáždění schvaluje výměnu oken') && svBody.includes('- Nabidka okna 2027') && svBody.includes(`/shromazdeni/${svId}`), 'pozvánka složená z kroků 1–3: ' + svBody.slice(0, 400));
    check(await admin.locator('.svolani-checklist li.is-ok').count() === 4 && await admin.locator('.svolani-checklist li.is-missing').count() === 0, 'kontrola: místo, datum a čas, program a nic k doplnění');
    const svOwners = Number((/Pozvánka odejde e-mailem (\d+)/.exec(await text(admin, 'main form')) || [])[1] || 0);
    check(svOwners > 0, 'průvodce ukazuje počet vlastníků, kterým pozvánka odejde: ' + svOwners);
    check(await admin.locator('.svolani-warn').count() === 0, '30 dní předem: bez upozornění na lhůtu');
    await admin.$eval('textarea[name=body]', (t) => { t.rows = 12; t.scrollTop = 0; });
    await svShotTop(admin.locator('main form'), 'svolat-4-pozvanka.jpg', 1450);
    await admin.check('[name=publish]');
    await admin.click('main form button:has-text("Odeslat pozvánku")');
    check(admin.url().includes(`/admin/shromazdeni/${svId}`) && !admin.url().includes('/svolat'), 'po odeslání stránka shromáždění: ' + admin.url());
    const svMails = mailsSince(svMail0).filter((m) => m.subject.startsWith('Shromáždění vlastníků – jaro'));
    check(svMails.length === svOwners && svMails.some((m) => m.to === who.owner) && svMails[0].body.includes('Výměna oken ve společných prostorách'), `e-mail s pozvánkou odešel ${svMails.length} vlastníkům`);
    check(sql("SELECT COUNT(*) FROM mailings WHERE subject LIKE 'Shromáždění vlastníků – jaro%'") === '1' && sql("SELECT COUNT(*) FROM posts WHERE title LIKE 'Pozvánka: Shromáždění vlastníků – jaro%'") === '1', 'pozvánka v historii E-mailů a jako aktualita');
    await admin.$eval('#svolani', (d) => { d.open = true; });
    const svDone = await text(admin, '#svolani');
    check(svDone.includes('E-mailem ') && svDone.includes('Pozvánka odešla 30 dní předem'), 'na stránce shromáždění je pozvánka zapsaná a lhůta dodržená: ' + svDone.slice(0, 600));
    await shot(admin.locator('#svolani'), 'svolat-5-hotovo.jpg', 1000);
    step(`Odeslat pozvánku: e-mail odešel ${svMails.length} vlastníkům (historie E-mailů) a pozvánka je i v Aktualitách; stránka shromáždění ukazuje pozvánku jako hotovou.`);
    // Dosavadní stránky shromáždění fungují s tím, co průvodce vytvořil.
    for (const [u, t] of [[`/admin/terminy/${svId}/ucast`, 'Shromáždění vlastníků – jaro'], [`/admin/terminy/${svId}/prezence-na-miste`, 'Prezence'], [`/admin/terminy/${svId}/podklady?cast[]=program`, 'Výměna oken']]) {
      const r = await admin.goto(T + u);
      check(r.status() === 200 && (await text(admin, 'body')).includes(t), `stránka ${u} se otevře`);
    }
    await admin.goto(T + `/admin/shromazdeni/${svId}/program`);
    check(await admin.locator('input[name^=title][value="Výměna oken ve společných prostorách"]').count() === 1, 'úprava programu po bodech ukazuje body z průvodce');
    await admin.goto(T + `/admin/terminy/${svId}`);
    check(await admin.inputValue('[name=title]') === 'Shromáždění vlastníků – jaro' && await admin.isChecked('[name=assembly]'), 'dosavadní formulář shromáždění se otevře pro úpravu');
    await owner.goto(T + `/shromazdeni/${svId}`);
    const svOwnerText = await text(owner);
    check(svOwnerText.includes('Výměna oken ve společných prostorách') && svOwnerText.includes('Nabidka okna 2027') && await owner.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'vlastník na telefonu vidí program a podklady, bez vodorovného posunu');
    step('Přihlášky, prezence, podklady k tisku, program a úprava shromáždění se otevřely; vlastník na telefonu (390 px) vidí program i podklady.');
    // Úklid: shromáždění z průvodce nesmí ovlivnit další návody.
    const svPost = sql("SELECT id FROM posts WHERE title LIKE 'Pozvánka: Shromáždění vlastníků – jaro%'");
    run(`DELETE FROM post_documents WHERE post_id = ${svPost}`); run(`DELETE FROM posts WHERE id = ${svPost}`);
    run("DELETE FROM mailing_recipients WHERE mailing_id IN (SELECT id FROM mailings WHERE subject LIKE 'Shromáždění vlastníků – jaro%')"); run("DELETE FROM mailings WHERE subject LIKE 'Shromáždění vlastníků – jaro%'");
    run(`DELETE FROM documents WHERE original_name = 'Nabidka_okna_2027.pdf'`);
    for (const t of ['meeting_points', 'meeting_meta', 'event_documents', 'event_rsvp']) run(`DELETE FROM ${t} WHERE event_id = ${svId}`);
    run(`DELETE FROM events WHERE id = ${svId}`);

    // ---------- Dálkové odečty: příjem dat ----------
    begin('odecty-api');
    await admin.goto(T + '/admin/odecty/dalkove');
    await admin.click('#prijem button:has-text("Zapnout")');
    const key = await admin.inputValue('#prijem input[aria-label="Klíč pro příjem dat"]');
    const api = T + '/api/odecty';
    check(/^[a-f0-9]{40}$/.test(key) && (await text(admin, '#prijem')).includes('/api/odecty'), 'adresa a zvlášť klíč pro příjem'); step('Správce zapnul automatický příjem a získal adresu a zvlášť klíč (klíč doporučujeme předat firmě jinou cestou než adresu).');
    await admin.$eval('#prijem input[aria-label="Klíč pro příjem dat"]', (x) => { x.value = '••••••••••••••••'; });
    await shot(admin.locator('#prijem'), 'api-1-adresa.jpg', 700);
    const auth = { Authorization: 'Bearer ' + key };
    const unit = sql(`SELECT entrance || '/' || number FROM units WHERE id = ${ownerUnit}`);
    const day = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
    const jsonReq = JSON.stringify([{ unit, meter_no: 'TV-104233', kind: 'tv', amount: 44.27, date: day }, { unit: 'Z/99', kind: 'tv', amount: 3, date: day }], null, 2);
    const r1 = await post(api, jsonReq, 'application/json', auth);
    check(r1.status === 200 && JSON.parse(r1.body).saved === 1 && JSON.parse(r1.body).errors.length === 1, 'JSON s klíčem v hlavičce: 1 uloženo, 1 chyba ' + r1.body);
    const csvReq = `jednotka;číslo měřidla;druh;stav;datum odečtu\n${unit};TV-104233;teplá voda;45,05;${day}`;
    const r2 = await post(api, csvReq, 'text/csv', { 'X-Api-Key': key });
    check(r2.status === 200 && JSON.parse(r2.body).updated === 1, 'CSV s hlavičkou X-Api-Key přepsalo stav ' + r2.body);
    const r4 = await post(api, JSON.stringify([{ meter_no: 'TV-104233', kind: 'tv', amount: 44.5, date: new Date(Date.now() - 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' }) }]), 'application/json', auth);
    check(r4.status === 200 && JSON.parse(r4.body).saved === 1, 'jednotku lze vynechat, když web zná číslo měřidla');
    const rOld = await post(api + '/' + key, '[]', 'application/json');
    check(rOld.status === 200, 'starší adresa s klíčem v adrese funguje');
    const r3 = await post(api, '[]', 'application/json', { Authorization: 'Bearer ' + '0'.repeat(40) });
    check(r3.status === 403, 'špatný klíč odmítnut');
    const rNo = await post(api, '[]', 'application/json');
    check(rNo.status === 403, 'bez klíče odmítnuto');
    step('Poslán JSON s klíčem v hlavičce Authorization (1 řádek uložen, 1 s chybou), CSV s hlavičkou X-Api-Key (stav přepsán), JSON jen s číslem měřidla (uložen); starší adresa s klíčem v adrese funguje; špatný klíč i chybějící klíč odmítnuty (403).');
    // Podezřelý řádek: pokles stavu → neuloží se, čeká na schválení.
    const heldSince = mailLen();
    const rHeld = await post(api, JSON.stringify([{ unit, meter_no: 'TV-104233', kind: 'tv', amount: 30, date: day }]), 'application/json', auth);
    check(rHeld.status === 200 && JSON.parse(rHeld.body).held === 1 && JSON.parse(rHeld.body).updated === 0, 'pokles stavu zadržen ke schválení ' + rHeld.body);
    const heldMails = mailsSince(heldSince); check(heldMails.some((m) => m.subject.startsWith('Odečty ke schválení')), 'správcům přišel e-mail o odečtu ke schválení: ' + JSON.stringify(heldMails.map((m) => m.subject)));
    await admin.goto(T + '/admin/odecty/dalkove');
    const pend = await text(admin, '#ke-schvaleni'); check(pend.includes('nižší než předchozí') && pend.includes('30'), 'správce vidí zadržený odečet s důvodem');
    await shot(admin.locator('#ke-schvaleni'), 'api-2-schvaleni.jpg', 500);
    await admin.click('#ke-schvaleni button[value=reject]');
    check(sql(`SELECT amount FROM readings WHERE meter_no = 'TV-104233' AND read_date = '${day}'`) === '45.05' && sql("SELECT COUNT(*) FROM reading_pending") === '0', 'zamítnutý odečet se neuložil, platí původní stav');
    step('Řádek se stavem nižším než předchozí odečet se neuložil: odpověď ho vrátila jako „held“, správcům přišel e-mail a v administraci je v části „Odečty ke schválení“ s důvodem; po „Zamítnout“ zůstal původní stav.');
    // Povolené IP adresy: z jiné adresy odmítnuto, i se správným klíčem.
    await admin.fill('#prijem [name=ips]', '203.0.113.10'); await admin.click('#prijem form:has([name=ips]) button');
    const rIp = await post(api, '[]', 'application/json', auth);
    check(rIp.status === 403 && rIp.body.includes('IP'), 'z nepovolené IP odmítnuto i se správným klíčem');
    await admin.fill('#prijem [name=ips]', ''); await admin.click('#prijem form:has([name=ips]) button');
    check((await post(api, '[]', 'application/json', auth)).status === 200, 'po vymazání seznamu zase přijato');
    const pr = await text(admin, '#prijem'); check(/Poslední příjem dat/.test(pr) && /Neúspěšné pokusy za 7 dní: [1-9]/.test(pr), 'správce vidí poslední příjem a neúspěšné pokusy');
    step('Se seznamem povolených IP adres web odmítl data z jiné adresy (403) i se správným klíčem; v administraci je vidět poslední příjem dat (kdy, odkud, kolik řádků) a počet neúspěšných pokusů.');
    fs.writeFileSync(path.join(OUT, 'api-ukazka.json'), JSON.stringify({ unit, jsonRequest: jsonReq, jsonResponse: JSON.stringify(JSON.parse(r1.body), null, 2), csvRequest: csvReq, csvResponse: JSON.stringify(JSON.parse(r2.body), null, 2), heldResponse: JSON.stringify(JSON.parse(rHeld.body), null, 2), badStatus: r3.status, badResponse: r3.body }, null, 2) + '\n');
    await owner.goto(T + '/odecty');
    const ot = await text(owner); check(ot.includes('Spotřeba po měsících') && ot.includes('dálkový odečet'), 'obyvatel vidí dálkový odečet'); step('Obyvatel vidí na stránce Odečty přijaté stavy se zdrojem „dálkový odečet“.');
    // Data za celé měsíce: stavy ke konci posledních tří měsíců (teplá voda a indikátory topení) → měsíční spotřeba.
    const endOf = (back) => { const d = new Date(); const x = new Date(d.getFullYear(), d.getMonth() - back + 1, 0); return `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`; };
    const series = [[7, 28.90, 1150], [6, 31.20, 1185], [5, 33.40, 1195], [4, 35.80, 1200], [3, 38.10, 1210], [2, 40.35, 1302], [1, 42.80, 1388]].flatMap(([m, tv, itn]) => [{ unit, meter_no: 'TV-104233', kind: 'tv', amount: tv, date: endOf(m) }, { unit, meter_no: 'ITN-5521', kind: 'itn', amount: itn, date: endOf(m) }]);
    const r5 = await post(api, JSON.stringify(series), 'application/json', auth);
    check(r5.status === 200 && JSON.parse(r5.body).errors.length === 0, 'stavy za sedm měsíců přijaty');
    await owner.goto(T + '/odecty');
    const mt = await text(owner, '.meter-monthly');
    check(mt.includes('2,45') && mt.includes('86 dílků'), 'měsíční spotřeba spočítaná ze stavů'); step('Ze stavů na konci měsíců web spočítal měsíční spotřebu (teplá voda 2,45 m³, indikátory 86 dílků).');
    check(await owner.locator('.meter-monthly svg.meter-chart').count() >= 1 && /Za posledních 6 měsíců celkem/.test(mt), 'graf spotřeby a součet za období'); step('Obyvatel vidí u každého měřidla graf spotřeby po měsících a součet za období.');
    // Chybějící data: měřidlo, které předminulý měsíc data poslalo, za minulý měsíc mlčí.
    const rMiss = await post(api, JSON.stringify([{ unit, meter_no: 'TV-200917', kind: 'tv', amount: 12.4, date: endOf(2) }]), 'application/json', auth);
    check(rMiss.status === 200 && JSON.parse(rMiss.body).saved === 1, 'druhé měřidlo jen za předminulý měsíc');
    await admin.goto(T + '/admin/odecty/dalkove');
    const miss = await text(admin, '#chybi'); check(miss.includes('chybí data') && miss.includes('(počet: 1)') && miss.includes('200917'), 'správce vidí chybějící měřidlo: ' + miss.slice(0, 160));
    await admin.fill('#chybi [name=firm_email]', 'odecty@example.org'); await admin.click('#chybi form:has([name=firm_email]) button');
    await admin.click('#chybi button[value=ask-firm]');
    const mf = fs.readFileSync(MAIL, 'utf8'); check(/To: .*odecty@example\.org/.test(mf), 'odečtové firmě odešla žádost o doplnění');
    check((await text(admin, '#chybi')).includes('Odečtovou firmu jste požádali'), 'zaznamenáno, kdy byla firma požádána');
    await shot(admin.locator('#chybi'), 'api-3-chybi.jpg', 700);
    await owner.goto(T + '/odecty');
    check(new Date().getDate() < 3 || (await text(owner, '.meter-monthly')).includes('zatím nedorazila'), 'obyvatel vidí, že data za minulý měsíc chybí a výbor to řeší');
    step('Když měřidlo, které předminulý měsíc posílalo data, za minulý měsíc mlčí: správce ho vidí v části „Když data nedorazí“, tlačítkem odeslal odečtové firmě e-mail se seznamem chybějících měřidel a obyvatel na stránce Odečty vidí, že data zatím nedorazila a výbor je řeší.');
    await admin.goto(T + '/admin/odecty/dalkove');
    await admin.click('#upozorneni form:has([value=notice]) button');
    const fl = await text(admin, 'main'); check(/Upozornění/.test(fl), 'měsíční upozornění odesláno: ' + fl.slice(0, 120));
    const ml = fs.existsSync(MAIL) ? fs.readFileSync(MAIL, 'utf8') : ''; check(ml.includes('petr.novak@example.cz') || ml.includes('marie.novakova@example.cz'), 'e-mail s upozorněním vlastníkovi');
    // Automatické upozornění: zapnout, „zapomenout“ ruční odeslání a nechat proběhnout denní úlohu webu.
    await admin.check('#upozorneni [name=auto]'); await admin.click('#upozorneni form:has([name=auto]) button[type=submit]');
    check((await text(admin, '#upozorneni .meter-plan')).includes('Zapnuto'), 'automatika zapnutá přímo v rámečku upozornění, stav s termínem'); step('Automatiku správce zapnul přímo v rámečku „Měsíční informace obyvatelům“; rámeček ukazuje, kdy a za jaký měsíc odejde další upozornění.');
    const ym = await admin.inputValue('#upozorneni [name=mesic]');
    run(`DELETE FROM settings WHERE key IN ('meter_notice_${ym}', 'last_daily')`);
    const before = fs.readFileSync(MAIL, 'utf8').length;
    await owner.goto(T + '/');
    const auto = fs.readFileSync(MAIL, 'utf8').slice(before);
    check(new Date().getDate() < 5 || /To: .*(petr\.novak|marie\.novakova)@example\.cz/.test(auto), 'automatické měsíční upozornění odešlo samo');
    check(new Date().getDate() < 5 || sql(`SELECT value FROM settings WHERE key = 'meter_notice_${ym}'`) !== '', 'automatické upozornění zaznamenané: ' + sql("SELECT group_concat(key || '=' || value) FROM settings WHERE key LIKE 'meter%' OR key = 'last_daily'"));
    step('Se zapnutým automatickým upozorněním odešel e-mail obyvatelům sám při denní úloze webu (od 5. dne v měsíci, jednou za měsíc).');
    {
      const LPd = path.join(ROOT, 'assets/landing'); fs.mkdirSync(LPd, { recursive: true });
      const ph = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ', colorScheme: 'light' })).newPage(); await login(ph, who.owner); await ph.goto(T + '/odecty');
      await ph.evaluate(() => window.scrollTo(0, 0));   // se záhlavím a spodní lištou, jak stránku vidí obyvatel
      await ph.screenshot({ path: path.join(LPd, 'odecty-telefon.jpg'), type: 'jpeg', quality: 74 });
      const ad = await (await b.newContext({ viewport: { width: 1100, height: 900 }, deviceScaleFactor: 1.5, locale: 'cs-CZ', colorScheme: 'light' })).newPage(); await login(ad, who.admin); await ad.goto(T + '/admin/odecty/dalkove');
      await ad.$eval('#prijem input', (x) => { x.value = x.value.replace(/[a-f0-9]{40}$/, '••••••••••••••••'); });
      await ad.evaluate(() => document.querySelectorAll('body *').forEach((el) => { const p = getComputedStyle(el).position; if (p === 'sticky' || p === 'fixed') el.style.position = 'static'; }));
      await shot(ad.locator('main'), 'odecty-sprava.jpg', 700, LPd);
    }

    // ---------- Závady v bytě: nájemník ↔ vlastník (bez návodu – funkce je z obrazovky zřejmá; kontrola chování) ----------
    // Od 12/2026 se závada v bytě hlásí na stránce Závady (/zavady) volbou „V mém bytě“; /byt přesměruje tamtéž.
    begin('zavady-v-byte', 'Funkce nemá návod v nápovědě (obrazovka je samovysvětlující); běh ověřuje chování a soukromí.');
    {
      const tenantEmail = sql("SELECT u.email FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'tenant' AND u.active = 1 ORDER BY u.id LIMIT 1");
      const tUnit = sql(`SELECT uu.unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.email = '${tenantEmail}'`);
      const ownerId = sql(`SELECT id FROM users WHERE email = '${who.owner}'`);
      run(`INSERT INTO user_units (user_id, unit_id) VALUES (${ownerId}, ${tUnit})`);
      const ten = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ' })).newPage(); ten.setDefaultTimeout(10000);
      await login(ten, tenantEmail);
      await ten.goto(T + '/byt');
      check(new URL(ten.url()).pathname === '/zavady', 'stará adresa Závady v bytě vede na stránku Závady');
      check((await text(ten)).includes('Kde je závada?') && (await text(ten)).includes('dostane ji vlastník, výbor ji neuvidí'), 'nájemník vidí volbu „V mém bytě“ s vysvětlením');
      await ten.check('input[name=kde][value^="byt:"]');
      await ten.fill('[name=body]', 'Kape kohoutek v kuchyni. Od včerejška, doma jsem odpoledne po 16. hodině.');
      const png = path.join(STORE, 'kohoutek.png'); fs.writeFileSync(png, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64'));
      await ten.setInputFiles('input[type=file]', png);
      const since = mailLen();
      await ten.click('#nova button[type=submit]');
      const caseId = sql("SELECT id FROM unit_cases ORDER BY id DESC LIMIT 1");
      check(!!caseId && ten.url().endsWith('/zavady#c' + caseId) && (await ten.textContent('#c' + caseId)).includes('Vlastník bytu'), 'závada je v seznamu Moje hlášení se štítkem Vlastník bytu');
      check(sql("SELECT COUNT(*) FROM tickets WHERE subject LIKE 'Kape kohoutek%'") === '0', 'závada v bytě nešla výboru');
      await ten.goto(T + '/byt/' + caseId);
      check((await text(ten)).includes('Kape kohoutek v kuchyni') && (await text(ten)).includes('kohoutek.png'), 'závada odeslaná i s fotkou');
      const om = mailsSince(since).find((m) => m.to === who.owner); check(!!om && om.subject.startsWith('Nájemník bytu') && !om.body.includes('Od včerejška'), 'vlastník dostal jen upozornění bez obsahu zprávy');
      step('Nájemník na stránce Závady zvolil „V mém bytě“ a poslal vlastníkovi závadu s fotkou; vlastník dostal e-mail jen s upozorněním a odkazem (bez obsahu zprávy).');
      await owner.goto(T + '/zavady');
      check((await text(owner)).includes('Kape kohoutek v kuchyni') && !!(await owner.$('.fault-open .ucase-row.is-unread')), 'vlastník vidí novou nepřečtenou závadu nahoře na stránce Závady');
      await owner.click('.fault-open .ucase-row.is-unread');
      await owner.click('.ucase-status button[value=in_progress]');
      await owner.fill('#odpoved [name=body]', 'Děkuji, ve čtvrtek v 17 hodin přijde instalatér.'); await owner.click('#odpoved button[type=submit]');
      check(sql(`SELECT status FROM unit_cases WHERE id = ${caseId}`) === 'in_progress' && sql(`SELECT COUNT(*) FROM unit_case_messages WHERE case_id = ${caseId}`) === '3', 'vlastník změnil stav a odpověděl');
      await ten.goto(T + '/byt/' + caseId);
      check((await text(ten)).includes('ve čtvrtek v 17 hodin') && (await text(ten)).includes('Řeší se'), 'nájemník vidí odpověď a stav');
      step('Vlastník závadu otevřel, nastavil „Řeší se“ a odpověděl; nájemník odpověď i stav vidí.');
      await admin.goto(T + '/byt/' + caseId);
      check(!(await text(admin)).includes('Kape kohoutek'), 'výbor obsah nevidí');
      const fileId = sql(`SELECT id FROM unit_case_files WHERE case_id = ${caseId}`);
      const adminFile = await admin.goto(T + '/byt/priloha/' + fileId);
      check(adminFile.status() === 404, 'výbor nestáhne ani přílohu');
      step('Správce webu (výbor) vlákno ani přílohu neotevře.');
      const shots = path.join(ROOT, 'tools/napoveda/.zavady-byt'); fs.mkdirSync(shots, { recursive: true });
      await ten.screenshot({ path: path.join(shots, 'najemnik.png'), fullPage: true });
      await owner.goto(T + '/zavady'); await owner.screenshot({ path: path.join(shots, 'vlastnik.png'), fullPage: true });
      run(`DELETE FROM user_units WHERE user_id = ${ownerId} AND unit_id = ${tUnit}`);   // vrátit ukázkový dům, další návody počítají s jedním bytem vlastníka
    }

    // ---------- Snímky pro úvodní stránku služby (assets/landing) ----------
    const LP = path.join(ROOT, 'assets/landing'); fs.mkdirSync(LP, { recursive: true });
    const lpShot = async (page, file) => { await page.evaluate(() => window.scrollTo(0, 0)); await page.screenshot({ path: path.join(LP, file), type: 'jpeg', quality: 74 }); };
    const desk = async (email) => { const p = await (await b.newContext({ viewport: { width: 1280, height: 800 }, locale: 'cs-CZ', colorScheme: 'light' })).newPage(); await login(p, email); return p; };
    // Administrace na úvodu: Co čeká (pět nejnaléhavějších položek z Co je potřeba) hned nahoře – jednorázová upozornění a proužek nápovědy snímek nezabírají.
    const adm = await desk(who.admin); await adm.goto(T + '/admin');
    check(await adm.locator('.kok .kok-list li').count() >= 2 && await adm.locator('.kok-areas').count() === 0, 'Co čeká pro snímek na úvodní stránce má položky a karty oblastí už nejsou');
    const lpClean = (page) => page.evaluate(() => document.querySelectorAll('main .flash, main .plan-line, main .dsh-actions, .page-help').forEach((x) => x.remove()));
    await lpClean(adm);
    // Hlavní snímek úvodu (administrace.jpg) se pořizuje až na konci běhu z ukázkového domu – má data za celý rok.
    // Rok výboru na časové ose (úvodní stránka, část Pro výbor).
    await adm.goto(T + '/admin/autopilot/rok'); check(await adm.locator('.rok-osa-line').count() === 1, 'časová osa pro snímek na úvodní stránce');
    await lpClean(adm); await lpShot(adm, 'rok-vyboru.jpg');
    await adm.goto(T + '/admin/data-domu'); check((await text(adm, 'main')).includes('Export všech dat domu'), 'Data a smlouva pro stránku Bezpečnost'); await lpShot(adm, 'data-domu.jpg');
    const phone = await (await b.newContext({ viewport: { width: 390, height: 780 }, deviceScaleFactor: 2, locale: 'cs-CZ', colorScheme: 'light' })).newPage(); await login(phone, who.owner);
    // Můj byt v telefonu (úvodní stránka služby, část Pro obyvatele).
    await phone.goto(T + '/muj-byt'); check((await text(phone, 'main')).includes('Můj byt'), 'Můj byt pro snímek na úvodní stránce'); await lpShot(phone, 'muj-byt.jpg');
    // Tablet na výšku: výbor na shromáždění odklikává prezenci.
    const tab = await (await b.newContext({ viewport: { width: 820, height: 1180 }, deviceScaleFactor: 1.5, locale: 'cs-CZ', colorScheme: 'light' })).newPage(); await login(tab, who.admin);
    await tab.goto(T + `/admin/terminy/${evId}/prezence-na-miste`);
    // Krok 1 na úvodní stránce: součet podílů a první jednotky v čitelné velikosti (výřez z tabletu).
    await tab.evaluate(() => { document.documentElement.style.scrollBehavior = 'auto'; document.querySelectorAll('body *').forEach((el) => { const p = getComputedStyle(el).position; if (p === 'sticky' || p === 'fixed') el.style.position = 'static'; }); });
    const bar = await tab.locator('.presence-bar').boundingBox(); await tab.evaluate((y) => window.scrollTo(0, y + window.scrollY - 16), bar.y);
    const bar2 = await tab.locator('.presence-bar').boundingBox();
    check(bar2.height > 0, 'součet podílů v prezenci na místě');
    // Zápis ve stejném výřezu 820 × 560 jako prezence.
    const clipAt = async (page, el, file, w = 820) => { await page.evaluate(() => { document.documentElement.style.scrollBehavior = 'auto'; document.querySelectorAll('body *').forEach((x) => { const p = getComputedStyle(x).position; if (p === 'sticky' || p === 'fixed') x.style.position = 'static'; }); });
      const bx = await page.locator(el).first().boundingBox(); await page.evaluate((y) => window.scrollTo(0, y + window.scrollY - 16), bx.y); const b2 = await page.locator(el).first().boundingBox();
      await page.screenshot({ path: path.join(LP, file), type: 'jpeg', quality: 74, clip: { x: 0, y: Math.max(0, b2.y - 16), width: w, height: Math.round(w * 560 / 820) } }); };
    // Krok 3: zápis – nadpis, účast a výsledky hlasování (vynechá se hlavička, program a průběh jednání).
    await tab.goto(T + `/admin/terminy/${evId}/zapis`);
    await tab.evaluate(() => { const root = document.querySelector('.minutes'); root.querySelectorAll('.no-print, .pay-data, .minutes-ai, .fill-block, .callout').forEach((x) => x.remove());
      const keep = (h) => /Účast|Hlasování na shromáždění/.test(h.textContent); let drop = false;
      [...root.children].forEach((el) => { if (el.tagName === 'H2') drop = !keep(el); if (drop) el.remove(); });
      root.querySelector('p')?.remove();
      // první (jednomyslné) hlasování vynechat, ať je vidět návrh s hlasy proti; kapitoly přečíslovat
      const first = [...root.querySelectorAll('p')].find((x) => /^1\) /.test(x.textContent.trim())); first?.remove();
      [...root.querySelectorAll('h2')].forEach((h, i) => { h.textContent = h.textContent.replace(/^\d+\./, (i + 1) + '.'); });
      let k = 0; [...root.querySelectorAll('p strong')].forEach((st) => { if (/^\d+\) /.test(st.textContent)) st.textContent = st.textContent.replace(/^\d+\)/, (++k) + ')'); }); });
    await clipAt(tab, '.minutes h1', 'zapis.jpg');
    // Dlaždice Shromáždění na úvodu: přehled shromáždění se čtyřmi kroky (svolání, před, na místě, po) – jiný pohled než video o prezenci nad ní.
    await tab.goto(T + `/admin/shromazdeni/${evId}`);
    check(await tab.locator('h1', { hasText: 'Řádné shromáždění vlastníků' }).count() === 1, 'přehled shromáždění pro snímek na úvodní stránce');
    await tab.evaluate(() => document.querySelectorAll('main .flash, .page-help, .help-dot, [data-help-toggle]').forEach((x) => x.remove()));
    await clipAt(tab, 'main h1', 'shromazdeni-postup.jpg');
    check(['administrace.jpg', 'rok-vyboru.jpg', 'muj-byt.jpg', 'shromazdeni-postup.jpg'].every((f) => fs.existsSync(path.join(LP, f))), 'snímky pro úvodní stránku');

    // ---------- Upozornění do telefonu ----------
    await overitUpozorneni();

    begin('parovani-plateb', 'Postup v internetovém bankovnictví (stažení výpisu, vytvoření tokenu Fio) nešlo ověřit – je na webu banky. Ověřeno je načtení výpisu ve formátu GPC, spárování podle VS a ruční přiřazení.');
    {
      const u1 = sql("SELECT entrance || '/' || number FROM units ORDER BY id LIMIT 1"), u2 = sql("SELECT entrance || '/' || number FROM units ORDER BY id LIMIT 1 OFFSET 2");
      const pre = sql("SELECT value FROM settings WHERE key = 'site_unit_prefix'") || '';
      // Platby na jednotku → Aktualizovat stav plateb → jedna ze tří cest (12/2026: jedno tlačítko místo čtyř vstupů).
      const updPath = async (name) => {
        await admin.goto(T + '/admin/platby');
        if (!(await admin.$eval('#aktualizovat', (d) => d.open))) await admin.click('#aktualizovat summary');
        await admin.click(`#aktualizovat a.upd-path:has-text("${name}")`);
      };
      await updPath('Z účetnictví');
      check(admin.url().endsWith('/admin/ucetnictvi#z-uctu'), 'Aktualizovat stav plateb → Z účetnictví: ' + admin.url());
      await admin.fill('#nahrat textarea[name=text]', pre + u1 + ' ; 4 250 ; -4 250 ; 4801\n' + pre + u2 + ' ; 3 000 ; -3 000 ; 4803');
      await admin.fill('#nahrat [name=as_of]', '2026-11-01');
      await admin.click('#nahrat button[type=submit]');
      check(admin.url().endsWith('/admin/platby') && sql("SELECT COUNT(*) FROM unit_accounts WHERE vs IN ('4801','4803')") === '2', 'stav z účetnictví nahrán: ' + admin.url());
      step('Platby na jednotku → Aktualizovat stav plateb → Z účetnictví: stav dvou jednotek s variabilními symboly 4801 a 4803 nahrán k 1. 11., web se vrátil na Platby na jednotku.');
      await updPath('Nahrát výpis z banky');
      check(admin.url().endsWith('/admin/banka#nahrat-vypis'), 'Aktualizovat stav plateb → Nahrát výpis z banky: ' + admin.url());
      await admin.setInputFiles('#nahrat-vypis [name=statement]', path.join(__dirname, 'vypis-ukazka.gpc'));
      await admin.click('#nahrat-vypis button[type=submit]');
      check(admin.url().includes('/admin/platby'), 'po načtení výpisu zpět na Platbách: ' + admin.url());
      const fl = await text(admin, '.flash');
      check(fl.includes('spárováno s jednotkou 1') && fl.includes('nespárováno 1'), 'výpis GPC: ' + fl); step('Výpis GPC: platba s VS 4801 se spárovala, platba s neznámým VS zůstala k ručnímu přiřazení.');
      const st = async (u) => (await admin.locator('#jednotky table.table').locator('tr', { hasText: u }).first().locator('td').nth(3).textContent()).replace(/\s+/g, ' ');
      check((await st(u1)).includes('vyrovnáno'), 'jednotka s VS 4801 vyrovnána: ' + await st(u1)); step('Jednotka s VS 4801 je po započtení platby vyrovnaná.');
      await shot(admin.locator('#banka'), 'banka-1-nacteno.jpg', 1000);
      await admin.goto(T + '/admin/banka#nahrat-vypis');
      await admin.setInputFiles('#nahrat-vypis [name=statement]', path.join(__dirname, 'vypis-ukazka.gpc'));
      await admin.click('#nahrat-vypis button[type=submit]');
      check((await text(admin, '.flash')).includes('nových plateb 0'), 'opakované nahrání nic nezdvojí'); step('Opakované nahrání stejného výpisu nic nepřidalo.');
      const um = admin.locator('.bank-tx tr.is-unmatched');
      await um.locator('select').selectOption({ label: pre + u2 });
      await um.locator('button').click();
      check((await st(u2)).includes('vyrovnáno'), 'ruční přiřazení: ' + await st(u2)); step('Ručně přiřazená platba vyrovnala druhou jednotku.');
      await shot(admin.locator('#banka'), 'banka-2-prirazeno.jpg', 1000);
    }

    // ---------- Funkce beta programu a zkušební protějšky cizích služeb ----------
    // Funkce v betě se zapnou jen pro tento běh (dočasná složka – ostrý web se nemění) a na konci se zase vypnou.
    const BETAS = ['sms', 'shromazdeni-online', 'katastr', 'exekuce', 'insolvence', 'sso', 'bankid'];
    BETAS.forEach((k) => pset('beta_' + k, 'on'));
    pset('contact_email', 'provoz@example.cz');
    // Cizí služby (SMS brána, poskytovatel bankovních dat, katastr, rejstříky) se nevolají: místo nich odpovídá tento místní server
    // ve tvaru podle jejich zveřejněné dokumentace (stejné vzory používají unit testy). Skutečné služby tím ověřené nejsou.
    const FAKE_PORT = PORT + 200;
    const FAKE = `http://127.0.0.1:${FAKE_PORT}`;
    const fakeLog = [];
    const smsSent = [];
    const SMS_REJECT = '+420606555666';
    // Fio API (dokumentace https://www.fio.cz/docs/cz/API_Bankovnictvi.pdf, kap. 5 a 6): pohyby JSON a import příkazů.
    const fio = { tx: [], balance: 185400, imports: [] };
    const fioCol = (v, id) => (v === undefined || v === null ? null : { value: v, name: '', id });
    const fioStatement = () => ({ accountStatement: { info: { accountId: '2000145399', bankId: '2010', currency: 'CZK', iban: 'CZ1220100000002000145399', bic: 'FIOBCZPPXXX',
      openingBalance: 180000, closingBalance: fio.balance, dateStart: '', dateEnd: new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' }) + '+0100' },
      transactionList: { transaction: fio.tx.map((t) => ({ column22: fioCol(t.id, 22), column0: fioCol(t.date + '+0100', 0), column1: fioCol(t.amount, 1), column14: fioCol('CZK', 14),
        column2: fioCol(t.acc, 2), column3: fioCol(t.bank, 3), column10: fioCol(t.name, 10), column5: fioCol(t.vs, 5), column16: fioCol(t.msg, 16), column8: fioCol(t.amount > 0 ? 'Bezhotovostní příjem' : 'Bezhotovostní platba', 8) })) } } });
    const fixture = (f) => fs.readFileSync(path.join(ROOT, 'tests/Unit/fixtures', f), 'utf8');
    const wsdpReport = (stav, content) => '<?xml version="1.0" encoding="UTF-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
      + '<ns2:GenerujSestavuResponse xmlns:ns2="urn:cz:gov:cuzk:iskn:types:wsdp:sestavy:3.1" xmlns:ns3="urn:cz:gov:cuzk:iskn:types:common:3.1">'
      + '<ns2:vysledek><ns3:zprava kod="0" uroven="INFORMACE">Požadavek byl úspěšně zpracován.</ns3:zprava></ns2:vysledek><ns2:reportList><ns2:report><ns2:id>77001</ns2:id>'
      + '<ns2:nazev>Výpis z katastru nemovitostí</ns2:nazev><ns2:cena>100</ns2:cena><ns2:stav>' + stav + '</ns2:stav><ns2:format>xml</ns2:format>'
      + (content ? '<ns2:souborSestavy>' + Buffer.from(content).toString('base64') + '</ns2:souborSestavy>' : '') + '</ns2:report></ns2:reportList></ns2:GenerujSestavuResponse></soap:Body></soap:Envelope>';
    fake = http.createServer((req, res) => { let body = ''; req.on('data', (c) => { body += c; }); req.on('end', () => {
      const u = new URL(req.url, FAKE); const p = u.pathname; fakeLog.push({ method: req.method, path: p, query: u.search, body });
      const json = (st, o) => { res.writeHead(st, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(o)); };
      const xml = (s) => { res.writeHead(200, { 'Content-Type': 'text/xml; charset=utf-8' }); res.end(s); };
      // GoSMS.cz (https://doc.gosms.eu/): token a odeslání zprávy; jedno číslo brána „odmítne“.
      if (p === '/gosms/oauth/v2/token') return json(200, { access_token: 'SMS-TOKEN', expires_in: 3600 });
      if (p === '/gosms/api/v1/messages') { const m = JSON.parse(body); smsSent.push(m); return json(201, { recipients: { invalid: m.recipients === SMS_REJECT ? [SMS_REJECT] : [] }, link: 'api/v1/messages/' + smsSent.length }); }
      // Centrální evidence exekucí (API v4)
      if (p === '/cee/auth') return json(200, { token_value: 'CEE-TOKEN', valid_for: '127.0.0.1', valid_till: new Date(Date.now() + 3600000).toISOString().slice(0, 19).replace('T', ' '), data_source: 'regular' });
      if (p === '/cee/search') return json(200, { data: [{ ex_cislo: '999EX120/23', datum_zapisu: '2023-10-18', posledni_uprava: 'Pravomocná exekuce', date_vydano: '2023-10-18', subjects: [{ typ_osoby: 'F', jmeno: 'Tomáš Dvořák', datum_narozeni: '1980-05-12' }] }], info: { cena: { zaplaceno: '15 Kč' } }, status: 200 });
      // Insolvenční rejstřík (IsirWsCuzkService)
      if (p === '/isir') return xml('<?xml version="1.0"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><ns2:getIsirWsCuzkDataResponse xmlns:ns2="http://isirws.cca.cz/types/">'
        + (body.includes('Dvořák') ? '<data><nazevOsoby>Dvořák</nazevOsoby><jmeno>Tomáš</jmeno><datumNarozeni>1980-05-12</datumNarozeni><cisloSenatu>27</cisloSenatu><druhVec>INS</druhVec><bcVec>1234</bcVec><rocnik>2026</rocnik><nazevOrganizace>Krajský soud v Brně</nazevOrganizace><druhStavKonkursu>MORATORIUM</druhStavKonkursu><urlDetailRizeni>https://isir.justice.cz/detail</urlDetailRizeni></data><stav><kodChyby>OK</kodChyby></stav>' : '<stav><kodChyby>WS2</kodChyby><textChyby>Nebyl nalezen žádný záznam</textChyby></stav>')
        + '</ns2:getIsirWsCuzkDataResponse></soap:Body></soap:Envelope>');
      // Dálkový přístup do katastru (WSDP 3.1, služba sestavy): vzorový výpis LV z unit testů.
      if (p === '/wsdp/sestavy') return xml(body.includes('GenerujLVZjednoduseneRequest') ? wsdpReport('zpracovává se', '') : wsdpReport('zpracován', fixture('ModE/lv_budova.xml')));
      // Fio API: pohyby za období (token v adrese) a import platebních příkazů (multipart, pole type/token/file).
      if (/^\/fio\/periods\/[A-Za-z0-9]+\/\d{4}-\d{2}-\d{2}\/\d{4}-\d{2}-\d{2}\/transactions\.json$/.test(p)) return json(200, fioStatement());
      if (p === '/fio/import/' && req.method === 'POST') { fio.imports.push(body); return xml('<?xml version="1.0" encoding="UTF-8"?><responseImport><result><errorCode>0</errorCode><idInstruction>' + (700100 + fio.imports.length) + '</idInstruction><status>ok</status></result></responseImport>'); }
      // Registr plátců DPH (ADIS, rozhraniCRPDPH – tvar odpovědi podle WSDL, ověřeno 12/2026 na skutečné službě).
      if (p === '/adis' && req.method === 'POST') {
        const dics = [...body.matchAll(/<roz:dic>(\d+)<\/roz:dic>/g)].map((m) => m[1]);
        return xml('<?xml version="1.0" encoding="utf-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><StatusNespolehlivyPlatceResponse xmlns="http://adis.mfcr.cz/rozhraniCRPDPH/">'
          + '<status odpovedGenerovana="' + new Date().toISOString().slice(0, 10) + '" statusCode="0" statusText="OK"/>'
          + dics.map((d) => d === '12345679' ? '<statusPlatceDPH dic="12345679" nespolehlivyPlatce="NE" cisloFu="451"><zverejneneUcty><ucet datumZverejneni="2020-01-01"><standardniUcet cislo="1000000005" kodBanky="0300"/></ucet></zverejneneUcty></statusPlatceDPH>'
            : '<statusPlatceDPH dic="' + d + '" nespolehlivyPlatce="NENALEZEN"/>').join('') + '</StatusNespolehlivyPlatceResponse></soapenv:Body></soapenv:Envelope>');
      }
      // ARES (tvar odpovědí ověřen 12/2026 na skutečné službě, firmy jsou smyšlené): 12345679 v pořádku, 10000003 v likvidaci.
      const aresM = /^\/ares\/ekonomicke-subjekty(-vr)?\/(\d{8})$/.exec(p);
      if (aresM) {
        const liq = aresM[2] === '10000003';
        const name = liq ? 'Stavby Pokus s.r.o. v likvidaci' : 'Úklid Horák s.r.o.';
        if (aresM[1]) return json(200, { icoId: aresM[2], zaznamy: [{ primarniZaznam: true, ico: aresM[2], stavSubjektu: 'AKTIVNI', likvidace: null, insolvence: null,
          ostatniSkutecnosti: liq ? [{ datumZapisu: '2026-10-01', hodnota: 'Společnost ke dni 01.10.2026 vstupuje do likvidace.' }] : [] }] });
        return json(200, { ico: aresM[2], obchodniJmeno: name, pravniForma: '112', seznamRegistraci: { stavZdrojeVr: 'AKTIVNI', stavZdrojeIr: 'NEEXISTUJICI', stavZdrojeDph: 'AKTIVNI' } });
      }
      json(404, {});
    }); }).listen(FAKE_PORT, '127.0.0.1');
    // Cizí weby v prohlížeči (videohovor, banka, přihlášení u poskytovatelů) se neotevírají – místo nich je prázdná zkušební stránka.
    const offline = async (ctx) => ctx.route(/^https:\/\/(meet\.jit\.si|accounts\.google\.com|login\.microsoftonline\.com|appleid\.apple\.com|www\.facebook\.com)\//, (r) => {
      const url = r.request().url();
      return r.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><title>Zkušební stránka</title><p>Cizí služba – v ověřovacím běhu se neotevírá.</p>' });
    });
    await offline(admin.context()); await offline(owner.context());
    const as = async (email, mobile = true) => { const ctx = await b.newContext({ viewport: mobile ? { width: 390, height: 844 } : { width: 1280, height: 900 }, deviceScaleFactor: 2, locale: 'cs-CZ' }); await offline(ctx); const p = await ctx.newPage(); p.on('dialog', (d) => d.accept()); p.setDefaultTimeout(10000); await login(p, email); return p; };
    const tomas = await as('tomas.dvorak@example.cz');
    const bezCisla = s => s.replace(/\s*\d+ čeká\s*$/, '').trim();   // číslo „tady něco čeká“ za názvem v menu
    const navGroup = async (page, href) => bezCisla(await page.locator(`.admin-group:has(a[href$="${href}"]) .admin-label`).first().textContent().catch(() => ''));
    // Stránka spojená v menu s dalšími (ADMIN_HUBS): v menu je skupina zvýrazněná a stránka je mezi záložkami nahoře.
    const navTab = async (page, href) => { await page.goto(T + href); return (await page.locator(`.admin-tabs a[href$="${href}"]`).count()) > 0 ? bezCisla(await page.locator('.admin-group:has(a[aria-current]) .admin-label').first().textContent().catch(() => '')) + ' / ' + bezCisla((await page.locator('.admin-menu a[aria-current]').first().innerText()).replace(/\s+/g, ' ')) : ''; };
    const flash = async (page) => (await page.locator('.flash').allTextContents()).join(' ').replace(/\s+/g, ' ');
    const today = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
    const plusDays = (n) => new Date(Date.now() + n * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });   // datum jako web (český čas), ne UTC – kolem půlnoci se liší
    const czDate = (d) => { const [y, m, dd] = d.split('-').map(Number); return `${dd}. ${m}. ${y}`; };
    const unitId = (u) => sql(`SELECT id FROM units WHERE entrance || '/' || number = '${u}'`);
    const daily = async () => { run("DELETE FROM settings WHERE key = 'last_daily'"); await owner.goto(T + '/'); };
    const pdfFile = (name) => { const f = path.join(STORE, 'soubory', name); fs.mkdirSync(path.dirname(f), { recursive: true }); fs.writeFileSync(f, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n'); return f; };
    const download = async (page, click) => { const [dl] = await Promise.all([page.waitForEvent('download'), click()]); const f = path.join(STORE, 'stazeno-' + dl.suggestedFilename()); await dl.saveAs(f); return f; };
    const zipFiles = (f) => JSON.parse(execFileSync('php', ['-r', '$z = new ZipArchive(); $z->open($argv[1]); $o = []; for ($i = 0; $i < $z->numFiles; $i++) { $s = (string) $z->getFromIndex($i); $o[$z->getNameIndex($i)] = mb_check_encoding($s, "UTF-8") ? $s : (string) iconv("CP1250", "UTF-8//IGNORE", $s); } echo json_encode($o, JSON_INVALID_UTF8_SUBSTITUTE);', f], { maxBuffer: 256 * 1024 * 1024 }).toString());

    // Edice domu pro jednu kontrolu (předplatné v databázi služby); 'premium' = výchozí stav běhu (web bez placení).
    const edition = (ed, paid = ed !== 'premium') => prun(!paid ? "UPDATE tenants SET billing = 0, plan = '', paid_until = '', trial_ends = '' WHERE slug = 'dum'"
      : `UPDATE tenants SET billing = 1, plan = '${ed === 'free' ? '' : ed}', paid_until = '${ed === 'free' ? '' : plusDays(200)}', trial_ends = '' WHERE slug = 'dum'`);
    // Kredit služeb: provozovatel připíše opravu (Kč, záporná = odečíst) v konzoli.
    const creditFix = async (czk, note) => { await s.goto(BASE + '/sprava/kredit'); await s.selectOption('form:has([value=fix]) [name=tenant]', 'dum'); await s.fill('form:has([value=fix]) [name=amount]', String(czk)); await s.fill('form:has([value=fix]) [name=note]', note); await s.click('form:has([value=fix]) button[type=submit]'); };
    const creditH = () => Number(psql("SELECT COALESCE(SUM(delta_h), 0) FROM credit_ledger WHERE tenant = 'dum'"));

    // ---------- Fio banka: účty, pohyby, faktury a příkazy k podpisu ----------
    begin('fio-banka', 'Vytvoření tokenu v internetovém bankovnictví Fio a podpis příkazů v bance jsme ověřit nemohli – jsou na webu a v aplikaci banky a potřebují skutečný účet. Místo Fio API odpovídala zkušební služba podle dokumentace Fio (verze 16. 10. 2025): výpis pohybů ve formátu JSON a import příkazů ve formátu Fio XML. Ověřeno je vše na straně webu. Platby, účty a firma jsou smyšlené.');
    {
      setCfg('bank', { fio_url: FAKE + '/fio' });
      const pre = sql("SELECT value FROM settings WHERE key = 'site_unit_prefix'") || '';
      const u1 = sql("SELECT entrance || '/' || number FROM units ORDER BY id LIMIT 1"), u2 = sql("SELECT entrance || '/' || number FROM units ORDER BY id LIMIT 1 OFFSET 2");
      fio.tx = [{ id: 9100001, date: plusDays(-3), amount: 4250, acc: '19-2000145399', bank: '0800', name: 'Novák Petr', vs: '4801', msg: 'záloha' },
        { id: 9100002, date: plusDays(-2), amount: 3000, acc: '2000145399', bank: '0100', name: 'Svobodová Jana', msg: 'zaloha byt' }];
      await admin.goto(T + '/admin/banka');
      check(await navTab(admin, '/admin/banka') === 'Finance / Platby a účetnictví', 'Bankovní účty: Finance → Platby a účetnictví, záložka: ' + await navTab(admin, '/admin/banka')); step('Bankovní účty jsou v menu Dům a lidé → Platby a účetnictví jako záložka.');
      await admin.fill('#ucet [name=name]', 'Provozní účet');
      await admin.selectOption('#ucet [name=kind]', 'provozni');
      await admin.fill('#ucet [name=token]', 'FioToken' + 'a1b2c3d4e5'.repeat(4));
      await admin.check('#ucet [name=can_pay][value="1"]');
      await shot(admin.locator('#ucet'), 'fio-1-pripojeni.jpg');
      await admin.click('#ucet button[type=submit]');
      check((await flash(admin)).includes('je propojený'), 'účet připojen: ' + await flash(admin)); step('Po vložení tokenu web hned stáhl pohyby za posledních 90 dní.');
      check(fakeLog.some((r) => /^\/fio\/periods\/FioToken/.test(r.path)), 'web volal Fio API s tokenem');
      check((await text(admin, '.fio-accounts')).includes('185 400'), 'zůstatek účtu'); step('Na stránce je zůstatek účtu (185 400 Kč) a datum posledního stažení.');
      check(!(await admin.content()).includes('a1b2c3d4e5a1b2c3d4e5'), 'token se na stránce neukazuje');
      check(sql(`SELECT unit_id FROM bank_tx WHERE tx_id = 'fio:9100001'`) === unitId(u1), 'platba s VS 4801 spárována s jednotkou');
      await shot(admin.locator('.fio-accounts'), 'fio-2-ucet.jpg');
      // Platba bez VS: ruční přiřazení s pamětí plátce.
      await admin.goto(T + '/admin/platby#banka');
      const um = admin.locator('.bank-tx tr.is-unmatched', { hasText: 'Svobodová' });
      await um.locator('select').selectOption({ label: pre + u2 });
      check(await um.locator('[name=remember]').isChecked(), 'zapamatovat plátce je předvolené');
      await um.locator('button').click();
      check(sql(`SELECT unit_id FROM bank_tx WHERE tx_id = 'fio:9100002'`) === unitId(u2), 'ruční přiřazení'); step('Platbu bez variabilního symbolu výbor přiřadil k jednotce; web si zapamatoval účet plátce.');
      fio.tx.push({ id: 9100003, date: plusDays(-1), amount: 3000, acc: '2000145399', bank: '0100', name: 'Svobodová Jana', msg: 'zaloha prosinec' });
      await admin.goto(T + '/admin/banka');
      await admin.click('.fio-accounts form:has([value=sync]) button');
      check(sql(`SELECT unit_id FROM bank_tx WHERE tx_id = 'fio:9100003'`) === unitId(u2), 'další platba ze stejného účtu spárována sama'); step('Další platba ze stejného účtu se po stažení přiřadila k jednotce sama.');
      // Faktura → příkaz do Fio k podpisu.
      await admin.goto(T + '/admin/vydaje/nova');
      await admin.fill('[name=supplier_name]', 'Úklid Horák s.r.o.');
      await admin.fill('[name=number]', 'F2026-118');
      await admin.fill('[name=issued_on]', today);
      await admin.fill('[name=due_on]', plusDays(10));
      await admin.fill('[name=amount]', '4 840');
      await admin.selectOption('[name=category]', 'uklid');
      await admin.fill('[name=pay_account]', '1000000005/0300');
      await admin.fill('[name=pay_vs]', '2026118');
      await admin.click('form.card.form button.btn-big');
      check(sql("SELECT pay_account FROM vyd_invoices WHERE number = 'F2026-118'") === '1000000005/0300', 'účet dodavatele uložen'); step('U faktury je účet dodavatele a variabilní symbol.');
      await shot(admin.locator('#banka'), 'fio-3-faktura.jpg');
      await admin.click('#banka button[value=send]');
      check((await flash(admin)).includes('Podepište'), 'příkaz odeslán: ' + await flash(admin)); step('Tlačítkem Poslat do Fio k podpisu odešel příkaz do banky; web připomene, že ho musí podepsat oprávněná osoba.');
      const imp = fio.imports[fio.imports.length - 1] || '';
      check(imp.includes('name="type"') && imp.includes('xml') && imp.includes('<accountFrom>2000145399</accountFrom>') && imp.includes('<accountTo>1000000005</accountTo>') && imp.includes('<bankCode>0300</bankCode>')
        && imp.includes('<amount>4840.00</amount>') && imp.includes('<vs>2026118</vs>') && imp.includes('<date>' + plusDays(10) + '</date>'), 'příkaz ve formátu Fio XML se splatností');
      check((await text(admin, '#banka')).includes('Odesláno do banky k podpisu'), 'stav příkazu u faktury');
      // Po podpisu v bance: odchozí platba ve výpisu označí fakturu jako zaplacenou.
      fio.tx.push({ id: 9100004, date: today, amount: -4840, acc: '1000000005', bank: '0300', name: 'Úklid Horák s.r.o.', vs: '2026118' });
      fio.balance -= 4840;
      await admin.goto(T + '/admin/banka');
      await admin.click('.fio-accounts form:has([value=sync]) button');
      check((await flash(admin)).includes('zaplacených faktur 1'), 'odchozí platba spárována: ' + await flash(admin));
      check(sql("SELECT status FROM vyd_invoices WHERE number = 'F2026-118'") === 'paid', 'faktura zaplacená'); step('Odchozí platba z výpisu se spárovala s fakturou a faktura je zaplacená.');
      await shot(admin.locator('main section.card').last(), 'fio-4-pohyby.jpg', 700);
      // Automatické upomínky.
      await admin.goto(T + '/admin/platby#upominky');
      await admin.check('#upominky [name=auto]');
      await admin.fill('#upominky [name=min]', '1000');
      await admin.click('#upominky button');
      check(sql("SELECT value FROM settings WHERE key = 'remind_auto'") === '1' && sql("SELECT value FROM settings WHERE key = 'remind_min'") === '1000', 'automatické upomínky zapnuté'); step('Automatické upomínky dlužníkům od 1 000 Kč jsou zapnuté.');
      await shot(admin.locator('#upominky'), 'fio-5-upominky.jpg');
      run("DELETE FROM settings WHERE key IN ('remind_auto', 'remind_min')");
      // Odpojení: token se smaže, stažené pohyby zůstanou.
      await admin.goto(T + '/admin/banka');
      await admin.click('.fio-accounts form:has([value=disconnect]) button');
      check((await flash(admin)).includes('je odpojený') && sql('SELECT COUNT(*) FROM bank_tokens') === '0' && sql("SELECT COUNT(*) FROM bank_tx WHERE tx_id LIKE 'fio:91%'") === '4', 'odpojení účtu: token smazán, pohyby zůstaly');
      step('Odpojit: web token smazal, stažené pohyby zůstaly.');
    }

    // ---------- Účet u jiné banky (výpis) a starší historie z Fio ----------
    begin('ucet-jine-banky', 'Stažení výpisu z internetového bankovnictví a odemčení starší historie v bankovnictví Fio jsme ověřit nemohli – jsou na webech bank a potřebují skutečný účet. Výpis CAMT.053 je smyšlený (tvar podle normy ISO 20022), místo Fio API odpovídala zkušební služba. Ověřeno je vše na straně webu.');
    {
      const camt = path.join(STORE, 'soubory', 'vypis-cs.xml'); fs.mkdirSync(path.dirname(camt), { recursive: true });
      const y = today.slice(0, 4);
      fs.writeFileSync(camt, `<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02"><BkToCstmrStmt><GrpHdr><MsgId>1</MsgId></GrpHdr>
<Stmt><Id>S1</Id><Acct><Id><IBAN>CZ6508000000192000145399</IBAN></Id><Ccy>CZK</Ccy></Acct>
<Bal><Tp><CdOrPrtry><Cd>CLBD</Cd></CdOrPrtry></Tp><Amt Ccy="CZK">412300.00</Amt><CdtDbtInd>CRDT</CdtDbtInd><Dt><Dt>${plusDays(-1)}</Dt></Dt></Bal>
<Ntry><NtryRef>CS1</NtryRef><Amt Ccy="CZK">1500.00</Amt><CdtDbtInd>CRDT</CdtDbtInd><BookgDt><Dt>${plusDays(-5)}</Dt></BookgDt>
 <NtryDtls><TxDtls><Refs><EndToEndId>/VS/4801</EndToEndId></Refs><RltdPties><Dbtr><Nm>Novák Petr</Nm></Dbtr></RltdPties><RmtInf><Ustrd>Fond oprav</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>
</Stmt></BkToCstmrStmt></Document>`);
      await admin.goto(T + '/admin/banka');
      check(await admin.$('main .page-head a.help-link[href$="/admin/napoveda/fio-banka"]') !== null, 'odkaz na nápovědu u Bankovních účtů');
      await admin.fill('#jina-banka [name=name]', 'Fond oprav – Česká spořitelna');
      await admin.selectOption('#jina-banka [name=kind]', 'fond');
      await shot(admin.locator('#jina-banka'), 'jina-banka-1-ucet.jpg');
      await admin.setInputFiles('#jina-banka input[type=file]', camt);
      await admin.click('#jina-banka button[type=submit]');
      const fl = await flash(admin);
      const accId = sql("SELECT id FROM bank_accounts WHERE name = 'Fond oprav – Česká spořitelna'");
      check(accId !== '' && sql(`SELECT provider FROM bank_accounts WHERE id = ${accId}`) === 'vypis', 'účet z výpisu založen'); step('Účet u jiné banky jsme založili v části Účet u jiné banky – stačí název, k čemu slouží a soubor výpisu.');
      check(fl.includes('CAMT.053') && fl.includes('412 300'), 'výpis načten: ' + fl); step('Nahraný výpis CAMT.053 web načetl: pohyby, spárování podle VS a zůstatek 412 300 Kč.');
      check(sql("SELECT unit_id FROM bank_tx WHERE tx_id LIKE 'camt:CS1:%'") !== '' && sql("SELECT unit_id FROM bank_tx WHERE tx_id LIKE 'camt:CS1:%'") !== '0', 'platba s VS spárována');
      check(sql(`SELECT number || '/' || bank_code FROM bank_accounts WHERE id = ${accId}`) === '19-2000145399/0800', 'číslo účtu z výpisu');
      check(sql("SELECT value FROM settings WHERE key = 'modf_fund_balance'") === '412300' || sql("SELECT value FROM settings WHERE key = 'modf_fund_balance'") === '412300.0', 'zůstatek fondu do plánu oprav'); step('Účet označený jako fond oprav zapsal zůstatek do Plánu oprav.');
      await admin.setInputFiles(`#vypis-${accId} input[type=file]`, camt);
      await admin.click(`#vypis-${accId} button`);
      check((await flash(admin)).includes('nových 0'), 'stejný výpis podruhé nic nezdvojí'); step('Stejný výpis nahraný podruhé nic nezdvojil.');
      await shot(admin.locator('.fio-accounts'), 'jina-banka-2-vypis.jpg');
      // Starší historie z Fio: účet znovu připojit tokenem, pak stáhnout od zvoleného dne.
      fio.tx.push({ id: 9100100, date: `${Number(y) - 1}-03-15`, amount: 4250, acc: '19-2000145399', bank: '0800', name: 'Novák Petr', vs: '4801', msg: 'záloha březen' });
      await admin.fill('#ucet [name=name]', 'Provozní účet');
      await admin.selectOption('#ucet [name=kind]', 'provozni');
      await admin.fill('#ucet [name=token]', 'FioToken' + 'f0e1d2c3b4'.repeat(4));
      await admin.click('#ucet button[type=submit]');
      await admin.goto(T + '/admin/banka#historie');
      await admin.fill('#historie [name=from]', `${Number(y) - 1}-01-01`);
      await shot(admin.locator('#historie'), 'jina-banka-3-historie.jpg');
      const before = fakeLog.length;
      await admin.click('#historie button[type=submit]');
      const fl2 = await flash(admin);
      check(fl2.includes('Starší historie od 1. 1. ' + (Number(y) - 1)), 'starší historie stažena: ' + fl2);
      check(fakeLog.slice(before).some((r) => r.path.includes(`/${Number(y) - 1}-01-01/`)), 'web se ptal Fio od zvoleného dne'); step('Po kliknutí na Stáhnout starší historii web požádal Fio o pohyby od zvoleného dne a starší platbu spároval.');
      check(sql("SELECT COUNT(*) FROM bank_tx WHERE tx_id = 'fio:9100100'") === '1', 'starší pohyb uložen');
    }

    // ---------- Kontrola dodavatelů: registr plátců DPH a ARES ----------
    begin('kontrola-dodavatelu', 'Skutečný registr plátců DPH (Finanční správa) a ARES jsme ve vývoji ověřili jen dotazem na veřejnou firmu a firmu v likvidaci (12/2026). V ověřovacím běhu odpovídaly zkušební služby se stejným tvarem odpovědí; firmy, účty a čísla jsou smyšlené. E-mail správcům při zhoršení stavu dodavatele pokrývají unit testy.');
    {
      setCfg('dph', { url: FAKE + '/adis' }); setCfg('ares', { base_url: FAKE + '/ares' });
      const invoice = async (name, dic, acc, num) => {
        await admin.goto(T + '/admin/vydaje/nova');
        await admin.fill('[name=supplier_name]', name);
        await admin.fill('[name=supplier_dic]', dic);
        await admin.fill('[name=number]', num);
        await admin.fill('[name=issued_on]', today);
        await admin.fill('[name=due_on]', plusDays(14));
        await admin.fill('[name=amount]', '12 100');
        await admin.selectOption('[name=category]', 'opravy');
        await admin.fill('[name=pay_account]', acc);
        await admin.click('form.card.form button.btn-big');
        return (await text(admin, 'main')).replace(/\s+/g, ' ');
      };
      let t = await invoice('Úklid Horák s.r.o.', 'CZ12345679', '1000000005/0300', 'F2026-201');
      check(t.includes('Registr DPH: v pořádku') && t.includes('Rejstřík: v pořádku'), 'spolehlivý dodavatel se zveřejněným účtem: ' + t.slice(0, 200)); step('Faktura s DIČ dodavatele: web ověřil registr plátců DPH (účet je zveřejněný) a ARES (firma aktivní).');
      t = await invoice('Úklid Horák s.r.o.', 'CZ12345679', '2000145399/0800', 'F2026-202');
      check(t.includes('Registr DPH: pozor') && t.includes('není mezi účty'), 'účet mimo zveřejněné: upozornění'); step('Když účet na faktuře není mezi účty zveřejněnými u finančního úřadu, web upozorní a doporučí ověřit ho u dodavatele telefonicky.');
      await shot(admin.locator('.vyd-dph').first(), 'dodavatel-1-ucet.jpg');
      t = await invoice('Stavby Pokus s.r.o.', 'CZ10000003', '2000145399/0800', 'S-77');
      check(t.includes('Rejstřík: pozor') && t.includes('je v likvidaci'), 'firma v likvidaci: upozornění'); step('U dodavatele v likvidaci web ukáže „Rejstřík: pozor“ s vysvětlením.');
      await shot(admin.locator('form.card.form .vyd-dph').last(), 'dodavatel-2-likvidace.jpg');
      await admin.goto(T + '/admin/vydaje');
      check(await admin.$('main .page-head a.help-link[href$="/admin/napoveda/kontrola-dodavatelu"]') !== null, 'odkaz na nápovědu u Faktur a výdajů');
      const list = await text(admin, 'main');
      check(list.includes('Dodavatel: pozor') && list.includes('DPH: pozor'), 'v přehledu faktur je upozornění'); step('V přehledu faktur mají nezaplacené faktury takových dodavatelů štítek „Dodavatel: pozor“ nebo „DPH: pozor“.');
      await shot(admin.locator('main table:not(.vyd-cats)').first(), 'dodavatel-3-prehled.jpg', 600);
    }

    // ---------- Hospodaření za rok ----------
    begin('hospodareni-za-rok', 'Čísla pocházejí z plateb, faktur a účtů vytvořených v tomto běhu (smyšlená). Schválení na shromáždění běh simuluje přidáním bodů do programu; samotné hlasování ověřuje návod Shromáždění.');
    {
      const y = Number(today.slice(0, 4));
      await admin.goto(T + '/admin/hospodareni?rok=' + y);
      check(await admin.$('main .page-head a.help-link[href$="/admin/napoveda/hospodareni-za-rok"]') !== null, 'odkaz na nápovědu u Hospodaření');
      const t0 = await text(admin, 'main');
      check(t0.includes('Kontrola, že to sedí') && t0.includes('Fond oprav'), 'zpráva a kontrola'); step('Hospodaření za rok ukazuje účty, příjmy, výdaje, fond oprav a nad tím Kontrolu, že to sedí.');
      await shot(admin.locator('.hosp-check'), 'hospodareni-1-kontrola.jpg');
      await admin.click('button[value=close]');
      check((await flash(admin)).length > 0 && sql(`SELECT status FROM hosp_years WHERE year = ${y}`) !== 'closed', 'bez vysvětlení nejde uzavřít'); step('Bez vyřešení nebo vysvětlení všech bodů kontroly rok uzavřít nejde.');
      const inputs = admin.locator('.hosp-checks input[type=text]');
      for (let i = 0; i < await inputs.count(); i++) await inputs.nth(i).fill('Vysvětleno při kontrole (ověřovací běh) ' + (i + 1));
      await admin.fill('[name=comment]', 'Rok bez mimořádných výdajů.');
      await admin.click('button[value=close]');
      check(sql(`SELECT status FROM hosp_years WHERE year = ${y}`) === 'closed', 'rok uzavřen'); step('Po vysvětlení bodů a doplnění komentáře výbor rok uzavřel.');
      await admin.click('button[value=publish]');
      check(sql(`SELECT published FROM hosp_years WHERE year = ${y}`) === '1', 'zveřejněno'); step('Uzavřenou zprávu výbor zveřejnil vlastníkům.');
      await owner.goto(T + '/hospodareni/' + y);
      const to = await text(owner, 'main');
      check(to.includes('Hospodaření za rok ' + y) && !to.includes('Kontrola, že to sedí'), 'vlastník vidí zprávu bez kontroly'); step('Vlastník vidí zprávu v sekci Hospodaření – jen součty, bez stavu jednotlivých bytů.');
      await shot(owner.locator('main'), 'hospodareni-2-vlastnik.jpg', 900);
      await admin.goto(T + '/admin/hospodareni?rok=' + y);
      if (await admin.$('button[value=assembly]')) {
        await admin.click('button[value=assembly]');
        check((await text(admin, 'main')).includes('Zpráva o hospodaření za rok ' + y), 'body do programu shromáždění'); step('Tlačítkem Přidat do programu vložil web body Zpráva o hospodaření, Rozpočet a Příspěvek do fondu oprav s návrhem usnesení.');
      } else check(false, 'tlačítko pro program shromáždění');
      // Porovnání let a pohyby na účtech pro vlastníky (návrh 37). Loňský rok: kopie letošní zprávy s jinými částkami.
      run(`INSERT INTO hosp_years (year, status, snapshot, published) SELECT ${y - 1}, status, snapshot, 1 FROM hosp_years WHERE year = ${y}`);
      await owner.goto(T + '/hospodareni/' + y);
      const cmp = await text(owner, '.hosp-compare');
      check(cmp.includes('Porovnání let') && cmp.includes(String(y - 1)) && cmp.includes(String(y)) && cmp.includes('Výdaje celkem') && cmp.includes('Změna'), 'porovnání dvou zveřejněných let: ' + cmp.slice(0, 200));
      await owner.locator('.hosp-compare').scrollIntoViewIfNeeded(); await shot(owner.locator('.hosp-compare'), 'hospodareni-3-porovnani.jpg', 1000);
      step('Se dvěma zveřejněnými roky vidí vlastník pod zprávou tabulku Porovnání let s výdaji podle kategorií, příjmy, fondem oprav a změnou proti předchozímu roku.');
      run(`DELETE FROM hosp_years WHERE year = ${y - 1}`);
      const off = await owner.goto(T + '/hospodareni/ucty');
      check(off.status() === 404, 'pohyby na účtech jsou ve výchozím stavu vypnuté: ' + off.status());
      await admin.goto(T + '/admin/hospodareni?rok=' + y);
      await admin.click('#ucty-vlastnikum button[value=bank_public]');
      check((await text(admin, '#ucty-vlastnikum')).includes('Zapnuto'), 'výbor zapnul pohyby pro vlastníky');
      // Stránka otevře nejnovější měsíc; začátkem měsíce v něm platby ještě nejsou, proto se vybere měsíc poslední platby.
      const mesic = sql('SELECT substr(MAX(tx_date), 1, 7) FROM bank_tx WHERE account_id > 0 AND amount > 0');
      const payer = sql(`SELECT counter_name FROM bank_tx WHERE account_id > 0 AND amount > 0 AND counter_name <> '' AND tx_date LIKE '${mesic}-%' ORDER BY id DESC LIMIT 1`);
      await owner.goto(T + '/hospodareni/' + y);
      await owner.click('a:has-text("Pohyby na účtech domu po měsících")');
      if (await owner.inputValue('#ucty-mesic') !== mesic) await Promise.all([owner.waitForNavigation(), owner.selectOption('#ucty-mesic', mesic)]);
      const uc = await text(owner, 'main');
      check(uc.includes('Účty domu') && /Platba vlastníka|Ostatní příjem|Výdaj bez přiřazené faktury/.test(uc) && (payer === '' || !uc.includes(payer)), 'vlastník vidí pohyby bez jména plátce: ' + uc.slice(0, 300));
      await shot(owner.locator('main'), 'hospodareni-4-ucty.jpg', 1100);
      step('Stránka Účty domu byla vlastníkovi nedostupná (404), dokud ji výbor nezapnul; po zapnutí ukázala pohyby po měsících s druhem pohybu a bez jména plátce.');
      await admin.click('#ucty-vlastnikum button[value=bank_private]');
      check((await owner.goto(T + '/hospodareni/ucty')).status() === 404, 'po vypnutí je stránka zase nedostupná');
      // Úklid: návod Plán oprav začíná domem bez nastaveného fondu.
      sql("DELETE FROM settings WHERE key IN ('modf_fund_balance', 'modf_fund_balance_date')");
    }

    // ---------- SMS zprávy ----------
    begin('sms-zpravy', 'Doručení SMS do telefonu jsme ověřit nemohli – ověřovací běh nesmí posílat skutečné SMS. Zprávy místo smluvní SMS brány přijala zkušební brána se stejným rozhraním (GoSMS.cz). Ověřeno je vše na straně webu: SMS v ceně edice Premium, kredit služeb a jeho dobití, náhled a cena, výběr příjemců, odeslání bráně a vrácení peněz za zprávu, kterou brána odmítla.');
    {
      s.on('dialog', (d) => d.accept());
      setCfg('sms', { gosms_client_id: 'zkouska', gosms_client_secret: 'zkouska', gosms_channel: 1, gosms_url: FAKE + '/gosms' });
      await s.goto(BASE + '/sprava/sms');
      await s.selectOption('form:has([value=settings]) [name=provider]', 'gosms'); await s.click('form:has([value=settings]) button[type=submit]');
      run("UPDATE users SET phone = '541 123 456' WHERE email = 'eva.svobodova@example.cz'");
      edition('premium', true);
      await admin.goto(T + '/admin/sms');
      check(await navTab(admin, '/admin/sms') === 'Komunikace a web / E-maily', 'SMS zprávy: Komunikace a web → E-maily, záložka SMS');
      let kr = await text(admin, '#kredit');
      check(kr.includes('100 z 100 SMS v ceně edice Premium') && /Jedna SMS stojí 1,50 Kč a platí se z kreditu služeb/.test(kr), 'Premium: 100 SMS v ceně, cena 1,50 Kč: ' + kr);
      const rcpt = await text(admin, 'main .card');
      check(/Příjemci: 4 vlastníků/.test(rcpt) && rcpt.includes('Neplatné nebo pevné číslo má 1'), 'příjemci: 4 mobily, 1 pevná linka vynechána: ' + rcpt.slice(0, 160));
      step('SMS zprávy (Komunikace): edice Premium má 100 SMS ročně v ceně, další SMS stojí 1,50 Kč z kreditu služeb. Příjemci: 4 vlastníci s mobilem; pevnou linku web vynechal a napsal, kolik jich je.');
      // Edice Standard: jen kredit služeb.
      edition('standard'); await creditFix(5, 'ověření návodu');
      await admin.goto(T + '/admin/sms');
      const smsText = 'Havárie vody ve sklepě: dnes od 14 do 18 hodin nepoteče voda. Děkujeme za pochopení. Výbor SVJ Zahradní 12';
      await admin.fill('[name=text]', smsText); await admin.uncheck('[name=plain]'); await admin.click('button[value=preview]');
      let pv = await text(admin, '#nahled');
      check(pv.includes('s diakritikou') && /2 SMS \(zpráva se rozdělí\)/.test(pv) && pv.includes('Celkem 8 SMS') && pv.includes('12 Kč') && pv.includes('Kredit služeb nestačí (vystačí na 3 SMS)') && !(await admin.$('#nahled button[value=send]')), 's diakritikou 2 SMS, kredit nestačí: ' + pv);
      step('S diakritikou má zpráva (' + smsText.length + ' znaků) 2 SMS na příjemce, celkem 8 SMS za 12 Kč – kredit 5 Kč nestačí (na 3 SMS), web odeslání nenabídne a nabídne dobití.');
      await admin.click('#nahled a:has-text("Dobít kredit")');
      const kp = await text(admin);
      check(admin.url().includes('/admin/kredit') && kp.includes('Kredit platí 24 měsíců od dobití') && /SMS[^:]*: 1,50 Kč/.test(kp), 'stránka Kredit služeb: platnost 24 měsíců a ceny: ' + kp.slice(0, 500));
      await admin.check('#dobit [name=amount][value="300"]'); await admin.click('#dobit button:has-text("Objednat dobití")');
      check((await flash(admin)).includes('Dobití je objednané') && (await text(admin, '#platba')).includes('Variabilní symbol') && !!(await admin.$('#platba a:has-text("Zálohová faktura k tisku")')), 'zálohová faktura k dobití');
      await admin.click('#platba button:has-text("Platbu jsem odeslal(a)")');
      const vs = psql("SELECT vs FROM payments WHERE tenant = 'dum' AND kind = 'credit' ORDER BY id DESC LIMIT 1");
      await s.goto(BASE + '/sprava/platby'); await s.locator('tr', { hasText: vs }).locator('button:has-text("Platba dorazila")').click();
      check(creditH() === 30500, 'po potvrzení platby připsáno 300 Kč: ' + creditH());
      step('Tlačítko „Dobít kredit“ vede na Kredit služeb (kredit platí 24 měsíců): objednáno dobití 300 Kč (na výběr 100, 300, 1 000 a 2 000 Kč), zálohová faktura s variabilním symbolem; po potvrzení platby provozovatelem se kredit připsal.');
      await admin.goto(T + '/admin/sms'); await admin.fill('[name=text]', smsText); await admin.check('[name=plain]'); await admin.click('button[value=preview]');
      pv = await text(admin, '#nahled');
      check(pv.includes('Havarie vody ve sklepe') && pv.includes('bez diakritiky') && /\b1 SMS na příjemce/.test(pv) && pv.includes('Celkem 4 SMS pro 4 vlastníků, tj. 6 Kč'), 'bez diakritiky 1 SMS: ' + pv);
      step('Bez diakritiky se zpráva vejde do 1 SMS; náhled ukázal text, počet SMS, příjemce a celkovou cenu 6 Kč.');
      await shot(admin.locator('#nahled'), 'sms-1-nahled.jpg');
      await admin.click('#nahled button[value=send]');
      const sf = await flash(admin);
      check(sf.includes('SMS odeslána 3 vlastníkům') && sf.includes('neodesláno 1'), 'odesláno 3, brána 1 odmítla: ' + sf);
      check(smsSent.length === 4 && smsSent.every((m) => m.message.startsWith('Havarie vody')), 'brána dostala 4 zprávy bez diakritiky');
      check(creditH() === 30500 - 600 + 150, 'z kreditu 4 × 1,50 Kč, odmítnutá zpráva vrácena: ' + creditH());
      check((await admin.locator('table:below(h2:has-text("Odeslané zprávy")) tbody tr').count()) >= 4, 'přehled odeslaných zpráv');
      step('Odesláno 3 vlastníkům; z kreditu se strhlo 4 × 1,50 Kč a za zprávu, kterou brána odmítla, se 1,50 Kč vrátilo. Přehled odeslaných zpráv je dole na stránce.');
      // Premium: nejdřív SMS v ceně edice.
      edition('premium', true);
      const c0 = creditH(); await admin.goto(T + '/admin/sms'); await admin.fill('[name=text]', 'Zkouska: voda uz tece. Vybor'); await admin.click('button[value=preview]'); await admin.click('#nahled button[value=send]');
      kr = await text(admin, '#kredit');
      check(creditH() === c0 && /\b9[67] z 100 SMS v ceně edice Premium/.test(kr), 'Premium: čerpají se SMS v ceně edice, kredit beze změny: ' + kr);
      step('V edici Premium se nejdřív čerpají SMS v ceně edice – kredit služeb se nezměnil.');
    }

    // ---------- Hlasování mimo zasedání (per rollam) ----------
    begin('kredit-sluzeb', 'Platbu z banky ověřovací běh neposílá – připsání platby potvrzuje provozovatel v konzoli stejně jako u skutečné platby. QR kód je ověřen tak, že ho web vygeneroval pro účet provozovatele s variabilním symbolem objednávky; načtení v aplikaci banky běh nezkoušel.');
    {
      const before = creditH();
      // Účet provozovatele pro QR platbu (smyšlené číslo s platným kontrolním součtem); po návodu se vrátí původní stav.
      const accBefore = psql("SELECT COALESCE((SELECT value FROM platform_settings WHERE key = 'account'), '#')");
      prun("INSERT INTO platform_settings (key, value) VALUES ('account', '1234567899/2010') ON CONFLICT(key) DO UPDATE SET value = excluded.value");
      check(await navTab(admin, '/admin/kredit') === 'Nastavení / Předplatné a kredit', 'Kredit služeb: Nastavení → Předplatné a kredit, záložka: ' + await navTab(admin, '/admin/kredit'));
      check((await admin.locator('.admin-tabs a').allTextContents()).map((x) => x.trim()).join('|') === 'Předplatné|Kredit služeb', 'záložky Předplatné | Kredit služeb');
      const kp = await text(admin);
      check(kp.includes('Zůstatek') && kp.includes('Kredit platí 24 měsíců od dobití') && kp.includes('Pohyby kreditu'), 'stránka Kredit služeb: zůstatek, platnost, pohyby');
      check(await admin.locator('details.page-help a[href$="/admin/napoveda/kredit-sluzeb"]').count() === 1, 'rámeček nápovědy nabízí tento návod');
      await shot(admin.locator('main'), 'kredit-1-prehled.jpg', 1100);
      step('Nastavení → Předplatné a kredit → Kredit služeb ukazuje zůstatek, za co se kredit platí a ceny, platnost 24 měsíců od dobití a pohyby kreditu.');
      await admin.check('#dobit [name=amount][value="jina"]'); await admin.fill('#dobit [name=custom]', '50'); await admin.click('#dobit button[type=submit]');
      check(await admin.locator('#dobit [name=custom]:invalid').count() === 1 && admin.url().endsWith('/admin/kredit'), 'méně než 100 Kč formulář neodešle');
      step('Jinou částku pod 100 Kč formulář neodešle.');
      await admin.check('#dobit [name=amount][value="jina"]'); await admin.fill('#dobit [name=custom]', '250'); await admin.click('#dobit button[type=submit]');
      check((await flash(admin)).includes('Dobití je objednané') && (await text(admin, '#platba')).includes('Variabilní symbol') && await admin.locator('#platba svg').count() > 0, 'zálohová faktura s variabilním symbolem a QR kódem');
      await shot(admin.locator('#platba'), 'kredit-2-platba.jpg');
      step('Jiná částka 250 Kč → „Objednat dobití“: web vystavil zálohovou fakturu s variabilním symbolem a QR kódem pro platbu z aplikace banky.');
      await admin.click('#platba button:has-text("Platbu jsem odeslal(a)")');
      check((await flash(admin)).includes('kredit připíšeme'), 'nahlášená platba');
      const vs = psql("SELECT vs FROM payments WHERE tenant = 'dum' AND kind = 'credit' ORDER BY id DESC LIMIT 1");
      await s.goto(BASE + '/sprava/platby'); await s.locator('tr', { hasText: vs }).locator('button:has-text("Platba dorazila")').click();
      check(creditH() === before + 25000, 'připsáno 250 Kč: ' + (creditH() - before));
      await admin.goto(T + '/admin/kredit');
      const row = await admin.locator('section:has(h2:has-text("Pohyby kreditu")) tbody tr').first().textContent();
      check(/\+\s*250/.test(row.replace(/\s+/g, ' ')), 'v pohybech je dobití +250 Kč: ' + row);
      await shot(admin.locator('section:has(h2:has-text("Pohyby kreditu"))'), 'kredit-3-pohyby.jpg', 700);
      step('Po „Platbu jsem odeslal(a)“ a potvrzení platby provozovatelem se kredit připsal; v Pohybech kreditu je dobití +250 Kč nahoře.');
      prun(accBefore === '#' ? "DELETE FROM platform_settings WHERE key = 'account'" : "UPDATE platform_settings SET value = '" + accBefore.replace(/'/g, "''") + "' WHERE key = 'account'");
    }

    begin('hlasovani-per-rollam', 'Právní výklad (zákon, odborný článek, vzor stanov) ověřovací běh neověřuje – je to text, ne funkce webu. Ověření hlasu přes Bank iD jsme ověřit nemohli: potřebuje smlouvu s Bankovní identitou a přihlášení do skutečné banky; ověřeno je jen, že web Bank iD bez nastavení nenabídne. SMS s kódem přijala místo telefonu zkušební SMS brána.');
    {
      const myVote = async (page, item1, item2) => {
        await page.locator('.poll-form fieldset').nth(0).locator(`input[value=${item1}]`).check(); await page.locator('.poll-form fieldset').nth(1).locator(`input[value=${item2}]`).check();
        await Promise.all([page.waitForNavigation(), page.click('.poll-form button[type=submit]')]);
      };
      await admin.goto(T + '/admin/hlasovani/nove');
      const opts = await admin.$$eval('[name=verify] option', (o) => o.map((x) => x.value));
      check(opts.join() === 'none,email,sms' && (await admin.inputValue('[name=verify]')) === 'email', 'volby ověření hlasu (bez nastaveného Bank iD): ' + opts);
      step('Pole Ověření hlasu nabízí žádné / kód z e-mailu (výchozí) / kód z SMS; Bank iD bez nastavení u provozovatele web nenabídne.');
      await admin.fill('[name=title]', 'Výměna vchodových dveří'); await admin.fill('[name=body]', 'Dveře ve vchodu A i B dosluhují. Nabídky tří firem jsou v Dokumentech.');
      await admin.fill('[name=items]', 'Shromáždění schvaluje výměnu vchodových dveří za nejvýše 180 000 Kč z fondu oprav.\nShromáždění pověřuje výbor uzavřením smlouvy s vybraným dodavatelem.');
      check((await admin.inputValue('[name=closes_at]')) === plusDays(15), 'výchozí lhůta 15 dní');
      await admin.check('[name=online]'); await admin.click('main form button[type=submit]:has-text("Uložit")');
      check((await text(admin, 'main')).includes('jen když to dovolují Vaše stanovy') && sql("SELECT COUNT(*) FROM polls WHERE title = 'Výměna vchodových dveří'") === '0', 'bez potvrzení stanov web hlasování přes web nespustí');
      await admin.check('[name=rollam_statutes]'); await admin.fill('[name=rollam_statutes_ref]', 'čl. 9');
      step('Hlasování přes web šlo spustit, až když výbor potvrdil, že ho stanovy dovolují, a napsal článek.');
      check((await admin.inputValue('[name=threshold]')) === '50' && (await text(admin, 'main form')).includes('§ 1211 odst. 3'), 'výchozí většina všech hlasů (50 %) s odkazem na zákon');
      check(await admin.isChecked('[name=announce]'), 'Oznámit e-mailem vlastníkům je předem zaškrtnuté');
      const [preview] = await Promise.all([admin.context().waitForEvent('page'), admin.click('main form button:has-text("Náhled pro vlastníka")')]);
      await preview.waitForLoadState();
      const pv = await text(preview);
      check(pv.includes('Náhled – takto hlasování uvidí vlastník') && pv.includes('Výměna vchodových dveří') && (await preview.$$('.poll-form fieldset')).length === 2, 'náhled ukáže název a oba body jako vlastník');
      check(sql("SELECT COUNT(*) FROM polls WHERE title = 'Výměna vchodových dveří'") === '0', 'náhledem se nic neuložilo');
      await preview.close();
      step('Lhůta 15 dní a většina všech hlasů jsou předvyplněné podle zákona. Tlačítko Náhled pro vlastníka otevřelo v nové záložce hlasování tak, jak ho uvidí vlastník; nic se neuložilo.');
      const pm0 = mailLen();
      await admin.fill('[name=threshold]', '40'); await admin.click('main form button[type=submit]');
      const pollId = sql("SELECT id FROM polls WHERE title = 'Výměna vchodových dveří'");
      check(!!pollId && sql(`SELECT verify FROM rollam_polls WHERE poll_id = ${pollId}`) === 'email', 'hlasování uloženo s ověřením kódem z e-mailu');
      const annMails = mailsSince(pm0).filter((m) => m.subject === 'Hlasování: Výměna vchodových dveří');
      const ownersWithMail = Number(sql("SELECT COUNT(*) FROM users WHERE kind = 'owner' AND active = 1 AND email_notify = 1 AND email <> '' AND (password_hash <> '!' OR invited_by IS NULL)"));
      check(annMails.length > 0 && annMails.length === ownersWithMail && annMails.some((m) => m.to === who.owner && m.body.includes('/hlasovani/' + pollId)), `oznámení e-mailem odešlo vlastníkům (${annMails.length} z ${ownersWithMail})`);
      check((await text(admin)).includes('Oznámení e-mailem odešlo vlastníkům') && !(await admin.$('main a[href*="/admin/zpravy/nova?hlasovani="]')), 'po uložení: oznámení odešlo, krok Oznámit e-mailem se už nenabízí');
      step(`Uložit a spustit hlasování se zaškrtnutým Oznámit e-mailem vlastníkům hlasování spustilo a rovnou poslalo oznámení ${annMails.length} vlastníkům s odkazem na hlasování.`);
      await admin.goto(T + `/admin/hlasovani/${pollId}`); await admin.fill('[name=closes_at]', plusDays(8)); await admin.click('main form button[type=submit]');
      await admin.goto(T + `/admin/hlasovani/${pollId}`);
      const warn = await text(admin, 'main form');
      check(/Lhůta pro vyjádření je 9 dní\. Zákon \(§ 1211\)/.test(warn) && warn.includes('nastavená hranice 40 % je nižší'), 'upozornění na krátkou lhůtu a nízkou hranici: ' + warn.slice(0, 300));
      await admin.fill('[name=closes_at]', plusDays(15)); await admin.click('main form button[type=submit]');
      step('Při lhůtě 9 dní web upozornil na 15 dní podle § 1211, při hranici 40 % na většinu všech hlasů podle § 1214; lhůta pak vrácena na 15 dní.');

      // Vlastník: hlas se uloží až po kódu z e-mailu.
      // Z úvodní stránky rovnou na hlasovací formulář (12/2026): odkaz „Hlasování čeká na Váš hlas“ vede na #hlasovat.
      await owner.goto(T + '/');
      await owner.click(`.for-me-list a[href$="/hlasovani/${pollId}#hlasovat"]`);
      check(owner.url().endsWith(`/hlasovani/${pollId}#hlasovat`) && await owner.locator('#hlasovat.poll-form').count() === 1, 'úvod vede rovnou na hlasovací formulář: ' + owner.url());
      step('Vlastník na úvodní stránce klepl na „Hlasování čeká na Váš hlas“ a otevřel se rovnou hlasovací formulář.');
      check((await text(owner)).includes('Po odeslání Vám přijde e-mailem kód'), 'vlastník vidí, že přijde kód');
      const m0 = mailLen();
      await myVote(owner, 'yes', 'yes');
      check(/\/hlasovani\/potvrdit\/\d+$/.test(owner.url()), 'po odeslání stránka potvrzení kódem');
      const pend = owner.url().split('/').pop();
      const codeMail = mailsSince(m0, who.owner).find((m) => m.subject.startsWith('Kód pro potvrzení hlasu'));
      const code = (/^\s{4}(\d{6})\s*$/m.exec(codeMail?.body || '') || [])[1];
      check(!!code && codeMail.body.includes('Výměna vchodových dveří'), 'e-mail s kódem a volbou');
      check(sql(`SELECT COUNT(*) FROM poll_votes v JOIN poll_items i ON i.id = v.item_id WHERE i.poll_id = ${pollId}`) === '0', 'bez kódu se hlas neuložil');
      check(sql(`SELECT (strftime('%s', expires_at) - strftime('%s', sent_at)) / 60 FROM rollam_pending WHERE id = ${pend}`) === '10', 'kód platí 10 minut');
      await shot(owner.locator('main'), 'rollam-1-potvrzeni.jpg', 1200);
      await owner.fill('[name=code]', code === '000000' ? '111111' : '000000'); await owner.click('main form.form button[type=submit]');
      check((await text(owner)).includes('Kód nesouhlasí. Zbývá pokusů: 4.'), 'špatný kód: zbývají 4 pokusy (celkem 5)');
      await owner.fill('[name=code]', code); await owner.click('main form.form button[type=submit]');
      check((await flash(owner)).includes('je ověřen a zaznamenán') && (await text(owner)).includes('Odhlasováno'), 'hlas po kódu uložen: ' + await flash(owner));
      step('Vlastník odeslal hlas, přišel mu e-mail s kódem; bez kódu se hlas neuložil, kód platí 10 minut, špatný kód ubral pokus (zbývají 4 z 5), správný hlas uložil.');

      // Kód z SMS (druhý vlastník) a „žádné“ ověření (třetí vlastník).
      await admin.goto(T + `/admin/hlasovani/${pollId}`); await admin.selectOption('[name=verify]', 'sms'); await admin.click('main form button[type=submit]');
      await tomas.goto(T + '/hlasovani/' + pollId);
      const smsBefore = smsSent.length;
      await myVote(tomas, 'yes', 'no');
      const smsCode = (/: (\d{6})\. Plati 10 minut/.exec(smsSent[smsBefore]?.message || '') || [])[1];
      check(!!smsCode && smsSent[smsBefore].recipients === '+420604333444', 'SMS s kódem na mobil vlastníka: ' + JSON.stringify(smsSent[smsBefore] || {}));
      await tomas.fill('[name=code]', smsCode); await tomas.click('main form.form button[type=submit]');
      check((await flash(tomas)).includes('je ověřen a zaznamenán'), 'hlas potvrzený kódem z SMS');
      step('S ověřením „kód z SMS“ přišel druhému vlastníkovi kód v SMS a po jeho zadání se hlas uložil.');
      await admin.goto(T + `/admin/hlasovani/${pollId}`); await admin.selectOption('[name=verify]', 'none'); await admin.click('main form button[type=submit]');
      const martin = await as('martin.kucera@example.cz'); await martin.goto(T + '/hlasovani/' + pollId);
      await myVote(martin, 'no', 'no');
      check((await flash(martin)).includes('je zaznamenán') && martin.url().endsWith('/hlasovani/' + pollId), 'bez ověření se hlas uložil hned');
      step('S volbou „žádné“ se hlas uložil hned po odeslání, bez kódu.');
      await martin.context().close();
      await admin.goto(T + `/admin/hlasovani/${pollId}`); await admin.selectOption('[name=verify]', 'email'); await admin.click('main form button[type=submit]');

      // Papírové lístky a listinný hlas.
      await admin.goto(T + `/admin/hlasovani/${pollId}/vysledky`); await admin.click('a:has-text("Hlasovací lístky k tisku")');
      const ballots = admin.locator('.rollam-ballot');
      const b1 = (await ballots.first().textContent()).replace(/\s+/g, ' ');
      check(await ballots.count() === 12 && b1.includes('výměnu vchodových dveří za nejvýše 180 000 Kč') && b1.includes('812/10000') && /doručte nejpozději \d+\. \S+ \d{4}/.test(b1) && b1.includes('Vlastnoruční podpis') && b1.includes('Datum (den, měsíc, rok)'),
        'lístky: 12 jednotek, plné znění, podíl, lhůta, místo pro datum a podpis: ' + (await ballots.count()) + ' ' + b1);
      step('Hlasovací lístky: 12 lístků (za každou jednotku) s plným zněním návrhu, podílem, lhůtou a místem pro datum a vlastnoruční podpis.');
      await admin.goto(T + `/admin/hlasovani/${pollId}/listina`);
      const paper = async (unit, received, replace = false) => {
        await admin.selectOption('[name=unit_id]', unitId(unit)); await admin.locator('.poll-items fieldset').nth(0).locator('input[value=yes]').check(); await admin.locator('.poll-items fieldset').nth(1).locator('input[value=abstain]').check();
        await admin.fill('[name=signed_on]', today); await admin.fill('[name=received_on]', received); if (replace) await admin.check('[name=replace]');
        await admin.setInputFiles('[name=scan]', pdfFile('listek-' + unit.replace('/', '') + '.pdf')); await admin.click('main form button[type=submit]');
      };
      await paper('A/4', today);
      check((await flash(admin)).includes('Listinný hlas je zapsán') && (await text(admin)).includes('listek-A4.pdf'), 'listinný hlas se skenem zapsán');
      await paper('A/2', today);
      check((await text(admin)).includes('Za jednotku 12A/2 už hlas je'), 'druhý hlas za jednotku bez „Nahradit“ odmítnut: ' + (await text(admin)).slice(0, 500));
      step('Listinný hlas jednotky A/4 se skenem lístku je zapsaný; hlas za jednotku, která už hlasovala, web bez volby „Nahradit dosavadní hlas“ nepřijme.');

      // Oprava hlasu výborem v přehledu po jednotkách.
      await admin.goto(T + `/admin/hlasovani/${pollId}/vysledky`);
      const rowA2 = admin.locator('#j' + unitId('A/2'));
      await rowA2.locator('select').nth(1).selectOption('abstain'); await rowA2.locator('button[type=submit]').click();
      for (let i = 0; i < 50 && sql(`SELECT COUNT(*) FROM rollam_records WHERE poll_id = ${pollId}`) !== '5'; i++) await admin.waitForTimeout(100);
      check(sql(`SELECT COUNT(*) FROM rollam_records WHERE poll_id = ${pollId}`) === '5' && sql(`SELECT method FROM rollam_records WHERE poll_id = ${pollId} ORDER BY id DESC LIMIT 1`) === 'spravce', 'oprava výborem je nový záznam, původní zůstal');
      step('Výbor opravil hlas jednotky A/2 v přehledu hlasů po jednotkách; v protokolu přibyl nový záznam a původní zůstal.');

      // Protokol a kontrola neporušenosti.
      await admin.goto(T + `/admin/hlasovani/${pollId}/protokol`);
      const pr = await text(admin);
      check(pr.includes('více než 50 % hlasů všech vlastníků') && /(NE)?PŘIJATO/.test(pr) && pr.includes('V pořádku. Všech 5 záznamů') && pr.includes('127.0.0.1') && pr.includes('Mozilla/5.0') && pr.includes('listek-A4.pdf') && pr.includes('Vytisknout / uložit jako PDF'),
        'protokol: většina nad 50 %, výsledek bodů, záznamy s adresou a zařízením, kontrola v pořádku: ' + pr.slice(400, 3000));
      step('Protokol: návrh, výsledek každého bodu, potřebná většina „více než 50 % všech hlasů“ i při nastavených 40 %, 5 záznamů s časem, ověřením, adresou a zařízením, sken lístku a kontrola „V pořádku“.');
      await admin.evaluate(() => { const h = [...document.querySelectorAll('.rollam-doc h2')].find((x) => x.textContent.includes('Výsledek')); const w = document.createElement('div'); w.id = 'protokol-vysledek'; h.before(w); let n = h; const parts = []; while (n && !(n !== h && n.tagName === 'H2' && n.textContent.includes('Kontrola'))) { parts.push(n); n = n.nextElementSibling; } parts.forEach((x) => w.appendChild(x)); });
      await shot(admin.locator('#protokol-vysledek'), 'rollam-2-protokol.jpg', 1100);
      const firstRec = sql(`SELECT id FROM rollam_records WHERE poll_id = ${pollId} ORDER BY id LIMIT 1`); const origChoices = sql(`SELECT choices FROM rollam_records WHERE id = ${firstRec}`);
      run(`UPDATE rollam_records SET choices = replace(choices, 'yes', 'no') WHERE id = ${firstRec}`);
      await admin.reload();
      check((await text(admin)).includes('Řetěz otisků je porušen od záznamu č. 1'), 'změna záznamu přímo v databázi odhalena');
      run(`UPDATE rollam_records SET choices = '${origChoices}' WHERE id = ${firstRec}`);
      const voteA4 = sql(`SELECT v.rowid FROM poll_votes v JOIN poll_items i ON i.id = v.item_id WHERE i.poll_id = ${pollId} AND v.unit_id = ${unitId('A/4')} ORDER BY i.sort LIMIT 1`);
      run(`UPDATE poll_votes SET choice = 'no' WHERE rowid = ${voteA4}`);
      await admin.reload();
      check((await text(admin)).includes('Hlasy těchto jednotek neodpovídají protokolu: 12A/4'), 'změna hlasu v databázi odhalena');
      run(`UPDATE poll_votes SET choice = 'yes' WHERE rowid = ${voteA4}`);
      step('Když se záznam nebo hlas změnil přímo v databázi, protokol to ukázal (porušený řetěz otisků, hlas neodpovídá protokolu).');
      const itemId = sql(`SELECT id FROM poll_items WHERE poll_id = ${pollId} ORDER BY sort LIMIT 1`);
      run(`INSERT INTO poll_votes (item_id, unit_id, user_id, choice) VALUES (${itemId}, ${unitId('B/6')}, 0, 'yes')`);
      await admin.goto(T + `/admin/hlasovani/${pollId}/vysledky`);
      check((await text(admin)).includes('hlasy bez záznamu: 1'), 'hlas bez záznamu v protokolu');
      run(`DELETE FROM poll_votes WHERE item_id = ${itemId} AND unit_id = ${unitId('B/6')}`);
      step('Hlas bez záznamu v protokolu (jako z doby před jeho zavedením) se u výsledků ukázal jako „hlasy bez záznamu“.');
      // Lístek doručený po lhůtě: hlasování skončilo včera.
      run(`UPDATE polls SET opens_at = '${plusDays(-20)}', closes_at = '${plusDays(-1)}' WHERE id = ${pollId}`);
      await admin.goto(T + `/admin/hlasovani/${pollId}/listina`); await paper('B/2', today);
      check((await text(admin)).includes('Lístek došel po skončení lhůty'), 'lístek po lhůtě odmítnut');
      step('Lístek doručený po skončení lhůty web nepřijal.');
      await owner.goto(T + '/hlasovani/' + pollId);
      check(!(await owner.$('.poll-form button[type=submit]')), 'po lhůtě už vlastník nehlasuje');
    }

    // ---------- Shromáždění online a hybridně ----------
    begin('shromazdeni-online', 'Videohovor samotný (Jitsi Meet, Microsoft Teams, Zoom, Google Meet) jsme neověřovali – jde o cizí služby; přihlášení předsedajícího na meet.jit.si a limit 25 připojení měsíčně jsou podle stránek Jitsi (oznámení 8/2023, podmínky 2020), neověřeno v provozu; ověřovací běh místo nich otevřel prázdnou zkušební stránku. Ověřeno je vše na webu: zapnutí pro dům, forma u termínu, připojení vlastníků s kódem z e-mailu, prezence, hlasování online, odchod a zápis.');
    {
      await admin.goto(T + '/admin/shromazdeni-online');
      check((await text(admin)).includes('Vzorové ustanovení stanov') && (await text(admin)).includes('technických prostředků'), 'vzorové ustanovení stanov na stránce');
      await admin.check('[name=hybrid_on]'); await admin.check('[name=hybrid_email_code]');
      await shot(admin.locator('main'), 'shrom-online-1-nastaveni.jpg', 900);
      await admin.click('main form button[type=submit]');
      check((await flash(admin)).includes('U termínu shromáždění teď můžete zvolit hybridní nebo online formu'), 'shromáždění online povoleno');
      step('Administrace → Shromáždění online: povoleno pro dům i ověření kódem z e-mailu; stránka nabízí vzorové ustanovení stanov.');
      edition('standard'); await admin.goto(T + '/admin/terminy/novy');
      const std = await text(admin, 'fieldset.hybrid-fields');
      check(!std.includes('Kč') && std.includes('Vytvořit místnost Jitsi') && std.includes('přihlásit účtem Google, GitHub nebo Facebook'), 'edice Standard: online forma bez ceny, poznámka o přihlášení k Jitsi: ' + std.slice(0, 300));
      edition('free'); await admin.goto(T + '/admin/terminy/novy');
      const fr = await text(admin, 'fieldset.hybrid-fields');
      check(!fr.includes('Kč') && !fr.includes('jedno online nebo hybridní') && fr.includes('Vytvořit místnost Jitsi'), 'edice Zdarma: online forma bez ceny a bez zvláštního limitu: ' + fr.slice(0, 300));
      edition('premium', true); await admin.goto(T + '/admin/terminy/novy');
      check(!(await text(admin, 'fieldset.hybrid-fields')).includes('Kč'), 'v edici Premium v ceně');
      step('U termínu ve Standardu i Premium je online forma v ceně (žádná cena); v edici Zdarma také bez ceny a bez zvláštního limitu pro online formu (edice omezuje jen počet shromáždění a hlasování za rok dohromady). U tlačítka Vytvořit místnost Jitsi web upozorní, že předsedající se k Jitsi přihlásí účtem Google, GitHub nebo Facebook.');
      await admin.goto(T + '/admin/terminy/novy');
      await admin.fill('[name=title]', 'Mimořádné shromáždění vlastníků'); await admin.fill('[name=event_date]', today); await admin.fill('[name=event_time]', '18:00'); await admin.fill('[name=place]', 'Kočárkárna a online');
      await admin.fill('[name=program]', '- Zahájení shromáždění\n- Výměna vchodových dveří za nejvýše 180 000 Kč\n- Ukončení shromáždění');
      check(await admin.isHidden('[data-hybrid-remote]'), 'u prezenční formy pole videohovoru skrytá');
      await admin.check('input[name=hybrid_form][value=hybridni]');
      await admin.click('[data-jitsi-room]');
      const room = await admin.inputValue('[name=hybrid_video_url]');
      check(/^https:\/\/meet\.jit\.si\/Shromazdeni-[a-z2-9]{20}$/.test(room), 'tlačítko vytvořilo místnost Jitsi s náhodným názvem: ' + room);
      await admin.click('main form button[type=submit]');
      check((await text(admin)).includes('jde zapnout jen tehdy, když stanovy umožňují'), 'bez potvrzení stanov termín nejde uložit');
      await admin.check('[name=hybrid_statutes]');
      await admin.click('main form button[type=submit]');
      check((await text(admin)).includes('Doplňte článek stanov'), 'bez článku stanov termín nejde uložit');
      await admin.check('input[name=hybrid_form][value=hybridni]'); await admin.check('[name=hybrid_statutes]');
      if (!(await admin.inputValue('[name=hybrid_video_url]'))) await admin.fill('[name=hybrid_video_url]', room);
      await admin.fill('[name=hybrid_statutes_ref]', 'čl. VIII odst. 4');
      await shot(admin.locator('fieldset.hybrid-fields'), 'shrom-online-2-termin.jpg');
      await admin.click('main form button[type=submit]');
      const ev = sql("SELECT id FROM events WHERE title = 'Mimořádné shromáždění vlastníků'");
      check(!!ev && sql(`SELECT form || ' ' || statutes_ok FROM hybrid_events WHERE event_id = ${ev}`) === 'hybridni 1', 'termín uložen jako hybridní');
      check(sql(`SELECT statutes_ref FROM hybrid_events WHERE event_id = ${ev}`) === 'čl. VIII odst. 4', 'článek stanov uložen');
      step('U termínu: forma Hybridní, „Vytvořit místnost Jitsi“ doplnilo adresu meet.jit.si s náhodným názvem; bez potvrzení stanov a bez článku stanov termín uložit nešel, s nimi ano.');

      // Prezence na místě: 7 jednotek osobně, návrhy z programu.
      await admin.goto(T + `/admin/terminy/${ev}/prezence-na-miste`);
      for (const u of ['A/1', 'A/4', 'A/5', 'A/6', 'B/1', 'B/2', 'B/4']) { const id = unitId(u); await admin.click(`#j${id} input[name=mode][value=self] + span`); await admin.waitForFunction((x) => document.querySelector('#j' + x + ' .presence-state').textContent === 'uloženo', id); }
      await admin.click('.motion-program button'); await admin.waitForURL('**#navrhy');
      const joinOnline = async (page, email) => {
        await page.goto(T + '/terminy/' + ev); await page.click('#online a:has-text("Připojit se online")');
        const m1 = mailLen(); await page.click('form:has(input[name=do][value=join]) button[type=submit]');
        check((await flash(page)).includes('Poslali jsme Vám kód na e-mail'), 'kód pro připojení poslán');
        const c = (/^\s{4}(\d{6})\s*$/m.exec(mailsSince(m1, email).find((x) => x.subject.startsWith('Kód pro připojení ke shromáždění'))?.body || '') || [])[1];
        await page.fill('[name=code]', c || '');
        const [pop] = await Promise.all([page.context().waitForEvent('page'), page.click('form:has(input[name=do][value=code]) button[type=submit]')]);
        await pop.waitForLoadState().catch(() => {}); const popUrl = pop.url(); await pop.close();
        return popUrl;
      };
      const popUrl = await joinOnline(owner, who.owner);
      check(popUrl === room, 'videohovor se otevřel v nové kartě: ' + popUrl);
      check((await text(owner, '.hybrid-status')).includes('Jste přítomen(a) online') && (await text(owner, '.hybrid-status')).includes('12A/2'), 'vlastník přítomen online za svou jednotku');
      await shot(owner.locator('.hybrid-status'), 'shrom-online-3-pripojeni.jpg');
      step('Vlastník v den konání klikl na „Připojit se online“, zadal kód z e-mailu; web ho zapsal do prezence za jednotku 12A/2 a videohovor otevřel v nové kartě.');
      // Prezence správce se obnoví sama.
      const a2 = unitId('A/2');
      await admin.waitForFunction((x) => document.querySelector('[data-p=online]')?.textContent === '1' && !document.querySelector('#j' + x + ' [data-online-badge]').hidden, a2, { timeout: 12000 });
      check(true, 'prezence se obnovila sama');
      await joinOnline(tomas, 'tomas.dvorak@example.cz');
      await admin.reload();
      const log = await text(admin, '.hybrid-panel');
      check(log.includes('Petr Novák') && log.includes('přihlášení + kód z e-mailu') && log.includes('127.0.0.1') && (await text(admin, '[data-p=online]')) === '2', 'seznam připojení: kdo, kdy, ověření, IP');
      check((await text(admin, '[data-p=verdict]')).includes('je usnášeníschopné'), 'usnášeníschopnost včetně online');
      step('V Prezenci na místě se online přítomnost a součet podílů obnovily samy (bez načtení stránky); seznam připojení ukazuje kdo, kdy, ověření a IP adresu.');
      await admin.evaluate(() => window.scrollTo(0, 0)); await shot(admin.locator('.presence-bar'), 'shrom-online-4-prezence.jpg');

      // Hlasování online.
      const motion = admin.locator('.motion', { hasText: 'Výměna vchodových dveří' });
      const mid = (await motion.getAttribute('id')).slice(1);
      check((await admin.inputValue(`.hybrid-live-list form:has(input[value="${mid}"]) select[name=seconds]`)) === '60', 'výchozí odpočet 1 minuta');
      await admin.click(`.hybrid-live-list form:has(input[value="${mid}"]) button[value=live-on]`);
      check((await flash(admin)).includes('Návrh je puštěný k hlasování online na 1 minutu'), 'návrh puštěn k hlasování online s odpočtem');
      await owner.waitForSelector('.hybrid-motion', { timeout: 12000 });
      const own = await text(owner, '.hybrid-motion');
      check(own.includes('Na hlasování zbývá') && own.includes('Potvrdit souhlas') && own.includes('Nesouhlasím') && own.includes('Zdržuji se') && own.includes('platí, až ho potvrdíte'), 'vlastník: odpočet, předvybraný souhlas k potvrzení: ' + own.slice(0, 300));
      await owner.click('.hybrid-motion button:has-text("Potřebuji víc času")');
      check((await flash(owner)).includes('Výbor uvidí, že potřebujete víc času'), 'žádost o víc času odeslána');
      await shot(owner.locator('.hybrid-motion'), 'shrom-online-5-hlasovani.jpg');
      step('Vlastník uviděl návrh s odpočtem 1 minuty a předvybraným souhlasem, který platí až po potvrzení (Potvrdit souhlas / Nesouhlasím / Zdržuji se); klikl „Potřebuji víc času“.');
      await admin.waitForFunction(() => (document.querySelector('[data-hybrid-live]')?.textContent || '').includes('Žádost o víc času'), null, { timeout: 12000 });
      const live1 = await text(admin, '[data-hybrid-live]');
      check(live1.includes('0 z 2') && live1.includes('Ještě nehlasovali') && live1.includes('Petr Novák'), 'výbor vidí, kdo ještě nehlasoval a kdo žádá o víc času: ' + live1.slice(0, 400));
      await admin.click(`.hybrid-live-list form:has(input[value="${mid}"]) button[value=extend-60]`);
      check((await flash(admin)).includes('prodloužené o 1 minutu'), 'hlasování prodlouženo');
      await owner.click('.hybrid-motion button[value=no]');
      check((await flash(owner)).includes('Hlas je zaznamenaný: proti'), 'vlastník hlasoval online');
      await admin.goto(T + `/admin/terminy/${ev}/prezence-na-miste#online`);
      await shot(admin.locator('[data-hybrid-live]'), 'shrom-online-5b-rizeni.jpg');
      step('Výbor u návrhu viděl odpočet, „0 z 2 online jednotek hlasovalo“, kdo ještě nehlasoval a žádost o víc času se jménem; hlasování prodloužil o minutu. Vlastník pak hlasoval „Nesouhlasím“.');
      await admin.waitForFunction((x) => (document.querySelector('[data-motion="' + x + '"] [data-m=online]')?.textContent || '').includes('Online pro 0, proti 1, zdrželo se 1'), mid, { timeout: 12000 });
      check(true, 'průběžný výsledek: online proti 1, nehlasující online se zdržel');
      step('Návrh puštěný k hlasování online se vlastníkovi objevil sám; hlasoval „proti“. U návrhu se průběžně ukázalo „Online pro 0, proti 1, zdrželo se 1“ – druhý online přítomný nehlasoval, počítá se jako zdržel se.');
      // Aktivní hlasování v sále: po sečtení rukou zbylým v sále „pro“ najednou.
      await admin.locator(`#m${mid} details.motion-votes`).evaluate((d) => { d.open = true; });
      await admin.click(`#m${mid} form.vote-rest button[value=yes]`);
      check((await flash(admin)).includes('Zapsáno 7 jednotkám v sále: pro'), 'hlasy v sále zapsány najednou');
      step('Hlasy v sále: výbor sečetl ruce a tlačítkem „Všem v sále bez zapsaného hlasu: Pro“ zapsal sedmi jednotkám v sále „pro“ (aktivní hlasování; v knize hlasů je každá jednotka zvlášť).');
      // Odchod a návrat.
      await tomas.goto(T + '/terminy/' + ev + '/online'); await tomas.click('button[value=leave]');
      check((await flash(tomas)).includes('Odešel(a) jste ze shromáždění'), 'odchod');
      await admin.waitForFunction(() => document.querySelector('[data-p=online]')?.textContent === '1', null, { timeout: 12000 });
      check(true, 'po odchodu se podíly nepočítají');
      await joinOnline(tomas, 'tomas.dvorak@example.cz');
      check((await text(tomas, '.hybrid-status')).includes('Jste přítomen(a) online'), 'návrat stejným tlačítkem');
      step('Druhý vlastník klikl „Odcházím“ – přestal se počítat do přítomných; tlačítkem „Připojit se online“ se vrátil.');
      await admin.reload();
      await admin.click(`.hybrid-live-list form:has(input[value="${mid}"]) button[value=end]`);
      check((await flash(admin)).includes('Hlasování online je ukončené'), 'hlasování online ukončeno ručně');
      step('Výbor hlasování online ukončil tlačítkem „Ukončit hlasování online“ dřív, než vypršel čas.');
      await admin.locator(`#m${mid} button[value=motion-close]`).click(); await admin.waitForLoadState();
      await owner.goto(T + '/terminy/' + ev + '/online');
      check(!(await owner.$('.hybrid-motion')) && (await text(owner)).includes('Právě se o ničem nehlasuje'), 'po uzavření už online hlasovat nejde');
      step('Po „Uzavřít hlasování“ návrh z obrazovky vlastníka zmizel – online už hlasovat nejde.');
      await admin.goto(T + `/admin/terminy/${ev}/protokol-hlasovani`);
      const pr = await text(admin, 'main');
      check(pr.includes('Protokol hlasování') && pr.includes('12A/2') && pr.includes('online') && pr.includes('hlasoval(a) online') && pr.includes('Proti') && pr.includes('127.0.0.1')
        && pr.includes('žádost o víc času') && pr.includes('prodlouženo') && pr.includes('hlasování online ukončeno') && pr.includes('hlasování uzavřeno'), 'protokol: jmenovitě, způsob, čas, IP, průběh: ' + pr.slice(0, 600));
      await admin.evaluate(() => document.querySelectorAll('.vp-steps').forEach((d) => { d.open = true; }));
      await shot(admin.locator('.vp-motion', { hasText: 'Výměna vchodových dveří' }), 'shrom-online-7-protokol.jpg');
      step('Protokol hlasování uvádí po jednotkách podíl, účast (v sále / online), hlas, kdo ho zaznamenal, čas a u online IP adresu; průběh: spuštění, žádost o víc času, prodloužení, ukončení, uzavření.');
      await admin.goto(T + `/admin/terminy/${ev}/zapis`);
      const z = await text(admin);
      check(z.includes('čl. VIII odst. 4') && z.includes('Při hlasování přítomno') && z.includes('kdo hlas nepotvrdil, byl započten jako „zdržel se“'), 'zápis: článek stanov, přítomnost u hlasování, pravidla online');
      check(z.includes('Shromáždění se konalo jako hybridní') && z.includes('Jitsi Meet') && z.includes('jednorázovým kódem zaslaným e-mailem') && z.includes('Online se účastnili') && /12A\/3[^–]*–\s*\d\d:\d\d–\d\d:\d\d, \d\d:\d\d–konec/.test(z) && z.includes('Online pro 0, proti 1, zdrželo se 1'),
        'zápis: forma, služba, online účastníci s časy, hlasy online a na místě: ' + z.slice(0, 900));
      step('Zápis uvádí formu (hybridní), službu (Jitsi Meet), ověření kódem z e-mailu, online účastníky s časy připojení a odchodu a u návrhu hlasy online a na místě.');
      await admin.evaluate(() => { const h = document.querySelector('.hybrid-minutes-h'); const w = document.createElement('div'); w.id = 'zapis-online'; h.before(w); let n = h; const parts = []; while (n && !(n !== h && n.tagName === 'H2')) { parts.push(n); n = n.nextElementSibling; } parts.forEach((x) => w.appendChild(x));
        const p = [...document.querySelectorAll('.minutes p')].find((x) => x.textContent.includes('Online pro 0')); if (p) w.appendChild(p.cloneNode(true)); });
      await shot(admin.locator('#zapis-online'), 'shrom-online-6-zapis.jpg');
      await admin.goto(T + `/admin/terminy/${ev}/prezence`);
      const pl = await text(admin);
      check(pl.includes('online 2') && pl.includes('Účast online') && pl.includes('Hlasy odevzdané online') && pl.includes('Proti'), 'prezenční listina: online jednotky, seznam připojení a hlasů online: ' + pl.slice(0, 400));
      step('Prezenční listina má u online jednotek „online“ a v příloze seznam připojení a hlasů odevzdaných online.');
    }

    await overitVypocet();
    await overitPapiry();
    await overitSkeny();
    await overitSdileni();
    await overitPostu();
    await overitOpravu();
    await overitDopisy();
    await overitDenik();
    await overitZastoupeni();
    // ---------- Vyúčtování služeb ----------
    begin('vyuctovani-sluzeb', 'Jak soubory vyúčtování pojmenovává odečtová nebo správcovská firma, jsme ověřit nemohli – běh použil názvy podle návodu (A-1.pdf, vyuctovani_A_2.pdf …) a jeden soubor s názvem bez jednotky.');
    {
      const Y = new Date().getFullYear() - 1;
      await admin.goto(T + '/admin/vyuctovani');
      check((await text(admin)).includes('doručení do 4 měsíců od konce období, námitky do 30 dnů od doručení a jejich vyřízení do 30 dnů'), 'lhůty podle zákona č. 67/2013 Sb.');
      check((await admin.inputValue('[name=title]')) === `Vyúčtování služeb za rok ${Y}` && (await admin.inputValue('[name=period_to]')) === `${Y}-12-31`, 'předvyplněné loňské období');
      await admin.click('button:has-text("Založit vyúčtování")');
      const sid = admin.url().split('/').pop();
      check((await text(admin, '.page-head')).includes(`Zákonná lhůta pro doručení: 30. 4. ${Y + 1}`), `lhůta pro doručení do 30. 4. ${Y + 1}`);
      step(`Vyúčtování za rok ${Y} je založené; web ukazuje zákonnou lhůtu pro doručení 30. 4. ${Y + 1} (4 měsíce od konce období).`);
      await admin.setInputFiles('[name="files[]"]', ['A-1.pdf', 'vyuctovani_A_2.pdf', 'A-3.pdf', 'B-2.pdf', 'B-1.pdf', 'sken-0042.pdf'].map(pdfFile));
      await admin.click('button:has-text("Nahrát")');
      check((await flash(admin)).includes('Nahráno a přiřazeno k jednotkám: 5. U 1 souborů se jednotka z názvu nepoznala'), 'nahráno 5 + 1 bez jednotky: ' + await flash(admin));
      check((await text(admin)).includes('Soubory bez jednotky') && (await text(admin, '#j' + sql(`SELECT id FROM modf_settlement_items WHERE original_name = 'B-2.pdf'`))).includes('bez účtu vlastníka'), 'soubor bez jednotky a jednotka bez účtu vlastníka');
      await shot(admin.locator('section:has(#modf-un-h)'), 'vyuctovani-1-nahrano.jpg', 1100);
      await admin.selectOption('section:has(#modf-un-h) select[name=unit_id]', unitId('A/4')); await admin.click('section:has(#modf-un-h) button:has-text("Přiřadit")');
      check((await flash(admin)).includes('Soubor je přiřazený k jednotce') && !(await admin.$('#modf-un-h')), 'ručně přiřazeno');
      step('Nahráno 6 souborů: 5 se podle názvu přiřadilo k jednotkám, „sken-0042.pdf“ byl v Souborech bez jednotky a po výběru jednotky a „Přiřadit“ se přiřadil; jednotka 12B/2 je označená „bez účtu vlastníka“.');
      const m0 = mailLen();
      await admin.fill('[name=delivery_date]', today); await admin.click('button:has-text("Zveřejnit")');
      check((await flash(admin)).includes('Vyúčtování je zveřejněné a doručené 6 jednotkám'), 'zveřejněno: ' + await flash(admin));
      const pub = mailsSince(m0);
      check(pub.some((m) => m.to === who.owner) && !pub.some((m) => m.to === 'lukas.cerny@example.cz'), 'e-mail vlastníkům, nájemníkovi ne');
      check(!(await admin.$('button:has-text("Smazat vyúčtování")')) && (await text(admin, '.page-head')).includes(`námitky lze podat do ${czDate(plusDays(30))}`), 'po zveřejnění nejde smazat, námitky do 30 dnů');
      step(`Po „Zveřejnit“ dostali vlastníci e-mail (nájemník ne); námitky lze podat do ${czDate(plusDays(30))} a vyúčtování už nejde smazat.`);
      const lukas = await as('lukas.cerny@example.cz'); await lukas.goto(T + '/vyuctovani');
      check((await text(lukas)).includes('Vyúčtování služeb dostávají vlastníci jednotek'), 'nájemník vyúčtování nevidí'); await lukas.context().close();
      // Vlastník: Můj účet → Moje vyúčtování, převzetí a námitka.
      await owner.goto(T + '/muj-ucet'); await owner.click('#obsah a:has-text("Moje vyúčtování")');
      const card = owner.locator('.modf-my').first();
      check((await card.textContent()).includes('Otevřít vyúčtování (PDF)'), 'vlastník vidí vyúčtování své jednotky');
      const pdfHead = await owner.evaluate(async (u) => { const r = await fetch(u); return r.status + ' ' + (await r.text()).slice(0, 5); }, await card.locator('a:has-text("Otevřít vyúčtování")').getAttribute('href'));
      check(pdfHead === '200 %PDF-', 'PDF jde otevřít: ' + pdfHead);
      await card.locator('button:has-text("Potvrzuji převzetí")').click();
      check((await flash(owner)).includes('převzetí vyúčtování je potvrzené'), 'převzetí potvrzeno');
      await owner.locator('.modf-objection-form summary').click(); await owner.fill('.modf-objection-form [name=text]', 'Odečet vodoměru v kuchyni neodpovídá – stav k 31. 12. byl 41,2 m³.');
      await shot(owner.locator('.modf-my').first(), 'vyuctovani-2-vlastnik.jpg', 1400);
      const m1 = mailLen();
      await owner.click('.modf-objection-form button[type=submit]');
      check((await flash(owner)).includes('Námitka je podaná'), 'námitka podána');
      check(mailsSince(m1, who.admin).some((m) => m.subject.includes('Námitka k vyúčtování')), 'správcům přišel e-mail o námitce');
      step('Vlastník přes Můj účet → Moje vyúčtování otevřel PDF, potvrdil převzetí a podal námitku; správcům přišel e-mail.');
      await admin.goto(T + '/admin/vyuctovani/' + sid);
      const row = await text(admin, '#j' + sql(`SELECT id FROM modf_settlement_items WHERE original_name = 'vyuctovani_A_2.pdf'`));
      check(row.includes('Petr Novák') && row.includes(czDate(plusDays(30))) && row.includes('vyřídit do ' + czDate(plusDays(30))), 'stav po jednotkách: potvrzeno, námitky do, vyřídit do: ' + row);
      const m2 = mailLen();
      await admin.fill('.modf-objection [name=answer]', 'Námitce vyhovujeme, opravené vyúčtování nahrajeme do 14 dnů.'); await admin.click('button:has-text("Odeslat odpověď a uzavřít")');
      check((await flash(admin)).includes('Námitka je vyřízená') && mailsSince(m2, who.owner).some((m) => m.body.includes('Námitce vyhovujeme')), 'odpověď vlastníkovi e-mailem');
      step('Stav po jednotkách ukázal potvrzení převzetí, lhůtu pro námitky a lhůtu k vyřízení; „Odeslat odpověď a uzavřít“ poslalo vlastníkovi odpověď e-mailem.');
      // Připomínky: námitka 25 dní stará a vyúčtování, kterému za 10 dní končí lhůta pro doručení.
      await tomas.goto(T + '/vyuctovani'); await tomas.locator('.modf-objection-form summary').click(); await tomas.fill('.modf-objection-form [name=text]', 'Nesouhlasí počet osob v bytě.'); await tomas.click('.modf-objection-form button[type=submit]');
      run(`UPDATE modf_objections SET created_at = '${plusDays(-25)} 10:00:00' WHERE answered_at = ''`);
      const end = new Date(Date.now() + 10 * 86400000); end.setMonth(end.getMonth() - 4); end.setDate(0 + end.getDate());
      await admin.goto(T + '/admin/vyuctovani'); await admin.fill('[name=title]', 'Vyúčtování tepla – zkouška lhůty'); await admin.fill('[name=period_from]', `${Y}-01-01`); await admin.fill('[name=period_to]', end.toISOString().slice(0, 10)); await admin.click('button:has-text("Založit vyúčtování")');
      const m3 = mailLen(); await daily();
      const rem = mailsSince(m3, who.admin).map((m) => m.subject);
      check(rem.some((x) => x.includes('Nevyřízená námitka k vyúčtování')) && rem.some((x) => x.includes('Lhůta pro doručení vyúčtování')), 'připomínky správcům: ' + rem.join(' | '));
      step('Denní úloha webu připomněla správcům námitku, které za 5 dní končí lhůta k vyřízení, a vyúčtování, které je třeba doručit do 10 dnů.');
    }

    // ---------- Konto bytu z POHODY ----------
    begin('pohoda-konto', 'Postup v samotné POHODĚ (XML export) jsme neověřovali – cizí program; ověřen je import vzorového souboru podle dokumentace Stormware.');
    {
      const oUnit = sql(`SELECT un.entrance || '/' || un.number FROM units un JOIN user_units uu ON uu.unit_id = un.id JOIN users u ON u.id = uu.user_id WHERE u.email = '${who.owner}' ORDER BY un.id LIMIT 1`);
      run('DROP TABLE IF EXISTS ua_zaloha'); run('CREATE TABLE ua_zaloha AS SELECT * FROM unit_accounts');   // vrátit po kontrole (další návody s nimi počítají)
      await admin.goto(T + '/admin/ucetnictvi#z-uctu');   // od 12/2026 Platby → Aktualizovat stav plateb → Z účetnictví
      await admin.fill('#nahrat textarea[name=text]', `${oUnit} ; 3450 ; 0 ; 004812`); await admin.click('#nahrat button[type=submit]');
      await admin.goto(T + '/admin/ucetnictvi#pohoda');
      const m0 = new Date().toISOString().slice(0, 7); const d1 = new Date(); d1.setDate(1); d1.setMonth(d1.getMonth() - 1); const m1 = d1.toISOString().slice(0, 7);
      const xml = fs.readFileSync(path.join(ROOT, 'tests/fixtures/pohoda-pohledavky.xml.tpl'), 'utf8').replaceAll('{VS}', '4812').replaceAll('{M0}', m0).replaceAll('{M1}', m1);
      const xf = path.join(STORE, 'pohoda-export.xml'); fs.writeFileSync(xf, execFileSync('iconv', ['-f', 'UTF-8', '-t', 'WINDOWS-1250'], { input: xml }));
      await admin.setInputFiles('#pohoda input[type=file]', xf); await admin.click('#pohoda button[type=submit]');
      const pv = await text(admin, '#pohoda');
      check(/pohledávek 3, plateb 1, jiných dokladů \(přeskočí se\) 2\. Přiřadí se k 1 jednotkám/.test(pv) && pv.includes('99999'), 'náhled: počty a neznámý VS: ' + pv.slice(0, 200));
      await shot(admin.locator('#pohoda'), 'pohoda-1-nahled.jpg', 700);
      await admin.click('#pohoda button:has-text("Uložit doklady")');
      check((await flash(admin)).includes('Uloženo dokladů: 4, přiřazeno k 1 jednotkám'), 'uloženo: ' + await flash(admin));
      step('Správce doplnil jednotce VS 004812, nahrál XML export (Windows-1250) a náhled ukázal 3 pohledávky, 1 platbu, 2 přeskočené doklady, 1 jednotku a neznámý VS 99999; po „Uložit doklady“ se uložily 4 doklady.');
      await owner.goto(T + '/platby');
      const ov = await text(owner);
      check(ov.includes('Dlouhodobá záloha na opravy (fond oprav)') && ov.includes('Pohledávky a úhrady') && ov.includes('Přijaté platby') && /Zbývá uhradit 2\s?450\s?Kč/.test(ov), 'vlastník vidí předpis po položkách, pohledávky a platby: ' + ov.slice(0, 300));
      step('Vlastník v Platby a zálohy vidí předpis po položkách (fond oprav, teplo, studená voda), pohledávky se splatností a zbývající částkou 2 450 Kč a přijatou platbu.');
      // Snímek je konto jednotky (předpis po položkách, pohledávky, platby) – ne celá karta jednotky, která začíná platbou QR kódem.
      await shot(owner.locator('.pay-unit .ledger').first(), 'pohoda-2-vlastnik.jpg', 1600);
      run('DELETE FROM ledger_docs'); run('DELETE FROM unit_accounts'); run('INSERT INTO unit_accounts SELECT * FROM ua_zaloha'); run('DROP TABLE ua_zaloha');
    }

    // ---------- Konto bytu a kniha pohledávek z tabulky (návrh 35) ----------
    begin('konto-z-tabulky', 'Vytvoření tabulky v účetním programu správce jsme neověřovali – cizí programy; ověřeno je nahrání vzorové tabulky podle popisu v návodu.');
    {
      const oUnit = sql(`SELECT un.entrance || '/' || un.number FROM units un JOIN user_units uu ON uu.unit_id = un.id JOIN users u ON u.id = uu.user_id WHERE u.email = '${who.owner}' ORDER BY un.id LIMIT 1`);
      run('DROP TABLE IF EXISTS ua_zaloha'); run('CREATE TABLE ua_zaloha AS SELECT * FROM unit_accounts');
      await admin.goto(T + '/admin/ucetnictvi#z-uctu');   // od 12/2026 Platby → Aktualizovat stav plateb → Z účetnictví
      await admin.fill('#nahrat textarea[name=text]', `${oUnit} ; 3200 ; 0 ; 004812`); await admin.click('#nahrat button[type=submit]');
      await admin.goto(T + '/admin/ucetnictvi#tabulka');
      const sample = await admin.evaluate(async (u) => (await fetch(u)).text(), T + '/admin/platby/tabulka-vzor.csv');
      check(sample.includes('Typ;Doklad;VS;Datum;Splatnost;Text;Částka;Uhrazeno;Položky'), 'vzorová tabulka má popsané sloupce: ' + sample.slice(0, 120));
      const y = new Date().getFullYear(); const old = new Date(Date.now() - 120 * 864e5); const mid = new Date(Date.now() - 45 * 864e5);
      const cz = (d) => `${d.getDate()}.${d.getMonth() + 1}.${d.getFullYear()}`;
      const csv = '﻿' + ['Typ;Doklad;VS;Datum;Splatnost;Text;Částka;Uhrazeno;Položky',
        `pohledávka;PZ-A;4812;${cz(old)};${cz(old)};Předpis záloh A;3200;3200;Fond oprav=1200|Správa=400|Teplo=1000|Voda=600`,
        `pohledávka;PZ-B;4812;${cz(mid)};${cz(mid)};Předpis záloh B;3200;1000;Fond oprav=1200|Správa=400|Teplo=1000|Voda=600`,
        `platba;BV-1;4812;${cz(mid)};;Záloha;4200;;`,
        `pohledávka;PZ-C;99999;${cz(mid)};;Cizí VS;500;0;`,
        `pohledávka;PZ-D;4812;31.2.${y};;Špatné datum;100;0;`].join('\r\n') + '\r\n';
      const cf = path.join(STORE, 'konto-tabulka.csv'); fs.writeFileSync(cf, csv);
      await admin.setInputFiles('#tabulka input[type=file]', cf); await admin.click('#tabulka button[type=submit]');
      const pv = await text(admin, '#tabulka');
      check(/pohledávek 3, plateb 1\. Přiřadí se k 1 jednotkám/.test(pv) && pv.includes('99999') && pv.includes('Řádků s chybou (neuloží se): 1') && pv.includes('řádek 6'), 'náhled tabulky: počty, neznámý VS, řádek s chybou: ' + pv.slice(0, 400));
      await shot(admin.locator('#tabulka'), 'tabulka-1-nahled.jpg', 800);
      await admin.click('#tabulka button:has-text("Uložit doklady")');
      check((await flash(admin)).includes('Uloženo dokladů: 4'), 'uloženo: ' + await flash(admin));
      step('Správce stáhl vzorovou tabulku, nahrál CSV se 3 pohledávkami, 1 platbou, neznámým VS 99999 a řádkem se špatným datem; náhled ukázal počty, neznámý VS a chybu na řádku 6 a po „Uložit doklady“ se uložily 4 doklady.');
      await admin.goto(T + '/admin/platby');
      await admin.click('a:has-text("Kniha pohledávek domu")');
      const hb = await text(admin, 'main');
      check(hb.includes(oUnit) && /2\s?200\s?Kč/.test(hb) && hb.includes('31–90 dnů') && hb.includes('Bez jednotky: 1'), 'kniha domu: jednotka s dluhem 2 200 Kč ve sloupci 31–90 dnů a doklad bez jednotky: ' + hb.slice(0, 400));
      await shot(admin.locator('main'), 'tabulka-2-dum.jpg', 1100);
      const dl = await admin.evaluate(async (u) => { const r = await fetch(u); return [r.headers.get('content-type'), await r.text()]; }, T + '/admin/platby/kniha?csv=1');
      check(/csv/.test(dl[0] || '') && dl[1].includes(oUnit) && dl[1].includes('2200'), 'kniha domu jde stáhnout jako CSV: ' + dl[1].slice(0, 200));
      step('Kniha pohledávek domu ukázala u jednotky 2 200 Kč po splatnosti ve sloupci 31–90 dnů a upozornila na 1 doklad bez jednotky; přehled šel stáhnout jako CSV.');
      await owner.goto(T + '/platby');
      await owner.click('a:has-text("Celá kniha pohledávek po letech")');
      const ob = await text(owner, 'main');
      check(ob.includes('Kniha pohledávek') && ob.includes('Předpis záloh B') && ob.includes('dnů po splatnosti') && ob.includes('Přijaté platby'), 'vlastník vidí svou knihu pohledávek: ' + ob.slice(0, 300));
      await shot(owner.locator('main'), 'tabulka-3-vlastnik.jpg', 1300);
      const otherId = sql(`SELECT id FROM units WHERE id NOT IN (SELECT unit_id FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.email = '${who.owner}') ORDER BY id LIMIT 1`);
      const foreign = await owner.goto(T + '/platby/kniha/' + otherId);
      check(foreign.status() === 404, 'cizí jednotku vlastník neotevře: ' + foreign.status());
      step('Vlastník z Platby a zálohy otevřel celou knihu pohledávek své jednotky (pohledávky se dny po splatnosti, přijaté platby); knihu cizí jednotky web neukázal (404).');
      run('DELETE FROM ledger_docs'); run('DELETE FROM unit_accounts'); run('INSERT INTO unit_accounts SELECT * FROM ua_zaloha'); run('DROP TABLE ua_zaloha');
    }

    // ---------- Kokpit výboru, zvonek a Rok výboru ----------
    begin('kokpit-vyboru', 'Revize na snímcích jsou smyšlené, vložené přímo do databáze (šest po termínu, dvě s termínem tento týden). Týdenní e-mail správcům a hlídání jednotlivých zdrojů tento běh nezkoušel – kokpit je jen zobrazuje. Že kokpit nic neodesílá, plyne z kódu a unit testů; běh ověřil, že se prohlížením nezměnily revize ani odložené a vyřízené položky v Co je potřeba.');
    {
      edition('premium');   // výchozí stav běhu: všechny funkce, ať se revize hlídají
      const day = (n) => new Date(Date.now() + n * 864e5).toLocaleDateString('sv-SE', { timeZone: 'Europe/Prague' });
      const revs = [['Výtah – odborná prohlídka', -12], ['Hromosvod', -20], ['Plynová kotelna', -9], ['Hasicí přístroje', -30], ['Elektroinstalace společných prostor', -15], ['Požární hydranty', -6], ['Komíny – kontrola spalinových cest', 3], ['Tlakové nádoby', 5]];
      for (const [title, n] of revs) run(`INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date, note) VALUES ('${title}', '', NULL, 12, '${day(n)}', 'overeni-kokpit')`);
      await admin.goto(T + '/admin');
      const state0 = sql('SELECT COUNT(*) FROM ap_state') + '|' + sql("SELECT group_concat(next_date) FROM maintenance WHERE note = 'overeni-kokpit'");
      const firstH2 = await admin.locator('main h2').first().textContent();
      const actY = (await admin.locator('main .dsh-actions').boundingBox()).y; const kokY = (await admin.locator('main section.kok').boundingBox()).y;
      check(await admin.locator('main .dsh-actions a:has-text("Nová aktualita")').count() === 1 && actY < kokY, 'rychlé akce jsou nahoře, nad Co čeká');
      check(await admin.locator('section.kok').count() === 1 && firstH2.trim() === 'Co čeká', 'Co čeká je na úvodu administrace: ' + firstH2);
      check(await admin.$('section.kok a.help-link[href$="/admin/napoveda/kokpit-vyboru"]') !== null, 'odkaz na nápovědu u Co čeká');
      const wait = await text(admin, '.kok-wait');
      const waitN = await admin.locator('.kok-wait .kok-list li').count();
      const allN = Number((/Vše v Co je potřeba \((\d+)\)/.exec(wait) || [])[1]);
      check(waitN === 5 && allN > 5 && wait.includes(`a dalších ${allN - 5}`), 'Co čeká: nejvýš pět položek, tlačítko Vše v Co je potřeba s počtem a „a dalších“: ' + waitN + ' · ' + wait.slice(0, 200));
      check(wait.includes('Po termínu') && (await admin.getAttribute('.kok-all a', 'href')).endsWith('/admin/autopilot'), 'nejnaléhavější první, tlačítko vede na Co je potřeba');
      check(await admin.locator('.kok-areas, details.kok-watch, .kok-rok, .onb-card, .dash-planned').count() === 0, 'na přehledu nejsou karty oblastí, Co web hlídá, Průvodce nastavením ani Zvažujeme');
      check(await admin.locator('.dsh-kpi:has-text("Revize")').count() === 0, 'revize jsou v Co čeká, ukazatel Revize se neopakuje');
      step('Úvod administrace začíná rychlými akcemi; pod nimi je Co čeká s pěti nejnaléhavějšími položkami (nejdřív po termínu) a tlačítkem „Vše v Co je potřeba“ s počtem všech a „a dalších …“. Ukazatel Revize se v číslech neopakuje, protože revize jsou v Co čeká.');
      await shot(admin.locator('main'), 'kokpit-1-prehled.jpg', 1100);
      // Telefon: číslo u Přehledu ve spodní liště a stránky oblasti pod šipkou u nadpisu (návody na ně odkazují).
      const bellN = (await admin.locator('.admin-bell-n').first().textContent().catch(() => '')).trim();
      const menuN = await admin.locator('.admin-menu li a .nav-count span:first-child').evaluateAll(l => l.map(e => [e.closest('a').getAttribute('href'), +e.textContent]));
      const ostatni = menuN.filter(([h]) => !h.endsWith('/admin/autopilot')).reduce((n, [, c]) => n + c, 0);
      check(ostatni > 0 && String(ostatni) === bellN && menuN.some(([h, c]) => h.endsWith('/admin/autopilot') && String(c) === bellN), 'čísla v menu dají dohromady číslo u Přehledu: ' + ostatni + ' / ' + bellN);
      check(await admin.evaluate(() => document.body.dataset.ceka) === bellN, 'číslo pro ikonu na ploše je stejné jako u Přehledu');
      const pcSize = admin.viewportSize(); await admin.setViewportSize({ width: 390, height: 844 });
      const dockN = (await admin.locator('.app-bar a:has-text("Přehled") .app-n span').first().textContent()).trim();
      check(bellN !== '' && dockN === bellN.replace(/\D/g, ''), 'číslo u Přehledu na telefonu odpovídá zvonku: ' + dockN + ' / ' + bellN);
      check(!(await admin.isVisible('.dsh-actions')) && await admin.isVisible('.app-plus'), 'na telefonu rychlé akce nahrazuje tlačítko +');
      await admin.click('.app-plus'); await admin.waitForTimeout(350);
      check(await admin.isVisible('#app-novy a:has-text("Nová aktualita")') && await admin.isVisible('#app-novy a:has-text("Přidat obyvatele")'), 'tlačítko + nabízí Novou aktualitu i Přidat obyvatele');
      await admin.goto(T + '/admin/jednotky'); check(!(await admin.isVisible('main input[type=search]')), 'na telefonu není na stránce žádné pole pro hledání');
      check(!(await admin.isVisible('.page-head a:has-text("Nová jednotka")')), 'na telefonu není v záhlaví druhé tlačítko pro přidání');
      await admin.click('.app-plus'); await admin.waitForTimeout(350); check((await admin.innerText('.app-here')).includes('Nová jednotka'), 'tlačítko + nabídne na stránce Jednotky jako první Novou jednotku');
      await admin.keyboard.press('Escape');
      await admin.click('.app-search'); check(await admin.evaluate(() => document.activeElement.matches('[data-app-find]')), 'lupa nahoře otevře hledání a kurzor je v poli');
      await admin.keyboard.type('revize'); await admin.waitForTimeout(150);
      check(await admin.locator('[data-app-hits] a[href$="/admin/revize"]').isVisible(), 'lupa při psaní nabídne stránku Revize');
      await Promise.all([admin.waitForNavigation(), admin.keyboard.press('Enter')]); check(/hledat\?q=revize/.test(admin.url()) && await admin.isVisible('.search-count'), 'hledání lupou prohledá celý web');
      await admin.goto(T + '/admin/dokumenty'); await admin.click('.chips-pick'); await admin.waitForTimeout(350);
      await Promise.all([admin.waitForNavigation(), admin.click('.app-sheet:popover-open a:has-text("Pozvánky")')]);
      check(/kategorie=pozvanky/.test(admin.url()) && (await admin.innerText('.chips-pick strong')).includes('Pozvánky') && !(await admin.isVisible('.chips-many')), 'na telefonu se kategorie dokumentů vybírá v jednom řádku');
      for (const [from, to] of [['/admin/autopilot', '/admin/autopilot/rok'], ['/admin/predplatne', '/admin/kredit'], ['/admin/zavady', '/admin/zadosti'], ['/admin/revize', '/admin/cinnosti'], ['/admin/platby', '/admin/banka']]) {
        await admin.goto(T + from); await admin.click('.app-pick'); await admin.waitForTimeout(350);
        const link = admin.locator(`#app-oblast a[href$="${to}"]`);
        check(await link.isVisible(), `na telefonu šipka u nadpisu ${from} nabídne ${to}`); await link.click(); await admin.waitForURL('**' + to);
      }
      await admin.setViewportSize(pcSize); await admin.goto(T + '/admin');
      step('Na telefonu je počet naléhavých věcí číslem u položky Přehled ve spodní liště a další stránky oblasti (Rok výboru, Kredit služeb, Žádosti obyvatel, Práce dodavatelů, Bankovní účty) otevře šipka u nadpisu.');
      // Co je potřeba: záložky, Co web hlídá za Vás
      await admin.click('.kok-all a');
      check(admin.url().endsWith('/admin/autopilot'), 'tlačítko otevřelo Co je potřeba: ' + admin.url());
      const tabs = (await admin.locator('.admin-tabs a').allTextContents()).map(bezCisla);
      check(tabs.join('|') === 'Co je potřeba|Rok výboru|Statistiky správy', 'záložky Co je potřeba, Rok výboru, Statistiky správy: ' + tabs.join('|'));
      check(await admin.locator('details.kok-watch[open]').count() === 0, 'Co web hlídá za Vás je zavřené');
      await admin.click('details.kok-watch > summary');
      const watch = await text(admin, 'details.kok-watch');
      const watchStates = await admin.locator('.kok-watch-list li small').allTextContents();
      check(await admin.locator('details.kok-watch[open]').count() === 1 && watchStates.length >= 12 && watch.includes('Revize a kontroly') && watch.includes('termíny do 30 dní a po termínu'), 'Co web hlídá za Vás se rozbalí a vypíše, co web hlídá: ' + watchStates.length);
      check(await admin.locator('.kok-watch-list .light-done').count() + await admin.locator('.kok-watch-list .light-skip').count() === watchStates.length && watch.includes('Web sám nic neodesílá vlastníkům ani dodavatelům, neplatí a nerozhoduje'), 'každý řádek má stav (hlídá / nehlídá) a pod seznamem je zásada, že web sám nic neodesílá');
      check((await text(admin)).includes('Nastavení upozornění'), 'pod seznamem je Nastavení upozornění');
      step('Tlačítko otevřelo Co je potřeba se záložkami Co je potřeba, Rok výboru a Statistiky správy. Řádek Co web hlídá za Vás se klepnutím rozbalil: u každé věci je stav a u hlídaných popis, co přesně web sleduje.');

      // Zvonek v horní liště
      await admin.goto(T + '/admin');
      const badge = Number(await admin.textContent('details.admin-bell .admin-bell-n'));
      check(badge >= 8 && await admin.locator('details.admin-bell .admin-bell-n.is-late').count() === 1, 'zvonek ukazuje počet naléhavých věcí, červeně když je něco po termínu: ' + badge);
      await admin.click('details.admin-bell > summary');
      check(await admin.locator('.admin-bell-panel').isVisible() && (await text(admin, '.admin-bell-panel')).includes('Čeká na výbor'), 'zvonek se otevře');
      const bellItems = await admin.locator('.admin-bell-panel li').allTextContents();
      const bellAll = (await text(admin, '.admin-bell-all')).trim();
      check(bellItems.length === 5 && bellItems.every((x) => /Po termínu|Tento týden/.test(x)), 've zvonku je nejvýš pět položek se stavem: ' + bellItems.length);
      check(new RegExp(`^A dalších ${badge - 5} – Vše, co je potřeba \\(\\d+\\)$`).test(bellAll) && (await admin.getAttribute('.admin-bell-all a', 'href')).endsWith('/admin/autopilot'), 'odkaz na Co je potřeba s počtem dalších: ' + bellAll);
      await shot(admin.locator('.admin-bell-panel'), 'kokpit-2-zvonek.jpg');
      await admin.keyboard.press('Escape');
      check(await admin.locator('details.admin-bell[open]').count() === 0, 'Esc zvonek zavře');
      step(`Zvonek v horní liště ukázal ${badge} naléhavých věcí; po klepnutí vypsal pět položek a odkaz „A dalších ${badge - 5} – Vše, co je potřeba“ na stránku Co je potřeba; klávesa Esc rámeček zavřela.`);

      // Rok výboru na časové ose
      await admin.goto(T + '/admin/autopilot');
      await admin.click('.admin-tabs a:has-text("Rok výboru")');
      check(admin.url().endsWith('/admin/autopilot/rok'), 'záložka Rok výboru otevře osu: ' + admin.url());
      check((await admin.locator('.admin-tabs a[aria-current]').innerText()).trim() === 'Rok výboru' && (await admin.locator('.admin-crumbs').innerText()).replace(/\s+/g, ' ').includes('Přehled › Co je potřeba'), 'aktivní záložka Rok výboru, drobečky Přehled › Co je potřeba');
      check(await admin.locator('details.admin-bell').count() === 1, 'zvonek je i na dalších stránkách administrace');
      const late = day(-12);   // rok, do kterého patří revize výtahu (začátkem ledna je to loňský rok)
      await admin.goto(T + '/admin/autopilot/rok?rok=' + late.slice(0, 4));
      check(await admin.$('main .page-head a.help-link[href$="/admin/napoveda/kokpit-vyboru"]') !== null, 'odkaz na nápovědu u Roku výboru');
      const dots = await admin.locator('svg.rok-osa circle.rok-dot').count();
      const rows = await admin.locator('.rok-items li').count();
      check(await admin.locator('svg.rok-osa .rok-osa-line').count() === 1 && await admin.locator('svg.rok-osa text.rok-osa-m').count() === 12 && dots > 0 && dots === rows, 'osa s 12 měsíci a tečkou za každou položku seznamu: ' + dots + ' / ' + rows);
      check(await admin.locator('section.rok-month').count() === 12, 'seznam po měsících');
      const legend = await text(admin, '.rok-legend');
      check(['Po termínu', 'Plánováno', 'Hotovo', 'Nehlídá se'].every((l) => legend.includes(l)), 'legenda stavů: ' + legend);
      const lift = admin.locator('.rok-items li', { hasText: 'Výtah – odborná prohlídka' });
      check(await lift.count() === 1 && (await lift.textContent()).includes('Po termínu') && await lift.locator('.light-must').count() === 1, 'revize po termínu je v seznamu červeně jako Po termínu');
      await shot(admin.locator('main'), 'kokpit-3-rok.jpg', 1100);
      const liftId = await lift.getAttribute('id');
      const dotTitle = await admin.textContent(`svg.rok-osa a[href="#${liftId}"] title`);
      check(dotTitle.includes('Výtah – odborná prohlídka') && dotTitle.includes('Po termínu'), 'tečka nese datum, název a stav: ' + dotTitle);
      await admin.click(`svg.rok-osa a[href="#${liftId}"]`);
      check(admin.url().endsWith('#' + liftId), 'klepnutí na tečku přeskočí na položku v seznamu: ' + admin.url());
      step('Záložka Rok výboru na stránce Co je potřeba otevřela osu roku: tečka za každou položku, legenda stavů Po termínu, Plánováno, Hotovo a Nehlídá se a pod osou seznam po měsících. Klepnutí na tečku revize po termínu přeskočilo na tuto položku v seznamu.');
      check(sql('SELECT COUNT(*) FROM ap_state') + '|' + sql("SELECT group_concat(next_date) FROM maintenance WHERE note = 'overeni-kokpit'") === state0, 'prohlížení přehledu, Co je potřeba, zvonku a osy nic nezměnilo');
      step('Prohlížením přehledu, Co je potřeba, zvonku a osy se revize ani stav položek v Co je potřeba nezměnily.');
      run("DELETE FROM maintenance WHERE note = 'overeni-kokpit'");
    }

    // ---------- API a MCP: klíč a převod obsahu ----------
    begin('api-a-mcp', 'Připojení v konkrétních AI asistentech (Claude, ChatGPT, Copilot) jsme neověřovali – cizí aplikace a jejich nastavení se mění; běh se chová jako asistent: posílá stejné požadavky (MCP a OAuth 2.1 přes HTTP) a souhlas správce dává ve skutečném prohlížeči.');
    {
      const call = (method, url, body, type, key) => new Promise((resolve, reject) => {
        const u = new URL(url);
        const req = http.request({ host: '127.0.0.1', port: PORT, path: u.pathname + u.search, method, headers: { Host: u.host, 'X-Forwarded-Proto': 'https', 'Content-Type': type, 'Content-Length': Buffer.byteLength(body), Authorization: 'Bearer ' + key } }, (res) => {
          let d = ''; res.on('data', (c) => { d += c; }); res.on('end', () => resolve({ status: res.statusCode, body: d }));
        });
        req.on('error', reject); req.end(body);
      });
      // Odkazy na související návody: v administraci i na veřejné adrese (účetní bez přihlášení).
      for (const [pg, base] of [[admin, T + '/admin/napoveda/api-a-mcp'], [s, T + '/napoveda/api-a-mcp']]) {
        await pg.goto(base);
        await pg.click('.help-body a:has-text("Konto bytu z POHODY")');
        check((await text(pg, 'h1')).includes('Konto bytu z POHODY'), 'odkaz na návod POHODA z ' + base + ': ' + pg.url());
      }
      step('Odkaz „Konto bytu z POHODY“ v návodu otevřel návod k POHODĚ – v administraci i na veřejné adrese bez přihlášení.');
      await admin.goto(T + '/admin/api');
      await admin.fill('#novy [name=name]', 'Převod starého webu');
      const ways = await text(admin, '.api-ways');
      check(ways.includes('MCP – pro AI asistenta') && ways.includes('API – pro dodavatele a programy') && (await admin.inputValue('#mcp .join-url')).endsWith('/mcp') && (await admin.inputValue('#api .join-url')).endsWith('/api/v1'), 'MCP a API jsou nahoře odděleně, každé se svou adresou: ' + ways.slice(0, 200));
      await shot(admin.locator('.api-ways'), 'api-0-prehled.jpg', 520);
      step('Stránka API a napojení ukazuje nahoře dvě oddělené části: MCP s adresou pro AI asistenta a API s adresou pro dodavatele.');
      for (const sc of ['documents:write', 'events:write', 'contacts:write', 'posts:write']) await admin.check(`#novy input[value="${sc}"]`);
      await admin.click('#novy button[type=submit]');
      const key = await admin.inputValue('.api-new input');
      check(/^swk_[a-f0-9]{40}$/.test(key) && (await flash(admin)).includes('Zkopírujte si ho hned'), 'klíč vytvořen a ukázán jednou');
      await shot(admin.locator('main'), 'api-1-klic.jpg', 650);
      step('Správce v API a napojení vytvořil klíč „Převod starého webu“ s oprávněními documents:write, events:write, contacts:write a posts:write; klíč swk_… se ukázal jednou.');
      const r1 = await call('PUT', T + '/api/v1/events', JSON.stringify([{ ext_id: 'old-ev-1', title: 'Jarní úklid sklepů (převod)', date: `${new Date().getFullYear() + 1}-04-18`, time: '09:00', place: 'Sklepy' }]), 'application/json', key);
      const r1b = await call('PUT', T + '/api/v1/events', JSON.stringify([{ ext_id: 'old-ev-1', title: 'Jarní úklid sklepů (převod)', date: `${new Date().getFullYear() + 1}-04-18`, time: '10:00', place: 'Sklepy' }]), 'application/json', key);
      check(r1.status === 200 && JSON.parse(r1.body).created === 1 && JSON.parse(r1b.body).updated === 1 && sql("SELECT COUNT(*) FROM events WHERE title = 'Jarní úklid sklepů (převod)'") === '1', 'termín: vytvořen a podruhé jen upraven: ' + r1.body + r1b.body);
      const pdf = Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n').toString('base64');
      const m0 = mailLen();
      const r2 = await call('POST', T + '/api/v1/documents', JSON.stringify({ ext_id: 'old-doc-1', filename: 'domovni-rad.pdf', content_base64: pdf, title: 'Domovní řád (převod)', category: 'zakladni', date: '2018-03-01', visibility: 'public' }), 'application/json', key);
      const r3 = await call('PUT', T + '/api/v1/posts', JSON.stringify([{ ext_id: 'old-post-1', title: 'Výměna vodoměrů (převod)', body: 'Proběhla výměna vodoměrů.', published_at: '2019-05-02' }]), 'application/json', key);
      check(r2.status === 201 && r3.status === 200 && JSON.parse(r3.body).created === 1 && mailLen() === m0, 'dokument a starší aktualita uloženy, nikomu nic neodešlo: ' + r2.body + r3.body);
      await owner.goto(T + '/dokumenty');
      check((await text(owner)).includes('Domovní řád (převod)') && sql("SELECT visibility FROM documents WHERE title = 'Domovní řád (převod)'") === 'residents', 'obyvatel vidí převedený dokument; i když asistent poslal „public“, je jen pro přihlášené');
      step('Přes REST API se převedl termín (opakované odeslání se stejným ext_id ho jen upravilo), dokument „Domovní řád“ (asistent ho poslal jako veřejný, web ho uložil jen pro přihlášené) a starší aktualita s původním datem; obyvatelům nepřišel žádný e-mail.');
      const mcp = (m) => call('POST', T + '/mcp', JSON.stringify(m), 'application/json', key).then((r) => JSON.parse(r.body));
      const init = await mcp({ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'overeni', version: '1' } } });
      const tl = (await mcp({ jsonrpc: '2.0', id: 2, method: 'tools/list' })).result.tools.map((t) => t.name);
      const rc = await mcp({ jsonrpc: '2.0', id: 3, method: 'tools/call', params: { name: 'import_contacts', arguments: { contacts: [{ ext_id: 'old-c-1', group: 'havarie', role: 'Výtahy', name: 'Výtahy Servis (převod)', phone: '+420 777 123 456' }] } } });
      check(init.result.serverInfo.name === 'spolecnyweb-dum' && tl.includes('import_contacts') && tl.includes('upload_document') && !tl.includes('import_people') && !rc.result.isError, 'MCP: initialize, nástroje podle oprávnění, převod kontaktu: ' + tl.join(','));
      await owner.goto(T + '/kontakty');
      check((await text(owner)).includes('Výtahy Servis (převod)'), 'kontakt z MCP je na webu');
      step('AI asistent přes MCP (initialize, tools/list) viděl jen nástroje podle oprávnění klíče (bez účtů obyvatel) a nástrojem import_contacts převedl havarijní kontakt, který se ukázal v Kontaktech.');
      await admin.goto(T + '/admin/api');
      check((await text(admin)).includes('termíny: nových 1') && (await text(admin)).includes('mcp: import_contacts'), 'volání jsou v Posledních voláních');
      await admin.evaluate(() => { const h = [...document.querySelectorAll('h2')].find((x) => x.textContent.includes('Poslední volání')); if (h) window.scrollTo(0, h.getBoundingClientRect().top + window.scrollY - 80); });
      await shot(admin.locator('section.card:has(h2:has-text("Poslední volání"))'), 'api-2-volani.jpg', 700);
      await admin.locator('tr:has-text("Převod starého webu") button:has-text("Zrušit")').click();
      const r4 = await call('PUT', T + '/api/v1/events', '[]', 'application/json', key);
      check(r4.status === 401, 'zrušený klíč přestal platit: ' + r4.status);
      step('Volání jsou vidět v části Poslední volání; po kliknutí na Zrušit klíč přestal okamžitě platit (401).');
      // ----- Připojení AI asistenta přihlášením (OAuth 2.1): běh se chová jako aplikace, správce povoluje v prohlížeči -----
      const raw = (method, url, headers = {}, body = '') => new Promise((resolve, reject) => {
        const u = new URL(url);
        const req = http.request({ host: '127.0.0.1', port: PORT, path: u.pathname + u.search, method, headers: { Host: u.host, 'X-Forwarded-Proto': 'https', 'Content-Length': Buffer.byteLength(body), ...headers } }, (res) => {
          let d = ''; res.on('data', (c) => { d += c; }); res.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body: d }));
        });
        req.on('error', reject); req.end(body);
      });
      const u0 = await raw('POST', T + '/mcp', { 'Content-Type': 'application/json' }, '{"jsonrpc":"2.0","id":1,"method":"initialize"}');
      const rmUrl = (/resource_metadata="([^"]+)"/.exec(u0.headers['www-authenticate'] || '') || [])[1] || '';
      check(u0.status === 401 && rmUrl === T + '/.well-known/oauth-protected-resource', 'MCP bez přihlášení: 401 a odkaz na metadata: ' + u0.status + ' ' + u0.headers['www-authenticate']);
      const rm = JSON.parse((await raw('GET', rmUrl)).body);
      const asMeta = JSON.parse((await raw('GET', rm.authorization_servers[0] + '/.well-known/oauth-authorization-server')).body);
      check(rm.resource === T + '/mcp' && asMeta.issuer === T && asMeta.code_challenge_methods_supported.join() === 'S256' && asMeta.registration_endpoint === T + '/oauth/register', 'metadata: ' + JSON.stringify(rm) + JSON.stringify(asMeta).slice(0, 300));
      const pre = await raw('OPTIONS', T + '/mcp', { Origin: 'https://claude.ai', 'Access-Control-Request-Method': 'POST', 'Access-Control-Request-Headers': 'authorization, content-type, mcp-protocol-version' });
      check(pre.status === 204 && pre.headers['access-control-allow-origin'] === '*' && /authorization/i.test(pre.headers['access-control-allow-headers'] || ''), 'CORS preflight: ' + pre.status + ' ' + JSON.stringify(pre.headers));
      const redirectUri = 'https://claude.ai/api/mcp/auth_callback';
      const reg = await raw('POST', asMeta.registration_endpoint, { 'Content-Type': 'application/json' }, JSON.stringify({ client_name: 'Claude', redirect_uris: [redirectUri], token_endpoint_auth_method: 'none', grant_types: ['authorization_code', 'refresh_token'] }));
      const client = JSON.parse(reg.body);
      check(reg.status === 201 && /^swc_[a-f0-9]{32}$/.test(client.client_id), 'registrace aplikace: ' + reg.status + ' ' + reg.body);
      const verifier = crypto.randomBytes(40).toString('base64url');
      const challenge = crypto.createHash('sha256').update(verifier).digest('base64url');
      const authUrl = asMeta.authorization_endpoint + '?' + new URLSearchParams({ response_type: 'code', client_id: client.client_id, redirect_uri: redirectUri, code_challenge: challenge, code_challenge_method: 'S256', state: 'stav-overeni', scope: asMeta.scopes_supported.join(' '), resource: rm.resource });
      // Správce ještě není přihlášený (nové okno prohlížeče): web ho nejdřív pošle na přihlášení a pak zpět k souhlasu.
      const octx = await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, locale: 'cs-CZ' });
      await octx.route('https://claude.ai/**', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: '<title>zpět v aplikaci</title>' }));
      const op = await octx.newPage(); op.setDefaultTimeout(10000);
      await op.goto(authUrl);
      check(op.url().startsWith(T + '/prihlaseni'), 'nepřihlášený správce je poslán na přihlášení: ' + op.url());
      await op.fill('[name=email]', who.admin); await op.fill('[name=password]', who.password); await op.click('main form:has([name=password]) button[type=submit]');
      await op.waitForURL(/\/oauth\/authorize\/swq_[a-f0-9]{40}$/);
      const ct = await text(op);
      const writeChecked = await op.locator('input[name="scopes[]"][value$=":write"]:checked').count();
      const readUnchecked = await op.locator('input[name="scopes[]"][value$=":read"]:not(:checked)').count();
      check(ct.includes('Připojit aplikaci k webu domu?') && ct.includes('Claude') && ct.includes('claude.ai (Claude)') && !ct.includes('Tuto aplikaci neznáme') && writeChecked === 0 && readUnchecked === 0, 'obrazovka souhlasu: čtení předvybrané, zápis ne: ' + writeChecked + '/' + readUnchecked + ' ' + ct.slice(0, 300));
      await shot(op.locator('main'), 'api-3-souhlas.jpg', 900);
      step('Asistent dostal jen adresu MCP serveru domu. Web mu řekl, kde se přihlásit; asistent se zaregistroval a otevřel správci stránku webu domu. Nepřihlášený správce se nejdřív přihlásil a pak viděl obrazovku „Připojit aplikaci k webu domu?“ – čtení předvybrané, zápis nezaškrtnutý.');
      await Promise.all([op.waitForURL(/^https:\/\/claude\.ai\/api\/mcp\/auth_callback\?/), op.click('button[value=allow]')]);
      const back = new URL(op.url());
      const code = back.searchParams.get('code') || '';
      check(/^swo_[a-f0-9]{40}$/.test(code) && back.searchParams.get('state') === 'stav-overeni' && back.searchParams.get('iss') === T, 'návrat do aplikace s kódem a stavem: ' + op.url());
      const form = (o) => new URLSearchParams(o).toString();
      const badTok = await raw('POST', asMeta.token_endpoint, { 'Content-Type': 'application/x-www-form-urlencoded' }, form({ grant_type: 'authorization_code', code, client_id: client.client_id, redirect_uri: redirectUri, code_verifier: 'a'.repeat(43) }));
      check(badTok.status === 400 && JSON.parse(badTok.body).error === 'invalid_grant', 'bez správného PKCE kód neplatí: ' + badTok.body);
      // Špatný pokus kód spotřeboval – správce povolí znovu (už je přihlášený, jde rovnou na souhlas).
      await op.goto(authUrl); await op.waitForURL(/\/oauth\/authorize\/swq_/);
      await Promise.all([op.waitForURL(/^https:\/\/claude\.ai\/api\/mcp\/auth_callback\?/), op.click('button[value=allow]')]);
      const code2 = new URL(op.url()).searchParams.get('code');
      const tokRes = await raw('POST', asMeta.token_endpoint, { 'Content-Type': 'application/x-www-form-urlencoded' }, form({ grant_type: 'authorization_code', code: code2, client_id: client.client_id, redirect_uri: redirectUri, code_verifier: verifier }));
      const tok = JSON.parse(tokRes.body);
      check(tokRes.status === 200 && /^swa_[a-f0-9]{40}$/.test(tok.access_token) && /^swr_[a-f0-9]{40}$/.test(tok.refresh_token) && tok.token_type === 'Bearer' && !/write/.test(tok.scope) && tok.scope.includes('content:read'), 'tokeny jen s povolenými (čtecími) oprávněními: ' + tokRes.body.replace(/sw[ar]_[a-f0-9]{40}/g, 'sw…'));
      const omcp = (m, t = tok.access_token) => raw('POST', T + '/mcp', { 'Content-Type': 'application/json', Authorization: 'Bearer ' + t, 'MCP-Protocol-Version': '2025-11-25' }, JSON.stringify(m)).then((r) => JSON.parse(r.body));
      const oi = await omcp({ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-11-25', capabilities: {}, clientInfo: { name: 'overeni', version: '1' } } });
      const otools = (await omcp({ jsonrpc: '2.0', id: 2, method: 'tools/list' })).result.tools;
      const onames = otools.map((t) => t.name);
      check(oi.result.protocolVersion === '2025-11-25' && oi.result.capabilities.resources && oi.result.capabilities.prompts && onames.includes('list_documents') && onames.includes('list_maintenance') && !onames.includes('create_post') && !onames.includes('import_people')
        && otools.every((t) => t.annotations && t.annotations.readOnlyHint === true), 'MCP s tokenem: verze 2025-11-25, jen čtecí nástroje s popisky: ' + onames.join(','));
      const odocs = await omcp({ jsonrpc: '2.0', id: 3, method: 'tools/call', params: { name: 'list_documents', arguments: {} } });
      const oprompts = (await omcp({ jsonrpc: '2.0', id: 4, method: 'prompts/list' })).result.prompts.map((x) => x.name);
      const ores = (await omcp({ jsonrpc: '2.0', id: 5, method: 'resources/list' })).result.resources;
      const unitDocs = Number(sql('SELECT COUNT(*) FROM documents WHERE unit_id IS NOT NULL'));
      check(Array.isArray(odocs.result.structuredContent.items) && odocs.result.structuredContent.items.length === Number(sql('SELECT COUNT(*) FROM documents WHERE unit_id IS NULL')) && ores.length === odocs.result.structuredContent.items.length
        && oprompts.includes('co-hlidat') && oprompts.includes('co-rikaji-dokumenty') && !oprompts.includes('oznameni-obyvatelum'), 'dokumenty domu strukturovaně (bez ' + unitDocs + ' dokumentů jednotek), zdroje a zadání podle oprávnění: ' + oprompts.join(','));
      const noWrite = await omcp({ jsonrpc: '2.0', id: 6, method: 'tools/call', params: { name: 'create_post', arguments: { title: 'x', body: 'y' } } });
      check(noWrite.result.isError === true, 'zápis, který správce nepovolil, neprojde');
      step('Po kliknutí na „Povolit připojení“ se správce vrátil do aplikace a ta získala přístup jen ke čtení: vidí nástroje pro čtení (závady, termíny, dokumenty domu, revize, úkoly…), dokumenty domu jako zdroje a hotová zadání; zveřejnit aktualitu nemůže.');
      const ru = await raw('GET', T + '/api/v1/units?limit=2', { Authorization: 'Bearer ' + tok.access_token });
      const ruj = JSON.parse(ru.body);
      const ru304 = await raw('GET', T + '/api/v1/units?limit=2', { Authorization: 'Bearer ' + tok.access_token, 'If-None-Match': ru.headers.etag });
      const rdeny = await raw('POST', T + '/api/v1/posts', { Authorization: 'Bearer ' + tok.access_token, 'Content-Type': 'application/json' }, '{"title":"x","body":"y"}');
      check(ru.status === 200 && ruj.units.length === 2 && ruj.total > 2 && ruj.limit === 2 && /^"[a-f0-9]{32}"$/.test(ru.headers.etag || '') && ru.headers['ratelimit-limit'] === '120' && !!ru.headers['x-request-id'] && ru304.status === 304 && ru304.body === ''
        && rdeny.status === 403 && JSON.parse(rdeny.body).code === 'forbidden', 'REST s tokenem: stránkování, ETag/304, limit, kód chyby: ' + ru.status + ' ' + JSON.stringify(ru.headers) + ' ' + ru304.status + ' ' + rdeny.body);
      const ref = await raw('POST', asMeta.token_endpoint, { 'Content-Type': 'application/x-www-form-urlencoded' }, form({ grant_type: 'refresh_token', refresh_token: tok.refresh_token, client_id: client.client_id }));
      const tok2 = JSON.parse(ref.body);
      const oldTok = await raw('POST', T + '/mcp', { 'Content-Type': 'application/json', Authorization: 'Bearer ' + tok.access_token }, '{"jsonrpc":"2.0","id":1,"method":"ping"}');
      check(ref.status === 200 && tok2.refresh_token !== tok.refresh_token && oldTok.status === 401 && (await omcp({ jsonrpc: '2.0', id: 1, method: 'ping' }, tok2.access_token)).result !== undefined, 'obnova tokenu: nový platí, starý ne: ' + ref.status + ' ' + oldTok.status);
      await admin.goto(T + '/admin/api');
      const at = await text(admin, '#asistent');
      check(at.includes('Připojené aplikace') && at.includes('Claude') && at.includes('content:read') && (await text(admin)).includes('mcp: list_documents'), 'připojená aplikace a její volání jsou v administraci: ' + at.slice(0, 300));
      await shot(admin.locator('#asistent'), 'api-4-pripojene.jpg', 700);
      await admin.locator('#asistent tr:has-text("Claude") button:has-text("Odpojit")').click();
      const offTok = await raw('POST', T + '/mcp', { 'Content-Type': 'application/json', Authorization: 'Bearer ' + tok2.access_token }, '{"jsonrpc":"2.0","id":1,"method":"ping"}');
      const offRef = await raw('POST', asMeta.token_endpoint, { 'Content-Type': 'application/x-www-form-urlencoded' }, form({ grant_type: 'refresh_token', refresh_token: tok2.refresh_token, client_id: client.client_id }));
      check((await flash(admin)).includes('Aplikace je odpojená') && offTok.status === 401 && offRef.status === 400, 'po odpojení aplikace nemá přístup a neobnoví ho: ' + offTok.status + ' ' + offRef.status);
      step('V administraci → API a napojení je aplikace vidět mezi připojenými (kdo ji povolil, co smí, kdy byla naposledy použita) a její volání v Posledních voláních. Po kliknutí na „Odpojit“ přestala mít přístup okamžitě.');
      // Neznámá aplikace: varování; obyvatel (není správce) připojit nemůže; odmítnutí se vrátí jako access_denied.
      const reg2 = JSON.parse((await raw('POST', asMeta.registration_endpoint, { 'Content-Type': 'application/json' }, JSON.stringify({ client_name: 'Claude', redirect_uris: ['https://neznama-aplikace.example/cb'] }))).body);
      const authUrl2 = asMeta.authorization_endpoint + '?' + new URLSearchParams({ response_type: 'code', client_id: reg2.client_id, redirect_uri: 'https://neznama-aplikace.example/cb', code_challenge: challenge, code_challenge_method: 'S256', state: 's2' });
      await octx.route('https://neznama-aplikace.example/**', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: 'x' }));
      await op.goto(authUrl2); await op.waitForURL(/\/oauth\/authorize\/swq_/);
      const wt = await text(op);
      check(wt.includes('Tuto aplikaci neznáme') && wt.includes('neznama-aplikace.example'), 'neznámá návratová adresa: varování s adresou: ' + wt.slice(0, 300));
      const pendingUrl = op.url();
      await owner.goto(pendingUrl);
      const ownerOffer = await owner.locator('input[name="scopes[]"]').evaluateAll((els) => els.map((e) => e.value));
      check((await text(owner)).includes('Připojit aplikaci k údajům o Vašem bytě?') && ownerOffer.join() === 'me:read', 'obyvatel může povolit jen údaje o svém bytě, oprávnění domu se mu nenabízejí: ' + ownerOffer.join());
      await Promise.all([op.waitForURL(/^https:\/\/neznama-aplikace\.example\/cb\?/), op.click('button[value=deny]')]);
      check(new URL(op.url()).searchParams.get('error') === 'access_denied' && new URL(op.url()).searchParams.get('state') === 's2', 'odmítnutí: ' + op.url());
      await op.goto(pendingUrl);
      check((await text(op)).includes('vypršela nebo už byla vyřízena'), 'vyřízenou žádost nejde použít znovu');
      const evil = await raw('GET', asMeta.authorization_endpoint + '?' + new URLSearchParams({ response_type: 'code', client_id: client.client_id, redirect_uri: 'https://utocnik.example/cb', code_challenge: challenge, code_challenge_method: 'S256' }));
      check(evil.status === 400 && !evil.headers.location, 'cizí návratová adresa: žádné přesměrování: ' + evil.status);
      step('Aplikaci s neznámou návratovou adresou web ukáže s varováním a adresou, kam by se přístup předal. Obyvateli, který není správce, web nabídne jen přístup k údajům o jeho vlastním bytě – oprávnění domu povolit nemůže; odmítnutou nebo vyřízenou žádost nejde použít znovu.');
      // ----- Osobní přístup obyvatele: asistent čte jen údaje o jeho jednotkách -----
      await owner.context().route('https://claude.ai/**', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: '<title>zpět v aplikaci</title>' }));
      await owner.goto(T + '/muj-byt');
      const mbAddr = await owner.inputValue('#asistent .join-url');
      check(mbAddr === T + '/mcp' && (await text(owner, '#asistent')).includes('Zeptejte se AI asistenta'), 'Můj byt nabízí adresu pro AI asistenta: ' + mbAddr);
      // Tlačítko Zkopírovat adresu opravdu kopíruje – na stránce Můj byt i přímo v návodu (tam bylo dřív jen na snímku).
      for (const [pg, url, sel] of [[owner, T + '/muj-byt', '#asistent'], [admin, T + '/admin/napoveda/api-a-mcp', '.help-copy >> nth=0'], [admin, T + '/admin/napoveda/api-a-mcp', '.help-copy >> nth=1']]) {
        await pg.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: T });
        await pg.goto(url); await pg.evaluate(() => { document.querySelectorAll('details').forEach((d) => { d.open = true; }); return navigator.clipboard.writeText('nic'); });
        await pg.locator(sel).locator('button[data-copy]').click();
        await pg.waitForFunction(() => [...document.querySelectorAll('button[data-copy]')].some((x) => x.textContent === 'Zkopírováno'));
        const got = await pg.evaluate(() => navigator.clipboard.readText());
        check(got === T + '/mcp', 'tlačítko Zkopírovat adresu ' + url + ' ' + sel + ': ' + got);
      }
      step('Tlačítko „Zkopírovat adresu“ na stránce Můj byt i přímo v návodu zkopírovalo adresu domu končící /mcp.');
      const authUrl3 = asMeta.authorization_endpoint + '?' + new URLSearchParams({ response_type: 'code', client_id: client.client_id, redirect_uri: redirectUri, code_challenge: challenge, code_challenge_method: 'S256', state: 's3', scope: asMeta.scopes_supported.join(' '), resource: rm.resource });
      await owner.goto(authUrl3); await owner.waitForURL(/\/oauth\/authorize\/swq_/);
      const pScopes = await owner.locator('input[name="scopes[]"]').evaluateAll((els) => els.map((e) => e.value + (e.checked ? '' : '!')));
      check((await text(owner)).includes('Připojit aplikaci k údajům o Vašem bytě?') && pScopes.join() === 'me:read', 'souhlas obyvatele: jediné, předvybrané oprávnění me:read, i když aplikace žádala o všechna: ' + pScopes.join());
      await shot(owner.locator('main'), 'api-5-osobni-souhlas.jpg', 900);
      await Promise.all([owner.waitForURL(/^https:\/\/claude\.ai\/api\/mcp\/auth_callback\?/), owner.click('button[value=allow]')]);
      const tok3 = JSON.parse((await raw('POST', asMeta.token_endpoint, { 'Content-Type': 'application/x-www-form-urlencoded' }, form({ grant_type: 'authorization_code', code: new URL(owner.url()).searchParams.get('code'), client_id: client.client_id, redirect_uri: redirectUri, code_verifier: verifier }))).body);
      const ptools = (await omcp({ jsonrpc: '2.0', id: 1, method: 'tools/list' }, tok3.access_token)).result.tools.map((t) => t.name);
      const home = await omcp({ jsonrpc: '2.0', id: 2, method: 'tools/call', params: { name: 'my_home', arguments: {} } }, tok3.access_token);
      const myUnits = Number(sql(`SELECT COUNT(*) FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.email = '${who.owner}'`));
      const pUnits = await raw('GET', T + '/api/v1/units', { Authorization: 'Bearer ' + tok3.access_token });
      const pMe = JSON.parse((await raw('GET', T + '/api/v1/me', { Authorization: 'Bearer ' + tok3.access_token })).body);
      check(tok3.scope === 'me:read' && ptools.join() === 'my_home' && myUnits > 0 && home.result.structuredContent.units.length === myUnits && pMe.units.length === myUnits && pUnits.status === 403 && !JSON.stringify(home).includes(who.owner),
        'osobní přístup: jediný nástroj my_home, jen jednotky obyvatele (' + myUnits + '), jednotky domu 403: ' + ptools.join() + ' ' + pUnits.status + ' ' + JSON.stringify(pMe).slice(0, 300));
      step('Obyvatel na stránce Můj byt zkopíroval adresu pro AI asistenta. Asistent ho poslal na web domu a ten mu ukázal stránku „Připojit aplikaci k údajům o Vašem bytě?“ s jediným oprávněním. Po povolení asistent přečetl jen jeho jednotky (záloha, stav plateb, odečty, vyúčtování); seznam jednotek domu mu web odmítl.');
      await owner.goto(T + '/muj-byt#asistent');
      check((await text(owner, '#asistent')).includes('Claude'), 'připojená aplikace je na stránce Můj byt');
      await shot(owner.locator('#asistent'), 'api-6-muj-byt.jpg', 900);
      await owner.locator('#asistent button:has-text("Odpojit")').click();
      const offP = await raw('POST', T + '/mcp', { 'Content-Type': 'application/json', Authorization: 'Bearer ' + tok3.access_token }, '{"jsonrpc":"2.0","id":1,"method":"ping"}');
      check((await flash(owner)).includes('Aplikace je odpojená') && offP.status === 401, 'po odpojení na stránce Můj byt aplikace přístup nemá: ' + offP.status);
      await admin.goto(T + '/admin/api');
      const os0 = await text(admin, '#osobni');
      await admin.locator('#osobni button[type=submit]').click();
      const osFlash = await flash(admin);
      await owner.goto(authUrl3);
      const osDenied = await text(owner, 'body');
      await owner.goto(T + '/muj-byt');
      check(os0.includes('Zapnuto') && osFlash.includes('Osobní přístup je vypnutý') && osDenied.includes('může jen správce webu') && (await owner.locator('#asistent').count()) === 0, 'výbor osobní přístup vypnul: obyvatel aplikaci nepřipojí a Můj byt ji nenabízí: ' + osFlash);
      await admin.goto(T + '/admin/api'); await admin.locator('#osobni button[type=submit]').click();
      check((await text(admin, '#osobni')).includes('Zapnuto'), 'osobní přístup jde zase zapnout');
      step('Obyvatel aplikaci odpojil tlačítkem na stránce Můj byt a ta přestala mít přístup okamžitě. Výbor v API a napojení osobní přístup vypnul: obyvatel už aplikaci nepřipojil a stránka Můj byt ji přestala nabízet; pak ho výbor zase zapnul.');
      // ----- Webhooky: web sám volá příjemce; ten je v ověřovacím běhu místní (config.php webhook_test), cizí server se nevolá -----
      const got = [];
      const rcv = http.createServer((req, res) => { let d = ''; req.on('data', (c) => { d += c; }); req.on('end', () => { got.push({ headers: req.headers, body: d }); res.writeHead(200); res.end('ok'); }); });
      await new Promise((r) => rcv.listen(0, '127.0.0.1', r));
      setCfg('webhook_test', { host: 'prijemce.example.cz', connect: '127.0.0.1:' + rcv.address().port });
      const hookForm = async (url) => {
        await admin.goto(T + '/admin/api#webhooky');
        await admin.locator('#webhooky details:has([name=url])').evaluate((d) => { d.open = true; });
        await admin.fill('#webhooky [name=name]', 'Správcovská firma – helpdesk'); await admin.fill('#webhooky [name=url]', url);
        await admin.check('#webhooky input[value="ticket.created"]'); await admin.check('#webhooky input[value="post.published"]');
        await admin.click('#webhooky form:has([name=url]) button[type=submit]');
      };
      await hookForm('http://prijemce.example.cz/hook');
      check((await flash(admin)).includes('musí začínat https://') && sql('SELECT COUNT(*) FROM api_hooks') === '0', 'adresu bez https web odmítne');
      await hookForm('https://prijemce.example.cz/hook');
      const whSecret = await admin.inputValue('#webhooky .callout input');
      check(/^whsec_[a-f0-9]{48}$/.test(whSecret) && (await flash(admin)).includes('Webhook je založený'), 'webhook založen, tajemství ukázáno jednou');
      await admin.reload();
      check((await admin.locator('#webhooky .callout input').count()) === 0, 'tajemství se podruhé neukáže');
      await admin.locator('#webhooky tr:has-text("helpdesk") button:has-text("Poslat zkušební zprávu")').click();
      const whSig = (m) => 'sha256=' + crypto.createHmac('sha256', whSecret).update(m.headers['x-spolecnyweb-timestamp'] + '.' + m.body).digest('hex');
      const whPing = got[got.length - 1];
      check((await flash(admin)).includes('Zkušební zpráva doručena') && !!whPing && JSON.parse(whPing.body).event === 'ping' && whPing.headers['x-spolecnyweb-signature'] === whSig(whPing), 'zkušební zpráva došla a podpis souhlasí s tajemstvím');
      check((await text(admin, '#webhooky')).includes('doručuje'), 'stav webhooku: doručuje');
      await shot(admin.locator('#webhooky'), 'api-7-webhook.jpg', 800);
      step('Správce v API a napojení přidal webhook (adresu bez https web odmítl), tajemství whsec_… se ukázalo jednou. Po kliknutí na „Poslat zkušební zprávu“ příjemce dostal zprávu ping a její podpis souhlasil s tajemstvím.');
      const whOwner = sql(`SELECT id FROM users WHERE email = '${who.owner}'`);
      const whName = sql(`SELECT name FROM users WHERE email = '${who.owner}'`);
      run(`INSERT INTO tickets (user_id, subject, location, body) VALUES (${whOwner}, 'Nesvítí světlo u výtahu', 'vchod A', 'Volejte mi prosím na 777 000 111.')`);
      const whN = got.length;
      const whRun = await raw('GET', T + '/webhooky-beh');
      for (let i = 0; i < 25 && got.length === whN; i++) await new Promise((r) => setTimeout(r, 200));
      const whT = got[got.length - 1];
      const whM = JSON.parse(whT.body);
      check(whRun.status === 204 && got.length === whN + 1 && whM.event === 'ticket.created' && whM.data.subject === 'Nesvítí světlo u výtahu' && whT.headers['x-spolecnyweb-signature'] === whSig(whT)
        && !whT.body.includes(whName) && !whT.body.includes(who.owner) && !whT.body.includes('777 000 111'), 'nová závada došla příjemci bez jména, e-mailu a textu hlášení: ' + whT.body.slice(0, 300));
      await admin.goto(T + '/admin/api#webhooky');
      await admin.locator('#webhooky tr:has-text("helpdesk") button:has-text("Smazat")').click();
      check((await flash(admin)).includes('Webhook je smazaný') && sql('SELECT COUNT(*) FROM api_hooks') === '0', 'webhook jde smazat');
      step('Když obyvatel nahlásil závadu, web ji při nejbližším běhu plánovače ohlásil příjemci: zpráva ticket.created nesla předmět a místo, ale ne jméno ani e-mail obyvatele a ne text hlášení. Webhook pak správce smazal.');
      rcv.close(); run("DELETE FROM tickets WHERE subject = 'Nesvítí světlo u výtahu'");
      await octx.close();
      run('DELETE FROM api_oauth_grants'); run('DELETE FROM api_oauth_codes'); run('DELETE FROM api_oauth_clients');
      await admin.goto(T + '/admin/prevod'); await admin.click('#krok-1 button[type=submit]');
      const mk = await admin.inputValue('#krok-1 input');
      const mt = await text(admin);
      check(/^swk_[a-f0-9]{40}$/.test(mk) && mt.includes('Zkopírovat zadání – MCP') && mt.includes('Zkopírovat zadání – API') && sql(`SELECT scopes FROM api_keys WHERE name = 'Převod starého webu' AND revoked_at = ''`).includes('maintenance:write'), 'stránka Převod ze starého webu: klíč jedním tlačítkem a zadání MCP/API');
      await admin.fill('[data-old-web]', 'svj-zahradni.webnode.cz');
      const pr = await admin.inputValue('#krok-2 details[open] textarea');
      const cp = await admin.getAttribute('#krok-2 details[open] button[data-old-web-tpl]', 'data-copy');
      check(pr.includes('Převeď obsah našeho starého webu https://svj-zahradni.webnode.cz do nového webu') && cp.includes('https://svj-zahradni.webnode.cz') && !/\[[A-ZÁ-Ž ]{4,}/.test(pr), 'adresa starého webu dosazená do zadání i do kopírování');
      step('Adresa starého webu vyplněná do pole (stačí bez https://) se hned dosadí do zadání i do textu, který zkopíruje tlačítko.');
      await admin.click('#krok-3 button[type=submit]');
      check(sql(`SELECT COUNT(*) FROM api_keys WHERE name = 'Převod starého webu' AND revoked_at = ''`) === '0', 'klíč pro převod zrušen');
      step('Na stránce Převod ze starého webu vytvořilo jedno tlačítko klíč s oprávněními pro převod (včetně revizí), stránka nabízí zadání přes MCP i přes API a tlačítko „Převod je hotový – zrušit klíč“ klíč zrušilo.');
      run("DELETE FROM events WHERE title LIKE '%(převod)'"); run("DELETE FROM documents WHERE title LIKE '%(převod)'"); run("DELETE FROM posts WHERE title LIKE '%(převod)'"); run("DELETE FROM contacts WHERE name LIKE '%(převod)'"); run('DELETE FROM api_refs');
    }

    // ---------- Kontrolní komise a napojení na programy (bez návodu – kontrola chování) ----------
    begin('kontrolni-komise-a-napojeni', 'Funkce bez návodu v nápovědě; běh ověřuje chování.');
    {
      const kkHash = execFileSync('php', ['-r', 'echo password_hash("Navod-overeni-2027", PASSWORD_DEFAULT);']).toString();
      run(`INSERT INTO users (name, email, role, kind, password_hash) VALUES ('Kamila Kontrolní', 'kontrola@example.cz', 'kontrola', 'owner', '${kkHash}')`);
      const kk = await (await b.newContext({ viewport: { width: 1280, height: 900 }, locale: 'cs-CZ' })).newPage(); kk.setDefaultTimeout(10000);
      await login(kk, 'kontrola@example.cz');
      await kk.goto(T + '/admin/platby');
      const kt = await text(kk);
      check(kt.includes('kontrolní komise') && kt.includes('Platby na jednotku'), 'kontrolní komise otevře administraci s upozorněním jen pro čtení');
      const before = sql('SELECT COUNT(*) FROM posts');
      await kk.goto(T + '/admin/aktuality/nova').catch(() => {});
      const hasForm = await kk.$('main form [name=title]');
      if (hasForm) { await kk.fill('main form [name=title]', 'Pokus'); await kk.click('main form button[type=submit]'); }
      check(sql('SELECT COUNT(*) FROM posts') === before && (!hasForm || (await text(kk)).includes('jen pro čtení')), 'odeslání formuláře v administraci se odmítne');
      step('Člen kontrolní komise (role „Kontrolní komise“) otevřel administraci, vidí upozornění „jen pro čtení“; pokus o uložení aktuality byl odmítnut a nic se nezměnilo.');
      await kk.context().close();
      const pub = await b.newPage(); pub.setDefaultTimeout(10000);
      await pub.goto(BASE + '/pro-spravce');
      const pt = await text(pub, '#napojeni');
      check(pt.includes('POHODA') && pt.includes('napojeno') && pt.includes('DOMUS') && pt.includes('zvažujeme'), 'na stránce Pro správce je přehled napojení');
      await pub.selectOption('#napojeni [name=program]', 'other'); await pub.fill('#napojeni [name=other]', 'Programko 3000'); await pub.fill('#napojeni [name=what]', 'saldo vlastníků');
      await pub.click('#napojeni button[type=submit]');
      check((await pub.locator('.flash').allTextContents()).join(' ').includes('požadavek na napojení jsme zapsali'), 'požadavek odeslán');
      await s.goto(BASE + '/sprava/zajem');
      check((await text(s, '#napojeni')).includes('Programko 3000'), 'provozovatel vidí požadavek v konzoli (Zájem o funkce)');
      step('Na stránce Pro správcovské firmy je přehled napojení (POHODA napojeno, DOMUS a INTEGRI „zvažujeme“); návštěvník poslal požadavek na jiný program a provozovatel ho vidí v konzoli v Zájmu o funkce.');
      await pub.close();
    }

    // ---------- Plán oprav a fond oprav ----------
    begin('plan-oprav', 'Stav fondu oprav z účetnictví si správce přináší zvenku – běh použil smyšlenou částku.');
    {
      const Y = new Date().getFullYear();
      check(await navGroup(admin, '/admin/plan-oprav') === 'Technická správa', 'Plán oprav a fond je v menu Technická správa');
      await admin.click('.admin-menu a[href$="/admin/plan-oprav"]');
      check(admin.url().endsWith('/admin/plan-oprav') && (await admin.locator('.admin-crumbs').innerText()).replace(/\s+/g, ' ').includes('Technická správa › Plán oprav a fond'), 'Technická správa → Plán oprav a fond, drobečky: ' + admin.url());
      step('Plán oprav a fond je v menu Technická správa, hned pod Revizemi a údržbou.');
      check((await text(admin, '.empty-state')).includes('Nastavit fond oprav'), 'prázdná stránka vede na nastavení fondu');
      const fund = async (monthly, mode = 'shares', publish = false) => {
        await admin.fill('#fond [name=balance]', '650000'); await admin.fill('#fond [name=balance_date]', `${Y}-10-31`); await admin.check(`#fond [name=mode][value=${mode}]`);
        await admin.fill('#fond [name=monthly]', String(monthly)); await admin.selectOption('#fond [name=years]', '15'); await admin.fill('#fond [name=inflation]', '3');
        if (publish) await admin.check('#fond [name=published]'); await admin.click('#fond button[type=submit]');
      };
      await fund(15000);
      check((await flash(admin)).includes('Nastavení fondu je uložené'), 'fond uložen');
      const repair = async (title, year, cost, status, priority = '2') => {
        await admin.locator('details.modf-add summary').click(); await admin.fill('.modf-add [name=title]', title); await admin.fill('.modf-add [name=year]', String(year)); await admin.fill('.modf-add [name=cost]', String(cost));
        await admin.selectOption('.modf-add [name=priority]', priority); await admin.selectOption('.modf-add [name=status]', status); await admin.click('.modf-add button[type=submit]');
      };
      await repair('Výměna střešní krytiny', Y + 3, 1800000, 'planned', '1');
      await repair('Oprava stoupaček', Y + 8, 900000, 'approved');
      await repair('Výměna zvonků', Y - 1, 50000, 'done', '3');
      await repair('Nátěr zábradlí', Y - 1, 40000, 'planned', '3');
      check((await admin.locator('#opravy tbody tr').count()) === 4 && (await text(admin, '#opravy')).includes('po plánu'), '4 opravy, nehotová z loňska po plánu');
      const firstCost = await admin.locator('.modf-chart + .modf-legend + details tbody tr').first().locator('td').nth(3).textContent();
      check(firstCost.replace(/\D/g, '') === '40000', 'první rok výhledu: jen nehotová loňská oprava 40 000 Kč, hotová se nepočítá: ' + firstCost);
      step(`Nastaven fond 650 000 Kč k 31. 10. ${Y}, příspěvek 15 000 Kč měsíčně za dům, výhled 15 let, růst cen 3 %; přidány 4 opravy. Hotová oprava se do výhledu nepočítá, nehotová z loňska je v prvním roce.`);
      const al = await text(admin, '.modf-alert');
      const needed = Number((/alespoň ([\d\s ]+)Kč/.exec(al) || [])[1]?.replace(/\D/g, '') || 0);
      check(/Fond by v roce \d{4} šel do mínusu/.test(al) && needed > 15000 && al.includes('průměrně o') && (await admin.locator('.modf-col.is-neg').count()) > 0, 'fond do mínusu, potřebný příspěvek, roky v mínusu v grafu: ' + al);
      await admin.evaluate(() => { const a = document.querySelector('.modf-alert'); const c = document.querySelector('section:has(#modf-chart-h)'); const w = document.createElement('div'); w.id = 'fond-vyhled'; a.before(w); w.append(a, c); });
      await shot(admin.locator('#fond-vyhled'), 'plan-oprav-1-vyhled.jpg', 1000);
      await admin.reload();
      await admin.locator('details:has(summary:has-text("jednotek"))').evaluate((d) => { d.open = true; });
      const contrib = await text(admin, 'section.card:has(h2:has-text("Příspěvky jednotek"))');
      check(contrib.includes('Rozpočítáno podle spoluvlastnických podílů') && contrib.includes('Potřeba') && (await admin.locator('section.card:has(h2:has-text("Příspěvky jednotek")) tbody tr').count()) === 12, 'příspěvky 12 jednotek podle podílů i potřebná výše');
      step(`Web zvýraznil roky v mínusu a nad grafem uvedl nejnižší potřebný příspěvek ${needed.toLocaleString('cs-CZ')} Kč měsíčně (i průměrně na jednotku); Příspěvky jednotek ukazují rozpočet podle podílů.`);
      await fund(needed);
      check((await flash(admin)).includes('Nastavení fondu je uložené') && (await text(admin)).includes('Při současných příspěvcích fond vystačí') && (await admin.locator('.modf-col.is-neg').count()) === 0, 's navrženým příspěvkem fond nikdy neklesne pod nulu');
      step('S navrženým příspěvkem web hlásí, že fond vystačí – žádný rok v mínusu.');
      await fund(1500, 'flat');
      check((await text(admin, 'section.card:has(h2:has-text("Příspěvky jednotek"))')).includes('Stejná částka za každou jednotku'), 'stejná částka za jednotku');
      check(await admin.locator('#klic-prispevku').count() === 1 && await admin.locator('.modf-klic').isVisible(), 'stejná částka bez potvrzení: upozornění na prohlášení vlastníka');
      await admin.check('#fond [name=key_ok]'); await admin.click('#fond button[type=submit]');
      check(await admin.locator('#klic-prispevku').count() === 0, 'po potvrzení upozornění zmizí');
      await admin.check('#fond [name=mode][value=shares]');
      check(!(await admin.locator('.modf-klic').isVisible()), 'u podílů se potvrzení nenabízí');
      step('U stejné částky za jednotku web upozornil, že ji musí určovat prohlášení vlastníka; výpočet běžel dál a po potvrzení upozornění zmizelo.');
      await fund(needed, 'shares', true);
      await owner.goto(T + '/muj-ucet'); await owner.click('a:has-text("Plán oprav a fond oprav")');
      const pub = await text(owner);
      check(pub.includes('měsíčně za jednotku 12A/2') && pub.includes('Výměna střešní krytiny') && !pub.includes('Výměna zvonků') && !(await owner.$('main form')), 'obyvatel vidí přehled jen pro čtení');
      step('Po „Zveřejnit přehled obyvatelům“ vidí vlastník přes Můj účet stránku Plán oprav: stav fondu, plánované opravy, výhled a svůj měsíční příspěvek – bez možnosti cokoli měnit.');
    }

    // ---------- Propojení s účetnictvím ----------
    begin('ucetnictvi', 'Import souborů do skutečné POHODY, Money S3 a ABRA Flexi jsme neověřili – tyto programy nemáme; ověřeno je, že web soubory vytvoří ve tvaru podle zveřejněných schémat výrobců. Předvolby programů správy domů (DOMSYS, IDES, MECOM, INTEGRI) jsou jen odhad názvů sloupců – soubory z těchto programů jsme neměli.');
    {
      check(await navTab(admin, '/admin/ucetnictvi') === 'Finance / Platby a účetnictví', 'Účetnictví: Finance → Platby a účetnictví, záložka');
      run("DELETE FROM settings WHERE key = 'ico'");
      await admin.goto(T + '/admin/ucetnictvi');
      check((await flash(admin)).includes('chybí IČ společenství'), 'upozornění na chybějící IČ');
      run("INSERT INTO settings (key, value) VALUES ('ico', '04512345') ON CONFLICT(key) DO UPDATE SET value = excluded.value");
      await admin.reload();
      check(!(await flash(admin)).includes('chybí IČ'), 'po doplnění IČ upozornění zmizí');
      await admin.fill('[name=acct_bank_code]', 'KB'); await admin.fill('[name=acct_due_day]', '15'); await admin.click('form:has([value=settings]) button[type=submit]');
      check((await flash(admin)).includes('Nastavení exportu je uložené'), 'nastavení exportu uloženo');
      step('Bez IČ v Nastavení web upozorní; v Nastavení exportu uložena zkratka účtu KB a splatnost 15. dne.');
      const exportAs = async (format) => { await admin.goto(T + '/admin/ucetnictvi'); await admin.check(`[name=format][value=${format}]`); return download(admin, () => admin.click('button:has-text("Stáhnout export")')); };
      const pohoda = fs.readFileSync(await exportAs('pohoda')).toString('latin1');
      check(pohoda.includes('encoding="Windows-1250"') && pohoda.includes('dat:dataPack') && pohoda.includes('04512345') && pohoda.includes('<adb:addressbook') && pohoda.includes('<inv:invoiceType>receivable</inv:invoiceType>') && pohoda.includes('<bnk:bank') && pohoda.includes('KB') && /-15</.test(pohoda),
        'POHODA: adresář, ostatní pohledávky, banka, IČ, zkratka účtu, splatnost: ' + pohoda.slice(0, 300));
      const money = fs.readFileSync(await exportAs('money'), 'utf8');
      check(money.includes('<MoneyData') && money.includes('<SeznamFirem>') && money.includes('<SeznamPohledavek>') && money.includes('<SeznamBankDokl>'), 'Money S3: firmy, pohledávky, bankovní doklady');
      const flexi = fs.readFileSync(await exportAs('flexi'), 'utf8');
      check(flexi.includes('<winstrom') && flexi.includes('<adresar') && flexi.includes('<pohledavka') && flexi.includes('<banka'), 'ABRA Flexi: winstrom s adresářem, pohledávkami a bankou');
      const csvZip = zipFiles(await exportAs('csv'));
      check(Object.keys(csvZip).length === 4 && Object.keys(csvZip).some((n) => n.endsWith('-salda.csv')), 'CSV: ZIP se 4 soubory včetně stavů účtů: ' + Object.keys(csvZip));
      step('Export do POHODY (XML Windows-1250: adresář, ostatní pohledávky, banka), Money S3 (MoneyData), ABRA Flexi (winstrom) i CSV (4 soubory včetně stavů účtů) se stáhl a obsahuje předpisy s variabilním symbolem, IČ, zkratku účtu a splatnost.');
      // Import stavů účtů z CSV ve Windows-1250 se středníkem.
      const w1250 = (str) => Buffer.from([...str].map((ch) => ({ 'á': 0xE1, 'č': 0xE8, 'ř': 0xF8, 'í': 0xED, 'é': 0xE9, 'ý': 0xFD, 'ž': 0x9E, 'š': 0x9A, 'ů': 0xF9, 'ě': 0xEC, 'Č': 0xC8, 'Ř': 0xD8, 'Š': 0x8A, 'Ž': 0x8E, 'ú': 0xFA })[ch] ?? ch.charCodeAt(0)));
      const pre = sql("SELECT value FROM settings WHERE key = 'site_unit_prefix'") || '';
      const csvF = path.join(STORE, 'soubory', 'saldo.csv');
      fs.writeFileSync(csvF, w1250(`Číslo jednotky;Variabilní symbol;Předpis záloh;Zůstatek Kč\n${pre}A/1;4801;4 250;-1 200,50 Kč\n;4803;3 000;0\nZ/9;9999;1000;0\n`));
      await admin.goto(T + '/admin/ucetnictvi'); await admin.check('[name=target][value=accounts]'); await admin.setInputFiles('#import [name=file]', csvF); await admin.click('button:has-text("Nahrát a zkontrolovat")');
      const head = await text(admin, '.page-head');
      check(head.includes('Windows-1250') && head.includes('oddělovač „;“') && head.includes('3 řádků'), 'kódování a oddělovač poznány: ' + head);
      const sel = async (f) => (await admin.locator(`[name="map[${f}]"] option:checked`).textContent()).trim();
      check((await sel('unit')).startsWith('Číslo jednotky') && (await sel('vs')).startsWith('Variabilní symbol') && (await sel('prescribed')).startsWith('Předpis záloh') && (await sel('balance')).startsWith('Zůstatek'), 'sloupce odhadnuty podle záhlaví');
      await shot(admin.locator('main form').first(), 'ucetnictvi-1-prirazeni.jpg', 1000);
      await admin.selectOption('[name="map[balance]"]', ''); await admin.click('button[value=check]');
      check((await text(admin, '.acct-preview')).includes('—') && (await sel('balance')) === '— nepoužít —', 'změna přiřazení a Zkontrolovat znovu');
      await admin.selectOption('[name="map[balance]"]', { label: (await admin.locator('[name="map[balance]"] option', { hasText: 'Zůstatek' }).textContent()).trim() }); await admin.click('button[value=check]');
      const pvw = await text(admin);
      check(pvw.includes('Uloží se 2') && pvw.includes('s chybou 1') && (await admin.locator('.acct-preview tr.is-unmatched').count()) === 1, 'náhled: 2 se uloží, neznámá jednotka s chybou: ' + pvw.slice(0, 300));
      await admin.click('button[value=save]');
      check((await flash(admin)).includes('Import hotov: upraveno 2') && (await flash(admin)).includes('Řádky s chybou (1) se vynechaly') && sql(`SELECT balance FROM unit_accounts WHERE unit_id = ${unitId('A/1')}`) === '-1200.5' && Number(sql(`SELECT prescribed FROM unit_accounts WHERE unit_id = ${unitId('A/3')}`)) === 3000, 'uloženo, záporný stav = nedoplatek, jednotka bez označení podle VS: ' + await flash(admin));
      step('Import CSV (Windows-1250, středník): web poznal kódování, oddělovač i sloupce (jednotka, VS, předpis, zůstatek); po změně přiřazení a „Zkontrolovat znovu“ náhled ukázal 2 řádky k uložení a 1 s neznámou jednotkou, která se vynechala. Částka „-1 200,50 Kč“ se uložila jako nedoplatek; řádek bez označení jednotky web přiřadil podle variabilního symbolu.');
      await admin.goto(T + '/admin/ucetnictvi'); await admin.check('[name=target][value=accounts]'); await admin.setInputFiles('#import [name=file]', csvF); await admin.click('button:has-text("Nahrát a zkontrolovat")');
      check((await flash(admin)).includes('Použili jsme přiřazení sloupců z minulého importu'), 'přiřazení si web pamatuje'); await admin.click('button[value=cancel]');
      step('Při dalším souboru se stejnými sloupci web použil přiřazení z minulého importu.');
      // Jednotky z XLSX.
      const xlsx = path.join(STORE, 'soubory', 'jednotky.xlsx');
      execFileSync('php', ['-r', `$rows = [['Jednotka', 'Vlastník', 'Podíl'], ['A/1', 'Výborová Jana', '812/10000'], ['B/7', 'Nový Jan', '1,5 %']];
        $x = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $r => $row) { $x .= '<row r="' . ($r + 1) . '">'; foreach ($row as $c => $v) { $x .= '<c r="' . chr(65 + $c) . ($r + 1) . '" t="inlineStr"><is><t>' . htmlspecialchars($v) . '</t></is></c>'; } $x .= '</row>'; }
        $z = new ZipArchive(); $z->open($argv[1], ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Jednotky" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $z->addFromString('xl/worksheets/sheet1.xml', $x . '</sheetData></worksheet>'); $z->close();`, xlsx]);
      const usersBefore = sql('SELECT COUNT(*) FROM users');
      await admin.goto(T + '/admin/ucetnictvi'); await admin.check('[name=target][value=units]'); await admin.setInputFiles('#import [name=file]', xlsx); await admin.click('button:has-text("Nahrát a zkontrolovat")');
      check((await text(admin)).includes('(z toho nových jednotek 1)'), 'XLSX: nová jednotka v náhledu');
      await admin.click('button[value=save]');
      check((await flash(admin)).includes('nově založeno 1') && sql('SELECT COUNT(*) FROM users') === usersBefore, 'jednotka založena, účty obyvatel ne');
      run("DELETE FROM units WHERE entrance = 'B' AND number = '7'");
      step('Import jednotek z XLSX: jednotka B/7 se založila nově, podíl „1,5 %“ přijat; účty obyvatel import nezaložil.');
      // Partnerský portál: všechny domy najednou.
      const pp = await (await b.newContext({ viewport: { width: 1280, height: 900 }, locale: 'cs-CZ' })).newPage(); pp.setDefaultTimeout(10000);
      await pp.goto(BASE + '/partner/prihlaseni'); await pp.fill('[name=email]', who.partner); await pp.fill('[name=password]', who.password); await pp.click('main form button[type=submit]'); await pp.waitForURL(/\/partner\/prehled/);   // po přihlášení se otevře kokpit; bez čekání by další krok přihlášení přerušil
      await pp.goto(BASE + '/partner/ucetnictvi');
      const pzip = zipFiles(await download(pp, () => pp.click('button:has-text("Stáhnout ZIP")')));
      check(Object.keys(pzip).some((n) => n.startsWith('dum') || n.includes('/')), 'partner: ZIP se složkou za každý dům: ' + Object.keys(pzip).join(', '));
      const multi = path.join(STORE, 'soubory', 'domy.csv');
      fs.writeFileSync(multi, `Dům;Jednotka;Předpis;Saldo\nSVJ Zahradní 12;A/3;3100;-300\nCizí dům;A/1;1;1\n`);
      await pp.setInputFiles('#import [name=file]', multi); await pp.click('button:has-text("Nahrát a zkontrolovat")');
      const mp = await text(pp);
      check(mp.includes('SVJ Zahradní 12') && mp.includes('Tyto domy jsme nepoznali') && mp.includes('Cizí dům'), 'partner: náhled za dům, nepoznaný dům vynechán: ' + mp.slice(0, 300));
      await pp.click('button[value=save]');
      check((await flash(pp)).includes('Import hotov') && sql(`SELECT balance FROM unit_accounts WHERE unit_id = ${unitId('A/3')}`) === '-300', 'partner: import za více domů uložen: ' + await flash(pp) + ' ' + sql(`SELECT balance FROM unit_accounts WHERE unit_id = ${unitId('A/3')}`));
      step('Správcovská firma v partnerském portálu stáhla export všech domů v ZIP a nahrála jeden soubor se sloupcem Dům; řádek nepoznaného domu se vynechal.');
      await pp.context().close();
    }

    // ---------- Data domu a smlouva o zpracování ----------
    begin('data-a-smlouva', '');
    {
      check(await navGroup(admin, '/admin/data-domu') === 'Nastavení', 'Data a smlouva v menu Nastavení');
      await admin.goto(T + '/admin/nastaveni');
      check(!!(await admin.$('.page-head a[href$="/admin/data-domu"]')), 'odkaz nahoře v Nastavení');
      await admin.click('.page-head a[href$="/admin/data-domu"]');
      await shot(admin.locator('main'), 'data-1-stranka.jpg', 1000);
      await admin.fill('#export-password', 'spatne-heslo'); await admin.click('#export button[type=submit]');
      check((await text(admin)).includes('Heslo není správně'), 'bez hesla export nejde');
      const zf = await download(admin, async () => { await admin.fill('#export-password', who.password); await admin.click('#export button[type=submit]'); });
      const z = zipFiles(zf);
      const data = JSON.parse(z['data.json'] || '{}');
      check(!!z['data.json'] && Object.keys(z).some((n) => n.startsWith('uploads/')) && JSON.stringify(data).includes('petr.novak@example.cz'), 'ZIP: data.json a složka uploads');
      await admin.goto(T + '/admin/zaznamy');
      check((await text(admin)).includes('Export všech dat domu'), 'stažení zapsáno v Záznamech');
      step('Data a smlouva (Správa webu, odkaz i nahoře v Nastavení): se špatným heslem export nejde, se správným se stáhl ZIP s data.json a složkou uploads; stažení je v Záznamech.');
      await admin.goto(T + '/admin/data-domu'); await admin.click('a:has-text("Zobrazit smlouvu k tisku")');
      const d = await text(admin);
      check(d.includes('Společenství vlastníků jednotek Zahradní 12') && d.includes('IČO: 04512345') && d.includes('Zahradní 12, Brno') && d.includes('Vytisknout / uložit jako PDF') && d.includes('přijetím obchodních podmínek'), 'smlouva předvyplněná IČO a adresou: ' + d.slice(0, 400));
      await shot(admin.locator('main'), 'data-2-smlouva.jpg', 900);
      step('Smlouva o zpracování je předvyplněná názvem, IČO a adresou společenství z Nastavení a má tlačítko Vytisknout / uložit jako PDF.');
      await admin.goto(T + '/admin/data-domu');
      const sec = await admin.getAttribute('a:has-text("Bezpečnost a ochrana dat")', 'href');
      await admin.goto(sec); check((await text(admin)).includes('Bezpečnost'), 'stránka Bezpečnost a ochrana dat');
      edition('free'); await admin.goto(T + '/admin/data-domu');
      const fr = await text(admin, '#export');
      check(!fr.includes('jednou za 30 dní') && !fr.includes('Další export bude možný') && !!(await admin.$('#export-password')), 'edice Zdarma: export kdykoli, bez čekání');
      edition('premium');
      step('Export i úplná záloha jsou ve všech edicích: v edici Zdarma web export nabídl hned, i po předchozím stažení.');
      await owner.goto(T + '/muj-ucet'); await owner.click('a:has-text("Moje údaje a soukromí")');
      check((await text(owner)).includes('Moje údaje a soukromí'), 'vlastní údaje v Můj účet');
      await overitSouhlas(false);
    }

    // ---------- Katastr, insolvence a exekuce ----------
    begin('katastr-a-rejstriky', 'Stránky Nahlížení do katastru nemovitostí jsme nemohli ověřit automaticky – web katastru strojové procházení blokuje. Dálkový přístup ČÚZK (WSDP), insolvenční rejstřík ani Centrální evidenci exekucí jsme se skutečnými účty nezkoušeli: místo nich odpovídaly zkušební služby podle zveřejněné dokumentace (vzorový výpis listu vlastnictví, vzorové odpovědi). Ověřeno je vše na straně webu.');
    {
      check(await navGroup(admin, '/admin/rejstriky') === 'Lidé a jednotky', 'Katastr a rejstříky v menu Lidé a jednotky');
      edition('premium', true); await admin.goto(T + '/admin/rejstriky/katastr');
      check(!(await admin.$('[name=lv]')), 'bez nastavení u provozovatele se sledování katastru nenabízí (zůstává v Připravujeme)');
      setCfg('katastr', { user: 'WSZKOUSKA', password: 'zkouska', endpoint: FAKE + '/wsdp' }); setCfg('exekuce', { api_key: 'KEY', api_secret: 'SECRET', url: FAKE + '/cee' }); setCfg('isir', { url: FAKE + '/isir' });
      edition('free'); await admin.goto(T + '/admin/rejstriky/katastr');
      check(!(await text(admin)).includes('součástí edice Premium') && !!(await admin.$('[name=lv]')), 'katastr i v edici Zdarma (platí se z kreditu)'); edition('premium', true);
      await admin.reload();
      check((await text(admin, '.page-head')).includes('tak často, jak si zvolíte, nebo jen na Vaše kliknutí'), 'četnost si volí výbor');
      await admin.fill('[name=ku]', '610372'); await admin.fill('[name=lv]', '4321'); await admin.click('form:has([value=target]) button');
      await admin.fill('[name=lv]', '4321, 4322'); await admin.click('form:has([value=target]) button');
      check((await text(admin, '.card:has(h2:has-text("Sledování"))')).includes('u Vašeho domu (2 LV) 240 Kč za kontrolu'), 'dva LV: 2 × 120 Kč za kontrolu');
      await admin.fill('[name=lv]', '4321'); await admin.click('form:has([value=target]) button');
      const priceTxt = await text(admin, '.card:has(h2:has-text("Sledování"))');
      check(priceTxt.includes('Cena: 120 Kč za kontrolu jednoho listu vlastnictví, z kreditu služeb') && priceTxt.includes('Žádný roční poplatek'), 'cena za kontrolu u tlačítka: ' + priceTxt);
      const freqOpts = await admin.$$eval('.card:has(h2:has-text("Sledování")) select[name=freq] option', (o) => o.map((x) => x.textContent.replace(/\s+/g, ' ').trim()));
      check(freqOpts.length === 5 && freqOpts.includes('každé čtvrtletí – asi 480 Kč ročně') && freqOpts.includes('jen na vyžádání (tlačítkem)'), 'četnost: měsíčně, čtvrtletně, pololetně, ročně, na vyžádání: ' + freqOpts.join(' | '));
      await admin.selectOption('.card:has(h2:has-text("Sledování")) select[name=freq]', 'q');
      await shot(admin.locator('.card:has(h2:has-text("Sledování"))'), 'rejstriky-2-cetnost.jpg');
      await admin.check('[name=confirm]'); await admin.click('button:has-text("Zapnout sledování")');
      check((await flash(admin)).includes('Sledování je zapnuté (každé čtvrtletí)') && !psql("SELECT id FROM payments WHERE tenant = 'dum' AND kind = 'addon' AND status = 'pending'"), 'sledování zapnuto, žádná roční výzva k platbě: ' + await flash(admin));
      step('Změny v katastru: kód k. ú. 610372 a LV uloženy; u tlačítka je cena 120 Kč za kontrolu jednoho listu vlastnictví z kreditu služeb (se dvěma LV 240 Kč), bez ročního poplatku. Výbor volí četnost: každý měsíc, čtvrtletí (asi 480 Kč ročně), půl roku, jednou ročně, nebo jen na vyžádání. Po potvrzení ceny „Zapnout sledování“ se nevystavila žádná faktura. Bez nastavení u provozovatele web jen upozorní; funkce je ve všech edicích (i ve Zdarma), protože každá kontrola se platí z kreditu.');
      // Insolvence osob (před kontrolou katastru – převzetí nového vlastníka pak údaje smaže).
      await admin.goto(T + '/admin/insolvence#osoby');
      check(!(await admin.$('#osoby input[name*=rodne], #osoby input[name*=rc]')), 'rodné číslo se nezadává');
      run(`UPDATE units SET owner_note = 'Dvořák Tomáš' WHERE id = ${unitId('A/3')}`); await admin.reload();
      await admin.selectOption('#osoby [name=unit_id]', unitId('A/3'));
      await admin.locator('#osoby [data-person-list] button', { hasText: 'Dvořák Tomáš' }).click();
      check(await admin.inputValue('#osoby [name=surname]') === 'Dvořák' && await admin.inputValue('#osoby [name=first_name]') === 'Tomáš' && !(await admin.isVisible('#osoby [name=surname]')), 'po výběru jednotky stačí klepnout na vlastníka – jméno se doplní samo');
      await admin.fill('#osoby [name=birth_date]', '1980-05-12');
      await admin.click('#osoby button:has-text("Hlídat")');
      check((await flash(admin)).includes('Osoba se bude hlídat'), 'osoba přidána');
      const m0 = mailLen();
      await admin.click('#osoby button:has-text("Zkontrolovat teď")');
      check((await text(admin, '#osoby tr:has-text("Dvořák")')).includes('1980') && !(await text(admin, '#osoby')).includes('12. 5. 1980'), 'v tabulce jen rok narození');
      check(await admin.locator('#osoby .flash').count() === 1 && (await flash(admin)).includes('Nalezená řízení: 1') && (await text(admin, '#osoby')).includes('27 INS 1234/2026'), 'řízení nalezeno, hlášení přímo v části Fyzické osoby: ' + await flash(admin));
      check(mailsSince(m0, who.admin).some((m) => m.subject.startsWith('Insolvence vlastníka jednotky') && m.body.includes('dvou měsíců')), 'e-mail správcům o insolvenci');
      step('Insolvence vlastníků → Fyzické osoby: po výběru jednotky web nabídl jejího vlastníka (z katastru, případně uživatele webu u jednotky) – klepnutím se doplnilo příjmení a jméno; ručně jen datum narození (rodné číslo se nezadává), „Hlídat“. „Zkontrolovat teď“ našlo řízení, výsledek se ukázal přímo v části Fyzické osoby a správcům přišel e-mail s upozorněním na lhůtu dvou měsíců.');
      // Exekuce.
      run(`UPDATE units SET owner_note = 'Stavby Novák s.r.o.', owner_contact = 'IČO 27082440' WHERE id = ${unitId('B/6')}`);
      await admin.goto(T + '/admin/rejstriky/exekuce');
      const ex = await text(admin);
      check(ex.includes('Tomáš Dvořák') && ex.includes('IČO 27082440') && /99\s*Kč za dotaz/.test(ex) && ex.includes('platí se z kreditu služeb jen za dotaz, který se povede'), 'lustrovat jde osobu s datem narození i firmu s IČO, cena za dotaz');
      const ceeBefore = fakeLog.filter((x) => x.path.startsWith('/cee')).length;
      check(ceeBefore === 0, 'lustrace se nespouští sama');
      const keep = creditH(); await creditFix(-(keep - 5000) / 100, 'ověření: málo kreditu'); await admin.reload();
      check((await text(admin, 'tr:has-text("Tomáš Dvořák")')).includes('Na lustraci (99 Kč) chybí kredit') && !(await admin.$('tr:has-text("Tomáš Dvořák") button:has-text("Lustrovat")')), 'bez kreditu lustraci nejde spustit');
      await creditFix((keep - 5000) / 100, 'ověření: kredit zpět'); await admin.reload();
      const exRow = admin.locator('tr', { hasText: 'Tomáš Dvořák' });
      await exRow.locator('[name=confirm]').check(); await exRow.locator('button:has-text("Lustrovat")').click();
      check((await flash(admin)).includes('Nalezené exekuce: 1') && (await text(admin)).includes('999EX120/23'), 'lustrace: 1 exekuce');
      const search = fakeLog.find((x) => x.path === '/cee/search');
      check(search && decodeURIComponent(search.query).includes('name=Tomáš Dvořák') && search.query.includes('birth=1980-05-12'), 'dotaz podle jména a data narození');
      check(!sql("SELECT result FROM rej_exekuce ORDER BY id DESC LIMIT 1").includes('1980'), 'ukládá se jen číslo a stav kauzy');
      check(creditH() === keep - 9900, 'lustrace stála 99 Kč z kreditu služeb: ' + (keep - creditH()));
      step('Lustrace exekucí: na seznamu je osoba s datem narození i firma s IČO; cena 99 Kč za dotaz se platí z kreditu služeb – když kredit nestačí, web lustraci vůbec nenabídne. Po zaškrtnutí ceny a „Lustrovat“ web uložil nalezenou exekuci 999EX120/23 s datem a z kreditu strhl 99 Kč. Sám se dotaz nespustil.');
      // Katastr: kontrola a převzetí.
      await admin.goto(T + '/admin/rejstriky/katastr');
      const m1 = mailLen(); const beforeK = creditH();
      await admin.click('button[value=run]');
      check(beforeK - creditH() === 12000 && psql("SELECT by_whom FROM credit_ledger WHERE tenant = 'dum' AND kind = 'katastr' ORDER BY id DESC LIMIT 1") !== '', 'kontrola stála 120 Kč z kreditu, ve výpisu je, kdo ji spustil: ' + (beforeK - creditH()));
      check(/Nových změn: \d+/.test(await flash(admin)), 'kontrola katastru: ' + await flash(admin));
      check(mailsSince(m1, who.admin).some((m) => m.subject.startsWith('Změny v katastru')), 'e-mail o změnách');
      const ch = await text(admin, 'section.card:has(h2:has-text("Zjištěné změny"))');
      check(ch.includes('Nový vlastník') && ch.includes('Malý Ondřej') && ch.includes('Probíhající řízení (plomba)'), 'změny: nový vlastník a plomba: ' + ch.slice(0, 500));
      await shot(admin.locator('section.card:has(h2:has-text("Zjištěné změny"))'), 'rejstriky-1-katastr.jpg', 1000);
      step('„Zkontrolovat teď“: web strhl z kreditu služeb 120 Kč (ve výpisu kreditu je, kdo kontrolu spustil), stáhl výpis LV a napoprvé ho porovnal s evidencí jednotek – ukázal nového vlastníka jednotky 12A/3 a probíhající řízení (plombu); správcům přišel e-mail.');
      const personId = sql("SELECT id FROM rej_persons WHERE surname = 'Dvořák'");
      await admin.locator('tr', { hasText: 'Malý Ondřej' }).locator('button[value=apply]').click();
      check((await flash(admin)).includes('Údaje bývalého vlastníka pro hlídání insolvence se smazaly') && sql(`SELECT owner_note FROM units WHERE id = ${unitId('A/3')}`) === 'Malý Ondřej'
        && sql(`SELECT COUNT(*) FROM rej_persons WHERE id = ${personId}`) === '0' && sql(`SELECT COUNT(*) FROM rej_exekuce WHERE person_id = ${personId}`) === '0', 'převzetí: vlastník přepsán, údaje bývalého vlastníka smazány');
      await admin.locator('tr', { hasText: 'Probíhající řízení (plomba)' }).first().locator('button[value=dismiss]').click();
      check((await flash(admin)).includes('Vzato na vědomí'), 'plomba vzata na vědomí');
      step('„Převzít do evidence“ přepsalo vlastníka jednotky 12A/3 a smazalo údaje bývalého vlastníka (hlídání insolvence i výsledek lustrace); plombu jsme „vzali na vědomí“.');
      const ownerSees = await owner.goto(T + '/admin/insolvence');
      check(!(await text(owner)).includes('Fyzické osoby'), 'obyvatel údaje nevidí');
      await admin.goto(T + '/admin/insolvence#osoby');
      await admin.selectOption('#osoby [name=unit_id]', unitId('B/2'));
      if (await admin.isVisible('#osoby [data-person-pick]')) await admin.locator('#osoby [data-person-list] button', { hasText: 'Jiná osoba' }).click();
      await admin.fill('#osoby [name=surname]', 'Veselá'); await admin.fill('#osoby [name=first_name]', 'Alena'); await admin.fill('#osoby [name=birth_date]', '1975-03-01');
      await admin.click('#osoby button:has-text("Hlídat")'); await admin.click('#osoby button:has-text("Zkontrolovat teď")');
      await admin.locator('#osoby tr', { hasText: 'Veselá' }).locator('button:has-text("Nehlídat a smazat")').click();
      check((await flash(admin)).includes('údaje jsou smazané') && sql("SELECT COUNT(*) FROM rej_persons WHERE surname = 'Veselá'") === '0', 'Nehlídat a smazat');
      step('Údaje vidí jen správci (obyvatel stránku neotevře); „Nehlídat a smazat“ osobu i její výsledky smazalo.');
    }

    // ---------- Přihlášení přes Google (další služby jsou připravené, ale nenabízejí se) ----------
    begin('prihlaseni-sso', 'Přihlášení na stránce Googlu jsme ověřit nemohli – je to cizí web a ověřovací běh u něj nemá účet; místo ní se otevřela prázdná zkušební stránka. Ověřena je strana webu: tlačítka, přesměrování k poskytovateli se zabezpečením (state, PKCE), zrušené přihlášení, odmítnutí odkazu z cizího prohlížeče, zrušení propojení a Záznamy. Výměnu kódu za identitu, vyhledání účtu podle ověřeného e-mailu a dokončení propojení pokrývají unit testy se vzorovými odpověďmi poskytovatelů.');
    {
      setCfg('sso', { google: { client_id: 'zkouska.apps.googleusercontent.com', client_secret: 'x' } });
      const anon = async () => { const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ' }); await offline(ctx); const p = await ctx.newPage(); p.setDefaultTimeout(10000); return p; };
      const lp = await anon(); await lp.goto(T + '/prihlaseni');
      const btns = await lp.$$eval('.sso-btn', (x) => x.map((y) => y.textContent.trim()));
      check(btns.join('|') === 'Přihlásit přes Google', 'tlačítko pod formulářem: ' + btns);
      await lp.waitForTimeout(2200);   // úvodní pohyb přihlašovací obrazovky
      await shot(lp.locator('.auth-stage'), 'sso-1-prihlaseni.jpg', 1600);
      // Přesměrování k poskytovateli: adresu zachytíme z požadavku prohlížeče (cizí web se neotevře – prohlížeč ho nenajde).
      // Cizí web se nenajde a prohlížeč skončí na své chybové stránce: počkáme, až tam opravdu je – jinak ta navigace přeruší další goto.
      const leave = async (page, re, click) => { const [r] = await Promise.all([page.waitForRequest(re), click()]); await page.waitForURL(/^chrome-error:/, { timeout: 8000 }).catch(() => {}); await page.waitForLoadState().catch(() => {}); return new URL(r.url()); };
      const au = await leave(lp, /^https:\/\/accounts\.google\.com\//, () => lp.click('.sso-google'));
      check(au.host === 'accounts.google.com' && au.searchParams.get('code_challenge_method') === 'S256' && !!au.searchParams.get('state') && au.searchParams.get('redirect_uri') === BASE + '/sso/callback/google', 'přesměrování na Google se state a PKCE: ' + au.href.slice(0, 120));
      step('Na stránce Přihlášení je pod formulářem tlačítko Google; vede na stránku poskytovatele s ochranou state a PKCE (S256).');
      await lp.goto(`${au.searchParams.get('redirect_uri')}?state=${encodeURIComponent(au.searchParams.get('state'))}&error=access_denied`);
      check((await flash(lp)).includes('Přihlášení přes Google jste zrušili') && lp.url().startsWith(T + '/prihlaseni'), 'zrušené přihlášení: zpráva na webu domu');
      // Cizí prohlížeč: odkaz pro dokončení přihlášení nikoho nepřihlásí.
      const au2 = await leave(lp, /^https:\/\/accounts\.google\.com\//, () => lp.click('.sso-google'));
      const other = await anon();
      await other.goto(`${au2.searchParams.get('redirect_uri')}?state=${encodeURIComponent(au2.searchParams.get('state'))}&code=x&error=access_denied`);
      check((await flash(other)).includes('platí 2 minuty a jen v prohlížeči, ve kterém jste přihlášení začali'), 'odkaz z cizího prohlížeče nikoho nepřihlásí: ' + await flash(other));
      step('Zrušené přihlášení u poskytovatele: web napsal proč („Přihlášení přes Google jste zrušili“). Dokončení otevřené v jiném prohlížeči nikoho nepřihlásilo – web vysvětlil, že platí 2 minuty a jen v prohlížeči, kde přihlášení začalo.');
      await lp.context().close(); await other.context().close();
      // Můj účet: propojení.
      await owner.goto(T + '/muj-ucet#sso');
      const box = await text(owner, '#sso');
      check(box.includes('Přihlášení přes další účty') && (await owner.locator('#sso button:has-text("Propojit účet")').count()) === 1, 'Můj účet: Propojit účet');
      const mu = await leave(owner, /^https:\/\/accounts\.google\.com\//, () => owner.locator('#sso li', { hasText: 'Google' }).locator('button:has-text("Propojit účet")').click());
      check(mu.host === 'accounts.google.com' && !!mu.searchParams.get('code_challenge'), 'Propojit účet vede k přihlášení u Googlu');
      // Dokončené propojení (vzniká až po přihlášení u poskytovatele – to běh nemá) zapíšeme přímo, ať jde ověřit zobrazení a zrušení.
      run(`INSERT INTO user_sso (user_id, provider, subject, email, linked_at) VALUES ((SELECT id FROM users WHERE email = '${who.owner}'), 'google', '108234567890123456789', 'jana.vlastnikova@gmail.example', datetime('now'))`);
      await owner.goto(T + '/muj-ucet#sso');
      const linked = owner.locator('#sso li', { hasText: 'Google' });
      check((await linked.textContent()).includes('Propojeno') && (await linked.textContent()).includes('gmail.example'), 'propojený účet: Propojeno a e-mail od poskytovatele');
      await shot(owner.locator('#sso'), 'sso-2-ucet.jpg', 1400);
      await linked.locator('button:has-text("Zrušit propojení")').click();
      check((await flash(owner)).includes('Propojení s účtem Google je zrušené') && sql(`SELECT COUNT(*) FROM user_sso`) === '0', 'zrušení propojení');
      step('Můj účet → Přihlášení přes další účty: u účtu Google „Propojit účet“ (vede na přihlášení u Googlu); propojený účet má „Propojeno“ s e-mailem od poskytovatele a „Zrušit propojení“ ho zrušilo.');
      await admin.goto(T + '/admin/zaznamy');
      const zz = await text(admin);
      check(zz.includes('Neúspěšné přihlášení přes další účet') && zz.includes('Zrušení propojení s dalším účtem'), 'Záznamy: přihlášení a propojení přes poskytovatele');
      step('V Záznamech správce vidí neúspěšné přihlášení přes Google i zrušení propojení (kdo, kdy, poskytovatel).');
    }

    // Dnešní datum podle webu (časové pásmo Praha) a posun o dny – pro rozvrhy a umělé odečty.
    const [pToday, pWeekday] = execFileSync('php', ['-r', 'date_default_timezone_set("Europe/Prague"); echo date("Y-m-d N");']).toString().trim().split(' ');
    const addD = (d, n) => new Date(Date.parse(d + 'T00:00:00Z') + n * 86400000).toISOString().slice(0, 10);
    const helpLink = async (page, slug) => !!(await page.$(`main .page-head a.help-link[href$="/admin/napoveda/${slug}"]`));

    // ---------- Úklid a údržba s potvrzením QR ----------
    begin('uklid-a-udrzba-qr', 'Načtení QR kódu skutečným telefonem (fotoaparát iPhonu nebo Androidu) jsme ověřit nemohli – ověřovací běh nemá skutečný telefon. Ověřeno je, že QR kód na listu obsahuje adresu stránky pro potvrzení (shodný s kódem vytvořeným pro tuto adresu), a stránka pro pracovníka v prohlížeči o šířce telefonu 390 px. Tisk listu na tiskárně jsme neověřovali. Běh zkoušel týdenní činnost; rozvrh každý druhý týden a měsíčně a lhůty pro započtení potvrzení (7 a 15 dní) pokrývají unit testy. Firma a pracovník jsou smyšlení.');
    {
      await admin.goto(T + '/admin/cinnosti');
      check(await helpLink(admin, 'uklid-a-udrzba-qr'), 'odkaz na návod u nadpisu');
      check(await navTab(admin, '/admin/cinnosti') === 'Technická správa / Revize a údržba', 'Práce dodavatelů (QR): Technická správa → Revize a údržba, záložka');
      await admin.goto(T + '/admin/cinnosti');
      await admin.click('main a:has-text("+ Přidat první činnost")');
      await admin.fill('[name=title]', 'Úklid schodiště'); await admin.fill('[name=place]', 'Vchod A, přízemí až 3. patro');
      const supId = sql("SELECT id FROM suppliers WHERE name = 'Úklid Čistý dům'");
      await admin.selectOption('[name=supplier_id]', supId); await admin.selectOption('[name=freq]', 'weekly'); await admin.selectOption('[name=weekday]', pWeekday);
      await admin.fill('[name=start_date]', addD(pToday, -22));
      check(await admin.isChecked('[name=public_last]') && await admin.isChecked('[name=active]'), 'nová činnost: ukázat obyvatelům a běží – předvoleno');
      await shot(admin.locator('main form.card'), 'uklid-1-cinnost.jpg');
      await admin.click('main form.card button[type=submit]');
      const cid = (/\/admin\/cinnosti\/(\d+)$/.exec(admin.url()) || [])[1];
      const f1 = await flash(admin);
      check(!!cid && f1.includes('Činnost je uložená') && f1.includes('Nezapomeňte firmě nastavit PIN') && f1.includes('Firma zatím nemá PIN'), 'činnost uložena, výzva k PINu: ' + f1);
      step('Správce založil činnost „Úklid schodiště“ (každý týden, firma Úklid Čistý dům z evidence dodavatelů, platí od data před třemi týdny); web upozornil, že firma ještě nemá PIN.');
      await admin.goto(T + '/admin/cinnosti');
      check((await text(admin, '.cin-table')).includes('chybí PIN firmy'), 'přehled: chybí PIN firmy');
      await admin.selectOption('#piny [name=supplier_id]', supId); await admin.fill('#piny [name=pin]', '4821'); await admin.click('#piny button[type=submit]');
      check((await flash(admin)).includes('PIN firmy je uložený'), 'PIN uložen');
      const hash = sql(`SELECT pin_hash FROM cin_pins WHERE supplier_id = ${supId}`);
      check(hash.startsWith('$') && !hash.includes('4821'), 'PIN uložen jen jako hash');
      check(!(await text(admin, '.cin-table')).includes('chybí PIN firmy') && (await text(admin, '#piny')).includes('PIN nastaven ' + czDate(pToday)), 'u firmy vidět, kdy byl PIN nastaven');
      step('V části PIN firem nastavil PIN 4821; web ho uložil jen jako hash (zpět ho nezobrazí) a u firmy ukazuje datum nastavení.');
      await shot(admin.locator('#piny'), 'uklid-2-pin.jpg');

      const token = sql(`SELECT token FROM cin_tasks WHERE id = ${cid}`);
      const link = T + '/hotovo/' + token;
      check(/^[a-f0-9]{40}$/.test(token), 'adresa z QR je neuhodnutelná (40 znaků)');
      await admin.goto(T + `/admin/cinnosti/${cid}/tisk`);
      const sheet = await text(admin, '.cin-sheet');
      check(sheet.includes('Úklid schodiště') && sheet.includes('Vchod A, přízemí až 3. patro') && sheet.includes('Každý týden') && sheet.includes('Zadejte PIN své firmy') && sheet.includes('Hotovo'), 'list: činnost, místo, rozvrh, návod pro pracovníka');
      const dOf = (svg) => (/ d="([^"]+)"/.exec(svg) || [])[1];
      const want = dOf(execFileSync('php', ['-r', 'require "app/qr.php"; echo qr_svg(getenv("L"), "x");'], { env: { ...env, L: link }, cwd: ROOT }).toString());
      check(!!want && (await admin.getAttribute('.cin-sheet-qr svg path', 'd')) === want, 'QR kód na listu kóduje adresu ' + link.replace(token, '…'));
      step('List s QR kódem (A5) obsahuje název domu a činnosti, místo, rozvrh a třikrokový návod; QR kód je shodný s kódem vytvořeným pro adresu stránky pro potvrzení.');
      await shot(admin.locator('.cin-sheet'), 'uklid-3-list.jpg');

      // Pracovník: telefon bez přihlášení
      const wctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ' }); await offline(wctx);
      const w = await wctx.newPage(); w.setDefaultTimeout(10000);
      const r0 = await w.goto(link);
      const wt = await text(w, 'body');
      check(r0.status() === 200 && wt.includes('Úklid schodiště') && wt.includes('Vchod A, přízemí až 3. patro'), 'stránka z QR bez přihlášení: název a místo');
      check(!wt.includes('Čistý dům') && !wt.includes('777 100 204') && !wt.includes('Novák') && !(await w.$('a[href*="/admin"]')), 'stránka z QR neukazuje jiné údaje domu');
      check(await w.evaluate(() => document.documentElement.scrollWidth) <= 390, 'na šířce telefonu 390 px bez vodorovného posouvání');
      check((await w.getAttribute('[name=pin]', 'inputmode')) === 'numeric' && (await w.getAttribute('[name=pin]', 'type')) === 'password', 'PIN: číselná klávesnice, skryté znaky');
      await shot(w.locator('main.cin-confirm'), 'uklid-4-telefon.jpg');
      await w.fill('[name=pin]', '1111'); await Promise.all([w.waitForNavigation(), w.click('.cin-done')]);
      check((await text(w, 'body')).includes('PIN nesouhlasí') && sql(`SELECT COUNT(*) FROM cin_confirms WHERE task_id = ${cid}`) === '0', 'špatný PIN: chyba, nic se neuložilo');
      const photo = path.join(STORE, 'schodiste.jpg');
      execFileSync('php', ['-r', '$i = imagecreatetruecolor(800, 600); imagefill($i, 0, 0, imagecolorallocate($i, 196, 180, 140)); imagejpeg($i, $argv[1]);', photo]);
      await w.fill('[name=pin]', '4821'); await w.fill('[name=note]', 'Rozbitá žárovka ve 2. patře'); await w.setInputFiles('[name=photo]', photo);
      await Promise.all([w.waitForNavigation(), w.click('.cin-done')]);
      const ok = await text(w, 'body');
      check(ok.includes('Děkujeme, zapsáno') && ok.includes(`(termín ${czDate(pToday)})`), 'potvrzeno k dnešnímu termínu: ' + ok.slice(0, 200));
      const conf = sql(`SELECT due_date || '|' || ip || '|' || length(photo) || '|' || note FROM cin_confirms WHERE task_id = ${cid}`);
      check(conf === `${pToday}|127.0.0.x|36|Rozbitá žárovka ve 2. patře`, 'uloženo: termín, zkrácená IP, fotka, poznámka: ' + conf);
      check(await w.evaluate(() => document.documentElement.scrollWidth) <= 390, 'potvrzení na šířce telefonu bez posouvání');
      step('Pracovník na telefonu (390 px, bez přihlášení) vidí jen název domu, činnost a místo; se špatným PINem web napsal „PIN nesouhlasí“ a nic neuložil, se správným PINem, poznámkou a fotkou potvrdil „Hotovo“ k dnešnímu termínu. Uložila se zkrácená IP adresa (127.0.0.x).');
      await shot(w.locator('main.cin-confirm'), 'uklid-5-zapsano.jpg');
      for (let i = 0; i < 7; i++) { await w.goto(link); await w.fill('[name=pin]', '0000'); await Promise.all([w.waitForNavigation(), w.click('.cin-done')]); }
      await w.goto(link); await w.fill('[name=pin]', '4821'); await Promise.all([w.waitForNavigation(), w.click('.cin-done')]);
      check((await text(w, 'body')).includes('Příliš mnoho chybných pokusů') && !(await w.$('[name=pin]')) && sql(`SELECT COUNT(*) FROM cin_confirms WHERE task_id = ${cid}`) === '1', 'po 8 chybných PINech zablokováno i se správným PINem');
      step('Po 8 chybných PINech z jednoho zařízení web další zadání (i se správným PINem) odmítl: „Příliš mnoho chybných pokusů. Zkuste to prosím za 15 minut.“');
      run('DELETE FROM cin_attempts');
      check((await w.goto(T + '/hotovo/' + 'ab'.repeat(20))).status() === 404, 'neznámý kód: stránka neexistuje');
      await wctx.close();

      // Výbor: přehled, detail, úvodní stránka, e-mail
      await admin.goto(T + '/admin/cinnosti');
      const missing = await admin.locator('.cin-table .cin-dot.cin-missing').count();
      const doneN = await admin.locator('.cin-table .cin-dot.cin-done').count();
      check(missing === 3 && doneN === 1, `přehled: 3× chybí, 1× hotovo (${missing}, ${doneN})`);
      await shot(admin.locator('.cin-table'), 'uklid-6-prehled.jpg');
      await admin.goto(T + `/admin/cinnosti/${cid}`);
      const hist = await text(admin, 'section[aria-labelledby=cin-hist-h] tbody');   // jen řádky – filtr nad tabulkou má „Chybí potvrzení“ i mezi volbami
      check((hist.match(/Chybí potvrzení/g) || []).length === 3 && hist.includes('Rozbitá žárovka ve 2. patře') && hist.includes('IP 127.0.0.x'), 'detail: tři chybějící termíny, potvrzení s poznámkou a IP');
      const photoUrl = await admin.getAttribute('section[aria-labelledby=cin-hist-h] a:has-text("fotka")', 'href');
      const pr = await admin.evaluate(async (u) => { const r = await fetch(u); return [r.status, r.headers.get('content-type') || '']; }, photoUrl);
      check(pr[0] === 200 && pr[1].startsWith('image/jpeg'), 'fotka k potvrzení se správci otevře: ' + pr.join(' '));
      await shot(admin.locator('section[aria-labelledby=cin-hist-h]'), 'uklid-7-historie.jpg', 700);
      await admin.goto(T + '/admin/autopilot');
      check((await text(admin)).includes('Chybí potvrzení práce dodavatele: 3×'), 'Co je potřeba: počet chybějících potvrzení');
      const m0 = mailLen(); await daily();
      const am = mailsSince(m0).filter((m) => m.subject.includes('Chybí potvrzení práce dodavatele'));
      check(am.length >= 1 && am.every((m) => m.body.includes('Úklid schodiště') && m.body.includes(czDate(addD(pToday, -7))) && m.body.includes(czDate(addD(pToday, -14))) && !m.body.includes(czDate(addD(pToday, -21)))),
        'e-mail správcům: chybějící termíny za posledních 14 dní');
      check(am.some((m) => m.to.includes(who.admin)), 'e-mail dostal správce webu');
      const m1 = mailLen(); await daily();
      check(!mailsSince(m1).some((m) => m.subject.includes('Chybí potvrzení úklidu')), 'stejné chybějící potvrzení se neohlásí dvakrát');
      step(`Přehled ukazuje u posledních termínů 3× „chybí“ a 1× „hotovo“, detail činnosti čas potvrzení, poznámku, zkrácenou IP a fotku; Co je potřeba hlásí 3 chybějící potvrzení za 30 dní. Denní kontrola poslala správcům e-mail s termíny ${czDate(addD(pToday, -14))} a ${czDate(addD(pToday, -7))} (kontrola se dívá 14 dní zpět); podruhé už ne.`);
      await owner.goto(T + '/uklid');
      const ru = await text(owner);
      check(ru.includes('Úklid schodiště') && ru.includes('Naposledy:') && ru.includes(czDate(pToday)) && !ru.includes('žárovka'), 'obyvatel: kdy naposledy, bez poznámek');
      step('Přihlášený obyvatel vidí na stránce Práce v domě datum posledního potvrzení a příští termín, ne poznámky ani fotky.');
    }

    // ---------- Neobvyklá spotřeba vody ----------
    begin('neobvykla-spotreba-vody', 'Odečty jsou smyšlené, vložené přímo do databáze, jako by je poslala odečtová firma. Upozornění do telefonu (push) při neobvyklé spotřebě ověřovací běh nezkoušel; ověřeny jsou e-maily vlastníkovi a správcům.');
    {
      const reads = (unit, meter, kind, series) => run(series.map(([ago, amount]) => `INSERT INTO readings (unit_id, kind, meter_no, amount, read_date) VALUES (${unitId(unit)}, '${kind}', '${meter}', ${amount}, '${addD(pToday, -ago)}');`).join(' '));
      const save = async () => { await Promise.all([admin.waitForNavigation(), admin.click('main form.card button[type=submit]')]); return flash(admin); };   // počkat na novou stránku, jinak se přečte hláška z předchozího uložení
      await admin.goto(T + '/admin/odecty');
      await admin.click('main a:visible:has-text("Neobvyklá spotřeba")');
      check(admin.url().endsWith('/admin/odecty/upozorneni') && await helpLink(admin, 'neobvykla-spotreba-vody'), 'Odečty měřidel → Neobvyklá spotřeba, odkaz na návod');
      const rule = await text(admin, 'section[aria-labelledby=spot-rule-h]');
      check(rule.includes('3× vyšší') && rule.includes('0,3 m³ za den') && await admin.isChecked('[name=on]') && await admin.isChecked('[name=owner]'), 'výchozí stav: zapnuto, 3×, 0,3 m³ za den, i vlastníkovi');
      await admin.fill('[name=factor]', '1');
      check((await save()).includes('Násobek obvyklé spotřeby zadejte jako číslo od 1,5 do 20'), 'násobek mimo meze odmítnut');
      await admin.fill('[name=factor]', '3'); await admin.fill('[name=min]', '0,3');
      check((await save()).includes('Nastavení upozornění je uložené'), 'nastavení uloženo');
      await admin.evaluate(() => { const a = document.querySelector('section[aria-labelledby=spot-rule-h]'); const f = document.querySelector('main form.card'); const w = document.createElement('div'); w.id = 'spot-shot'; a.before(w); w.append(a, f); });
      await shot(admin.locator('#spot-shot'), 'spotreba-1-nastaveni.jpg', 1100);
      step('Správce otevřel Odečty měřidel → Neobvyklá spotřeba: pravidlo je popsané s aktuálními hodnotami (výchozí 3× víc než obvykle a aspoň 0,3 m³ za den, upozornit i vlastníka); násobek 1 web odmítl (povoleno 1,5 až 20).');

      // Tři vodoměry po 10 dnech: únik (0,1 → 0,75 m³/den), nárůst pod 0,3 m³/den (0,05 → 0,25) a nárůst jen 2,5× (0,2 → 0,5).
      reads('A/5', 'SV-77001', 'sv', [[42, 10], [32, 11], [22, 12], [12, 13], [4, 19]]);
      reads('A/6', 'SV-77002', 'sv', [[42, 5], [32, 5.5], [22, 6], [12, 6.5], [4, 8.5]]);
      reads('B/1', 'TV-77003', 'tv', [[42, 3], [32, 5], [22, 7], [12, 9], [4, 13]]);
      const horak = sql("SELECT u.email FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' AND uu.unit_id = " + unitId('A/5'));
      const tenantA5 = sql("SELECT u.email FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'tenant' AND uu.unit_id = " + unitId('A/5'));
      let m0 = mailLen(); await daily();
      let sm = mailsSince(m0).filter((m) => m.subject.includes('Neobvyklá spotřeba vody'));
      const toOwner = sm.filter((m) => m.to.includes(horak));
      check(!!horak && toOwner.length === 1 && toOwner[0].body.includes('SV-77001') && toOwner[0].body.includes('0,75 m³ za den') && toOwner[0].body.includes('0,1 m³ za den') && toOwner[0].body.includes('protékající splachovač'),
        'vlastník jednotky A/5 dostal e-mail s obdobím a spotřebou');
      check(!!tenantA5 && !sm.some((m) => m.to.includes(tenantA5)), 'nájemník jednotky e-mail nedostal');
      const toAdmin = sm.filter((m) => m.to.includes(who.admin));
      check(toAdmin.length === 1 && toAdmin[0].body.includes('SV-77001') && toAdmin[0].body.includes('Vlastník dostal upozornění e-mailem.'), 'souhrn správcům s poznámkou o vlastníkovi');
      check(!sm.some((m) => m.body.includes('SV-77002') || m.body.includes('TV-77003')), 'bez upozornění: nárůst pod 0,3 m³/den a nárůst jen 2,5×');
      check(sql("SELECT COUNT(*) FROM spot_alerts WHERE meter_no LIKE '%-7700%'") === '1', 'jedno upozornění v databázi');
      step('Uměle vložené odečty tří vodoměrů po 10 dnech: (1) 0,1 m³ za den, pak 0,75 m³ za den → upozornění; (2) 0,05, pak 0,25 m³ za den (5× víc, ale pod 0,3 m³) → bez upozornění; (3) 0,2, pak 0,5 m³ za den (jen 2,5× víc) → bez upozornění.');
      step('Při denní kontrole dostal vlastník jednotky e-mail (období, 0,75 m³ za den, obvykle 0,1 m³ za den, doporučení zkontrolovat byt), nájemník téže jednotky ne; správce dostal souhrn s poznámkou, že vlastník upozornění dostal.');
      m0 = mailLen(); await daily();
      check(!mailsSince(m0).some((m) => m.subject.includes('Neobvyklá spotřeba vody')), 'stejný úsek se neohlásí dvakrát');
      step('Další denní kontrola stejný úsek znovu neohlásila.');

      // Bez upozornění vlastníka: jen správcům.
      await admin.uncheck('[name=owner]'); await save();
      reads('A/2', 'SV-77004', 'sv', [[42, 20], [32, 21], [22, 22], [12, 23], [4, 31]]);
      const novak = sql("SELECT group_concat(u.email) FROM users u JOIN user_units uu ON uu.user_id = u.id WHERE u.kind = 'owner' AND uu.unit_id = " + unitId('A/2')).split(',');
      m0 = mailLen(); await daily();
      sm = mailsSince(m0).filter((m) => m.subject.includes('Neobvyklá spotřeba vody'));
      check(sm.some((m) => m.to.includes(who.admin) && m.body.includes('SV-77004') && m.body.includes('Vlastník upozornění nedostal')) && !sm.some((m) => novak.some((x) => m.to.includes(x))), 'bez „Upozornit i vlastníka“: jen správcům');
      step('S vypnutou volbou „Upozornit i vlastníka jednotky“ šel e-mail jen správcům (s poznámkou, že vlastník upozornění nedostal).');
      // Vypnuté hlídání: nic; po zapnutí se úsek ohlásí.
      await admin.check('[name=owner]'); await admin.uncheck('[name=on]'); await save();
      reads('B/2', 'SV-77005', 'sv', [[42, 30], [32, 31], [22, 32], [12, 33], [4, 41]]);
      m0 = mailLen(); await daily();
      check(!mailsSince(m0).some((m) => m.subject.includes('Neobvyklá spotřeba vody')), 'vypnuté hlídání: žádné upozornění');
      await admin.check('[name=on]'); await save();
      m0 = mailLen(); await daily();
      check(mailsSince(m0).some((m) => m.subject.includes('Neobvyklá spotřeba vody') && m.body.includes('SV-77005')), 'po zapnutí se úsek ohlásí');
      step('S vypnutým „Hlídat neobvyklou spotřebu vody“ denní kontrola nic neohlásila; po zapnutí ohlásila úsek s odečtem z posledních 7 dní.');
      await admin.reload();
      const row = await text(admin, 'main table tbody tr:has-text("SV-77001")');
      check(/0,75 m³ 0,1 m³ ano$/.test(row.trim()), 'Poslední upozornění: spotřeba, obvyklá spotřeba, vlastník upozorněn: ' + row);
      await shot(admin.locator('main table').last(), 'spotreba-2-upozorneni.jpg');
      step('Tabulka Poslední upozornění ukazuje jednotku, vodoměr, období, spotřebu za den, obvyklou spotřebu a zda vlastník dostal upozornění.');
    }

    // ---------- Štítky na zvonky a schránky ----------
    begin('stitky-na-zvonky', 'Tisk na skutečné tiskárně a na skutečný arch se štítky jsme ověřit nemohli – ověřovací běh tiskárnu nemá. Ověřeno je rozmístění štítků na stránce v milimetrech (včetně posunu z kalibrace a začátku od zvoleného štítku) a tisk z prohlížeče do PDF ve formátu A4. Jména jsou smyšlená.');
    {
      run(`UPDATE units SET owner_note = 'Ing. Král Zdeněk' WHERE id = ${unitId('B/5')}`);
      await admin.goto(T + '/admin/jednotky'); await admin.click('main a:visible:has-text("Štítky na zvonky")');
      check(admin.url().endsWith('/admin/jednotky/stitky/nova') && await helpLink(admin, 'stitky-na-zvonky'), 'Jednotky → Štítky na zvonky: nová šablona, odkaz na návod');
      check((await text(admin)).includes('Jméno na zvonek a schránku jen se souhlasem obyvatele'), 'upozornění na souhlas obyvatel');
      const card = (h) => admin.locator(`main section.card:has(h2:has-text("${h}"))`);
      check((await card('Štítek a arch').textContent()).includes('Na arch A4 se vejde 42 štítků'), 'výchozí 60 × 18 mm, 3 × 14 = 42 štítků');
      const rowOf = (u) => admin.locator(`.stitky-table tr:has(input[name="units[]"][value="${unitId(u)}"])`);
      const autoA2 = (await rowOf('A/2').locator('td').nth(2).textContent()).trim(); const autoB5 = (await rowOf('B/5').locator('td').nth(2).textContent()).trim();
      check(autoA2 === 'Novákovi' && autoB5 === 'Král', `jména z evidence: manželé jedním jménem, bez SJM a titulu (${autoA2}; ${autoB5})`);
      run(`UPDATE units SET owner_note = 'SJ Malý Tomáš a Malá Jana' WHERE id = ${unitId('B/4')}`);
      await admin.fill('[name=w]', '75'); await admin.click('button[name=go][value=""]');
      const tid = (/\/stitky\/(\d+)$/.exec(admin.url()) || [])[1];
      check(!!tid && (await flash(admin)).includes('je uložená') && (await card('Štítek a arch').textContent()).includes('Štítky přesahují šířku archu A4 o 30 mm'), 'štítky 3 × 75 mm se na A4 nevejdou: upozornění o kolik');
      step('Jednotky → Štítky na zvonky otevřely novou šablonu (60 × 18 mm, 3 × 14 = 42 štítků na A4) s upozorněním na souhlas obyvatel; jména z evidence bez titulů a údaje SJM; manželé Novák a Nováková dostali společnou jmenovku „Novákovi“. Při šířce 75 mm web po uložení napsal, že štítky přesahují šířku A4 o 30 mm.');
      await admin.fill('[name=w]', '60'); await admin.fill('[name=ox]', '1,5'); await admin.fill('[name=oy]', '-0,5'); await admin.fill('[name=start]', '4');
      await admin.fill(`[name="text[${unitId('A/2')}]"]`, 'Nováková');
      await admin.fill(`[name="text[${unitId('A/3')}]"]`, 'Dvořák, Dvořáková-Procházková');
      await admin.check(`[name="skip[${unitId('B/3')}]"]`);
      await admin.click('button[name=go][value=tisk]');
      await admin.waitForLoadState('load'); await admin.evaluate(() => document.fonts.ready);
      check(admin.url().endsWith(`/stitky/${tid}/tisk`), 'Uložit a zobrazit tisk');
      const n = Number(sql('SELECT COUNT(*) FROM units')) - 1;
      check(new RegExp(`${n} štítk\\S* na 1 archu`).test(await text(admin, '.stitky-bar')), `náhled: ${n} štítků na 1 archu`);
      const labels = await admin.$$eval('.stitky-l', (x) => x.map((y) => [y.className, y.textContent.trim()]));
      check(labels[0][0].includes('p3') && labels.some((l) => l[1] === 'Nováková') && labels.some((l) => l[1] === 'Malí') && !labels.some((l) => l[1].includes('Marek')), 'začíná štítkem č. 4, vlastní text, vynechaná jednotka chybí');
      const geo = await admin.evaluate(() => {
        const s = document.querySelector('.stitky-sheet').getBoundingClientRect(); const l = document.querySelector('.stitky-l.p3').getBoundingClientRect(); const mm = s.width / 210;
        return { h: s.height / mm, x: (l.left - s.left) / mm, y: (l.top - s.top) / mm, w: l.width / mm, lh: l.height / mm };
      });
      const near = (a, v) => Math.abs(a - v) < 0.2;
      check(near(geo.h, 297) && near(geo.x, 16.5) && near(geo.y, 40) && near(geo.w, 60) && near(geo.lh, 18), 'štítek č. 4 v mm: vlevo 15 + 1,5, nahoře 22,5 − 0,5 + 18; 60 × 18 mm ' + JSON.stringify(geo));
      const fit = await admin.$eval('.stitky-l:has-text("Dvořáková-Procházková")', (el) => ({ fs: parseFloat(getComputedStyle(el).fontSize), over: el.scrollWidth > el.clientWidth + 1 }));
      check(fit.fs < 18.6 && !fit.over, 'dlouhé jméno se zmenšilo a vešlo se: ' + JSON.stringify(fit));
      step(`Se šablonou 60 × 18 mm, posunem 1,5 mm doprava a 0,5 mm nahoru a začátkem od štítku č. 4 ukázal náhled ${n} štítků na jednom archu A4; první štítek leží na pozici č. 4 přesně 16,5 mm zleva a 40 mm shora a měří 60 × 18 mm. Vlastní text „Nováková“ se vytiskne místo „Novákovi“, z katastru zapsaných „SJ Malý Tomáš a Malá Jana“ je jmenovka „Malí“, vynechaná jednotka B/3 chybí a dlouhé jméno se zmenšilo, aby se vešlo.`);
      const css = await admin.evaluate(async () => (await fetch(document.querySelector('link[href*="styl.css"]').href)).text());
      const pdfOut = path.join(STORE, 'stitky.pdf'); await admin.pdf({ path: pdfOut, preferCSSPageSize: true, printBackground: true });
      const pdfTxt = fs.readFileSync(pdfOut, 'latin1');
      const box = (/\/MediaBox\s*\[\s*0 0 ([\d.]+) ([\d.]+)\s*\]/.exec(pdfTxt) || []).slice(1).map(Number);
      check(css.includes('@page { size: A4 portrait; margin: 0; }') && Math.abs(box[0] - 595.3) < 1 && Math.abs(box[1] - 841.9) < 1 && (pdfTxt.match(/\/Type\s*\/Page(?![s\w])/g) || []).length === 1, 'tisk do PDF: jedna stránka A4 ' + box.join('×'));
      step('Tisk z prohlížeče (Chromium) do PDF dal jednu stránku A4 bez okrajů.');
      // Každý vchod zvlášť: v náhledu tisku odkaz na vchod B.
      await admin.click('.stitky-ents a[href$="vchod=B"]');
      const inB = Number(sql(`SELECT COUNT(*) FROM units WHERE entrance = 'B'`)) - 1;
      const bLabels = await admin.$$eval('.stitky-l', (x) => x.map((y) => y.textContent.trim()));
      check(admin.url().includes('/tisk?vchod=B') && new RegExp(`– \\S*\\s*B · ${inB} štítk`).test(await text(admin, '.stitky-bar')) && bLabels.length === inB && !bLabels.includes('Nováková'), `tisk jen vchodu B: ${inB} štítků ` + (await text(admin, '.stitky-bar')));
      await admin.click('.stitky-ents a:has-text("všechny vchody")');
      check(new RegExp(`${n} štítk`).test(await text(admin, '.stitky-bar')), 'zpět všechny vchody');
      step(`V náhledu tisku odkaz „Tisknout: … B“ ukázal jen ${inB} štítků vchodu B (bez jmenovek z vchodu A) – každý vchod jde vytisknout nebo uložit do PDF zvlášť.`);
      await admin.evaluate(() => window.scrollTo(0, 0));
      await shot(admin.locator('.stitky-sheet').first(), 'stitky-4-nahled.jpg', 520);
      await admin.goto(T + `/admin/jednotky/stitky/${tid}`);
      check((await rowOf('B/3').getAttribute('class')) === 'is-skipped' && (await card('Jmenovky').textContent()).replace(/\s+/g, ' ').includes(`Jmenovky (${n} k tisku)`), 'vynechaná jednotka označená, počet k tisku');
      await shot(card('Co se tiskne'), 'stitky-5-rodina.jpg');
      await admin.uncheck('[name=family]'); await admin.click('button[name=go][value=""]');
      check((await rowOf('B/4').locator('td').nth(2).textContent()).trim() === 'Malý, Malá', 'bez volby rodiny: Malý, Malá');
      await admin.check('[name=family]'); await admin.click('button[name=go][value=""]');
      step('S vypnutou volbou „Rodinu jedním jménem“ byla jmenovka „Malý, Malá“, po zapnutí znovu „Malí“.');
      await shot(card('Štítek a arch'), 'stitky-1-arch.jpg');
      await shot(card('Kalibrace tiskárny'), 'stitky-2-kalibrace.jpg');
      await shot(card('Jmenovky'), 'stitky-3-jmenovky.jpg', 760);
      await admin.goto(T + '/admin/jednotky/stitky/nova');
      check((await admin.inputValue(`[name="text[${unitId('A/2')}]"]`)) === 'Nováková' && await admin.isChecked(`[name="skip[${unitId('B/3')}]"]`), 'vlastní text a vynechání platí i v další šabloně');
      step('V nové (druhé) šabloně je vlastní text i vynechání jednotky převzaté – platí pro všechny šablony.');
      const tCount = sql('SELECT COUNT(*) FROM label_templates');
      edition('free'); await admin.goto(T + '/admin/jednotky/stitky/nova');
      check(admin.url().endsWith(`/stitky/${tid}`) && (await flash(admin)).includes('má jednu šablonu') && sql('SELECT COUNT(*) FROM label_templates') === tCount, 'edice Zdarma: jedna šablona');
      edition('premium', true);
      step('V edici Zdarma web další šablonu nezaložil a vrátil správce ke stávající.');
    }

    begin('zadosti', 'Jména, adresy a čísla účtů jsou smyšlená. Upozornění do telefonu (push) běh nezkoušel; ověřeny jsou e-maily výboru a obyvateli.');
    {
      const ownerId = sql(`SELECT id FROM users WHERE email = '${who.owner}'`);
      const zUnit = sql(`SELECT unit_id FROM user_units WHERE user_id = ${ownerId} ORDER BY unit_id LIMIT 1`);
      run('DELETE FROM zadosti; DELETE FROM unit_facts;');
      await owner.goto(T + '/');
      check(await owner.locator('#hlavni-menu .nav-group:has(summary:has-text("Hlášení a žádosti")) a[href$="/zadosti"]').count() === 1, 'obyvatel má v menu Hlášení a žádosti → Žádosti');
      await owner.goto(T + '/zadosti');
      const tiles = await text(owner);
      check(['Osobní', 'Změna telefonu', 'Počet osob v bytě', 'Nahlášení pronájmu nebo podnájmu', 'Změna zálohy', 'Účet pro přeplatek', 'Odeslání dokumentů', 'Obecný požadavek', 'Odeslané žádosti'].every((x) => tiles.includes(x)), 'přehled formulářů ve skupinách');
      await shot(owner.locator('main'), 'zadosti-1-prehled.jpg', 1400);
      step('Vlastník v menu Hlášení a žádosti otevřel Žádosti: formuláře ve skupinách Osobní, Byt nebo nebytový prostor a Dům a pod nimi Odeslané žádosti.');
      await owner.click('a.zad-tile:has-text("Počet osob v bytě")');
      await owner.fill('[name=persons]', '3'); await owner.fill('[name=from]', '2027-01-01');
      await shot(owner.locator('main form'), 'zadosti-2-formular.jpg');
      const zm0 = mailLen();
      await owner.click('main form button[type=submit]');
      check((await flash(owner)).includes('Žádost je odeslaná') && (await text(owner)).includes('Čeká na vyřízení'), 'odesláno, čeká na vyřízení');
      const adminMail = mailsSince(zm0).find((m) => m.subject.startsWith('Nová žádost obyvatele: Počet osob v bytě'));
      check(!!adminMail && adminMail.body.includes('/admin/zadosti/'), 'výbor dostal e-mail s odkazem: ' + mailsSince(zm0).map((m) => m.subject).join(' | '));
      step('Formulář Počet osob v bytě: 3 osoby od 1. 1. 2027; po odeslání žádost čeká na vyřízení a výbor dostal e-mail s odkazem.');
      await owner.goto(T + '/zadosti/nova/ucet');
      await owner.fill('[name=account]', '124/0800'); await owner.click('main form button[type=submit]');
      check((await text(owner)).includes('Číslo účtu není platné'), 'neplatné číslo účtu odmítnuto');
      await owner.fill('[name=account]', '19-2000145399/0800'); await owner.click('main form button[type=submit]');
      check((await flash(owner)).includes('Žádost je odeslaná'), 'platný účet odeslán');
      step('Účet pro přeplatek: neplatné číslo účtu (chybný kontrolní součet) web odmítl, platné „19-2000145399/0800“ odeslal.');
      // Krátkodobý pronájem (návrh #51): bez kontaktu nejde, s kontaktem se po schválení ukáže v přehledu výboru.
      await owner.goto(T + '/zadosti/nova/podnajem');
      await owner.selectOption('select[name=kind]', 'short'); await owner.click('main form button[type=submit]');
      check((await text(owner)).includes('U krátkodobého pronájmu vyplňte kontakt pro výbor'), 'krátkodobý pronájem bez kontaktu odmítnut');
      await owner.selectOption('select[name=kind]', 'short'); await owner.fill('[name=contact]', '+420 601 234 567 (správce pronájmu)'); await owner.fill('[name=persons]', '4');
      await shot(owner.locator('main form'), 'zadosti-5-pronajem.jpg');
      await owner.click('main form button[type=submit]');
      check((await flash(owner)).includes('Žádost je odeslaná'), 'krátkodobý pronájem odeslán');
      step('Nahlášení pronájmu nebo podnájmu: vlastník zvolil krátkodobý pronájem; bez kontaktu pro výbor ho web neodeslal, s kontaktem a počtem hostů 4 ano.');

      await admin.goto(T + '/admin/zadosti');
      check(await helpLink(admin, 'zadosti') && (await text(admin)).includes('Čekají (3)'), 'výbor: 3 žádosti čekají, odkaz na návod');
      await admin.click('main table a:has-text("Počet osob v bytě")');
      check(/Teď v evidenci\s*—/.test(await text(admin)), 'u žádosti je vidět, co je teď v evidenci');
      await shot(admin.locator('main'), 'zadosti-3-vyrizeni.jpg', 1100);
      const zm1 = mailLen();
      await admin.click('button[value=approve]');
      check((await flash(admin)).includes('Schváleno a zapsáno do evidence: počet osob') && sql(`SELECT persons FROM unit_facts WHERE unit_id = ${zUnit}`) === '3', 'schváleno a zapsáno: ' + await flash(admin));
      check(mailsSince(zm1, who.owner).some((m) => m.subject.startsWith('Žádost schválena')), 'obyvatel dostal e-mail o schválení');
      step('Výbor v Žádostech obyvatel (3 čekají) otevřel žádost, viděl údaj „Teď v evidenci“ a klikl na Schválit a zapsat do evidence: počet osob 3 se zapsal k jednotce a vlastník dostal e-mail.');
      await admin.goto(T + '/admin/jednotky/' + zUnit);
      check((await text(admin)).includes('Ze žádostí obyvatel') && /Počet osob\s*3 \(od 1\. 1\. 2027\)/.test(await text(admin)), 'u jednotky panel Ze žádostí obyvatel');
      step('V detailu jednotky je nový panel Ze žádostí obyvatel s počtem osob 3 (od 1. 1. 2027).');
      await admin.goto(T + '/admin/zadosti');
      await admin.click('main table a:has-text("Nahlášení pronájmu")');
      check((await text(admin)).includes('Krátkodobý pronájem (turisté, ubytování)'), 'v detailu žádosti je druh pronájmu česky');
      await admin.click('button[value=approve]');
      await admin.goto(T + '/admin/zadosti');
      const kr = await text(admin, '#kratkodobe');
      check(kr.includes('Krátkodobě pronajímané byty') && kr.includes('+420 601 234 567') && kr.includes('§ 1177'), 'přehled krátkodobě pronajímaných bytů s kontaktem: ' + kr.slice(0, 200));
      await shot(admin.locator('#kratkodobe'), 'zadosti-6-kratkodobe.jpg');
      step('Výbor schválil nahlášení krátkodobého pronájmu; pod seznamem žádostí se objevil přehled Krátkodobě pronajímané byty s jednotkou, datem od a kontaktem a s poznámkou, co říká občanský zákoník.');
      await admin.goto(T + '/admin/zadosti');
      await admin.click('main table a:has-text("Účet pro přeplatek")');
      await admin.click('button[value=return]');
      check((await flash(admin)).includes('Napište obyvateli, proč'), 'vrácení bez poznámky nejde');
      await admin.fill('[name=note]', 'Účet musí být na jméno vlastníka bytu.'); await admin.click('button[value=return]');
      check((await flash(admin)).includes('Žádost je vrácená') && sql(`SELECT refund_account FROM unit_facts WHERE unit_id = ${zUnit}`) === '', 'vráceno, nic nezapsáno');
      step('Žádost o účet výbor vrátil – bez poznámky to web nedovolil; s poznámkou se nic nezapsalo a vlastník dostal e-mail s poznámkou.');

      await owner.goto(T + '/zadosti');
      const ol = await text(owner, 'main table');
      check(/Schváleno \d/.test(ol) && ol.includes('Vráceno'), 'obyvatel vidí stavy: ' + ol);
      await owner.click('main table a:has-text("Účet pro přeplatek")');
      check((await text(owner)).includes('Účet musí být na jméno vlastníka bytu.') && !!(await owner.$('a:has-text("Podat znovu")')), 'u vrácené žádosti poznámka a Podat znovu');
      step('Vlastník v Odeslaných žádostech vidí „Schváleno“ s datem a „Vráceno“; u vrácené žádosti poznámku výboru a tlačítko Podat znovu.');

      run(`INSERT INTO zadosti (unit_id, user_id, type, data, status, created_at) VALUES (${zUnit}, ${ownerId}, 'obecny', '{"subject":"Kolo do kočárkárny","text":"Mohu?"}', 'new', '${new Date().toISOString().slice(0, 19).replace('T', ' ')}')`);
      const zp = await (await b.newContext({ viewport: { width: 1280, height: 900 }, locale: 'cs-CZ' })).newPage(); zp.setDefaultTimeout(10000);
      await zp.goto(BASE + '/partner/prihlaseni'); await zp.fill('[name=email]', who.partner); await zp.fill('[name=password]', who.password); await zp.click('main form button[type=submit]'); await zp.waitForURL(/\/partner\/prehled/);
      await zp.goto(BASE + '/partner/zadosti');
      const pz = await text(zp);
      check(pz.includes('Obecný požadavek: Kolo do kočárkárny') && pz.includes('SVJ Zahradní 12') && pz.includes('Čekají (1)'), 'partner vidí čekající žádost domu: ' + pz.slice(0, 400));
      await zp.click('main table a:has-text("Otevřít")');
      check(/\/admin\/zadosti\/\d+$/.test(zp.url()) && (await text(zp)).includes('Kolo do kočárkárny'), 'Otevřít vede rovnou k žádosti ve webu domu: ' + zp.url());
      step('Správcovská firma v partnerském portálu (menu Žádosti obyvatel) vidí čekající žádost z domu SVJ Zahradní 12; tlačítko Otevřít ji přihlásilo rovnou k žádosti ve webu domu.');
    }

    // @@DALSI@@
    BETAS.forEach((k) => pset('beta_' + k, 'off'));

    begin('pozvani-obyvatel', 'Jména a e-maily jsou smyšlené. Kopírování z Excelu do pole běh nahrazuje vložením stejného textu (sloupce oddělené tabulátorem).');
    {
      // Jednotky tak, jak je správce vidí v Jednotkách (s předponou domu, např. 12A/1).
      await admin.goto(T + '/admin/jednotky');
      const firstUnit = ((await text(admin)).match(/\b(\d*)[A-Z]\/\d+\b/) || ['', ''])[1];
      const pre = firstUnit;
      const [u1, u2] = sql("SELECT group_concat(entrance || '/' || number, ',') FROM (SELECT * FROM units ORDER BY entrance, number LIMIT 2)").split(',').map((x) => pre + x);
      run("DELETE FROM users WHERE email LIKE '%@pozvani.example.cz'; DELETE FROM unit_requests;");
      await admin.goto(T + '/admin/uzivatele');
      check(await admin.locator('details.page-help a[href$="/admin/napoveda/pozvani-obyvatel"]').count() === 1, 'rámeček nápovědy u Uživatelů nabízí tento návod');
      await admin.click('main a:visible:has-text("Import ze seznamu")');
      const list = ['Jméno\tPříjmení\tTelefon\tE-mail\tTyp\tJednotka',
        `Jana\tKrátká\t777 111 222\tjana.kratka@pozvani.example.cz\tvlastník\t${u1}`,
        `Petr\tDlouhý\t\tpetr.dlouhy@pozvani.example.cz\tnájemník\t${u2}`,
        'Eva\tChybná\t\teva-bez-zavinace\tvlastník\t'].join('\n');
      await admin.fill('#users-text', list); await admin.click('button[value=preview]');
      const pv = await text(admin);
      check(pv.includes('Řádků: 3, založí se: 2, přeskočí se: 1') && pv.includes('E-mail nemá správný tvar.'), 'náhled: 2 se založí, 1 chyba: ' + pv.slice(0, 200));
      step('Seznam z tabulky (jméno, příjmení, telefon, e-mail, vlastník/nájemník, jednotka) vložený do Importu ze seznamu: náhled ukázal 3 řádky, 2 účty se založí a řádek s chybným e-mailem se přeskočí s vysvětlením. Řádek se záhlavím web sám vynechal.');
      await shot(admin.locator('main'), 'pozvani-1-nahled.jpg', 1100);
      const m0 = mailLen();
      check(await admin.isChecked('#users-invite'), 'rozeslání pozvánek je předvybrané');
      await admin.click('button[value=save]');
      check((await text(admin, '.flash')).includes('Založeno účtů: 2. Pozvánek odesláno: 2'), 'založeno 2, pozvánky 2: ' + await text(admin, '.flash'));
      const inv = mailsSince(m0, 'jana.kratka@pozvani.example.cz');
      check(inv.length === 1 && inv[0].body.includes('nastavením hesla'), 'pozvánka s odkazem na nastavení hesla');
      check(sql(`SELECT COUNT(*) FROM user_units uu JOIN users u ON u.id = uu.user_id WHERE u.email LIKE '%@pozvani.example.cz'`) === '2', 'oba přiřazení ke své jednotce');
      step('Po „Založit 2 účtů“ s rozesláním pozvánek web založil oba účty, přiřadil je k jednotkám a každému poslal e-mail s odkazem na nastavení hesla.');

      // Kdo v seznamu není: odkaz (QR) pro přiřazení k jednotce se schválením výborem.
      await admin.goto(T + '/admin/uzivatele');
      await admin.click('main a:visible:has-text("Odkaz pro obyvatele")');
      await admin.click('button[value=on]');
      const link = (await admin.inputValue('.join-url')).match(/https:\/\/\S+\/pripojit\/[a-f0-9]+/);
      check(!!link && await admin.locator('main svg').count() > 0, 'odkaz a QR kód pro přiřazení');
      await shot(admin.locator('main'), 'pozvani-2-odkaz.jpg', 900);
      step('V „Odkaz pro obyvatele a žádosti o přiřazení“ tlačítko „Zapnout odkaz pro přiřazení“ ukázalo odkaz a QR kód k vyvěšení ve vchodu.');
      const guest = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'cs-CZ' })).newPage();
      await guest.goto(link[0]);
      await guest.fill('[name=name]', 'Karel Nový'); await guest.fill('[name=email]', 'karel.novy@pozvani.example.cz');
      await guest.selectOption('[name=unit_id]', { index: 1 }); await guest.check('[name=agree]');
      await shot(guest.locator('main form'), 'pozvani-3-formular.jpg');
      const m1 = mailLen();
      await guest.click('main form button[type=submit]');
      check((await text(guest)).includes('Žádost je odeslaná'), 'žádost odeslaná');
      step('Obyvatel bez účtu otevřel odkaz na telefonu, vyplnil jméno, e-mail a jednotku a odeslal žádost; web mu napsal, že výbor žádost ověří.');
      await admin.goto(T + '/admin/uzivatele/zadosti');
      check((await text(admin)).includes('Karel Nový'), 'správce vidí žádost');
      await admin.click('main form.join-approve button[value=approve]');
      check(await admin.locator('main form.join-approve input[name=verified]:invalid').count() === 1, 'bez potvrzení ověření nejde schválit');
      await admin.check('main form.join-approve [name=verified]');
      await shot(admin.locator('main'), 'pozvani-4-schvalit.jpg', 1000);
      await admin.click('main form.join-approve button[value=approve]');
      check((await text(admin, '.flash')).includes('je založený a přiřazený k jednotce'), 'schváleno: účet založen');
      check(mailsSince(m1, 'karel.novy@pozvani.example.cz').some((m) => m.body.includes('nastavením hesla')), 'žadatel dostal odkaz na nastavení hesla');
      step('Správce v žádosti zaškrtl, že ověřil e-mail i příslušnost k jednotce (bez toho schválit nejde), a „Schválit a založit účet“ založil účet s jednotkou; žadateli přišel e-mail s odkazem na nastavení hesla.');
      await admin.goto(T + '/admin/uzivatele/zadosti'); await admin.click('button[value=new]');
      await guest.goto(link[0]);
      check((await text(guest)).includes('Odkaz neplatí'), 'po vytvoření nového odkazu starý neplatí');
      step('„Vytvořit nový odkaz“ zneplatnil ten dosavadní: na starém odkazu web napíše, že už neplatí.');
      await guest.context().close();

      // Vlastník s jednotkou jedním formulářem (12/2026): e-mail u jednotky založí účet a pošle pozvánku.
      await admin.goto(T + '/admin/jednotky/nova');
      await admin.selectOption('[name=entrance]', 'A'); await admin.fill('[name=number]', '99');
      await admin.fill('[name=invite_name]', 'Olga Nová'); await admin.fill('[name=invite_email]', 'olga.nova@pozvani.example.cz');
      await shot(admin.locator('main form').first(), 'pozvani-5-jednotka.jpg', 1100);
      const m2 = mailLen();
      await admin.click('main form button[type=submit]');
      check((await text(admin, '.flash')).includes('Vlastníkovi jsme založili účet'), 'jednotka uložena a vlastník pozván: ' + await text(admin, '.flash'));
      const olga = sql("SELECT id FROM users WHERE email = 'olga.nova@pozvani.example.cz'");
      check(sql(`SELECT role || '/' || kind || '/' || position FROM users WHERE id = ${olga}`) === 'resident/owner/', 'účet vlastníka bez administrace');
      check(sql(`SELECT u.number FROM units u JOIN user_units uu ON uu.unit_id = u.id WHERE uu.user_id = ${olga}`) === '99', 'vlastník přiřazený k nové jednotce');
      check(mailsSince(m2, 'olga.nova@pozvani.example.cz').some((m) => m.body.includes('nastavením hesla')), 'vlastník dostal pozvánku');
      check(sql("SELECT owner_note FROM units WHERE number = '99'") === 'Olga Nová', 'vlastník dle evidence doplněný jménem');
      step('V Jednotky → Nová jednotka vyplněné číslo jednotky a v části „Vlastník na webu“ jméno a e-mail: po „Uložit jednotku“ web založil účet vlastníka (bez administrace), přiřadil ho k jednotce, doplnil „Vlastník dle evidence“ a poslal pozvánku s odkazem na nastavení hesla.');

      // Kdo to je: z vlastníka člen výboru, který dál vlastní byt; přístup do administrace se sám nezmění.
      await admin.goto(T + '/admin/uzivatele/' + olga);
      check(await admin.isChecked('[name=who][value=owner]'), 'stávající účet: Kdo to je = Vlastník');
      await admin.check('[name=who][value=board]');
      check(await admin.isVisible('[name=owns]') && await admin.isChecked('[name=owns]'), 'u člena výboru zaškrtnuté Vlastní byt v domě');
      check((await text(admin, '[data-who-summary]')).includes('bez administrace'), 'shrnutí: přístup bez administrace');
      await shot(admin.locator('main form').first(), 'pozvani-6-kdo-to-je.jpg', 1300);
      await admin.click('main form button[type=submit]');
      check(sql(`SELECT role || '/' || kind || '/' || position FROM users WHERE id = ${olga}`) === 'resident/owner/clen_vyboru', 'uložen člen výboru, role beze změny');
      check(sql(`SELECT COUNT(*) FROM user_units WHERE user_id = ${olga}`) === '1', 'jednotka zůstala');
      step('V Uživatelé → Olga Nová je „Kdo to je“ předvybrané „Vlastník“. Po volbě „Člen výboru“ zůstalo zaškrtnuté „Vlastní byt v domě“ s jednotkou a shrnutí ukázalo „Přístup do administrace: bez administrace“ – u stávajícího účtu se přístup mění jen v Další možnosti. Uložením vznikla funkce Člen výboru, role zůstala.');

      // Kontakty: člen výboru se ukáže sám; e-mail až po zveřejnění.
      await admin.goto(T + '/admin/kontakty');
      const row = admin.locator('#vybor tr', { hasText: 'Olga Nová' });
      check(await row.count() === 1 && !(await row.locator('[name$="[show_email]"]').isChecked()), 'v Kontaktech je jako člen výboru, e-mail neveřejný');
      await row.locator('[name$="[show_email]"]').check();
      await shot(admin.locator('#vybor'), 'pozvani-7-kontakty.jpg', 1000);
      await admin.click('#vybor form.form button[type=submit]');
      check((await text(admin, '.flash')).includes('Kontakty výboru jsou uložené'), 'zveřejnění uloženo');
      await owner.goto(T + '/kontakty');
      const kt = await text(owner, '#vybor');
      check(kt.includes('Olga Nová') && kt.includes('olga.nova@pozvani.example.cz') && kt.includes('Člen výboru'), 'obyvatel vidí člena výboru s e-mailem');
      step('Administrace Kontakty → Výbor a kontrolní komise: nový člen výboru se v seznamu objevil sám, s neveřejným telefonem i e-mailem. Po zaškrtnutí „zveřejnit“ u e-mailu a „Uložit kontakty výboru“ ho obyvatel vidí na stránce Kontakty ve Výboru SVJ.');
      run(`DELETE FROM board_contacts WHERE user_id = ${olga}; DELETE FROM units WHERE number = '99';`);
      run("DELETE FROM user_units WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@pozvani.example.cz'); DELETE FROM users WHERE email LIKE '%@pozvani.example.cz'; DELETE FROM unit_requests;");
    }

    // ---------- Profil domu, pasport a revize pro vlastníky (návrh 36) ----------
    begin('profil-a-pasport-domu', 'Předstih upozornění (180 dní u energetického průkazu a u ověření měřidel, 60 dní u výročí pojištění) je volba webu, ne zákonná lhůta. Právní údaje jsme neověřovali: dobu platnosti energetického průkazu, výpovědní lhůtu pojistné smlouvy, dobu platnosti ověření měřidel ani termín hlášení JMHZ – běh zkouší jen to, co s daty udělá web. Lhůty revizí v katalogu běh nezkouší (zdroj je uveden u katalogu). Co web udělá s rokem nebo počtem v jiném tvaru a přestupné výročí 29. 2. pokrývají unit testy. Údaje o domě, firma, pojišťovna a číslo měřidla jsou smyšlené.');
    {
      edition('premium', true);
      const wipe = () => run("DELETE FROM settings WHERE substr(key, 1, 5) = 'prof_' OR substr(key, 1, 4) = 'pas_' OR key IN ('revize_public', 'ap_jmhz')");
      const setv = (k) => sql(`SELECT value FROM settings WHERE key = '${k}'`);
      const apText = async (sel = 'main') => { await admin.goto(T + '/admin/autopilot'); return (await admin.locator(sel).allTextContents()).join(' ').replace(/\s+/g, ' '); };   // chybějící část přehledu = prázdný text, ne přerušení běhu
      const legends = () => admin.$$eval('main form fieldset legend', (x) => x.map((y) => y.textContent.trim()));
      const profForm = 'main form:has(fieldset.profil-q)';
      const pubForm = 'main form:has([name=revize_public])';
      wipe();

      // Před vyplněním profilu: nic se neskrývá a nic se nevyčítá.
      const ap0 = await apText();
      check(!ap0.includes('Nehlídá se:') && !ap0.includes('Podat jednotné měsíční hlášení') && !ap0.includes('Energetický průkaz domu') && !ap0.includes('Výročí pojištění domu'), 'před vyplněním: Co je potřeba bez položek z profilu a pasportu');
      await admin.goto(T + '/admin/revize/katalog');
      const leg0 = await legends();
      check(['Výtah', 'Plyn', 'Komín a spalinové cesty', 'Kotelna', 'Hromosvod', 'Elektřina', 'Požární ochrana'].every((g) => leg0.includes(g)) && (await text(admin)).includes('Katalog ukazuje všechna zařízení'), 'před vyplněním: katalog ukazuje všechny skupiny: ' + leg0.join(', '));
      step('Bez vyplněného profilu ukázal katalog revizí všechny skupiny zařízení a Co je potřeba na chybějící revize neupozorňovalo.');

      // Profil: výtah ano, plyn, komín a kotelna ne, hromosvod nevím, odměny ano.
      await admin.goto(T + '/admin/revize');
      await admin.click('main a:visible[href$="/admin/revize/profil-domu"]');
      check(admin.url().endsWith('/admin/revize/profil-domu') && await helpLink(admin, 'profil-a-pasport-domu'), 'Revize a údržba → Profil domu, odkaz na návod: ' + admin.url());
      check(await admin.locator('fieldset.profil-q').count() === 8 && await admin.locator('fieldset.profil-q input[type=radio][value=""]:checked').count() === 8, 'osm otázek, výchozí odpověď Nevím');
      check(!(await admin.isChecked('[name=revize_public]')), 'přehled revizí pro vlastníky je ve výchozím stavu vypnutý');
      const pick = (k, v) => admin.check(`input[name="p[${k}]"][value="${v}"]`);
      await pick('vytah', 'ano'); await pick('plyn', 'ne'); await pick('komin', 'ne'); await pick('kotelna', 'ne'); await pick('odmeny', 'ano');
      await shot(admin.locator(profForm), 'profil-1-otazky.jpg', 1150);
      await Promise.all([admin.waitForNavigation(), admin.click(profForm + ' button[type=submit]')]);
      const pf = await flash(admin);
      check(admin.url().endsWith('/admin/revize/katalog') && /Profil domu je uložený\. Podle něj v evidenci chybí revize: \d+/.test(pf), 'po uložení: katalog a počet chybějících revizí: ' + pf);
      check(setv('prof_vytah') === 'ano' && setv('prof_plyn') === 'ne' && setv('prof_hromosvod') === '' && setv('prof_kotelna70') === 'ne' && setv('prof_komin_tuha') === 'ne', 'uložené odpovědi; podřízené otázky bez kotelny a komína jsou Ne');
      step('Správce v profilu odpověděl: výtah Ano, plyn Ne, komín Ne, kotelna Ne, hromosvod Nevím, odměny výboru Ano. Po uložení web otevřel katalog a napsal, kolik revizí v evidenci chybí; u výkonu nad 70 kW a spotřebičů na pevná paliva uložil Ne.');
      const leg1 = await legends(); const kat = await text(admin);
      check(leg1.includes('Výtah') && leg1.includes('Hromosvod') && leg1.includes('Elektřina') && !leg1.includes('Plyn') && !leg1.includes('Komín a spalinové cesty') && !leg1.includes('Kotelna'), 'katalog: Ano a Nevím zůstaly, Ne se skrylo: ' + leg1.join(', '));
      const hid = (/netýká a není tu vidět: ([^.]*)\./.exec(kat) || ['', ''])[1];
      check(hid.includes('Plyn') && hid.includes('Komín a spalinové cesty') && hid.includes('Kotelna') && !hid.includes('Hromosvod'), 'katalog vypíše, co podle profilu skryl: ' + hid);
      step('Katalog po uložení ukázal skupiny Výtah (Ano) a Hromosvod (Nevím), skryl Plyn, Komín a spalinové cesty a Kotelnu (Ne) a pod seznamem je vyjmenoval.');
      const soon = await apText('#ap-soon');
      check(/Nehlídá se: Výtah \(\d+×\)/.test(soon) && soon.includes('Odborná prohlídka výtahu') && /Nehlídá se: Elektřina \(\d+×\)/.test(soon), 'Co je potřeba, část Brzy: chybějící revize výtahu a elektřiny: ' + soon.slice(0, 500));
      const ap1 = await text(admin);
      check(!ap1.includes('Nehlídá se: Hromosvod') && !ap1.includes('Nehlídá se: Plyn') && !ap1.includes('Nehlídá se: Kotelna'), 'Nevím a Ne se v Co je potřeba nevyčítá');
      check(setv('ap_jmhz') === '1' && ap1.includes('Podat jednotné měsíční hlášení (JMHZ) za'), 'odměny Ano zapnuly připomínku JMHZ');
      await admin.goto(T + '/admin/autopilot');
      const kw = ((await admin.locator('details.kok-watch').allTextContents()).join(' ')).replace(/\s+/g, ' ');
      check(kw.includes('Úplnost revizí podle profilu domu upozorní') && kw.includes('Hlášení o odměnách výboru (JMHZ) připomenutí do 20. dne'), 'Co je potřeba, Co web hlídá za Vás: úplnost revizí a JMHZ zapnuté: ' + kw.slice(0, 300));
      step('Co je potřeba ukázalo v části Brzy položky „Nehlídá se: Výtah“ a „Nehlídá se: Elektřina“ (elektřina se týká každého domu), hromosvod s odpovědí Nevím ani skryté skupiny nevyčítalo. Odpověď Ano u odměn zapnula připomínku JMHZ; na stránce Co je potřeba jsou obě hlídání v seznamu Co web hlídá za Vás.');
      await admin.goto(T + '/admin/revize/profil-domu');
      check((await text(admin)).includes('V evidenci revizí chybí') && await admin.locator('main a:has-text("Přidat z katalogu")').count() === 1, 'profil: rámeček V evidenci revizí chybí');
      await pick('odmeny', 'ne');
      await Promise.all([admin.waitForNavigation(), admin.click(profForm + ' button[type=submit]')]);
      check(setv('ap_jmhz') === '0' && !(await apText()).includes('Podat jednotné měsíční hlášení'), 'odměny Ne připomínku JMHZ vypnuly');
      step('Na stránce profilu je rámeček „V evidenci revizí chybí“ s tlačítkem Přidat z katalogu. Odpověď Ne u odměn připomínku JMHZ vypnula.');

      // Pasport: dvě data a jejich předstih.
      await admin.goto(T + '/admin/revize');
      await admin.click('main a:visible[href$="/admin/revize/pasport-domu"]');
      check(admin.url().endsWith('/admin/revize/pasport-domu') && await helpLink(admin, 'profil-a-pasport-domu'), 'Revize a údržba → Pasport domu, odkaz na návod: ' + admin.url());
      const secs = await admin.$$eval('main form.pasport fieldset legend', (x) => x.map((y) => y.textContent.trim()));
      check(secs.join('|') === 'Stavba|Obálka domu|Technická zařízení|Energetický průkaz a pojištění|Poznámky' && (await text(admin)).includes('Vyplněno 0 z 24 údajů'), 'pasport: pět oddílů, 24 údajů: ' + secs.join('|'));
      const savePas = async (vals) => {
        await admin.goto(T + '/admin/revize/pasport-domu');
        for (const [k, v] of Object.entries(vals)) await admin.fill('#pas-' + k, v);
        await Promise.all([admin.waitForNavigation(), admin.click('main form.pasport button[type=submit]')]);
        return flash(admin);
      };
      for (const [k, v] of Object.entries({ rok_vystavby: '1978', konstrukce: 'panelová', penb_trida: 'C', penb_do: addD(pToday, 100), pojistovna: 'Ukázková pojišťovna, smlouva 000000', pojisteni_vyroci: addD(pToday, 30), pojistna_castka: '100 mil. Kč', pojistna_rok: '2015' })) await admin.fill('#pas-' + k, v);
      await Promise.all([admin.waitForNavigation(), admin.click('main form.pasport button[type=submit]')]);
      check((await flash(admin)).includes('Pasport domu je uložený') && (await text(admin)).includes('Vyplněno 8 z 24 údajů'), 'pasport uložen, vyplněno 8 z 24');
      const gap = (await text(admin, '#pojistna-castka-dnes')).replace(/\s+/g, ' ');
      check(gap.includes('Od roku 2015 vzrostly ceny') && /o 59 ?%/.test(gap) && gap.includes('159 000 000') && gap.includes('ne ocenění domu'), 'pojistná částka: růst cen a dnešní krytí: ' + gap);
      check((await admin.inputValue('#pas-pojistna_castka')).replace(/\s/g, ' ') === '100 000 000 Kč' && (await admin.inputValue('#pas-dotaz')).includes('§ 2854'), 'částka v milionech převedena na číslo; dotaz pojišťovně připravený');
      await shot(admin.locator('main form.pasport fieldset:has(#pas-penb_do)'), 'profil-2-pasport.jpg');
      step('K pojistné částce 100 mil. Kč z roku 2015 web spočítal růst cen staveb o 59 % a dnešní krytí asi 159 000 000 Kč a připravil dotaz pojišťovně.');
      let ap2 = await apText();
      check(ap2.includes('Energetický průkaz domu') && /o 59\s?%/.test(ap2) && ap2.includes('Výročí pojištění domu') && ap2.includes('Ukázková pojišťovna'), 'Co je potřeba: průkaz (za 100 dní) a výročí pojištění (za 30 dní)');
      step('Správce v pasportu vyplnil 8 z 24 údajů, mezi nimi konec platnosti energetického průkazu za 100 dní a výročí pojistné smlouvy za 30 dní. Obě položky se objevily v Co je potřeba.');
      await savePas({ penb_do: addD(pToday, 181), pojisteni_vyroci: addD(pToday, 61) });
      ap2 = await apText();
      check(!ap2.includes('Energetický průkaz domu') && !ap2.includes('Výročí pojištění domu'), 'za 181 a 61 dní se položky ještě neukážou');
      await savePas({ penb_do: addD(pToday, 180), pojisteni_vyroci: addD(pToday, 60) });
      ap2 = await apText();
      check(ap2.includes('Energetický průkaz domu') && ap2.includes('Výročí pojištění domu'), 'přesně 180 a 60 dní předem se položky ukážou');
      await savePas({ penb_do: addD(pToday, -3), pojisteni_vyroci: addD(pToday, -3) });
      const late = await apText('#ap-late');
      check(late.includes('Energetický průkaz domu') && late.includes('Platnost průkazu energetické náročnosti skončila') && !(await text(admin)).includes('Výročí pojištění domu'), 'průkaz po datu je Po termínu; výročí pojištění se po datu přesune na další rok');
      step('S daty za 181 a 61 dní položky v Co je potřeba nebyly, s daty přesně za 180 a 60 dní ano. Průkaz s datem v minulosti byl v části Po termínu; výročí pojištění se po uplynutí přesunulo na další rok a z přehledu zmizelo.');

      // Ověření (cejch) měřidel: datum v Připravenosti.
      run(`INSERT INTO readings (unit_id, kind, meter_no, amount, read_date) VALUES (${unitId('A/1')}, 'tv', 'TV-88001', 12, '${pToday}')`);
      await admin.goto(T + '/admin/odecty/pripravenost');
      const vu = 'input[name="vu[TV-88001]"]';
      check(await admin.locator(vu).count() === 1, 'Připravenost: řádek měřidla s polem Ověření platí do');
      if (await admin.locator(vu).count() === 1) {
        await admin.fill(vu, addD(pToday, 181));
        await Promise.all([admin.waitForNavigation(), admin.click('main form:has(table) button[type=submit]')]);
        const c0 = (/Končí ověření měřidel \((\d+)\)/.exec(await apText()) || [0, '0'])[1];
        await admin.goto(T + '/admin/odecty/pripravenost'); await admin.fill(vu, addD(pToday, 180));
        await Promise.all([admin.waitForNavigation(), admin.click('main form:has(table) button[type=submit]')]);
        const c1 = (/Končí ověření měřidel \((\d+)\)/.exec(await apText()) || [0, '0'])[1];
        check(+c1 === +c0 + 1 && (await text(admin)).includes('do půl roku'), `ověření měřidla: za 181 dní se nepočítá (${c0}), za 180 dní ano (${c1})`);
      }
      step('V Připravenosti na dálkové odečty správce zapsal u měřidla konec ověření: s datem za 181 dní se do položky „Končí ověření měřidel“ nezapočítalo, s datem za 180 dní ano.');

      // Revize pro vlastníky: výchozí stav vypnuto, po zapnutí jen název a data.
      const mTitle = 'Revize elektroinstalace (společné prostory)';
      run(`INSERT INTO maintenance (title, contractor, last_date, interval_months, next_date, note) VALUES ('${mTitle}', 'Elektro Ukázka s.r.o.', '${addD(pToday, -1806)}', 60, '${addD(pToday, 20)}', 'Interní poznámka výboru')`);
      const off = await owner.goto(T + '/revize-domu');
      check(off.status() === 404 && await owner.locator('#hlavni-menu a[href$="/revize-domu"]').count() === 0, 'vypnuto: stránka Revize domu neexistuje a v nabídce není: ' + off.status());
      await admin.goto(T + '/admin/revize/profil-domu');
      await admin.check('[name=revize_public]');
      await Promise.all([admin.waitForNavigation(), admin.click(pubForm + ' button[type=submit]')]);
      check((await flash(admin)).includes('Přihlášení obyvatelé teď vidí přehled revizí') && await admin.isChecked('[name=revize_public]'), 'přehled pro vlastníky zapnut: ' + await flash(admin));
      const on = await owner.goto(T + '/revize-domu');
      const ot = await text(owner);
      check(on.status() === 200 && ot.includes(mTitle) && ot.includes('Naposledy') && ot.includes('Další termín') && ot.includes('Blíží se') && await owner.locator('#hlavni-menu .nav-group:has(summary:has-text("Dům")) a[href$="/revize-domu"]').count() === 1, 'vlastník vidí název revize a data, stránka je v menu ve skupině Dům: ' + ot.slice(0, 300));
      check(!ot.includes('Elektro Ukázka') && !ot.includes('Interní poznámka') && await owner.locator('main .revdom a').count() === 0, 'vlastník nevidí dodavatele ani poznámku a stránka nemá odkazy na protokoly');
      await shot(owner.locator('main'), 'profil-3-vlastnik.jpg', 1100);
      const anon = await (await b.newContext({ locale: 'cs-CZ' })).newPage();
      await anon.goto(T + '/revize-domu');
      check(anon.url().includes('/prihlaseni') && !(await text(anon, 'body')).includes(mTitle), 'nepřihlášený návštěvník skončí na přihlášení: ' + anon.url());
      await anon.context().close();
      step('Ve výchozím stavu vlastník stránku Revize domu neotevřel (404) a v nabídce ji neměl. Po zaškrtnutí „Obyvatelé vidí přehled revizí“ ji měl v menu ve skupině Dům a viděl název revize, datum poslední revize, další termín a stav (u revize s termínem za 20 dní „Blíží se“); dodavatele ani poznámku výboru stránka neobsahovala. Nepřihlášeného návštěvníka web poslal na přihlášení.');
      await admin.uncheck('[name=revize_public]');
      await Promise.all([admin.waitForNavigation(), admin.click(pubForm + ' button[type=submit]')]);
      check((await flash(admin)).includes('Přehled revizí obyvatelé nevidí') && (await owner.goto(T + '/revize-domu')).status() === 404, 'po vypnutí stránka zase neexistuje');
      step('Po vypnutí přepínače stránka Revize domu pro vlastníka znovu neexistovala.');
      edition('free'); await admin.goto(T + '/admin/revize/profil-domu');
      check((await admin.locator('fieldset.profil-q').count()) > 0, 'edice Zdarma: profil domu je dostupný');
      edition('premium', true);
      step('Revize a údržba včetně profilu domu jsou ve všech edicích: formulář profilu domu se otevřel i v edici Zdarma.');
      run("DELETE FROM readings WHERE meter_no = 'TV-88001'; DELETE FROM meter_info WHERE meter_no = 'TV-88001'; DELETE FROM maintenance WHERE note = 'Interní poznámka výboru'");
      wipe();
    }

    await overitJednotky();
    // ---------- Snímek pro stránku Pro správcovské firmy (assets/landing) – až na konci: založí ukázkový web a ukázkovou správcovskou firmu ----------
    await s.goto(BASE + '/sprava'); s.once('dialog', (d) => d.accept());
    await Promise.all([s.waitForNavigation(), s.click('form[action$="/demo"] button')]);
    const prt = await (await b.newContext({ viewport: { width: 1280, height: 800 }, locale: 'cs-CZ', colorScheme: 'light' })).newPage();
    await prt.goto(BASE + '/partner/ukazka');
    check(await prt.locator('.kok .kok-list li').count() >= 2, 'kokpit správce pro snímek na stránce Pro správcovské firmy má položky');   // po vstupu se otevře kokpit správce
    // Čeká na Vás je jediný seznam úkolů (12/2026): bez karet oblastí, počet v nadpisu = počet položek.
    check(await prt.locator('.kok-area').count() === 0 && await prt.locator('.kok-wait h2 .admin-count').textContent() === String(await prt.locator('.kok .kok-list li').count()), 'kokpit správce: bez karet oblastí, počet v nadpisu sedí s počtem položek');
    await prt.evaluate(() => document.querySelector('.demo-bar')?.remove());
    await prt.screenshot({ path: path.join(ROOT, 'assets/landing/partner-prehled.jpg'), type: 'jpeg', quality: 74 });
    // Hlavní snímek úvodu (rozhodnutí provozovatele 12/2026): Přehled ukázkového domu s oddílem Stav domu v číslech – dlaždice a grafy hned pod nadpisem.
    const dm = await (await b.newContext({ viewport: { width: 1280, height: 800 }, locale: 'cs-CZ', colorScheme: 'light' })).newPage();
    { // Uvítání po přihlášení: ukáže se jednou, samo zmizí a po obnovení stránky se neopakuje.
      const uc = await b.newContext({ reducedMotion: 'no-preference', locale: 'cs-CZ', ignoreHTTPSErrors: true, viewport: { width: 1200, height: 800 } }); const up1 = await uc.newPage(); await up1.goto(`https://demo.${DOMAIN}/vstup`); await up1.evaluate(() => { window.name = 's-uvitanim'; });
      await Promise.all([up1.waitForNavigation({ waitUntil: 'domcontentloaded' }), up1.locator('button', { hasText: /Jako vlastník/ }).first().click()]);
      const uvit = (await up1.textContent('.uvitani p').catch(() => '')).trim(); check(uvit !== '' && !uvit.includes('Dobrý den'), 'po vstupu do ukázky se ukáže název domu, ne pozdrav cizím jménem: ' + uvit);
      await up1.waitForSelector('.uvitani', { state: 'detached', timeout: 5000 }); check(await up1.isVisible('h1'), 'uvítání samo zmizí a je vidět stránka');
      await up1.reload(); check(await up1.locator('.uvitani').count() === 0, 'po obnovení stránky se uvítání neopakuje'); await uc.close(); }
    await dm.goto(`https://demo.${DOMAIN}/vstup`);
    await Promise.all([dm.waitForNavigation(), dm.locator('button', { hasText: /Jako výbor/ }).first().click()]);
    await dm.goto(`https://demo.${DOMAIN}/ukazka/vse`);   // celé menu a čísla; výchozí ukázka je stručná
    await dm.goto(`https://demo.${DOMAIN}/admin`);
    check((await text(dm, 'main')).includes('Stav domu v číslech') && (await text(dm, 'main')).includes('Fond oprav'), 'Stav domu v číslech ukázkového domu pro snímek na úvodní stránce');
    await dm.evaluate(() => { document.querySelectorAll('.demo-bar, main .flash, main .plan-line, main .dsh-actions, .page-help, main .kok, main .page-head .lead, .asst, .asst-fab, [data-asst]').forEach((x) => x.remove()); window.scrollTo(0, 0); });
    await dm.screenshot({ path: path.join(ROOT, 'assets/landing/administrace.jpg'), type: 'jpeg', quality: 74 });

    await natocitKolaz();

    // Animace dlaždic úvodu (rozhodnutí provozovatele 22. 12. 2026): Rok výboru a Odečty v telefonu, z ukázkového domu.
    // Snímky se pořizují po krocích přímo ze stránky a skládá je ffmpeg; bez něj zůstanou dosavadní soubory.
    const haveFfmpeg = (() => { try { execFileSync('ffmpeg', ['-version'], { stdio: 'ignore' }); return true; } catch (e) { return false; } })();
    if (!haveFfmpeg) console.log('pozor: ffmpeg není k dispozici, animace dlaždic úvodu se nepřetočily');
    else {
      const AN = path.join(ROOT, 'assets/landing/anim'); fs.mkdirSync(AN, { recursive: true });
      const still = (p) => p.evaluate(() => { document.querySelectorAll('.demo-bar, .staging-bar, .asst, .asst-fab, [data-asst], .page-help, .help-link, main .flash').forEach((x) => x.remove()); const st = document.createElement('style'); st.textContent = '*{transition:none!important;animation:none!important;scroll-behavior:auto!important}'; document.head.appendChild(st); });
      const assemble = (name, dir, n, maxW = 1000) => {
        const vf = `scale='if(gt(iw,${maxW}),${maxW},iw)':-2:flags=lanczos`;
        execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-framerate', '15', '-i', path.join(dir, '%03d.png'), '-vf', vf + ',format=yuv420p', '-c:v', 'libx264', '-crf', '27', '-preset', 'slow', '-movflags', '+faststart', path.join(AN, name + '.mp4')]);
        execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-i', path.join(dir, String(n - 1).padStart(3, '0') + '.png'), '-vf', vf, '-q:v', '4', path.join(AN, name + '.jpg')]);
        const dim = execFileSync('ffprobe', ['-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=width,height', '-of', 'csv=p=0', path.join(AN, name + '.mp4')]).toString().trim().split(',').map(Number);
        fs.writeFileSync(path.join(AN, name + '.json'), JSON.stringify({ w: dim[0], h: dim[1], snimku: n }) + '\n');
        fs.rmSync(dir, { recursive: true, force: true });
        check(fs.statSync(path.join(AN, name + '.mp4')).size < 600000, 'animace ' + name + ' je menší než 600 kB: ' + fs.statSync(path.join(AN, name + '.mp4')).size);
      };
      const frames = (page, clip) => { const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'svj-anim-')); let n = 0; return { dir, count: () => n, snap: async (k = 1) => { for (let i = 0; i < k; i++) await page.screenshot({ path: path.join(dir, String(n++).padStart(3, '0') + '.png'), ...(clip ? { clip } : {}) }); } }; };

      // Posun stránkou dolů a zpět (smyčka navazuje): společné pro snímky z počítače i telefonu.
      const ease = (t) => t * t * (3 - 2 * t);
      const scrollLoop = async (page, fr, dist) => {
        await fr.snap(14);
        for (let i = 1; i <= 34; i++) { await page.evaluate((y) => window.scrollTo(0, y), dist * ease(i / 34)); await fr.snap(1); }
        await fr.snap(22);
        for (let i = 1; i <= 22; i++) { await page.evaluate((y) => window.scrollTo(0, y), dist * (1 - ease(i / 22))); await fr.snap(1); }
        await fr.snap(6);
      };

      // Rok výboru (rozhodnutí provozovatele 22. 12. 2026: ne posun stránkou – hned vedle je telefon, který se hýbe stejně): tečky naskáčou na osu od ledna, objeví se „dnes“ a první položky seznamu.
      const ar = await (await b.newContext({ viewport: { width: 1280, height: 860 }, deviceScaleFactor: 1.25, locale: 'cs-CZ', colorScheme: 'light' })).newPage();
      await ar.goto(`https://demo.${DOMAIN}/vstup`); await Promise.all([ar.waitForNavigation(), ar.locator('button', { hasText: /Jako výbor/ }).first().click()]);
      await ar.goto(`https://demo.${DOMAIN}/admin/autopilot/rok`); await still(ar);
      const ri = await ar.evaluate(() => {
        const svg = document.querySelector('svg.rok-osa'); const h1 = document.querySelector('main h1');
        const dots = [...new Set([...svg.querySelectorAll('circle')].map((c) => (c.closest('a') && c.closest('a').querySelectorAll('circle').length === 1 ? c.closest('a') : c)))].sort((x, y) => x.getBoundingClientRect().left - y.getBoundingClientRect().left);
        dots.forEach((d, i) => { d.setAttribute('data-anim-dot', i); d.style.opacity = 0; });
        const today = [...svg.querySelectorAll('*')].filter((x) => /dnes/.test(x.textContent || '') && x.children.length === 0).map((x) => (x.parentElement === svg ? x : x.parentElement));
        [...today, ...[...svg.querySelectorAll('line')].filter((l) => l.getAttribute('stroke-dasharray') || /dnes|today/.test(l.getAttribute('class') || ''))].forEach((x) => { x.setAttribute('data-anim-today', 1); x.style.opacity = 0; });
        const items = [...document.querySelectorAll('main li')].filter((li) => li.getBoundingClientRect().top > svg.getBoundingClientRect().bottom && li.getBoundingClientRect().top < 900);
        items.forEach((li, i) => { li.setAttribute('data-anim-li', i); li.style.opacity = 0; });
        const r = document.querySelector('main').getBoundingClientRect();
        return { dots: dots.length, items: items.length, top: Math.round(h1.getBoundingClientRect().top - 24), left: Math.round(r.left), width: Math.round(r.width) };
      });
      check(ri.dots >= 8 && ri.items >= 2, 'Rok výboru ukázkového domu má tečky a položky pro animaci: ' + JSON.stringify(ri));
      const fr = frames(ar, { x: ri.left, y: ri.top, width: ri.width, height: 600 });
      await fr.snap(6);
      for (let i = 0; i < ri.dots; i++) { await ar.evaluate((i) => { document.querySelector(`[data-anim-dot="${i}"]`).style.opacity = 1; }, i); await fr.snap(3); }
      await ar.evaluate(() => document.querySelectorAll('[data-anim-today]').forEach((x) => { x.style.opacity = 1; })); await fr.snap(8);
      for (let i = 0; i < ri.items; i++) { await ar.evaluate((i) => { document.querySelector(`[data-anim-li="${i}"]`).style.opacity = 1; }, i); await fr.snap(4); }
      await fr.snap(30); assemble('rok-vyboru', fr.dir, fr.count());

      // Odečty v telefonu obyvatele: sloupce spotřeby vyrostou měsíc po měsíci, nejdřív první graf, pak druhý.
      const ao = await (await b.newContext({ viewport: { width: 390, height: 780 }, deviceScaleFactor: 2, locale: 'cs-CZ', colorScheme: 'light' })).newPage();
      await ao.goto(`https://demo.${DOMAIN}/vzhled/bez-ozdob`); await ao.goto(`https://demo.${DOMAIN}/vstup`); await Promise.all([ao.waitForNavigation(), ao.locator('button', { hasText: /Jako vlastník/ }).first().click()]);
      await ao.goto(`https://demo.${DOMAIN}/odecty`); await still(ao);
      const oi = await ao.evaluate(() => {
        const charts = [...document.querySelectorAll('svg.meter-chart')].slice(0, 2); let n = 0;
        charts.forEach((svg, c) => {
          const bars = [...svg.querySelectorAll('rect')].filter((r) => parseFloat(r.getAttribute('height')) > 2 && parseFloat(r.getAttribute('width')) < 60).sort((x, y) => parseFloat(x.getAttribute('x')) - parseFloat(y.getAttribute('x')));
          bars.forEach((r, i) => { r.setAttribute('data-bar', c + '-' + i); r.dataset.y = r.getAttribute('y'); r.dataset.h = r.getAttribute('height'); r.setAttribute('height', 0); r.setAttribute('y', parseFloat(r.dataset.y) + parseFloat(r.dataset.h)); });
          n = Math.max(n, bars.length);
          [...svg.querySelectorAll('text')].filter((t) => /^[\d,.]+$/.test(t.textContent.trim())).forEach((t) => { t.setAttribute('data-val', c); t.style.opacity = 0; });
        });
        window.scrollTo(0, Math.max(0, document.querySelector('main h1').getBoundingClientRect().top + window.scrollY - 150));
        return { charts: charts.length, bars: n };
      });
      check(oi.charts === 2 && oi.bars >= 6, 'Odečty ukázkového domu mají dva grafy spotřeby pro animaci: ' + JSON.stringify(oi));
      const fo = frames(ao, null);
      const grow = async (c) => {
        for (let i = 0; i < oi.bars; i++) for (const k of [0.5, 1]) { await ao.evaluate(([c, i, k]) => { const r = document.querySelector(`[data-bar="${c}-${i}"]`); if (!r) return; const h = parseFloat(r.dataset.h) * k; r.setAttribute('height', h); r.setAttribute('y', parseFloat(r.dataset.y) + parseFloat(r.dataset.h) - h); }, [c, i, k]); await fo.snap(1); }
        await ao.evaluate((c) => document.querySelectorAll(`[data-val="${c}"]`).forEach((t) => { t.style.opacity = 1; }), c); await fo.snap(5);
      };
      await fo.snap(6); await grow(0);
      const y0 = await ao.evaluate(() => window.scrollY); const y1 = await ao.evaluate(() => Math.round(document.querySelectorAll('svg.meter-chart')[1].getBoundingClientRect().top + window.scrollY - 330));
      for (let i = 1; i <= 10; i++) { const t = i / 10; await ao.evaluate((y) => window.scrollTo(0, y), y0 + (y1 - y0) * t * t * (3 - 2 * t)); await fo.snap(1); }
      await grow(1); await fo.snap(30); assemble('odecty', fo.dir, fo.count());

      // Můj byt v telefonu obyvatele: stránka pomalu sjede dolů a vrátí se (smyčka navazuje).
      await ao.goto(`https://demo.${DOMAIN}/muj-byt`); await still(ao);
      const mh = await ao.evaluate(() => Math.min(620, document.documentElement.scrollHeight - window.innerHeight));
      check(mh > 200 && (await text(ao, 'main')).includes('Platby'), 'Můj byt ukázkového domu pro animaci');
      const fm = frames(ao, null);
      await scrollLoop(ao, fm, mh); assemble('muj-byt', fm.dir, fm.count(), 600);

      // Shromáždění: čtyři kroky (svolání, před, na místě, po) se objeví jeden po druhém.
      await ar.setViewportSize({ width: 1100, height: 860 });
      await ar.goto(`https://demo.${DOMAIN}/admin/shromazdeni`);
      const evHref = await ar.evaluate(() => ([...document.querySelectorAll('a[href]')].map((x) => x.getAttribute('href')).find((h) => /\/admin\/shromazdeni\/\d+$/.test(h)) || ''));
      check(evHref !== '', 'ukázkový dům má shromáždění pro animaci');
      await ar.goto(new URL(evHref, `https://demo.${DOMAIN}`).href); await still(ar);
      const si = await ar.evaluate(() => {
        document.querySelectorAll('details.page-help, .admin-crumbs, .admin-tabs').forEach((x) => x.remove());
        const ph = [...document.querySelectorAll('details.st-phase')]; ph.forEach((d, i) => { d.open = false; d.setAttribute('data-anim-ph', i); d.style.opacity = 0; });
        const chips = [...document.querySelectorAll('ol.st-progress > li')]; chips.forEach((c, i) => { c.setAttribute('data-anim-chip', i); c.style.opacity = 0.25; });
        window.scrollTo(0, 0); const r = document.querySelector('main').getBoundingClientRect(); const h1 = document.querySelector('main h1');
        const last = ph[ph.length - 1].getBoundingClientRect();
        return { phases: ph.length, chips: chips.length, left: Math.round(r.left), width: Math.round(r.width), top: Math.round(h1.getBoundingClientRect().top - 24), bottom: Math.round(last.bottom + 28) };
      });
      check(si.phases === 4 && si.chips === 4, 'přehled shromáždění má čtyři kroky pro animaci: ' + JSON.stringify(si));
      const fs2 = frames(ar, { x: si.left, y: si.top, width: si.width, height: Math.min(si.bottom - si.top, 700) });
      await fs2.snap(8);
      for (let i = 0; i < si.phases; i++) { await ar.evaluate((i) => { document.querySelector(`[data-anim-ph="${i}"]`).style.opacity = 1; const c = document.querySelector(`[data-anim-chip="${i}"]`); if (c) c.style.opacity = 1; }, i); await fs2.snap(14); }
      await fs2.snap(34); assemble('shromazdeni', fs2.dir, fs2.count());

      // Hlavní snímek úvodu (rozhodnutí provozovatele 22. 12. 2026: posun stránkou místo rostoucích grafů): Přehled sjede dolů a vrátí se.
      await dm.goto(`https://demo.${DOMAIN}/admin`); await still(dm);
      const hi = await dm.evaluate(() => { document.querySelectorAll('main .plan-line, main .dsh-actions, main .kok, main .page-head .lead').forEach((x) => x.remove()); window.scrollTo(0, 0); return { max: document.documentElement.scrollHeight - window.innerHeight, kpi: document.querySelectorAll('.dsh-kpi-num').length }; });
      check(hi.kpi >= 3 && hi.max > 300, 'Přehled ukázkového domu má Stav domu v číslech a dost obsahu pro animaci: ' + JSON.stringify(hi));
      const fh = frames(dm, null);
      await scrollLoop(dm, fh, Math.min(620, hi.max)); assemble('prehled', fh.dir, fh.count());
    }
    }   // celyBeh
  } catch (e) {
    failures.push('přerušeno (' + current + '): ' + e.message.split('\n')[0]);
    console.error(e.stack);
  } finally {
    await b.close(); server.kill(); tls.close(); if (fake) fake.close(); fs.rmSync(STORE, { recursive: true, force: true });
  }
  for (const [slug, r] of Object.entries(results)) console.log(`${slug}: ${r.checks} kontrol\n  - ${r.steps.join('\n  - ')}`);
  if (failures.length) { console.log('\nSELHALO – návody neplatí:\n' + failures.join('\n')); process.exit(1); }
  // OVERIT_ZAPSAT=1 s OVERIT_ONLY: do overeno.json zapíše datum a kroky jen ověřených částí (nový návod bez celého běhu); snímky se kopírují ručně.
  if (ONLY.length && process.env.OVERIT_ZAPSAT) { const f = path.join(ROOT, 'assets/help/overeno.json'); fs.writeFileSync(f, JSON.stringify({ ...JSON.parse(fs.readFileSync(f, 'utf8')), ...results }, null, 2) + '\n'); console.log('\nOvěřeno a zapsáno: ' + ONLY.join(', ')); return; }
  if (ONLY.length) { if (process.env.OVERIT_SNIMKY) fs.writeFileSync(path.join(OUT, 'overeno-cast.json'), JSON.stringify(results, null, 2) + '\n'); console.log('\nVybrané části ověřeny (' + ONLY.join(', ') + '); snímky v ' + OUT + ', overeno.json beze změny.'); return; }
  fs.writeFileSync(path.join(OUT, 'overeno.json'), JSON.stringify(results, null, 2) + '\n');
  console.log('\nVše ověřeno, snímky a overeno.json uloženy v assets/help/.');
})();
