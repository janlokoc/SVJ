// Společný základ videí (tools/video): spustí web nad dočasnou složkou (SVJ_STORAGE – skutečná data se nepoužijí),
// založí ukázkové společenství a předá skriptu přihlášeného správce (tablet na šířku) a vlastníka (telefon).
// Používají ho snimky-<název>.js; video Shromáždění (snimky.js) má stejný postup zapsaný přímo v sobě.
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const http = require('http');
const https = require('https');

const ROOT = path.resolve(__dirname, '../..');
const DOMAIN = 'spolecnyweb.cz';

module.exports = async function withWeb(OUT, body) {
  fs.mkdirSync(OUT, { recursive: true });
  const PORT = 8790 + Math.floor(Math.random() * 100), TLS_PORT = PORT + 100;
  const STORE = fs.mkdtempSync(path.join(os.tmpdir(), 'svj-video-'));
  const BASE = `https://${DOMAIN}`, T = `https://dum.${DOMAIN}`, MAIL = path.join(STORE, 'mail.log');
  const LAUNCH = { args: [`--host-resolver-rules=MAP ${DOMAIN} 127.0.0.1:${TLS_PORT}, MAP *.${DOMAIN} 127.0.0.1:${TLS_PORT}, MAP * ~NOTFOUND, EXCLUDE localhost, EXCLUDE 127.0.0.1`, '--ignore-certificate-errors', '--proxy-server=direct://'] };
  const env = { ...process.env, SVJ_STORAGE: STORE };
  const php = (code, q) => execFileSync('php', ['-r', '$f = glob(getenv("SVJ_STORAGE") . "/tenants/dum/*.sqlite")[0]; $p = new PDO("sqlite:$f"); ' + code], { env: { ...env, Q: q } }).toString().trim();
  const sql = (q) => php('echo $p->query(getenv("Q"))->fetchColumn();', q);
  const rows = (q) => JSON.parse(php('echo json_encode($p->query(getenv("Q"))->fetchAll(PDO::FETCH_NUM));', q));
  const run = (q) => php('$p->exec(getenv("Q"));', q);
  const failures = [], facts = {};
  const check = (ok, what) => { if (!ok) failures.push(what); };
  // Snímek bez plovoucích prvků (záhlaví, pruh bez připojení), ať nepřekrývají obsah.
  const unstick = (page) => page.evaluate(() => document.querySelectorAll('body *').forEach((el) => { const p = getComputedStyle(el).position; if ((p === 'sticky' || p === 'fixed') && !el.closest(innerWidth <= 1000 ? '.app-bar, .app-sheet, .site-header' : '.app-sheet')) el.style.position = 'static'; }));   // na telefonu zůstává záhlaví a spodní lišta, jak je vidí obyvatel
  const snap = (target, file, opts = {}) => target.screenshot({ path: path.join(OUT, file), ...opts });
  const text = async (page, sel = 'main') => (await page.textContent(sel)).replace(/\s+/g, ' ');

  fs.writeFileSync(path.join(STORE, 'config.php'), `<?php\nreturn ['platform' => ['domain' => '${DOMAIN}']];\n`);
  fs.writeFileSync(path.join(STORE, 'mail.sh'), `#!/bin/sh\ncat >> '${MAIL}'\n`, { mode: 0o755 });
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
    const admin = await (await b.newContext({ viewport: { width: 1180, height: 820 }, deviceScaleFactor: 2, locale: 'cs-CZ', colorScheme: 'light' })).newPage(); admin.on('dialog', (d) => d.accept()); admin.setDefaultTimeout(10000);
    const owner = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, locale: 'cs-CZ', isMobile: true, hasTouch: true, colorScheme: 'light' })).newPage(); owner.setDefaultTimeout(10000);
    await login(admin, who.admin); await login(owner, who.owner);
    await body({ b, admin, owner, who, login, T, BASE, STORE, MAIL, sql, rows, run, check, facts, snap, unstick, text });
    fs.writeFileSync(path.join(OUT, 'fakta.json'), JSON.stringify(facts, null, 2));
  } catch (e) {
    failures.push('chyba běhu: ' + e.message);
  } finally {
    await b.close(); server.kill(); tls.close();
    fs.rmSync(STORE, { recursive: true, force: true });
  }
  if (failures.length) { console.error('KONTROLY SELHALY:\n- ' + failures.join('\n- ')); process.exit(1); }
  console.log('Snímky a fakta: ' + OUT);
};
