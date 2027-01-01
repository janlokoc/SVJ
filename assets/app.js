document.documentElement.classList.add('js');

// Čekání na server (přání provozovatele 30. 12. 2026): naše logo jako dům, ve kterém se rozsvěcují a zhasínají byty.
// cekani.ukaz() = přes stránku (odeslaný formulář, pomalý odkaz), cekani.znak() = malé logo do řádku textu nebo tlačítka.
// Vzhled a pohyb jsou v assets/style.css (.cekani, .dum-okna); bez pohybu (nastavení zařízení) dům jen svítí.
const cekani = (() => {
  const NS = 'http://www.w3.org/2000/svg', d = document.body.dataset;
  const BLOKY = [[5, 17, 24, 3], [15, 9, 32, 4], [25, 17, 24, 3], [35, 9, 32, 4]];   // x, y, výška, pater – rozměry z assets/favicon.svg
  const tvar = (name, a) => { const el = document.createElementNS(NS, name); Object.entries(a).forEach(([k, v]) => el.setAttribute(k, v)); return el; };
  const dum = (cls, okna) => {
    const svg = tvar('svg', { viewBox: '4 8 40 34', class: cls, 'aria-hidden': 'true' });
    BLOKY.forEach(([x, y, h, pater]) => {
      const g = tvar('g', { class: 'dum-blok' });
      g.append(tvar('rect', { x, y, width: 8, height: h, rx: 1.5 }));
      for (let p = 0; okna && p < pater; p += 1) {
        for (let o = 0; o < 2; o += 1) {
          const misto = { x: x + 1.4 + o * 3.1, y: y + 2.6 + p * 8, width: 2.1, height: 3.6, rx: 0.4 };
          g.append(tvar('rect', { ...misto, class: 'dum-okno' }), tvar('rect', { ...misto, class: 'dum-svetlo' }));
        }
      }
      svg.append(g);
    });
    return svg;
  };
  const znak = () => dum('dum-znak', false);
  const pis = (el, t) => { el.textContent = t; el.prepend(znak()); };   // text s malým logem; další zápis do textContent logo zase odebere
  // Malé logo vedle prvku, dokud práce na pozadí neskončí (rychlé uložení neblikne). Vrací tutéž práci.
  const vedle = (el, prace) => {
    const z = znak(), t = setTimeout(() => el.append(z), 400), konec = () => { clearTimeout(t); z.remove(); };
    prace.then(konec, konec);
    return prace;
  };
  const STAZENO = 'svj_stazeno';   // cookie, kterou server pošle se staženým souborem (index.php): stránka zůstává a čekat už není na co
  let box = null, text = null, timers = [], hlidac = null;
  const skryj = () => {
    timers.forEach(clearTimeout); timers = []; clearInterval(hlidac); hlidac = null;
    if (box) { if (box.matches(':popover-open')) box.hidePopover(); box.hidden = true; }
  };
  const postav = () => {
    box = document.createElement('div'); box.className = 'cekani'; box.hidden = true;
    text = document.createElement('p'); text.setAttribute('role', 'status');
    box.append(dum('dum-okna', true), text); document.body.append(box);
    if ('showPopover' in box) box.popover = 'manual'; else box.matches = () => false;   // popover je i nad otevřeným oknem (dialog)
  };
  // kroky = [[za kolik ms, text], …]; první krok animaci ukáže, další jen mění text. Rychlá odpověď tak neblikne.
  const ukaz = (kroky) => {
    skryj();
    if (!box) postav();
    document.cookie = STAZENO + '=; Max-Age=0; path=/';
    timers = kroky.map(([ms, t], i) => setTimeout(() => {
      text.textContent = t;
      if (i) return;
      box.hidden = false;
      if (box.popover === 'manual') box.showPopover();
    }, ms));
    timers.push(setTimeout(skryj, 70000));   // hosting čekání utne po 64 s
    hlidac = setInterval(() => { if (document.cookie.includes(STAZENO + '=1')) window.dispatchEvent(new Event('stazeno')); }, 300);
  };
  window.addEventListener('stazeno', skryj);   // posílá i aplikace pro iPhone (WebViewController.swift)
  window.addEventListener('pageshow', (e) => { if (e.persisted) skryj(); });   // návrat tlačítkem Zpět
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') skryj(); });
  const chvilku = d.cekaChvilku || 'Ještě chvilku, stále na tom pracujeme…';
  return {
    znak, pis, vedle, skryj,
    odeslani: (t) => ukaz(t ? [[0, t]] : [[700, d.sending || 'Odesílám…'], [4000, d.cekaZpracovani || 'Zpracovávám…'], [15000, chvilku]]),
    odkaz: () => ukaz([[700, d.cekaNacitani || 'Načítám…'], [10000, chvilku]]),
  };
})();
// Povede klepnutí na jinou stránku tohoto webu? (ne nová záložka, kotva, soubor ani odkaz, který obslouží skript)
const vedeJinam = (e) => {
  const a = e.target.closest && e.target.closest('a[href]');
  return !a || e.defaultPrevented || e.button > 0 || e.ctrlKey || e.metaKey || e.shiftKey || a.target || a.hasAttribute('download') || a.origin !== location.origin
    || !/^https?:$/.test(a.protocol) || (a.hash && a.pathname + a.search === location.pathname + location.search) || /\/(soubor|priloha|foto|export)(\/|$)|\.[a-z0-9]{2,5}$/i.test(a.pathname) ? null : a;
};
window.addEventListener('click', (e) => { if (vedeJinam(e)) cekani.odkaz(); });
// Hledání a filtry (formuláře GET); odeslání s uložením (POST) řeší posluchač níž spolu s tlačítkem.
window.addEventListener('submit', (e) => {
  const f = e.target;
  if (!e.defaultPrevented && !f.target && !(e.submitter && e.submitter.getAttribute('formtarget')) && !/^(post|dialog)$/i.test(f.getAttribute('method') || '')) cekani.odkaz();
});

// Mobilní menu
const toggle = document.querySelector('.nav-toggle');
const nav = document.querySelector('.site-nav');
if (toggle && nav) {
  // Otevřené menu v telefonu se posouvá samo a stránka pod ním stojí (jinak by tah prstem nejdřív posouval pozadí).
  const narrow = window.matchMedia('(max-width: 1100px)');
  const lock = () => {
    const on = nav.classList.contains('is-open') && narrow.matches;
    document.documentElement.classList.toggle('nav-lock', on);
    const hdr = nav.closest('.site-header') || nav.parentElement;
    nav.style.maxHeight = on ? Math.max(200, window.innerHeight - (nav.getBoundingClientRect().top - hdr.getBoundingClientRect().top)) + 'px' : '';
  };
  window.addEventListener('resize', lock);
  narrow.addEventListener('change', lock);
  toggle.addEventListener('click', () => {
    const open = nav.classList.toggle('is-open');
    toggle.setAttribute('aria-expanded', String(open));
    lock();
  });
  // Přístupnost (kontrola 12/2026): Escape menu zavře a zaměření vrátí na tlačítko Menu.
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || !nav.classList.contains('is-open')) return;
    nav.classList.remove('is-open'); toggle.setAttribute('aria-expanded', 'false'); lock(); toggle.focus();
  });
  // Skupiny menu obyvatele (Můj byt, Dům…): v telefonu jsou to nadpisy, položky jsou vidět vždy; na počítači rozbalovací nabídky.
  const groups = nav.querySelectorAll('.nav-group details');
  const syncGroups = () => groups.forEach((d) => { d.open = narrow.matches; d.querySelector('summary').tabIndex = narrow.matches ? -1 : 0; });
  syncGroups();
  narrow.addEventListener('change', syncGroups);
  groups.forEach((d) => d.querySelector('summary').addEventListener('click', (e) => { if (narrow.matches) e.preventDefault(); }));
  // Na počítači Escape zavře otevřenou nabídku a vrátí zaměření na její název.
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || narrow.matches) return;
    nav.querySelectorAll('.nav-more details[open]').forEach((d) => { d.open = false; if (d.contains(document.activeElement)) d.querySelector('summary').focus(); });
  });
}

// Potvrzení před nevratnými akcemi (mazání, reset hesla)
document.addEventListener('submit', (e) => {
  let msg = (e.submitter && e.submitter.dataset.confirm) || e.target.dataset.confirm;
  // Hromadný e-mail: před odesláním zopakuj, komu zpráva půjde
  if (e.submitter && e.submitter.hasAttribute('data-confirm-audience')) {
    const sel = e.target.querySelector('[name=audience]');
    msg = 'Opravdu odeslat zprávu? Příjemci: ' + sel.options[sel.selectedIndex].text + '. Odeslání nelze vzít zpět.';
  }
  // Revize: „Zapsat provedení“ přepíše poslední provedení i příští termín – zopakuj datum a nový termín (data-confirm-done = měsíce opakování)
  const done = e.target.querySelector('[name=done_date]');
  if (e.target.hasAttribute('data-confirm-done') && done && done.value) {
    const cz = (d) => d.getUTCDate() + '. ' + (d.getUTCMonth() + 1) + '. ' + d.getUTCFullYear();
    const d = new Date(done.value + 'T00:00:00Z'), months = parseInt(e.target.dataset.confirmDone, 10) || 0;
    const what = e.target.dataset.confirmName ? ' – ' + e.target.dataset.confirmName : '';
    msg = 'Zapsat provedení' + what + ' ke dni ' + cz(d) + '?';
    if (months > 0) { d.setUTCMonth(d.getUTCMonth() + months); msg += ' Příští termín se posune na ' + cz(d) + '.'; }
  }
  if (msg && !window.confirm(msg)) e.preventDefault();
});

// Filtrování dlouhého seznamu dokumentů při výběru příloh
document.querySelectorAll('input[data-filter]').forEach((input) => {
  const box = document.querySelector(input.dataset.filter);
  if (!box) return;
  const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  // Řádky data-more (starší dokumenty) jsou bez hledání skryté, dokud správce nezvolí „zobrazit všechny“; hledá se ve všech.
  const filter = () => {
    const q = norm(input.value.trim());
    box.querySelectorAll(input.dataset.filterRows || 'label').forEach((l) => {
      const more = l.hasAttribute('data-more') && !box.classList.contains('show-all') && !(l.querySelector('input:checked'));
      l.hidden = q !== '' ? !norm(l.textContent).includes(q) : more;
    });
  };
  input.addEventListener('input', filter);
  document.querySelectorAll('[data-pick-all="' + input.dataset.filter + '"]').forEach((b) => b.addEventListener('click', () => { box.classList.add('show-all'); filter(); b.closest('.pick-more').hidden = true; }));
  input.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
});

// Ukazatel přihlášené účasti (šířky se nastavují skriptem kvůli bezpečnostním pravidlům stránky)
document.querySelectorAll('.meter-fill[data-width]').forEach((el) => { el.style.width = el.dataset.width + '%'; });
document.querySelectorAll('.meter-mark[data-left]').forEach((el) => { el.style.left = el.dataset.left + '%'; });

// Kontrola v administraci: vnitřní soubory webu nesmí být dostupné přímo z internetu
const probe = document.getElementById('storage-probe');
if (probe) {
  Promise.all(JSON.parse(probe.dataset.probe).map((u) => fetch(u, { credentials: 'omit', cache: 'no-store' }).then((r) => r.status === 200, () => false)))
    .then((hits) => { if (hits.some(Boolean)) probe.hidden = false; });
}

// Tisk sestav. Web otevřený z plochy iPhonu/iPadu (aplikace z plochy) tisknout neumí – window.print() tam nic neudělá.
// Místo tisku se proto v telefonu připraví PDF (assets/pdf.js), které jde přes Sdílet vytisknout nebo uložit (stejně ve stitky.js).
// iPad (iPadOS 13+) se hlásí jako Mac – pozná se podle dotykové obrazovky.
// Aplikace: web otevřený z plochy, nebo v obalu aplikace pro iPhone (značka data-aplikace na <body>, app/ext/app_shell_lib.php).
// Jediné místo, kde se to pozná; aplikace pro Android (TWA) se hlásí jako web z plochy.
const appShell = document.body.dataset.aplikace || '';
const isApp = () => appShell !== '' || window.navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches;
// Aplikace pro Android má s Chromem společné cookies, ale nákupy se skrývají jen v ní (app_android_note() v app/ext/app_shell_lib.php).
// Každé okno si pamatuje, kde běží; když tomu stránka neodpovídá, načte se jednou znovu. Nejisté okno se nechá, jak ho poslal server.
if ('obal' in document.body.dataset) {
  try {
    const here = new URL(window.location.href), q = here.searchParams.get('aplikace'), key = 'svj-obal';
    const kin = (r) => { try { const h = new URL(r).hostname, l = window.location.hostname; return h === l || h.endsWith('.' + l) || l.endsWith('.' + h); } catch (e) { return false; } };
    let where = window.sessionStorage.getItem(key);
    if (q === 'android' || document.referrer.startsWith('android-app://cz.spolecnyweb.app')) where = 'android';
    else if (!where && !isApp() && !kin(document.referrer)) where = 'web';
    if (where) window.sessionStorage.setItem(key, where);
    if (q === 'android' || q === 'web') {
      here.searchParams.delete('aplikace');
      window.history.replaceState(window.history.state, '', here);
    } else if (where && where !== (document.body.dataset.obal || 'web')) {
      const again = new URL(here); again.searchParams.set('aplikace', where);
      if (q !== null) fetch(again, { credentials: 'same-origin' }); else window.location.replace(again);
    }
  } catch (e) { /* bez úložiště okna zůstane stránka, jak ji poslal server */ }
}
const appleTouch = appShell === 'ios' || /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
const printIosApp = appleTouch && isApp();
const appScript = document.querySelector('script[src*="app.js"]');
function svjPdf() {
  if (window.svjMakePdf) { window.svjMakePdf(); return; }
  const s = document.createElement('script');
  s.src = appScript.src.replace(/app\.js(\?.*)?$/, 'pdf.js');
  s.onload = () => window.svjMakePdf();
  document.head.appendChild(s);
}
document.querySelectorAll('[data-print]').forEach((b) => {
  if (printIosApp) b.textContent = 'Vytvořit PDF';
  b.addEventListener('click', () => { if (printIosApp) svjPdf(); else window.print(); });
});
// Soubor (PDF, obrázek) otevřený přímo by v telefonu – hlavně u webu přidaného na plochu – zabral celé okno bez cesty zpět.
// Proto se přímé odkazy na soubory (ne náhled uvnitř webu) otevírají v samostatném okně, které má tlačítko Hotovo / Zavřít.
document.addEventListener('click', (e) => {
  const a = e.target.closest && e.target.closest('a[href*="/soubor/"]');
  // Stažení (šipka, tlačítko Stáhnout) obsluhuje fileDownload níže – stránka na samotný soubor nikdy nepřejde.
  if (!a || a.target || a.hasAttribute('download') || /[?&]nahled\b/.test(a.getAttribute('href') || '')) return;
  a.target = '_blank';
  a.rel = 'noopener';
}, true);

// Stažení souboru bez opuštění webu. Přechod stránky přímo na PDF v telefonu soubor jen zobrazí a u webu z plochy
// z něj nevede cesta zpět. Proto: Android a počítač – soubor se stáhne na pozadí a stránka zůstane; iPhone – šipka
// otevře náhled uvnitř webu (s tlačítkem Zpět) a „Stáhnout“ tam nabídne sdílení (Uložit do Souborů), soubor je
// načtený předem, aby sdílení proběhlo přímo z klepnutí.
const fileDownload = (() => {
  const nameFromUrl = (a) => { const n = new URL(a.href).pathname.split('/').pop(); return /\.[a-z0-9]{2,5}$/i.test(n) ? n : 'soubor'; };
  const nameOf = (r, a) => {
    const d = r.headers.get('Content-Disposition') || '', m = d.match(/filename\*=UTF-8''([^;]+)/i) || d.match(/filename="([^"]+)"/i);
    try { return m ? decodeURIComponent(m[1]) : (a.getAttribute('download') || nameFromUrl(a)); } catch (e) { return a.getAttribute('download') || nameFromUrl(a); }
  };
  const get = async (a) => {
    const r = await fetch(a.href, { credentials: 'same-origin' });
    if (!r.ok) throw new Error('HTTP ' + r.status);
    const b = await r.blob();
    return new File([b], nameOf(r, a), { type: b.type || 'application/octet-stream' });
  };
  const save = (file) => {
    const u = URL.createObjectURL(file); const t = document.createElement('a');
    t.href = u; t.download = file.name; t.hidden = true; document.body.appendChild(t); t.click(); t.remove();
    setTimeout(() => URL.revokeObjectURL(u), 60000);
  };
  const preview = (a) => a.href.replace(/\?.*$/, '') + '?nahled';
  // Tlačítko Stáhnout v náhledu: na iPhonu soubor načíst hned, ať je při klepnutí připravený ke sdílení.
  document.querySelectorAll('a[data-file-dl]').forEach((a) => { if (appleTouch) get(a).then((f) => { a._file = f; }).catch(() => {}); });
  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[download][href*="/soubor/"]');
    if (!a || e.defaultPrevented || e.button > 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
    if (appleTouch) {
      if (!a.hasAttribute('data-file-dl')) { e.preventDefault(); location.href = preview(a); return; }   // šipka v seznamu → náhled
      const f = a._file;
      if (f && navigator.canShare && navigator.canShare({ files: [f] })) { e.preventDefault(); navigator.share({ files: [f], title: f.name }).catch(() => {}); return; }
      if (f) { e.preventDefault(); save(f); return; }
      a.target = '_blank'; a.rel = 'noopener';   // soubor se nenačetl: samostatné okno s tlačítkem Hotovo
      return;
    }
    e.preventDefault();
    cekani.vedle(a, get(a)).then(save).catch(() => { location.href = preview(a); });
  });
  return { get, save };
})();

// Uvítání: „Přidat na plochu“ – Android/Chrome nabídne instalaci tlačítkem, iPhone dostane obrázkový postup (Safari
// instalaci tlačítkem neumí), web otevřený z plochy napíše, že je hotovo.
const installCard = document.querySelector('[data-install-card]');
if (installCard) {
  const isIos = appleTouch;
  const inApp = isApp();
  const show = (sel, on) => { const el = installCard.querySelector(sel); if (el) el.hidden = !on; };
  if (inApp) { show('[data-install-done]', true); show('[data-install-other]', false); }
  else if (isIos) { show('[data-install-ios]', true); }
  let deferred = null;
  window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); deferred = e; show('[data-install-android]', true); });
  const btn = installCard.querySelector('[data-install-btn]');
  if (btn) btn.addEventListener('click', async () => {
    if (!deferred) return;
    deferred.prompt();
    const r = await deferred.userChoice.catch(() => null);
    deferred = null;
    show('[data-install-android]', false);
    if (r && r.outcome === 'accepted') { show('[data-install-done]', true); show('[data-install-other]', false); }
  });
}

// Přiřazení k jednotce: pole „popište, kde bydlíte“ jen u volby „Nevím přesně“ (bez JS je vidět vždy).
const joinUnit = document.querySelector('[data-join-unit]');
const joinWhere = document.querySelector('[data-join-where]');
if (joinUnit && joinWhere) {
  const sync = () => { joinWhere.hidden = joinUnit.value !== '0'; };
  joinUnit.addEventListener('change', sync);
  sync();
}

// Upozornění v horní liště administrace: panel se zavře klepnutím mimo něj nebo klávesou Escape.
// Stejně se zavírá přepínač domů pracovníka správcovské firmy (název domu v liště).
document.querySelectorAll('[data-admin-bell], [data-house-switch]').forEach((bell) => {
  document.addEventListener('click', (e) => { if (bell.open && !bell.contains(e.target)) bell.open = false; });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && bell.open) { bell.open = false; bell.querySelector('summary').focus(); } });
});
// Přepínač domů s hledáním (víc než 8 domů): po otevření rovnou psát do hledání.
document.querySelectorAll('[data-house-switch]').forEach((sw) => sw.addEventListener('toggle', () => {
  const find = sw.querySelector('input[type=search]');
  if (sw.open && find && window.matchMedia('(min-width: 761px)').matches) find.focus();
}));
// Stejně se zavírá nápověda k této stránce (malé „?“ u nadpisu, app/views/_page_help.php a _resident_help.php).
document.querySelectorAll('details.page-help').forEach((help) => {
  document.addEventListener('click', (e) => { if (help.open && !help.contains(e.target)) help.open = false; });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && help.open) { help.open = false; help.querySelector('summary').focus(); } });
});

// Hledání v menu administrace: při psaní nechá jen položky, které odpovídají (název, části spojené položky i slova jako
// „banka“ nebo „tisk“); Enter otevře úplné hledání na webu (/hledat), které najde i nápovědu a obsah.
const adminFind = document.querySelector('[data-admin-find]');
if (adminFind) {
  // Klávesa „/“ skočí do hledání, když se zrovna nepíše do jiného pole a hledání je vidět (na telefonu je v menu).
  document.addEventListener('keydown', (e) => {
    const t = e.target;
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) || !adminFind.offsetParent) return;
    e.preventDefault(); adminFind.focus();
  });
  const norm = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const menu = adminFind.closest('.admin-menu');
  adminFind.addEventListener('input', () => {
    const words = norm(adminFind.value.trim()).split(/\s+/).filter((w) => w.length > 1);
    menu.querySelectorAll('.admin-group').forEach((g) => {
      let shown = 0;
      g.querySelectorAll('li').forEach((li) => {
        const hay = norm(li.textContent + ' ' + (li.dataset.find || ''));
        const ok = !words.length || words.every((w) => hay.includes(w));
        li.hidden = !ok;
        shown += ok ? 1 : 0;
      });
      g.hidden = words.length > 0 && shown === 0;
      if (g.tagName === 'DETAILS' && words.length && shown) g.open = true;
    });
    const home = menu.querySelector('.admin-home');
    if (home) home.hidden = words.length > 0 && !norm(home.textContent).includes(words.join(' '));
  });
}
// Rozbalovací nabídka menu obyvatele se na počítači zavře kliknutím mimo ni
document.addEventListener('click', (e) => { if (window.matchMedia('(max-width: 1100px)').matches) return; document.querySelectorAll('.nav-more details[open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; }); });   // v telefonu jsou skupiny menu otevřené pořád

// Registrace: adresa webu se navrhne z názvu společenství a průběžně se ověřuje, zda je volná
document.querySelectorAll('input[data-slug-check]').forEach((slug) => {
  const name = document.querySelector(slug.dataset.slugFrom);
  const status = document.querySelector(slug.dataset.slugStatus);
  const hint = status ? status.textContent : '';
  let own = slug.value !== '';
  let timer;
  const slugify = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
    .replace(/^(svj|spolecenstvi-vlastniku(-jednotek)?)-(?=.{2})/, '').replace(/^(.{30}).+$/, (m, head) => (m[30] === '-' ? head : head.replace(/-[^-]*$/, '')).replace(/-[a-z]$/, '')).replace(/-+$/, '');
  const check = () => {
    clearTimeout(timer);
    if (!status) return;
    status.className = 'hint';
    if (slug.value.length < 2) { status.textContent = hint; return; }
    timer = setTimeout(() => {
      const asked = slug.value;
      fetch(slug.dataset.slugCheck + '?adresa=' + encodeURIComponent(asked), { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((d) => {
        if (asked !== slug.value) return;
        status.textContent = d.message;
        status.className = 'hint ' + (d.ok ? 'is-ok' : 'is-bad');
      }).catch(() => {});
    }, 300);
  };
  const fixed = (slug.dataset.slugFixed || '').toLowerCase();
  const clean = (v) => { v = v.toLowerCase().replace(/^\s+/, '').replace(/^https?:\/\//, ''); if (fixed) v = v.split(fixed).map((part, i) => (i ? part.replace(/^:\d+/, '') : part)).join(''); return v.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[\s_.\/]+/g, '-').replace(/[^a-z0-9-]/g, '').replace(/-{2,}/g, '-').replace(/^-+/, '').slice(0, 39); };
  slug.addEventListener('input', () => { const c = clean(slug.value); if (c !== slug.value) slug.value = c; own = slug.value !== ''; check(); });
  if (name) name.addEventListener('input', () => { if (!own) { slug.value = slugify(name.value); check(); } });
  if (slug.value) check();
});

// Hlášení problému nebo nápadu: okno přímo na stránce, s adresou stránky a volitelným snímkem obrazovky
(() => {
  const dlg = document.getElementById('report-dialog');
  document.querySelectorAll('.report-form').forEach((form) => {
    const set = (sel, v) => { const el = form.querySelector(sel); if (el && (!el.value || dlg && dlg.contains(form))) el.value = v; };
    const fill = () => { if (!dlg || !dlg.contains(form)) return; set('[data-report-url]', location.href); set('[data-report-title]', document.title); set('[data-report-viewport]', innerWidth + '×' + innerHeight); };
    const file = form.querySelector('[data-report-file]');
    const preview = form.querySelector('[data-report-preview]');
    const capture = form.querySelector('[data-report-capture]');
    const clear = () => { file.value = ''; preview.hidden = true; const c = preview.querySelector('canvas'); if (c) c.remove(); };
    form.querySelector('[data-report-clear]').addEventListener('click', clear);
    // Přiložený obrázek (typicky snímek obrazovky z telefonu, 2–5 MB) se před odesláním zmenší na JPEG do 1600 px –
    // odeslání přes mobilní data pak trvá sekundy, ne desítky sekund.
    let shrinking = false;
    let shrinkDone = Promise.resolve();   // odeslání počká, až se přiložený snímek zmenší
    file.addEventListener('change', () => { shrinkDone = shrinkFile(); });
    const shrinkFile = async () => {
      const c = preview.querySelector('canvas'); if (c) c.remove(); preview.hidden = !file.files.length;
      const f = file.files[0];
      if (shrinking || !f || !/^image\/(png|jpeg)$/.test(f.type) || typeof DataTransfer !== 'function') return;
      try {
        // createImageBitmap nepodléhá pravidlům CSP pro obrázky (blob: adresy jsou zakázané); jinak data: adresa.
        const img = window.createImageBitmap ? await createImageBitmap(f)
          : await new Promise((ok, ko) => { const rd = new FileReader(); rd.onload = () => { const i = new Image(); i.onload = () => ok(i); i.onerror = ko; i.src = rd.result; }; rd.onerror = ko; rd.readAsDataURL(f); });
        const w = img.naturalWidth || img.width, h = img.naturalHeight || img.height;
        const scale = Math.min(1, 1600 / Math.max(w, h));
        if (scale === 1 && f.size < 400 * 1024) return;
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
        const ctx = canvas.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height); ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.82));
        if (!blob || blob.size >= f.size) return;
        const dt = new DataTransfer(); dt.items.add(new File([blob], (f.name.replace(/\.\w+$/, '') || 'snimek') + '.jpg', { type: 'image/jpeg' }));
        shrinking = true; file.files = dt.files; shrinking = false;
      } catch (e) { /* původní soubor zůstane */ }
    };
    // Okno hlášení odesílá na pozadí: stránka s rozdělanou prací zůstane, jak byla. Bez skriptu klasické odeslání.
    const btn = form.querySelector('button[type=submit]');
    const status = document.createElement('div'); status.className = 'report-status'; status.setAttribute('role', 'status'); status.hidden = true;
    form.prepend(status);
    const say = (html, bad) => { status.hidden = false; status.className = 'report-status flash ' + (bad ? 'flash-error' : 'flash-ok'); status.innerHTML = html; };
    const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    // Stránka bez relace (veřejný web služby) má token prázdný: vyžádá se až při otevření okna a před odesláním.
    const csrf = form.querySelector('[name=_csrf][data-csrf-url]');
    const needToken = async () => {
      if (!csrf || csrf.value || !window.fetch) return;
      try { const r = await fetch(csrf.dataset.csrfUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } }); const d = await r.json(); if (d && d.token) csrf.value = d.token; } catch (e) { /* zkusí se znovu při odeslání */ }
    };
    form._token = needToken;
    form.addEventListener('submit', async (e) => {
      if (!dlg || !dlg.contains(form) || !window.fetch || !window.FormData) {
        if (btn) setTimeout(() => { btn.disabled = true; cekani.pis(btn, 'Odesílám…'); }, 0);
        return;
      }
      e.preventDefault(); fill();
      const label = btn ? btn.textContent : ''; if (btn) { btn.disabled = true; cekani.pis(btn, 'Odesílám…'); }
      status.hidden = true;
      try {
        await shrinkDone; await needToken();
        const fd = new FormData(form); fd.append('ajax', '1');
        const r = await fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        let d;
        try { d = await r.json(); } catch (e) { d = { ok: false, errors: [r.status === 413 ? 'Přiložený soubor je příliš velký – přiložte prosím menší snímek.' : 'Na serveru došlo k chybě (' + r.status + '). Zkuste to prosím za chvíli znovu, text zůstal ve formuláři.'] }; }
        if (d.ok) {
          form.reset(); clear();
          say(esc(d.message) + (form.dataset.mine ? ' <a href="' + esc(form.dataset.mine) + '">Moje hlášení</a>' : ''));
          if (btn) { btn.textContent = 'Odeslat další'; }
        } else {
          say((d.errors || ['Hlášení se nepodařilo odeslat.']).map(esc).join('<br>'), true);
          if (btn) btn.textContent = label;
        }
      } catch (err) {
        say('Hlášení se nepodařilo odeslat – zkontrolujte připojení a zkuste to znovu. Text zůstal ve formuláři.', true);
        if (btn) btn.textContent = label;
      }
      if (btn) btn.disabled = false;
      status.scrollIntoView({ block: 'nearest' });
    });
    const close = form.querySelector('[data-report-close]');
    if (close) close.addEventListener('click', () => dlg.close());
    form.addEventListener('submit', fill);
    // Snímek pořídí prohlížeč sám (zeptá se, co smí zachytit); v prohlížečích, které to neumějí, zůstane jen přiložení obrázku.
    if (capture && dlg && dlg.contains(form) && navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia && typeof DataTransfer === 'function') {
      capture.hidden = false;
      capture.addEventListener('click', async () => {
        dlg.close();
        let stream;
        try {
          stream = await navigator.mediaDevices.getDisplayMedia({ video: { displaySurface: 'browser' }, audio: false, preferCurrentTab: true });
          const video = document.createElement('video');
          video.srcObject = stream; video.muted = true;
          await video.play();
          await new Promise((r) => setTimeout(r, 400));
          const scale = Math.min(1, 1600 / video.videoWidth);
          const canvas = document.createElement('canvas');
          canvas.width = Math.round(video.videoWidth * scale); canvas.height = Math.round(video.videoHeight * scale);
          canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
          const blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.85));
          const dt = new DataTransfer();
          dt.items.add(new File([blob], 'snimek.jpg', { type: 'image/jpeg' }));
          file.files = dt.files;
          const old = preview.querySelector('canvas'); if (old) old.remove();
          preview.appendChild(canvas); preview.hidden = false;
        } catch (e) { /* uživatel snímek odmítl – hlášení jde odeslat i bez něj */ }
        if (stream) stream.getTracks().forEach((t) => t.stop());
        dlg.showModal();
      });
    }
    form._fill = fill;
  });
  if (!dlg || typeof dlg.showModal !== 'function') return;
  document.querySelectorAll('[data-report-open]').forEach((a) => a.addEventListener('click', (e) => {
    e.preventDefault();
    const form = dlg.querySelector('.report-form');
    form._fill(); form._token();
    dlg.showModal();
    form.querySelector('textarea').focus();
  }));
})();

// Řetěz světýlek na telefonu zůstává při posunu pod hlavičkou (ds-app.css); výška hlavičky se liší podle délky názvu domu.
(() => {
  const head = document.querySelector('.site-header');
  if (!head || !document.querySelector('.app-bar') || !document.querySelector('.festive-lights')) return;
  const set = () => document.documentElement.style.setProperty('--app-head', head.getBoundingClientRect().height + 'px');
  set();
  if ('ResizeObserver' in window) new ResizeObserver(set).observe(head); else addEventListener('resize', set);
})();

// Uvítání po přihlášení (ds-app.css): pohyb začne, až je stránka načtená – jinak ho pomalejší načítání spolkne a jen problikne.
// Do té doby stojí plná barva domu, nejdéle 1,5 sekundy. Po odjezdu prvek zmizí ze stránky.
(() => {
  const w = document.querySelector('.uvitani');
  if (!w) return;
  w.addEventListener('animationend', (e) => { if (e.animationName === 'uvitani-konec') w.remove(); });
  if (!document.getAnimations || document.readyState === 'complete') return;
  const moves = document.getAnimations().filter((a) => /^(uvitani-|app-in)/.test(a.animationName || ''));
  moves.forEach((a) => { a.pause(); a.currentTime = 0; });
  let started = false;
  const start = () => { if (started) return; started = true; requestAnimationFrame(() => requestAnimationFrame(() => moves.forEach((a) => a.play()))); };
  addEventListener('load', start, { once: true });
  setTimeout(start, 1500);
})();

// Přechod mezi obrazovkami (ds-app.css): název, na který člověk klepl, se promění v nadpis nové stránky.
(() => {
  if (!('onpageswap' in window)) return;
  const root = document.documentElement;
  let tapped = null;
  document.addEventListener('click', (e) => { tapped = e.target.closest('main a[href], .app-sheet a[href]'); }, true);
  addEventListener('pageswap', (e) => {
    if (!e.viewTransition || !tapped || root.classList.contains('nacita') || (e.activation?.entry?.url && e.activation.entry.url !== tapped.href)) return;
    const el = tapped.querySelector('h2, h3, strong') || tapped;
    const box = el.getBoundingClientRect();
    if (!box.height || box.height > 72 || box.bottom < 0 || box.top > innerHeight) return;
    root.classList.add('vt-odkaz');   // nadpis této stránky jméno pustí, jinak by ho měly dva prvky
    el.style.viewTransitionName = 'app-title';
    const back = () => { root.classList.remove('vt-odkaz'); el.style.viewTransitionName = ''; tapped = null; };
    e.viewTransition.finished.then(back, back);
  });
})();

// Telefon jako aplikace (přání provozovatele 24. 12. 2026): číslo na ikoně, okamžitá odezva na klepnutí, stažením dolů se stránka obnoví.
(() => {
  const ceka = document.body.dataset.ceka, manifest = document.querySelector('link[rel="manifest"]');
  if (ceka !== undefined && manifest && 'setAppBadge' in navigator) {
    const n = Number(ceka) || 0;
    (n ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(() => {});   // iPhone číslo ukáže, až když jsou povolená upozornění
    if ('caches' in window) caches.open('svj-ikona').then((c) => c.put(new URL('__ceka', manifest.href).href, new Response(String(n)))).catch(() => {});   // čte /sw.js
  }
  const bar = document.querySelector('.app-bar');
  if (!bar) return;
  const root = document.documentElement, phone = matchMedia('(max-width: 1000px)');
  const inApp = isApp();
  let changed = false;   // rozepsaný formulář se obnovením nesmí ztratit
  const mark = (e) => { const f = e.target.form; if (f && f.method === 'post') changed = true; };
  document.addEventListener('input', mark, true); document.addEventListener('change', mark, true);

  // Klepnutí: položka lišty se zvýrazní hned. Když odpověď trvá déle, ukáže se obrys další stránky místo zdánlivě zamrzlé.
  let timer = 0, giveUp = 0, was = null, now = null;
  const reset = () => {
    clearTimeout(timer); clearTimeout(giveUp); root.classList.remove('nacita');
    document.querySelectorAll('.kostra').forEach((k) => k.remove());
    if (now) { now.removeAttribute('aria-current'); if (was) was.setAttribute('aria-current', 'page'); now = was = null; }
  };
  const outline = (a) => {
    const head = document.querySelector('.site-header, .admin-top'), pruh = document.querySelector('main .page > .page-head, main > .dum-hero');
    const k = document.createElement('div'); k.className = 'kostra'; k.setAttribute('aria-hidden', 'true');
    const h = document.createElement('div'); h.className = 'kostra-pruh';
    if (head) h.style.background = getComputedStyle(head).backgroundColor;   // pruh má barvu hlavičky, světlý i tmavý režim
    if (pruh) h.style.color = getComputedStyle(pruh).color;
    const t = document.createElement('strong');
    if (a.matches('.app-sheet a, .app-bar a')) { const c = a.cloneNode(true); c.querySelectorAll('.app-n, svg, small, .plan-tag').forEach((x) => x.remove()); t.textContent = c.textContent.trim(); }
    h.append(t); k.append(h);
    for (let i = 0; i < 4; i += 1) k.append(document.createElement('i'));
    k.style.top = Math.max(0, head ? head.getBoundingClientRect().bottom : 0) + 'px';
    document.querySelectorAll('.app-sheet:popover-open').forEach((s) => s.hidePopover());
    document.body.append(k); root.classList.add('nacita');
  };
  addEventListener('click', (e) => {
    const a = phone.matches && vedeJinam(e);
    if (!a || a.closest('.tour-bar')) return;
    reset();
    if (a.parentElement === bar) { was = bar.querySelector('a[aria-current]'); now = a; if (was) was.removeAttribute('aria-current'); a.setAttribute('aria-current', 'page'); }
    timer = setTimeout(() => outline(a), 250);
    giveUp = setTimeout(reset, 12000);   // nic nepřišlo (stažený soubor, zrušené otevření): stránka zůstává
  });
  addEventListener('pageshow', (e) => { if (e.persisted) reset(); });
  document.addEventListener('touchstart', () => {}, { passive: true });   // bez posluchače iPhone neukáže stisknutí (:active)

  if (!inApp) return;
  const busy = () => changed || !!document.querySelector('dialog[open], .kostra') || !!document.querySelector('.app-sheet:popover-open') || root.classList.contains('asst-lock');
  // Návrat do aplikace po delší době: čerstvý obsah. Rozepsaný text ani otevřené okno se nezavře.
  let left = 0;
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) { left = Date.now(); return; }
    if (left && Date.now() - left > 180000 && !busy() && !/^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName || '')) location.reload();
    left = 0;
  });
  // Stažení dolů: Android to v aplikaci z plochy umí sám, iPhone ne.
  if (!appleTouch) return;
  let y0 = null, x0 = 0, pull = 0, el = null;
  const LIMIT = 80;
  const drop = () => { if (el) { el.remove(); el = null; } pull = 0; y0 = null; };
  document.addEventListener('touchstart', (e) => {
    y0 = null;
    if (e.touches.length !== 1 || scrollY > 0 || busy() || e.target.closest('.app-bar, .app-sheet, .asst-panel, dialog, input, textarea, select, canvas, video')) return;
    for (let n = e.target; n && n !== document.body; n = n.parentElement) if (n.scrollTop > 0) return;
    y0 = e.touches[0].clientY; x0 = e.touches[0].clientX;
  }, { passive: true });
  document.addEventListener('touchmove', (e) => {
    if (y0 === null) return;
    const d = e.touches[0].clientY - y0;
    if (e.touches.length > 1 || (!el && Math.abs(e.touches[0].clientX - x0) > Math.abs(d))) { drop(); return; }
    pull = Math.max(0, d / 2);
    if (pull < 8) return;
    if (!el) { el = document.createElement('div'); el.className = 'obnova'; el.setAttribute('role', 'status'); el.append(document.createElement('i')); document.body.append(el); }
    const p = Math.min(1, pull / LIMIT);
    el.style.transform = `translate(-50%, ${Math.min(pull, LIMIT + 14)}px)`; el.style.opacity = p; el.firstChild.style.transform = `rotate(${p * 300}deg)`;
    el.classList.toggle('is-ready', p === 1);
  }, { passive: true });
  document.addEventListener('touchend', () => {
    if (y0 === null) return;
    if (!el || pull < LIMIT) { drop(); return; }
    y0 = null; el.classList.add('is-on'); el.firstChild.style.transform = ''; el.setAttribute('aria-label', 'Obnovuji');
    setTimeout(() => location.reload(), 120); setTimeout(drop, 12000);
  });
  document.addEventListener('touchcancel', drop);
})();

// Čtení bez signálu (aplikace z plochy): web si po otevření uloží vždy jednu ze základních stránek, nejstarší první. Vydá je /sw.js, když síť
// neodpoví. Jsou v nich osobní údaje: po odhlášení a při změně účtu se smažou, po 14 dnech se už neukážou.
(() => {
  if (!('caches' in window) || !('serviceWorker' in navigator)) return;
  const d = document.body.dataset, NAME = 'svj-nosig', OWN = 'nosig-uid';
  if (d.uid === undefined) return;
  let pages = []; try { pages = JSON.parse(d.nosig || '[]'); } catch (e) { /* nic se neuloží */ }
  let own = null; try { own = localStorage.getItem(OWN); } catch (e) { return; }
  const wipe = () => { try { localStorage.removeItem(OWN); } catch (e) { /* nic */ } return caches.delete(NAME).catch(() => {}); };
  document.addEventListener('submit', (e) => { if (/\/odhlaseni$/.test(e.target.getAttribute('action') || '')) wipe(); }, true);
  const saved = document.querySelector('meta[name="nosig"]');   // stránka vydaná z telefonu
  if (saved) {
    const p = document.createElement('p'); p.className = 'nosig-stav'; p.setAttribute('role', 'status');
    p.textContent = d.stav + ': ' + new Date(Number(saved.content)).toLocaleString(document.documentElement.lang || 'cs', { day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' });
    (document.querySelector('main') || document.body).prepend(p);
    return;
  }
  const inApp = isApp();
  (async () => {
    if (own !== null && (own !== d.uid || !pages.length)) await wipe();
    if (!inApp || !pages.length) return;
    localStorage.setItem(OWN, d.uid);
    await navigator.serviceWorker.register(d.sw, { scope: new URL('./', new URL(d.sw, location.href)).pathname });
    await new Promise((f) => setTimeout(f, 4000));   // nejdřív ať je hotová stránka, na kterou se člověk dívá
    const c = await caches.open(NAME); let next = null, age = Date.now() - 1800000;
    for (const p of pages) { const x = await c.match(new URL(p, location.href).href); const t = x ? Number(x.headers.get('X-Ulozeno')) : 0; if (t < age) { age = t; next = p; } }
    if (!next || document.hidden) return;
    const url = new URL(next, location.href).href, res = await fetch(url, { headers: { 'X-Nosig': '1' }, credentials: 'same-origin' });
    if (!res.ok || res.redirected) return;
    const html = await res.text(), doc = new DOMParser().parseFromString(html, 'text/html'), now = Date.now();
    if (doc.body.dataset.uid !== d.uid || localStorage.getItem(OWN) !== d.uid) return;   // mezitím odhlášení nebo jiný účet
    const heads = { 'Content-Type': 'text/html; charset=utf-8', 'X-Ulozeno': String(now), 'X-Nazev': encodeURIComponent(doc.querySelector('main h1')?.textContent.trim() || doc.title) };
    const csp = res.headers.get('Content-Security-Policy'); if (csp) heads['Content-Security-Policy'] = csp;
    await c.put(url, new Response(html.replace('</title>', '</title><meta name="nosig" content="' + now + '">'), { headers: heads }));
    const files = [...doc.querySelectorAll('link[rel="stylesheet"][href], script[src]')].map((x) => new URL(x.getAttribute('href') || x.getAttribute('src'), url).href).filter((x) => x.startsWith(location.origin));
    for (const f of files) if (!(await c.match(f))) { for (const k of await c.keys()) if (k.url.split('?')[0] === f.split('?')[0]) await c.delete(k); await c.add(f); }
  })().catch(() => { /* bez uložení web funguje dál */ });
})();

// Posun řádku doleva (telefon): vysune akce, které řádek má i jako tlačítka. Nic se neprovede samo, až klepnutím na akci.
(() => {
  const rows = [...document.querySelectorAll('[data-tah]')].filter((r) => r.querySelector('[data-tah-akce]'));
  if (!rows.length || !matchMedia('(max-width: 1000px) and (pointer: coarse)').matches) return;
  const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let open = null;
  const move = (r, x, quick) => { r.style.transition = quick || still ? 'none' : 'transform .25s cubic-bezier(.2,.8,.3,1)'; r.style.transform = x ? `translateX(${x}px)` : ''; };
  const close = () => { if (open) { move(open, 0); open.classList.remove('is-tah'); open = null; } };
  const build = (r) => {
    if (r._tah) return r._tah;
    if (getComputedStyle(r).display === 'table-row') return null;
    const box = document.createElement('div'); box.className = 'tah-akce'; box.setAttribute('aria-hidden', 'true');   // tatáž tlačítka jsou v řádku
    r.querySelectorAll('[data-tah-akce]').forEach((b) => { const k = document.createElement('button'); k.type = 'button'; k.tabIndex = -1; k.textContent = b.dataset.tahAkce; k.classList.toggle('is-hotovo', b.hasAttribute('data-tah-hotovo')); k.addEventListener('click', () => { close(); b.click(); }); box.append(k); });
    r.classList.add('tah'); r.parentElement.classList.add('tah-okno'); r.append(box); r._tah = box; return box;
  };
  rows.forEach((r) => {
    let s = null, lock = false, x = 0;
    r.addEventListener('touchstart', (e) => { s = e.touches.length === 1 && !e.target.closest('input, textarea, select, .tah-akce, summary') ? { x: e.touches[0].clientX, y: e.touches[0].clientY, o: open === r } : null; lock = false; if (open && open !== r) close(); }, { passive: true });
    r.addEventListener('touchmove', (e) => {
      if (!s) return;
      const dx = e.touches[0].clientX - s.x, dy = e.touches[0].clientY - s.y;
      if (!lock) {
        if (Math.abs(dx) < 8 && Math.abs(dy) < 8) return;
        if (Math.abs(dx) < Math.abs(dy) * 1.4 || (dx > 0 && !s.o) || !e.cancelable || !build(r)) { s = null; return; }
        lock = true;
        const h = r.offsetHeight;   // u vysoké karty jsou akce u prstu, ne uprostřed mimo obrazovku
        if (h > 260) { r._tah.style.bottom = 'auto'; r._tah.style.height = '120px'; r._tah.style.top = Math.max(0, Math.min(h - 120, s.y - r.getBoundingClientRect().top - 60)) + 'px'; }
      }
      e.preventDefault();
      const w = r._tah.offsetWidth + 8; x = Math.max(-w - 20, Math.min(0, dx - (s.o ? w : 0))); move(r, x, true);
    }, { passive: false });
    const end = () => { if (!s || !lock) { s = null; return; } const w = r._tah.offsetWidth + 8, on = x < -w * (s.o ? .75 : .35); s = null; if (on) { open = r; r.classList.add('is-tah'); move(r, -w); } else { open = r; close(); } };
    r.addEventListener('touchend', end); r.addEventListener('touchcancel', end);
  });
  document.addEventListener('click', (e) => { if (open && !e.target.closest('.tah-akce')) { e.preventDefault(); e.stopPropagation(); close(); } }, true);
  // Poprvé řádek kousek uhne, aby bylo vidět, že se dá posunout.
  try { if (!still && !localStorage.getItem('tah-ukazka') && build(rows[0])) { localStorage.setItem('tah-ukazka', '1'); setTimeout(() => { move(rows[0], -46); setTimeout(() => { if (!open) move(rows[0], 0); }, 650); }, 1400); } } catch (e) { /* bez ukázky */ }
})();

// Rozepsaný text (textarea[data-koncept]) přežije zavření aplikace: je jen v tomto telefonu, pro tento účet, nejdéle týden; odesláním nebo odhlášením zmizí.
(() => {
  const d = document.body.dataset, PRE = 'koncept:';
  if (d.uid === undefined) return;
  let ls; try { ls = window.localStorage; Object.keys(ls).filter((k) => k.startsWith(PRE) && !k.startsWith(PRE + d.uid + ':')).forEach((k) => ls.removeItem(k)); } catch (e) { return; }
  if (d.uid === '0') return;
  document.querySelectorAll('textarea[data-koncept]').forEach((t) => {
    const key = PRE + d.uid + ':' + location.pathname + ':' + t.name;
    const drop = () => ls.removeItem(key);
    let was = null; try { was = JSON.parse(ls.getItem(key) || 'null'); } catch (e) { drop(); }
    if (was && (was.sent || Date.now() - was.at > 6048e5)) { drop(); was = null; }
    if (was && !t.value.trim()) {
      t.value = was.text;
      const p = document.createElement('p'); p.className = 'hint koncept'; p.setAttribute('role', 'status'); p.textContent = d.konceptText + ' ';
      const b = document.createElement('button'); b.type = 'button'; b.className = 'link'; b.textContent = d.konceptSmazat; b.addEventListener('click', () => { t.value = ''; drop(); p.remove(); t.focus(); });
      p.append(b); (t.closest('label') || t).after(p);
    }
    let timer = 0;
    const save = (sent) => { clearTimeout(timer); try { if (t.value.trim()) ls.setItem(key, JSON.stringify({ at: Date.now(), text: t.value, sent })); else drop(); } catch (e) { /* plné úložiště */ } };
    t.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(save, 400); });
    addEventListener('pagehide', () => { if (timer && !t.form.dataset.busy) save(); });
    if (t.form) addEventListener('submit', (e) => { if (e.target === t.form && !e.defaultPrevented) save(true); });
  });
})();

// Náhledy přiložených fotek u závady (po zmenšení v data-shrink)
document.querySelectorAll('[data-foto]').forEach((box) => {
  const input = box.querySelector('input[type=file]'), list = document.createElement('span'); list.className = 'foto-nahledy'; box.append(list);
  let no = 0;
  input.addEventListener('change', async () => {
    const my = no += 1, out = [];
    for (const f of [...input.files].slice(0, 4)) {
      const el = document.createElement('span'); el.className = 'foto-nahled'; el.textContent = f.name;
      try { const i = await createImageBitmap(f), k = 160 / Math.max(i.width, i.height), c = document.createElement('canvas'); c.width = i.width * k; c.height = i.height * k; c.getContext('2d').drawImage(i, 0, 0, c.width, c.height); const m = document.createElement('img'); m.src = c.toDataURL('image/jpeg', .8); m.alt = f.name; el.replaceChildren(m); } catch (e) { /* PDF: jen název */ }
      out.push(el);
    }
    if (my === no) list.replaceChildren(...out);
  });
});

// Šipka zpět v hlavičce na telefonu: vrátí na stránku, ze které člověk přišel. Web na ploše telefonu nemá tlačítko prohlížeče.
// Cesta je v paměti karty (sessionStorage): stránka je v ní jednou, takže filtr, uložení ani návrat nevytvoří smyčku; úvod ji začne znovu.
(() => {
  const link = document.querySelector('[data-zpet]');
  const KEY = 'cesta';
  if (!link) return;
  const read = () => { try { const s = JSON.parse(sessionStorage.getItem(KEY) || '[]'); return Array.isArray(s) ? s.filter((u) => typeof u === 'string' && u[0] === '/' && u[1] !== '/') : []; } catch (e) { return []; } };
  const save = (s) => { try { sessionStorage.setItem(KEY, JSON.stringify(s.slice(-30))); } catch (e) { /* bez paměti zůstane odkaz na nadřazenou stránku */ } };
  const path = (u) => u.split('?')[0].replace(/(.)\/$/, '$1');
  if (document.querySelector('.auth-stage')) { save([]); return; }   // po odhlášení nenabízet stránky, které už neotevře
  const up = link.hidden ? '' : link.getAttribute('href');
  let prev = '', jumped = false;
  const set = () => {
    const here = location.pathname + location.search;
    let s = read();
    const i = s.findIndex((u) => path(u) === path(here));
    const last = s.length ? path(s[s.length - 1]) : '';
    if (i >= 0 && i < s.length - 1 && path(here).startsWith(last + '/')) s.splice(i, 1);   // ze seznamu znovu na podrobnost: šipka vede na seznam, ne před první návštěvu
    else if (i >= 0) s = s.slice(0, i);
    else if (s.length && /\/(nov[yae]|svolat)$/.test(path(s[s.length - 1])) && link.dataset.sent !== undefined) s.pop();
    if (path(here) === path(link.dataset.home)) s = [];
    prev = s[s.length - 1] || '';
    s.push(here); save(s);
    link.hidden = !prev && !up;
    link.setAttribute('href', prev || up || link.dataset.home);
  };
  // Vyplněný formulář „Nový…“ se po uložení přeskočí – šipka vede tam, odkud ho člověk otevřel.
  try { if (sessionStorage.getItem(KEY + '-odeslano')) { link.dataset.sent = ''; sessionStorage.removeItem(KEY + '-odeslano'); } } catch (e) { /* nic */ }
  document.addEventListener('submit', (e) => { if (e.target.method === 'post') { try { sessionStorage.setItem(KEY + '-odeslano', '1'); } catch (x) { /* nic */ } } });
  set();
  addEventListener('pageshow', (e) => { if (e.persisted) { delete link.dataset.sent; set(); } });
  addEventListener('hashchange', () => { jumped = true; });
  link.addEventListener('click', (e) => {
    if (!prev || jumped || e.ctrlKey || e.metaKey || e.shiftKey) return;
    if (document.referrer.split('#')[0] === location.origin + prev && history.length > 1) { e.preventDefault(); history.back(); }   // i s posunem stránky
  });
})();

// Nabídky spodní lišty na telefonu (app/views/_app_nav.php) jsou prvky popover; starší prohlížeč je otevře třídou.
(() => {
  const sheets = [...document.querySelectorAll('.app-sheet')];
  if (!sheets.length) return;
  if (!('popover' in HTMLElement.prototype)) {
    const show = (id) => sheets.forEach((s) => s.classList.toggle('is-open', s.id === id && !s.classList.contains('is-open')));
    document.addEventListener('click', (e) => {
      const b = e.target.closest('[popovertarget]');
      if (b) show(b.getAttribute('popovertarget')); else if (!e.target.closest('.app-sheet')) show('');
    });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') show(''); });
  }
  // Tažením dolů se nabídka zavře: jede za prstem, puštěná kousek níž (nebo rychlým švihem) odjede, jinak se vrátí. Posunutá nabídka se nejdřív posouvá.
  // Posluchač pohybu není pasivní – jinak si gesto na iPhonu vezme posouvání stránky a nabídka zůstane stát.
  const still = matchMedia('(prefers-reduced-motion: reduce)');
  sheets.forEach((s) => {
    if (s.id === 'app-hledat') return;   // vyjíždí shora, zavře se klepnutím vedle
    let start = null, drag = false, dy = 0, timer = 0;
    const reset = () => { clearTimeout(timer); s.style.transition = s.style.transform = ''; };
    const hide = () => { if (s.hidePopover) { if (s.matches(':popover-open')) s.hidePopover(); } else s.classList.remove('is-open'); reset(); };
    s.addEventListener('toggle', (e) => { if (e.newState === 'open') reset(); });
    s.addEventListener('touchstart', (e) => {
      drag = false; dy = 0;
      start = e.touches.length === 1 && s.scrollTop <= 0 ? { x: e.touches[0].clientX, y: e.touches[0].clientY, t: e.timeStamp } : null;
    }, { passive: true });
    s.addEventListener('touchmove', (e) => {
      if (!start) return;
      const x = e.touches[0].clientX - start.x, y = e.touches[0].clientY - start.y;
      if (!drag) {
        if (!x && !y) return;
        if (e.touches.length > 1 || y <= 0 || Math.abs(x) > y || !e.cancelable) { start = null; return; }
        drag = true; clearTimeout(timer); s.style.transition = 'none';
      }
      if (e.cancelable) e.preventDefault();
      dy = Math.max(0, y); s.style.transform = `translateY(${dy}px)`;
    }, { passive: false });
    const end = (e) => {
      if (!start || !drag) { start = null; return; }
      const close = e.type === 'touchend' && (dy > Math.min(110, s.offsetHeight / 3) || (dy > 30 && dy / (e.timeStamp - start.t) > .5));
      start = null; drag = false;
      if (still.matches) { if (close) hide(); else reset(); return; }
      s.style.transition = 'transform .22s ease-out'; s.style.transform = close ? 'translateY(100%)' : 'translateY(0)';
      timer = setTimeout(close ? hide : reset, 230);
    };
    s.addEventListener('touchend', end); s.addEventListener('touchcancel', end);
  });
  // „Na této stránce“ v nabídce +: formulář uvnitř stránky (details.add-form) se rozbalí a stránka na něj sjede.
  document.querySelectorAll('#app-novy a[href^="#"]').forEach((a) => a.addEventListener('click', (e) => {
    const d = document.getElementById(a.getAttribute('href').slice(1));
    if (!d) return;
    e.preventDefault(); d.open = true;
    const s = a.closest('.app-sheet'); if (s.hidePopover) s.hidePopover(); else s.classList.remove('is-open');
    d.scrollIntoView({ block: 'start', behavior: still.matches ? 'auto' : 'smooth' });
  }));
  // Lupa v záhlaví: pole dostane kurzor hned; při psaní nabídne stránky z nabídky Vše, odeslání prohledá celý web.
  const find = document.querySelector('[data-app-find]');
  if (!find) return;
  const sheet = find.closest('.app-sheet');
  document.querySelectorAll('[popovertarget="app-hledat"]').forEach((b) => b.addEventListener('click', (e) => {
    if (!sheet.showPopover) { setTimeout(() => find.focus(), 0); return; }
    e.preventDefault();   // otevře ji skript, aby kurzor (a klávesnice telefonu) přišel ještě při klepnutí
    if (!sheet.matches(':popover-open')) sheet.showPopover();
    find.focus();
  }));
  const norm = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const pages = [...document.querySelectorAll('#app-vse .app-tile, #app-vse .app-link')];
  const hits = sheet.querySelector('[data-app-hits]');
  // Portál nemá hledání v obsahu a konzole hledá jen domy: Enter otevře první nalezenou stránku, v konzoli jinak hledá dům.
  if (!find.form || find.dataset.appFind === 'stranky') find.addEventListener('keydown', (e) => { const first = hits.querySelector('a'); if (e.key === 'Enter' && first && !hits.hidden) { e.preventDefault(); location.href = first.href; } });
  find.addEventListener('input', () => {
    const q = norm(find.value.trim());
    const found = q.length < 2 ? [] : pages.filter((a) => norm(a.textContent + ' ' + (a.dataset.find || '')).includes(q)).slice(0, 6);
    hits.hidden = !found.length;
    hits.querySelector('.app-list').replaceChildren(...found.map((a) => {
      const row = document.createElement('a'); row.className = 'app-row'; row.href = a.href;
      const name = document.createElement('strong'); name.textContent = (a.querySelector('span:not(.app-ico):not(.plan-tag)') || a.firstChild).textContent.trim();
      const text = document.createElement('span'); text.className = 'app-text'; text.append(name); row.append(text);
      return row;
    }));
  });
})();

// Levé menu administrace: výška vždy jen do spodního okraje okna, aby šlo posunout samo až na konec,
// i když nad ním je lišta (ukázka, podpora) nebo je obsah vpravo krátký.
(() => {
  const menu = document.querySelector('.admin-menu');
  if (!menu) return;
  let queued = false;
  const fit = () => {
    queued = false;
    if (getComputedStyle(menu).position !== 'sticky') { menu.style.maxHeight = ''; return; }
    const top = Math.max(0, menu.getBoundingClientRect().top);
    menu.style.maxHeight = Math.max(160, window.innerHeight - top) + 'px';
  };
  const queue = () => { if (!queued) { queued = true; requestAnimationFrame(fit); } };
  ['scroll', 'resize', 'orientationchange'].forEach((ev) => window.addEventListener(ev, queue, { passive: true }));
  fit();
  // Aktivní položku hned po načtení ukázat, i když je v menu hodně dole.
  const current = menu.querySelector('[aria-current]');
  if (current && current.offsetTop > menu.clientHeight - 40) menu.scrollTop = current.offsetTop - menu.clientHeight / 2;
})();

// AI pomocník: pošle text z pole na server a výsledek do pole vloží; původní text jde vrátit
document.querySelectorAll('.ai-box').forEach((box) => {
  const form = box.closest('form');
  const field = form && form.querySelector(box.dataset.aiTarget);
  const status = box.querySelector('.ai-status');
  const undo = box.querySelector('[data-ai-undo]');
  if (!field) return;
  // Výsledek se vkládá buď zpět do pole, nebo do jiného místa na stránce (zápis ze shromáždění).
  const out = box.dataset.aiOutput ? document.querySelector(box.dataset.aiOutput) : null;
  const read = () => (out ? out.innerText : field.value);
  const write = (v) => { if (out) out.innerText = v; else { field.value = v; field.dispatchEvent(new Event('input', { bubbles: true })); } };
  let before = null;
  undo.addEventListener('click', () => { if (before !== null) { write(before); before = null; undo.hidden = true; status.textContent = ''; } });
  box.querySelectorAll('[data-ai-task]').forEach((btn) => btn.addEventListener('click', async () => {
    const buttons = box.querySelectorAll('button');
    buttons.forEach((b) => { b.disabled = true; });
    status.className = 'ai-status';
    status.textContent = 'Pomocník píše… může to trvat až minutu.'; status.prepend(cekani.znak());
    // Kontext z dalších polí formuláře (např. název, datum a místo termínu), jak je správce právě vyplnil.
    let context = box.dataset.aiContext || '';
    if (box.dataset.aiFields) {
      try {
        Object.entries(JSON.parse(box.dataset.aiFields)).forEach(([name, label]) => {
          const els = Array.from(form.querySelectorAll('[name="' + name + '"]'));
          const el = els[0];
          if (!el || el.closest('[hidden]')) return;   // skryté pole (např. plocha balkonu u „bez balkonu“) do kontextu nepatří
          let v;
          if (el.type === 'checkbox') {
            // Zaškrtávací pole: jedno = „ano“, skupina (name[]) = popisky zaškrtnutých („Lednice, Myčka“).
            const on = els.filter((x) => x.checked);
            v = name.endsWith('[]') ? on.map((x) => (x.closest('label') || x).textContent.trim()).join(', ') : (on.length ? 'ano' : '');
          } else {
            // U výběru čitelný text volby („Zasklená lodžie“), ne její kód; nevybraná volba („– neuvedeno –“) se neposílá.
            v = (el.tagName === 'SELECT' ? (el.value !== '' && el.selectedIndex >= 0 ? el.options[el.selectedIndex].text : '') : el.value).trim();
          }
          if (v) context += (context ? '\n' : '') + label + ': ' + v;
        });
      } catch (e) { /* bez kontextu */ }
    }
    const body = new URLSearchParams({ _csrf: form.querySelector('[name=_csrf]').value, task: btn.dataset.aiTask, text: field.value, context });
    try {
      const r = await fetch(box.dataset.aiUrl, { method: 'POST', body, headers: { Accept: 'application/json' } });
      let d;
      try { d = await r.json(); } catch (e) {
        // Server nevrátil JSON – typicky vypršel čas na hostingu (504) nebo chyba serveru (500).
        d = { error: r.status === 504 || r.status === 502 ? 'Pomocník nestihl odpovědět v časovém limitu serveru. Zkuste to prosím znovu, případně s kratším textem.'
          : r.status === 403 || r.status === 419 ? 'Přihlášení vypršelo. Obnovte stránku (text si předtím zkopírujte) a zkuste to znovu.'
          : 'Server vrátil chybu (' + r.status + '). Zkuste to prosím znovu za chvíli.' };
      }
      if (d.text) {
        before = read(); write(d.text); undo.hidden = false;
        status.textContent = d.truncated ? 'Hotovo, ale text byl příliš dlouhý a je uříznutý. Zkontrolujte konec.' : 'Hotovo. Text si přečtěte a upravte, než ho uložíte.';
        // Pole s omezenou délkou (např. poznámka k žádosti): delší text by server při uložení uřízl – říct to hned.
        if (!out && field.maxLength > 0 && d.text.length > field.maxLength) { status.className = 'ai-status is-warn'; status.textContent = 'Text je delší, než pole dovolí (nejvýše ' + field.maxLength + ' znaků) – zkraťte ho, jinak se při uložení uřízne.'; }
        if (d.note) { status.className = 'ai-status is-warn'; status.textContent = 'Upozornění: ' + d.note + ' ' + status.textContent; }   // AI blok G
      } else {
        status.className = 'ai-status is-bad'; status.textContent = d.error || 'Nepodařilo se.';
        // Vyčerpaný limit: rovnou odkaz na dokoupení kreditů (zálohová faktura v Předplatném).
        if (d.buy) { const a = document.createElement('a'); a.href = d.buy; a.textContent = ' Dokoupit AI kredity'; status.appendChild(a); }
      }
    } catch (e) { status.className = 'ai-status is-bad'; status.textContent = 'Nepodařilo se spojit se serverem.'; }
    buttons.forEach((b) => { b.disabled = false; });
  }));
});

// Přepis ze schůze: soubor se pošle na server, ten z něj vytáhne text a vloží ho do pole s poznámkami
document.querySelectorAll('[data-transcript-url]').forEach((input) => input.addEventListener('change', async () => {
  const form = input.closest('form');
  const field = form.querySelector(input.dataset.transcriptTarget);
  const status = form.querySelector('[data-transcript-status]');
  if (!input.files[0]) return;
  if (field.value.trim() && !confirm('Pole s poznámkami už obsahuje text. Nahradit ho přepisem ze souboru?')) { input.value = ''; return; }
  const body = new FormData();
  body.append('_csrf', form.querySelector('[name=_csrf]').value);
  body.append('file', input.files[0]);
  status.className = 'hint';
  status.textContent = 'Načítáme přepis…'; status.prepend(cekani.znak());
  try {
    const r = await fetch(input.dataset.transcriptUrl, { method: 'POST', body, headers: { Accept: 'application/json' } });
    const d = await r.json();
    if (d.text) {
      field.value = d.text;
      status.textContent = d.note || ('Přepis je načtený (' + d.text.length.toLocaleString('cs-CZ') + ' znaků). Teď klikněte na „Napsat zápis z poznámek“.');
    } else { status.className = 'hint is-bad'; status.textContent = d.error || 'Soubor se nepodařilo načíst.'; }
  } catch (e) { status.className = 'hint is-bad'; status.textContent = 'Soubor se nepodařilo načíst – možná je příliš velký.'; }
  input.value = '';
}));

// Web otevřený z plochy jako aplikace nemá tlačítko Zpět: dokumenty se proto otevírají na stránce s náhledem uvnitř webu.
const standalone = isApp();
if (standalone) {
  document.querySelectorAll('a[href*="/soubor/"]').forEach((a) => {
    if (a.hasAttribute('download') || a.href.includes('nahled=') || a.href.includes('stahnout=')) return;
    a.href += (a.href.includes('?') ? '&' : '?') + 'nahled=1';
    a.removeAttribute('target');
  });
  // Odkazy mimo web by v aplikaci z plochy také neměly cestu zpět – otevřou se v prohlížeči.
  document.querySelectorAll('a[href^="http"]').forEach((a) => { if (a.host !== window.location.host) { a.target = '_blank'; a.rel = 'noopener'; } });
}
document.querySelectorAll('[data-back]').forEach((a) => a.addEventListener('click', (e) => {
  if (window.history.length > 1 && document.referrer.startsWith(window.location.origin)) { e.preventDefault(); window.history.back(); }
}));

// Zprávy: stránka rozhovoru se sama ptá na nové zprávy a po načtení sjede na konec
const chat = document.querySelector('#chat[data-chat-url]');
if (chat) {
  const bottom = document.querySelector('#konec');
  if (bottom && !window.location.hash) bottom.scrollIntoView({ block: 'end' });
  const poll = async () => {
    if (document.hidden) return;
    try {
      const r = await fetch(chat.dataset.chatUrl + '?po=' + chat.dataset.chatLast, { headers: { Accept: 'application/json' } });
      if (!r.ok) return;
      const d = await r.json();
      (d.messages || []).forEach((m) => {
        if (chat.querySelector('[data-id="' + m.id + '"]')) return;
        const empty = chat.querySelector('.chat-empty'); if (empty) empty.remove();
        const li = document.createElement('li');
        li.className = 'chat-msg' + (m.mine ? ' is-mine' : ''); li.dataset.id = m.id;
        const bubble = document.createElement('div'); bubble.className = 'chat-bubble'; bubble.innerHTML = m.html;   // text je na serveru převedený na bezpečné HTML
        const small = document.createElement('small'); small.textContent = m.time;
        li.append(bubble, small); chat.append(li);
        chat.dataset.chatLast = m.id;
        li.scrollIntoView({ block: 'end', behavior: 'smooth' });
      });
    } catch (e) { /* další pokus za chvíli */ }
  };
  window.setInterval(poll, 8000);
  const area = document.querySelector('.chat-form textarea');
  if (area) area.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) area.form.requestSubmit(); });
}
// Hledání v seznamu lidí
document.querySelectorAll('[data-filter-list]').forEach((input) => input.addEventListener('input', () => {
  const needle = input.value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  document.querySelectorAll(input.dataset.filterList + ' li').forEach((li) => {
    li.hidden = needle !== '' && !li.textContent.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').includes(needle);
  });
}));

// Fotografie z telefonu bývají větší, než server dovolí nahrát: před odesláním se zmenší na rozumnou velikost.
document.querySelectorAll('input[type=file][data-shrink]').forEach((input) => input.addEventListener('change', async () => {
  if (typeof DataTransfer !== 'function' || !input.files.length) return;
  const dt = new DataTransfer();
  for (const file of input.files) {
    if (!/^image\/(jpeg|png)$/.test(file.type) || file.size < 900000) { dt.items.add(file); continue; }
    try {
      const img = await createImageBitmap(file);
      const scale = Math.min(1, 1800 / Math.max(img.width, img.height));
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(img.width * scale); canvas.height = Math.round(img.height * scale);
      canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
      const blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.82));
      dt.items.add(blob && blob.size < file.size ? new File([blob], file.name.replace(/\.(png|jpe?g)$/i, '') + '.jpg', { type: 'image/jpeg' }) : file);
    } catch (e) { dt.items.add(file); }
  }
  input.files = dt.files;
}));

// Úvodní stránka: prvky při posouvání „přilétnou“. Schovají se jen ty, které jsou při načtení pod okrajem okna,
// takže bez JavaScriptu i při omezeném pohybu je vše normálně vidět.
(() => {
  const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const items = [];
  document.querySelectorAll('[data-reveal-group]').forEach((group) => {
    [...group.children].forEach((child, i) => { child.dataset.reveal = group.dataset.revealGroup || 'up'; child.dataset.revealDelay = Math.min(i, 6); items.push(child); });
  });
  document.querySelectorAll('[data-reveal]').forEach((el) => { if (!items.includes(el)) items.push(el); });
  // Web služby: nadpisy, dlaždice, ceny a karty. Články průvodce (souvislý text) stojí.
  if (document.documentElement.dataset.site === 'sluzba') {
    const rows = '.uv-bento, .uv-prices, .uv-steps, .editions';
    document.querySelectorAll('.uv-sec > .uv-in > *, .lpx-section > .wrap > *, .lp-section:not(.narrow, .lp-page-head) > *').forEach((el) => {
      const parts = el.matches(rows) ? [...el.children] : [el];
      parts.forEach((x, i) => { if (items.includes(x) || x.closest('.ds-pruh')) return; x.dataset.reveal = 'up'; x.dataset.revealDelay = parts.length > 1 ? i % 3 : 0; items.push(x); });
    });
  }
  if (!items.length || still || !('IntersectionObserver' in window)) return;
  const io = new IntersectionObserver((entries) => entries.forEach((en) => { if (en.isIntersecting) { const el = en.target; el.classList.add('is-in'); io.unobserve(el); setTimeout(() => el.classList.remove('will-reveal', 'is-in'), 1600); } }), { rootMargin: '0px 0px -8% 0px', threshold: 0 });   // 0: prvek vyšší než obrazovka by jinak zůstal schovaný
  items.forEach((el) => { if (el.getBoundingClientRect().top > window.innerHeight * 0.92) { el.classList.add('will-reveal'); io.observe(el); } });
})();
// Rozbalení podrobností (limity edice) s plynulým otevřením
document.querySelectorAll('[data-collapse-toggle]').forEach((btn) => btn.addEventListener('click', () => {
  const open = btn.getAttribute('aria-expanded') !== 'true';
  // Karty vedle sebe (edice) se rozbalují společně, aby šly limity porovnat a karty zůstaly stejně vysoké.
  const group = btn.closest('.editions');
  (group ? group.querySelectorAll('[data-collapse-toggle]') : [btn]).forEach((b) => {
    b.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.getElementById(b.getAttribute('aria-controls')).classList.toggle('is-open', open);
    b.querySelector('[data-more]').hidden = open; b.querySelector('[data-less]').hidden = !open;
  });
}));

// Zkopírování odkazu do schránky a označení celého textu při kliknutí do pole
// data-copy = text ke zkopírování, data-copy-from = pole, ze kterého se vezme až při klepnutí (text jde předtím upravit).
// Některé aplikace (vestavěný prohlížeč) přímý zápis do schránky odmítnou – pak se zkopíruje přes označený text; až když selže i to, text se jen označí.
const copyText = async (text, near) => {
  try { await navigator.clipboard.writeText(text); return; } catch (e) { /* druhý pokus níž */ }
  const t = document.createElement('textarea');
  t.value = text; t.readOnly = true; t.style.cssText = 'position:fixed;top:0;left:0;opacity:0;font-size:16px';
  near.parentElement.appendChild(t); t.select(); t.setSelectionRange(0, text.length);
  const ok = document.execCommand('copy'); t.remove(); near.focus({ preventScroll: true });
  if (!ok) throw new Error('copy');
};
document.querySelectorAll('[data-copy], [data-copy-from]').forEach((btn) => btn.addEventListener('click', async () => {
  const old = btn.textContent;
  // Texty v jazyce stránky posílá server (atributy na <body>, app/views/layout.php); bez nich česky.
  const say = document.body.dataset;
  try { await copyText(btn.dataset.copyFrom ? document.querySelector(btn.dataset.copyFrom).value : btn.dataset.copy, btn); btn.textContent = say.copied || 'Zkopírováno'; }
  catch (e) { const f = btn.closest('.card, form, div').querySelector('[data-select-all]'); if (f) { f.focus(); f.select(); } btn.textContent = say.copySelect || 'Označeno – zkopírujte'; }
  window.setTimeout(() => { btn.textContent = old; }, 2500);
}));
// Odkaz „Otevřít v e-mailu“ vezme text z pole tak, jak ho člověk upravil.
document.querySelectorAll('a[data-mail-body]').forEach((a) => a.addEventListener('click', () => {
  a.href = a.href.replace(/([?&]body=).*$/, (m, k) => k + encodeURIComponent(document.querySelector(a.dataset.mailBody).value));
}));
document.querySelectorAll('[data-select-all]').forEach((f) => f.addEventListener('focus', () => f.select()));
// Platby a zálohy na telefonu: QR kód jako obrázek PNG. Na iPhonu nabídka Sdílet (Uložit obrázek do Fotek), jinde stažení –
// aplikace bank pak QR platbu načtou z galerie. Obrázek vzniká v prohlížeči z QR kódu na stránce, nic se neposílá.
// Připraví se hned po načtení: Safari dovolí nabídku Sdílet jen přímo při klepnutí, ne až po dalším čekání.
document.querySelectorAll('[data-pay-qr-save]').forEach((btn) => {
  const svg = btn.closest('.pay-how').querySelector('svg.qr');
  if (!svg) { btn.hidden = true; return; }
  const name = btn.dataset.payQrSave || 'qr-platba.png';
  const n = svg.viewBox.baseVal.width || 41;
  const scale = Math.max(8, Math.ceil(600 / n));
  const img = new Image();
  img.onload = () => {
    const c = document.createElement('canvas'); c.width = c.height = n * scale;
    const g = c.getContext('2d'); g.imageSmoothingEnabled = false; g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
    btn.dataset.png = c.toDataURL('image/png');
    c.toBlob((blob) => { if (blob) btn.payFile = new File([blob], name, { type: 'image/png' }); }, 'image/png');
  };
  img.src = 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(new XMLSerializer().serializeToString(svg))));
  btn.addEventListener('click', () => {
    if (!btn.dataset.png) return;
    const ios = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (ios && btn.payFile && navigator.canShare && navigator.canShare({ files: [btn.payFile] })) { navigator.share({ files: [btn.payFile] }).catch(() => {}); return; }
    const a = document.createElement('a'); a.href = btn.dataset.png; a.download = name; document.body.appendChild(a); a.click(); a.remove();
  });
});

// Inzerát: poplatky jen u pronájmu; fotky se před odesláním zmenší (z telefonu mají 3–8 MB), server je pak znovu zpracuje
document.querySelectorAll('[data-lst-type]').forEach((sel) => {
  const fees = sel.form.querySelector('.lst-fees');
  const sync = () => { if (fees) fees.hidden = sel.value !== 'pronajem'; };
  sel.addEventListener('change', sync); sync();
});
// Inzerát: části jen pro prodej / pronájem (data-lst-for) a pole závislá na jiném (data-lst-needs: plocha sklepa jen se sklepem)
document.querySelectorAll('form.lst-form').forEach((form) => {
  const type = form.querySelector('[data-lst-type]');
  const now = form.querySelector('[data-lst-move-now]');
  const date = form.querySelector('[data-lst-move-date]');
  const sync = () => {
    form.querySelectorAll('[data-lst-for]').forEach((el) => { el.hidden = !!type && el.dataset.lstFor !== type.value; });
    form.querySelectorAll('[data-lst-needs]').forEach((el) => {
      const c = form.querySelector('[name="' + el.dataset.lstNeeds + '"]');
      el.hidden = !!c && (c.type === 'checkbox' ? !c.checked : c.value === '');
    });
    if (now && date) date.disabled = now.checked;   // „ihned“ = bez data
  };
  form.addEventListener('change', sync); sync();
});
document.querySelectorAll('[data-lst-outdoor]').forEach((sel) => {
  const area = sel.form.querySelector('.lst-outdoor-area');
  const sync = () => { if (area) area.hidden = sel.value === 'none'; };
  sel.addEventListener('change', sync); sync();
});
// Fotka z telefonu se před odesláním zmenší na JPEG do 2000 bodů; co prohlížeč neumí, odejde beze změny.
const shrinkPhoto = async (f) => {
  try {
    if (!/^image\/(jpeg|png|webp)$/.test(f.type) || !window.createImageBitmap) return f;
    const img = await createImageBitmap(f);
    const scale = Math.min(1, 2000 / Math.max(img.width, img.height));
    if (scale === 1 && f.size <= 1500 * 1024) return f;
    const c = document.createElement('canvas'); c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
    const ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); ctx.drawImage(img, 0, 0, c.width, c.height);
    const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.86));
    return blob && blob.size < f.size ? new File([blob], (f.name.replace(/\.\w+$/, '') || 'fotka') + '.jpg', { type: 'image/jpeg' }) : f;
  } catch (e) { return f; }
};
document.querySelectorAll('input[type=file][data-shrink-photos]').forEach((input) => {
  let busy = false;
  input.addEventListener('change', async () => {
    if (busy || typeof DataTransfer !== 'function' || !window.createImageBitmap) return;
    busy = true;
    const dt = new DataTransfer();
    for (const f of Array.from(input.files)) dt.items.add(await shrinkPhoto(f));
    input.files = dt.files; busy = false;
  });
});

// Papíry domu: fotky se sbírají po jedné i po víc, nahrávají se po jednom souboru a čtou po skupinách. Dlouhé čtení v jednom
// požadavku by server ukončil a velká dávka fotek by se nevešla do jeho limitu.
document.querySelectorAll('form[data-papiry]').forEach((form) => {
  if (!window.fetch || !window.FormData) return;
  const input = form.querySelector('input[type=file]'), list = form.querySelector('[data-pap-list]'), send = form.querySelector('[data-pap-send]');
  const run = form.querySelector('[data-pap-run]'), bar = run.querySelector('progress'), text = run.querySelector('p'), more = document.querySelector('[data-pap-more]');
  const csrf = form.querySelector('[name=_csrf]').value;
  let files = [], working = false;
  input.required = false;
  const draw = () => {
    list.replaceChildren(...files.map((f, i) => {
      const li = document.createElement('li'), name = document.createElement('span'), del = document.createElement('button');
      name.textContent = (i + 1) + '. ' + f.name; del.type = 'button'; del.className = 'link-danger'; del.textContent = 'Odebrat'; del.setAttribute('aria-label', 'Odebrat ' + f.name);
      del.addEventListener('click', () => { files.splice(i, 1); draw(); });
      li.append(name, del); return li;
    }));
    list.hidden = send.hidden = !files.length;
    send.querySelector('button').textContent = 'Nahrát a přečíst (' + files.length + ')';
  };
  input.addEventListener('change', () => { files.push(...Array.from(input.files)); input.value = ''; draw(); });
  draw();
  const post = async (url, data) => {
    data.append('_csrf', csrf);
    const r = await fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!r.ok || !(r.headers.get('Content-Type') || '').includes('json')) throw new Error(String(r.status));
    return r.json();
  };
  const say = (t, v) => { run.hidden = false; if (v === 100) text.textContent = t; else cekani.pis(text, t); if (v === null) bar.removeAttribute('value'); else bar.value = v; };
  const leave = (e) => { e.preventDefault(); setTimeout(cekani.skryj, 0); };   // kdo zůstane, nemá zakrytou stránku
  const work = async () => {
    if (working) return;
    working = true; window.addEventListener('beforeunload', leave);
    form.querySelector('.pap-drop').hidden = send.hidden = list.hidden = true; if (more) more.hidden = true;
    const errors = []; let left = Number(form.dataset.left) || 0, docs = 0, failed = 0;
    for (let i = 0; i < files.length; i++) {
      say('Nahrávám ' + (i + 1) + ' z ' + files.length + '…', Math.round(30 * i / files.length));
      const d = new FormData(); const f = await shrinkPhoto(files[i]); d.append('papir[]', f, f.name);
      try { const r = await post(form.action, d); left = r.left; errors.push(...r.errors); } catch (e) { errors.push('Soubor „' + files[i].name + '“ se nepodařilo nahrát.'); }
    }
    const all = left;
    while (left > 0) {
      say('AI čte papíry, zbývá souborů: ' + left + '. Nechte stránku otevřenou.', all ? 30 + Math.round(70 * (all - left) / all) : null);
      try {
        const r = await post(form.dataset.papiry, new FormData());
        docs += r.docs; left = r.left; failed = 0;
        if (r.error) errors.push(r.error);
        if (r.stop) break;
      } catch (e) {   // výpadek spojení nebo server čtení ukončil: ještě jednou, pak nabídne pokračování
        if (++failed > 1) { errors.push('Čtení se přerušilo. Pokračujte tlačítkem na stránce.'); break; }
      }
    }
    window.removeEventListener('beforeunload', leave);
    say('Hotovo. Nalezené papíry: ' + docs + '.', 100);
    if (!errors.length) { location.reload(); return; }
    // Chyby zůstanou na stránce, dokud je člověk nepřečte.
    const box = document.createElement('div'), btn = document.createElement('a'); box.className = 'flash flash-error';
    [...new Set(errors)].slice(0, 6).forEach((t) => { const p = document.createElement('div'); p.textContent = t; box.append(p); });
    btn.className = 'btn'; btn.href = location.pathname; btn.textContent = 'Pokračovat'; run.append(box, btn);
  };
  form.addEventListener('submit', (e) => { e.preventDefault(); if (files.length) work(); });
  if (more) more.addEventListener('submit', (e) => { e.preventDefault(); work(); });
});

// Prezence a hlasování bez internetu: co se nepodaří odeslat, počká v tomto zařízení (localStorage) a odešle se samo po
// obnovení spojení. Server zápis prezence i hlasu jen přepíše, takže opakované odeslání nevadí. Platný token formuláře
// se při odeslání bere z aktuální stránky (po novém přihlášení starý neplatí).
const offlineQ = (() => {
  const key = 'svj-offline:' + location.pathname;
  const banner = document.querySelector('[data-offline-banner]');
  const read = () => { try { return JSON.parse(localStorage.getItem(key) || '[]'); } catch (e) { return []; } };
  const show = (msg) => {
    if (!banner) return;
    const n = read().length;
    banner.hidden = !n && !msg;
    banner.querySelector('[data-offline-text]').textContent = msg || ('Bez připojení k internetu. V tomto zařízení čeká změn: ' + n + ' – odešlou se samy, jakmile se spojení obnoví. Stránku nezavírejte.');
  };
  const write = (q) => { try { if (q.length) localStorage.setItem(key, JSON.stringify(q)); else localStorage.removeItem(key); } catch (e) { /* úložiště nedostupné */ } show(); };
  let busy = false;
  const flush = async () => {
    const q = read();
    if (busy || !q.length || navigator.onLine === false) return;
    busy = true;
    const token = (document.querySelector('input[name=_csrf]') || {}).value || '';
    let sent = 0, rejected = 0;
    while (q.length) {
      const f = new FormData(); Object.entries(q[0].fields).forEach(([k, v]) => f.append(k, v)); f.set('_csrf', token);
      let r;
      try { r = await fetch(q[0].url, { method: 'POST', body: f, credentials: 'same-origin' }); } catch (e) { break; }
      if (r.redirected && /\/prihlaseni/.test(r.url)) { busy = false; show('Změny čekají v tomto zařízení, ale přihlášení vypršelo. Přihlaste se znovu v jiném okně a pak tuto stránku obnovte – změny se odešlou.'); return; }
      // Server změnu nepřevzal (výpadek, přetížení, vypršelý formulář): zůstává ve frontě a zkusí se znovu.
      // Odmítnutí, které by se opakovalo (hlasování skončilo, položka neexistuje), se z fronty vyřadí a řekne.
      if (r.status >= 500 || r.status === 400 || r.status === 408 || r.status === 413 || r.status === 429) break;
      if (!r.ok) rejected++;
      q.shift(); write(q); sent++;
    }
    busy = false;
    if (rejected) { try { sessionStorage.setItem('svj-offline-rejected', String(rejected)); } catch (e) { /* úložiště nedostupné */ } }
    if (sent && !q.length) location.reload();   // souhrn a výsledky hlasování podle serveru
    else if (q.length) show('Změny čekají v tomto zařízení (' + q.length + '), server je teď nepřevzal. Zkusíme to znovu za chvíli – stránku nezavírejte.');
  };
  const add = (url, data) => {
    const fields = {}; data.forEach((v, k) => { if (typeof v === 'string') fields[k] = v; });
    const q = read(); q.push({ url, fields, at: Date.now() }); write(q);
  };
  window.addEventListener('online', flush);
  window.addEventListener('offline', () => show());
  if (banner) {
    setInterval(flush, 20000); show(); flush();
    let rej = 0; try { rej = +sessionStorage.getItem('svj-offline-rejected') || 0; sessionStorage.removeItem('svj-offline-rejected'); } catch (e) { /* úložiště nedostupné */ }
    if (rej) show(rej + (rej === 1 ? ' změnu' : ' změn') + ' z doby bez připojení server nepřijal (např. hlasování mezitím skončilo). Zkontrolujte prosím stav níže.');
  }
  return { add };
})();

// Prezence na shromáždění: přepnutí přítomnosti se hned uloží a přepočítá podíly
document.querySelectorAll('.presence-form').forEach((form) => {
  const row = form.closest('tr');
  const proxy = form.querySelector('.presence-proxy');
  const phone = form.querySelector('.presence-phone');   // osobně přítomný hlasuje mobilem / kartou (shromazdeni_lib.php)
  const state = form.querySelector('.presence-state');
  const save = async () => {
    const mode = (form.querySelector('input[name=mode]:checked') || {}).value || '';
    row.dataset.mode = mode;
    row.classList.toggle('is-present', mode !== '');
    proxy.hidden = mode !== 'proxy';
    if (phone) phone.hidden = !(mode === 'self' || (mode === 'proxy' && 'grant' in form.dataset));   // zmocněnec mobilem jen s potvrzenou plnou mocí
    const data = new FormData(form); data.append('ajax', '1');
    cekani.pis(state, 'ukládám…');
    try {
      const res = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' });
      const s = await res.json();
      const box = document.querySelector('[data-presence-summary]');
      ['percent', 'verdict', 'self', 'proxy', 'absent', 'missingDocs'].forEach((k) => { const el = box.querySelector('[data-p=' + k + ']'); if (el) el.textContent = s[k]; });
      box.querySelector('[data-p=missing-wrap]').hidden = !s.missingDocs;
      box.querySelector('.meter-fill').style.width = s.width + '%';
      box.classList.toggle('is-ok', s.quorate);
      document.querySelectorAll('.vote-list li[data-unit="' + form.querySelector('[name=unit_id]').value + '"]').forEach((li) => { li.hidden = mode === ''; });
      document.querySelectorAll('[data-none-present]').forEach((el) => { el.hidden = (s.self + s.proxy) > 0; });
      Object.entries(s.motions || {}).forEach(([id, m]) => updateMotion(id, m));
      state.textContent = 'uloženo';
    } catch (e) {
      if (e instanceof TypeError) { offlineQ.add(form.action, data); state.textContent = 'uloženo v zařízení – odešle se po připojení'; }
      else state.textContent = 'nepodařilo se uložit – zkuste to znovu';
    }
  };
  // Uložení jdou za sebou, ne souběžně: jméno zmocněnce a zaškrtnutí plné moci hned po sobě dřív poslaly dva požadavky
  // najednou a starší (bez zaškrtnutí) mohl dorazit jako poslední. Každé uložení bere stav formuláře až ve chvíli odeslání.
  let chain = Promise.resolve();
  const queued = () => { chain = chain.then(save, save); };
  form.querySelectorAll('input[name=mode]').forEach((r) => r.addEventListener('change', queued));
  proxy.querySelectorAll('input').forEach((i) => i.addEventListener('change', queued));
  if (phone) phone.querySelector('input').addEventListener('change', save);
  form.addEventListener('submit', (e) => { e.preventDefault(); save(); });
});
// Počty karet po skupinách: zbytek do počtu karet v sále se hned ukáže jako „nehlasoval“, překročení se zvýrazní.
document.querySelectorAll('[data-card-group]').forEach((row) => {
  const n = parseInt(row.dataset.cardGroup, 10) || 0;
  const rest = row.querySelector('[data-card-rest]');
  const inputs = row.querySelectorAll('input[type=number]');
  const calc = () => {
    let sum = 0; inputs.forEach((i) => { sum += parseInt(i.value, 10) || 0; });
    rest.textContent = sum > n ? 'o ' + (sum - n) + ' víc!' : String(n - sum);
    row.classList.toggle('is-over', sum > n);
  };
  inputs.forEach((i) => i.addEventListener('input', calc));
  calc();
});

function updateMotion(id, m) {
  const card = document.querySelector('[data-motion="' + id + '"]');
  if (!card) return;
  ['yes', 'no', 'abstain', 'cyes', 'cno', 'cabstain', 'verdict'].forEach((k) => { const el = card.querySelector('[data-m=' + k + ']'); if (el) el.textContent = m[k]; });
  ['yes', 'no', 'abstain'].forEach((k) => { const el = card.querySelector('.mb-' + k); if (el) el.style.width = m['w' + k] + '%'; });
  card.classList.toggle('is-passed', m.passed);
}
document.querySelectorAll('form.vote-form').forEach((form) => {
  const send = async () => {
    const data = new FormData(form); data.append('ajax', '1');
    try {
      const res = await cekani.vedle(form, fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' }));
      updateMotion(form.querySelector('[name=motion_id]').value, await res.json());
    } catch (e) {
      if (e instanceof TypeError) { offlineQ.add(form.action, data); form.classList.add('is-queued'); } else form.classList.add('is-error');
    }
  };
  form.querySelectorAll('input[name=choice]').forEach((r) => r.addEventListener('change', send));
  form.addEventListener('submit', (e) => { e.preventDefault(); send(); });
});

// Upozornění do telefonu: zapnutí a vypnutí na tomto zařízení
document.querySelectorAll('[data-push]').forEach(async (box) => {
  const state = box.querySelector('.push-state'), on = box.querySelector('[data-push-on]'), off = box.querySelector('[data-push-off]');
  const ios = appleTouch;
  const say = (t) => { state.textContent = t; };
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    say(ios && !standalone ? 'Nejdřív si web přidejte na plochu, pak ho otevřete z plochy.' : 'Tento prohlížeč upozornění neumí.');
    box.querySelector('.push-ios').hidden = !ios; return;
  }
  const key = Uint8Array.from(atob(box.dataset.key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const send = (url, fields) => { const f = new FormData(); f.append('_csrf', box.dataset.csrf); f.append('ajax', '1'); Object.entries(fields).forEach(([k, v]) => f.append(k, v)); return fetch(url, { method: 'POST', body: f, credentials: 'same-origin' }); };
  let reg;
  try { reg = await navigator.serviceWorker.register(box.dataset.sw, { scope: box.dataset.scope }); } catch (e) { say('Upozornění se nepodařilo připravit: ' + e.message); return; }
  const refresh = async () => {
    const sub = await reg.pushManager.getSubscription();
    on.hidden = !!sub; off.hidden = !sub;
    say(sub ? 'Na tomto zařízení jsou upozornění zapnutá.' : (Notification.permission === 'denied' ? 'Upozornění jsou v prohlížeči zakázaná – povolte je v nastavení prohlížeče pro tento web.' : 'Na tomto zařízení jsou upozornění vypnutá.'));
  };
  on.addEventListener('click', async () => {
    on.disabled = true;
    try {
      if ((await Notification.requestPermission()) !== 'granted') { say('Upozornění jste nepovolili.'); on.disabled = false; return; }
      const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
      cekani.pis(state, 'Zapínám upozornění…');
      const res = await send(box.dataset.sub, { subscription: JSON.stringify(sub) });
      const data = await res.json();
      if (!data.ok) { await sub.unsubscribe(); say(data.error || 'Nepodařilo se uložit.'); } else { cekani.odkaz(); location.reload(); return; }
    } catch (e) { say('Upozornění se nepodařilo zapnout: ' + e.message); }
    on.disabled = false;
  });
  off.addEventListener('click', async () => {
    cekani.pis(state, 'Vypínám upozornění…');
    const sub = await reg.pushManager.getSubscription();
    if (sub) { await send(box.dataset.unsub, { endpoint: sub.endpoint }); await sub.unsubscribe(); }
    location.reload();
  });
  refresh();
});

// Tentýž přepínač v Nastavení na telefonu (app/views/_app_nav.php). Kde prohlížeč nestačí, zůstane odkazem na postup v Můj účet.
document.querySelectorAll('[data-push-switch]').forEach(async (sw) => {
  const text = (k) => sw.querySelectorAll('[data-push-text]').forEach((t) => { t.hidden = t.dataset.pushText !== k; });
  const set = (on) => sw.setAttribute('aria-checked', String(on));
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) { text(appleTouch ? 'plocha' : 'nejde'); return; }
  const send = async (url, fields) => {
    const f = new FormData(); f.append('_csrf', sw.dataset.csrf); f.append('ajax', '1'); Object.entries(fields).forEach(([k, v]) => f.append(k, v));
    const res = await fetch(url, { method: 'POST', body: f, credentials: 'same-origin' });
    if (!res.ok || !(await res.json()).ok) throw new Error('push');
  };
  let blocked = Notification.permission === 'denied';
  if (blocked) text('zakaz');
  sw.addEventListener('click', async (e) => {
    if (blocked) return;   // odkaz vede na postup v Můj účet
    e.preventDefault();
    if (sw.getAttribute('aria-busy') === 'true') return;
    sw.setAttribute('aria-busy', 'true');
    try {
      const reg = await navigator.serviceWorker.register(sw.dataset.sw, { scope: sw.dataset.scope });
      let sub = await reg.pushManager.getSubscription();
      if (sw.getAttribute('aria-checked') === 'true') {
        if (sub) { await send(sw.dataset.unsub, { endpoint: sub.endpoint }); await sub.unsubscribe(); }
        set(false);
      } else if ((await Notification.requestPermission()) === 'granted') {
        const key = Uint8Array.from(atob(sw.dataset.key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
        await navigator.serviceWorker.ready;
        sub = sub || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
        try { await send(sw.dataset.sub, { subscription: JSON.stringify(sub) }); } catch (err) { await sub.unsubscribe(); throw err; }
        set(true); text('ok');
      } else if (Notification.permission === 'denied') { blocked = true; text('zakaz'); }
    } catch (err) { blocked = true; text('chyba'); }
    sw.removeAttribute('aria-busy');
  });
  const reg = await navigator.serviceWorker.getRegistration(sw.dataset.scope).catch(() => null);
  if (reg && !blocked) set(!!(await reg.pushManager.getSubscription()));
});

// Upozornění v aplikaci pro iPhone zapíná a doručuje její obal. Web mu pošle „zapnout“ nebo „vypnout“; skutečný stav hlásí obal událostí
// window „upozorneni“ (detail: zapnuto, vypnuto, zakazano) po každé změně i po otevření stránky; přepínač se mění až podle ní. Bez obalu, který zprávy umí, se přepínač neukáže.
(() => {
  const obal = appShell === 'ios' && window.webkit && window.webkit.messageHandlers && window.webkit.messageHandlers.upozorneni;
  if (!obal) return;
  const KEY = 'aplikace-upozorneni', sw = document.querySelector('[data-push-obal]'), box = document.querySelector('[data-push-obal-box]');
  let on = false; try { on = localStorage.getItem(KEY) === '1'; } catch (e) { /* stav se jen nezapamatuje */ }
  const draw = (denied) => {
    if (sw) {
      sw.hidden = false; sw.setAttribute('aria-checked', String(on));
      sw.querySelectorAll('[data-obal-text]').forEach((t) => { t.hidden = (t.dataset.obalText === 'zakaz') !== denied; });
    }
    if (box) {
      box.querySelector('.push-state').textContent = denied ? 'Upozornění jsou zakázaná – povolte je v Nastavení iPhonu u této aplikace.' : (on ? 'Na tomto zařízení jsou upozornění zapnutá.' : 'Na tomto zařízení jsou upozornění vypnutá.');
      box.querySelector('[data-obal-on]').hidden = on; box.querySelector('[data-obal-off]').hidden = !on;
    }
  };
  const set = (v, denied = false) => { on = v; try { localStorage.setItem(KEY, v ? '1' : '0'); } catch (e) { /* nic */ } draw(denied); };
  const btns = [sw].concat(box ? [...box.querySelectorAll('[data-obal-on], [data-obal-off]')] : []).filter(Boolean);
  let timer = 0;
  const busy = (v) => { clearTimeout(timer); btns.forEach((b) => (v ? b.setAttribute('aria-busy', 'true') : b.removeAttribute('aria-busy'))); if (v) timer = setTimeout(() => busy(false), 15000); };
  const ask = (v) => { if (btns.some((b) => b.getAttribute('aria-busy') === 'true')) return; busy(true); obal.postMessage(v ? 'zapnout' : 'vypnout'); };
  window.addEventListener('upozorneni', (e) => { if (['zapnuto', 'vypnuto', 'zakazano'].includes(e.detail)) { busy(false); set(e.detail === 'zapnuto', e.detail === 'zakazano'); } });
  if (sw) sw.addEventListener('click', () => ask(!on));
  if (box) { box.querySelector('[data-obal-on]').addEventListener('click', () => ask(true)); box.querySelector('[data-obal-off]').addEventListener('click', () => ask(false)); }
  draw(false);
})();

// AI asistent: ukázková otázka se vloží do pole
document.querySelectorAll('[data-fill]').forEach((b) => b.addEventListener('click', () => { const t = document.querySelector(b.dataset.fill); if (t) { t.value = b.textContent.trim(); t.focus(); } }));
// Odeslání otázky: tlačítko ukáže, že asistent přemýšlí
document.querySelectorAll('.chat-form').forEach((f) => f.addEventListener('submit', (e) => { if (e.submitter && e.submitter.value === 'nova') return; const b = f.querySelector('button[type=submit]'); b.disabled = true; cekani.pis(b, 'Asistent přemýšlí…'); }));

// Plovoucí AI asistent
document.querySelectorAll('[data-asst]').forEach((box) => {
  const panel = box.querySelector('.asst-panel'), fab = box.querySelector('.asst-fab'), log = box.querySelector('.asst-log'), form = box.querySelector('[data-asst-form]'), ta = form.querySelector('textarea'), ex = box.querySelector('.asst-examples'), body = box.querySelector('.asst-body') || log;
  // Bez rozhovoru zůstane nahoře uvítání (příklady jsou pod ním); s rozhovorem se skočí na poslední zprávu.
  const toEnd = () => { body.scrollTop = ex && !ex.hidden ? 0 : body.scrollHeight; };
  const store = (v) => { try { sessionStorage.setItem('asst-open', v ? '1' : ''); } catch (e) {} };
  // V telefonu panel zabere celou obrazovku – stránka pod ním se nesmí posouvat.
  const mobile = window.matchMedia('(max-width: 560px)');
  const lock = () => document.documentElement.classList.toggle('asst-lock', !panel.hidden && mobile.matches);
  mobile.addEventListener('change', lock);
  const open = (v, focus) => { panel.hidden = !v; fab.setAttribute('aria-expanded', v ? 'true' : 'false'); box.classList.toggle('is-open', v); store(v); lock(); if (v) { toEnd(); if (focus) ta.focus(); } };
  box.querySelectorAll('[data-asst-toggle]').forEach((b) => b.addEventListener('click', () => open(panel.hidden, !mobile.matches)));
  // tah prstem mimo seznam zpráv (záhlaví, formulář) neposouvá stránku za oknem
  panel.addEventListener('touchmove', (e) => { if (!e.target.closest('.asst-body, textarea')) e.preventDefault(); }, { passive: false });
  try { if (sessionStorage.getItem('asst-open') === '1') open(true, false); } catch (e) {}
  const add = (cls, html) => { const li = document.createElement('li'); li.className = cls; li.innerHTML = html; log.appendChild(li); toEnd(); return li; };
  const esc = (t) => t.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const ask = async (q) => {
    q = q.trim(); if (!q) return;
    ex.hidden = true; add('chat-q', esc(q).replace(/\n/g, '<br>')); const wait = add('chat-a asst-wait', 'Asistent přemýšlí…'); wait.prepend(cekani.znak());
    ta.value = ''; form.querySelector('button').disabled = true;
    const f = new FormData(); f.append('_csrf', box.dataset.csrf); f.append('ajax', '1'); f.append('q', q);
    try { const r = await (await fetch(box.dataset.url, { method: 'POST', body: f, credentials: 'same-origin' })).json(); wait.classList.remove('asst-wait'); wait.innerHTML = r.ok ? r.html : '<p class="asst-err">' + esc(r.error || 'Asistent teď neodpovídá.') + '</p>'; }
    catch (e) { wait.classList.remove('asst-wait'); wait.innerHTML = '<p class="asst-err">Asistent teď neodpovídá. Zkuste to prosím znovu.</p>'; }
    form.querySelector('button').disabled = false; toEnd(); ta.focus();
  };
  form.addEventListener('submit', (e) => { e.preventDefault(); ask(ta.value); });
  ta.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(ta.value); } });
  box.querySelectorAll('[data-asst-ask]').forEach((b) => b.addEventListener('click', () => ask(b.textContent)));
  box.querySelector('[data-asst-new]').addEventListener('click', async () => { const f = new FormData(); f.append('_csrf', box.dataset.csrf); f.append('ajax', '1'); f.append('do', 'nova');
    await cekani.vedle(box.querySelector('[data-asst-new]'), fetch(box.dataset.url, { method: 'POST', body: f, credentials: 'same-origin' })); log.querySelectorAll('li:not(.asst-hello)').forEach((li) => li.remove()); ex.hidden = false; ta.focus(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !panel.hidden) open(false); });
});

// Vyhledání společenství v ARES při zakládání webu: IČO načte rovnou, část názvu nabídne seznam SVJ.
// S data-ares-submit (registrace, zpráva pro výbor – 12/2026) výběr SVJ formulář rovnou odešle: Enter a klepnutí stačí.
const aresFoundText = (total, shown, firm) => total > shown
  ? `Nalezeno ${total} ${firm ? 'firem' : 'SVJ'}. Zobrazeno prvních ${shown} z ${total} – ${firm ? 'upřesněte název' : 'přidejte číslo domu a obec, např. Zahradní 12, Brno'}.`
  : (firm ? `Nalezeno ${total}. Vyberte firmu:` : `Nalezeno ${total} SVJ. Klepněte na své:`);
document.querySelectorAll('[data-ares]').forEach((box) => {
  const form = box.closest('form'), q = box.querySelector('[data-ares-q]'), go = box.querySelector('[data-ares-go]');
  const status = box.querySelector('[data-ares-status]'), list = box.querySelector('[data-ares-results]');
  const submit = 'aresSubmit' in box.dataset;
  const say = (text, bad) => { status.textContent = text; status.classList.toggle('is-error', !!bad); };
  const fill = (s, warning) => {
    form.querySelectorAll('[data-ares-field]').forEach((f) => {
      const v = s[f.dataset.aresField];
      if (v === undefined || v === '') { if (submit) f.value = ''; return; }   // při odeslání nezůstanou údaje dřív vybraného SVJ
      f.value = v; f.dispatchEvent(new Event('input', { bubbles: true })); f.dispatchEvent(new Event('change', { bubbles: true }));
    });
    list.hidden = true; list.innerHTML = '';
    if (submit && !warning) {
      say('Vybráno: ' + s.name + '. Pokračujeme…');
      go.disabled = true;
      if (form.requestSubmit) form.requestSubmit(); else form.submit();
      return;
    }
    // s varováním (např. není to SVJ) se nic neodesílá: ruční pole se ukážou ke kontrole
    const manual = form.querySelector('[data-ares-manual]'); if (manual) manual.classList.add('is-open');
    if (submit && !manual) { say(warning, true); return; }
    say('Doplněno z ARES: ' + s.name + ', IČO ' + s.ico + (s.address ? ', sídlo ' + s.address : '') + '. Zkontrolujte prosím název a adresu.' + (warning ? ' ' + warning : ''), !!warning);
  };
  const run = async () => {
    const text = q.value.trim(); if (!text) { q.focus(); return; }
    go.disabled = true; cekani.pis(status, 'Hledám v ARES…');
    let sent = false;
    try {
      const r = await fetch(box.dataset.ares + (box.dataset.ares.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(text), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      const d = await r.json();
      if (!d.ok) { list.hidden = true; say(d.error || 'Nepodařilo se načíst údaje z ARES.', true); return; }
      if (d.subject) { fill(d.subject, d.warning); sent = submit && !d.warning; return; }
      list.innerHTML = ''; list.hidden = false;
      d.results.forEach((s) => {
        const li = document.createElement('li'), b = document.createElement('button');
        b.type = 'button'; b.className = 'ares-pick';
        const n = document.createElement('strong'); n.textContent = s.name;
        const m = document.createElement('small'); m.textContent = 'IČO ' + s.ico + (s.address ? ' · ' + s.address : '');
        b.append(n, m); b.addEventListener('click', () => fill(s)); li.append(b); list.append(li);
      });
      say(aresFoundText(d.total || d.results.length, d.results.length, 'aresFirm' in box.dataset));
    } catch (e) { say('ARES se teď nepodařilo zastihnout. ' + (form.querySelector('[data-ares-manual]') ? 'Údaje můžete vyplnit ručně – „Moje SVJ v rejstříku není“.' : 'Zkuste to prosím za chvíli.'), true); }
    finally { if (!sent) go.disabled = false; }
  };
  go.addEventListener('click', run);
  q.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); run(); } });
});

// Krok 1 registrace (návrh #57): klepnutí na „Moje SVJ v rejstříku není“ a „Teď ne“ se jen sečte – bez textu, bez IČO.
(() => {
  const urlEl = document.querySelector('[data-k1-url]'), csrf = document.querySelector('form input[name=_csrf]');
  if (!urlEl || !csrf || !navigator.sendBeacon) return;
  const sent = new Set();
  document.querySelectorAll('[data-k1]').forEach((a) => a.addEventListener('click', () => {
    const e = a.dataset.k1; if (sent.has(e)) return; sent.add(e);
    const fd = new FormData(); fd.append('_csrf', csrf.value); fd.append('e', e);
    navigator.sendBeacon(urlEl.dataset.k1Url, fd);
  }));
})();

// Úvodní stránka: náhled webu domu podle IČO nebo ulice (app/ext/nahled_lib.php). Nic se nezakládá; texty jen přes textContent.
document.querySelectorAll('[data-try]').forEach((form) => {
  const q = form.querySelector('[data-try-q]'), go = form.querySelector('[data-try-go]');
  const status = form.querySelector('[data-try-status]'), list = form.querySelector('[data-try-results]');
  const box = document.querySelector('[data-try-preview]');
  if (!q || !go || !status || !list || !box) return;
  const say = (text, bad) => { status.textContent = text; status.classList.toggle('is-error', !!bad); };
  const get = async (url) => (await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })).json();
  const show = (d) => {
    list.hidden = true; list.replaceChildren();
    if (d.exists) { box.hidden = true; say('Web pro ' + d.name + ' už existuje. Požádejte výbor o přístup, nebo se přihlaste.', true); return; }
    box.querySelector('[data-try-web]').textContent = d.web;
    box.querySelector('[data-try-name]').textContent = d.name;
    box.querySelector('[data-try-address]').textContent = d.address;
    const ul = box.querySelector('[data-try-officers]'); ul.replaceChildren();
    (d.officers || []).forEach((o) => {
      const li = document.createElement('li'), n = document.createElement('strong'), f = document.createElement('small');
      n.textContent = o.name; f.textContent = o.function ? ' · ' + o.function : ''; li.append(n, f); ul.append(li);
    });
    // Honební společenstvo, zahrádkáři, spolek: jiné části webu a ukázka domu se jich netýká (app/ext/nahled_lib.php).
    const nav = box.querySelector('[data-try-nav]');
    if (nav) { if (!nav.dataset.svj) nav.dataset.svj = [...nav.children].map((x) => x.textContent).join('|'); nav.replaceChildren(...(d.nav || nav.dataset.svj.split('|')).map((t) => { const x = document.createElement('span'); x.textContent = t; return x; })); }
    const lab = box.querySelector('[data-try-officers-label]'); if (lab) lab.textContent = (d.obor ? 'Vedení' : 'Výbor') + ' podle veřejného rejstříku';
    box.querySelector('[data-try-officers-box]').hidden = !(d.officers || []).length;
    // ukázka ponese název a sídlo nalezeného domu (předává se jen IČO, název si ukázka načte z rejstříku sama)
    // hlavní akce náhledu: založit web pro nalezený dům (adresa z odpovědi serveru, jen na tomto webu)
    const signup = box.querySelector('[data-try-signup]');
    if (signup && typeof d.go === 'string') { try { const u = new URL(d.go, location.href); if (u.origin === location.origin) signup.setAttribute('href', u.pathname + u.search); } catch (e) { /* zůstane obecná registrace */ } }
    const demo = box.querySelector('[data-try-demo]');
    if (demo) demo.setAttribute('href', demo.dataset.href + (/^\d{8}$/.test(d.ico || '') ? (demo.dataset.href.includes('?') ? '&' : '?') + 'dum=' + d.ico : ''));
    if (demo) demo.hidden = !!d.obor;
    box.hidden = false;
    // s náhledem je hlavním tlačítkem ukázka s názvem domu; obecná tlačítka pod ním by se opakovala
    document.querySelectorAll('[data-try-hide]').forEach((b) => { b.hidden = true; });
    say(d.obor ? 'Podle rejstříku jste ' + d.druh + '. Takhle by Váš web začínal, nic jsme nezaložili.' : 'Takhle by web Vašeho domu začínal. Údaje jsou z veřejného rejstříku, nic jsme nezaložili.');
    box.scrollIntoView({ block: 'nearest' });
  };
  // Nalezený dům si prohlížeč pamatuje jeden den, aby náhled nezmizel po návratu z ukázky nebo z jiné stránky.
  const KEY = 'svj-nahled-domu', DAY = 86400000;
  const remember = (d) => { try { localStorage.setItem(KEY, JSON.stringify({ at: Date.now(), q: q.value.trim(), d })); } catch (e) { /* bez úložiště se jen nepamatuje */ } };
  const forget = () => { try { localStorage.removeItem(KEY); } catch (e) { /* nic */ } };
  const add = (u, params) => u + (u.includes('?') ? '&' : '?') + new URLSearchParams(params);
  const preview = async (ico, direct) => {
    cekani.pis(status, 'Načítám údaje z rejstříku…');
    const d = await get(add(form.dataset.try, direct ? { ico, primo: '1' } : { ico }));
    if (!d.ok) { box.hidden = true; forget(); say(d.error || 'Údaje se nepodařilo načíst.', true); return; }
    show(d);
    if (!d.exists) remember(d);
  };
  const restore = () => {
    if (!box.hidden) return;
    try {
      const m = JSON.parse(localStorage.getItem(KEY) || 'null');
      if (!m || !m.d || !m.d.ok || m.d.exists || Date.now() - m.at > DAY || !!m.d.obor !== ('tryObor' in form.dataset) || typeof m.d.go !== 'string' || !/^\/[^/]/.test(new URL(m.d.go, location.href).pathname) || new URL(m.d.go, location.href).origin !== location.origin) { if (m) forget(); return; }
      if (!q.value) q.value = m.q || '';
      const y = scrollY; show(m.d); scrollTo(0, y);
      say((m.d.obor ? 'Naposledy jste si prohlíželi tento web.' : 'Naposledy jste si prohlíželi tento dům.') + ' Údaje jsou z veřejného rejstříku, nic jsme nezaložili.');
    } catch (e) { forget(); }
  };
  // Kurzor do pole jen s myší a bez posunu stránky: na telefonu by autofocus odsunul nadpis a vysvětlení mimo obrazovku.
  const first = form.querySelector('[data-try-focus]');
  if (first && matchMedia('(hover: hover) and (pointer: fine)').matches) first.focus({ preventScroll: true });
  if ('tryNow' in form.dataset) setTimeout(() => run(), 0); else restore();   // text z formuláře dole na úvodu se rovnou hledá
  addEventListener('pageshow', (e) => { if (e.persisted) restore(); });
  const run = async () => {
    const text = q.value.trim(); if (!text) { q.focus(); return; }
    go.disabled = true;
    try {
      const digits = text.replace(/\s+/g, '');
      if (/^\d{6,8}$/.test(digits)) { await preview(digits, true); return; }
      cekani.pis(status, 'Hledám v ARES…');
      const d = await get(add(form.dataset.trySearch, { q: text }));
      if (!d.ok || !d.results) { list.hidden = true; box.hidden = true; say(d.error || 'Nic jsme nenašli. Zkuste IČO.', true); return; }
      if (d.results.length === 1) { await preview(d.results[0].ico); return; }
      list.replaceChildren(); list.hidden = false; box.hidden = true;
      d.results.forEach((s) => {
        const li = document.createElement('li'), b = document.createElement('button');
        b.type = 'button'; b.className = 'ares-pick';
        const n = document.createElement('strong'); n.textContent = s.name;
        const m = document.createElement('small'); m.textContent = 'IČO ' + s.ico + (s.address ? ' · ' + s.address : '');
        b.append(n, m);
        b.addEventListener('click', async () => { try { await preview(s.ico); } catch (e) { say('Rejstřík se teď nepodařilo zastihnout. Zkuste to za chvíli.', true); } });
        li.append(b); list.append(li);
      });
      say(d.spolky ? 'V rejstříku jsme našli tyto spolky a společenstva. Klepněte na svůj:' : (d.loose ? 'Přesné číslo domu jsme nenašli, tohle jsou SVJ ve stejné ulici. ' : '') + aresFoundText(d.total || d.results.length, d.results.length, false));
    } catch (e) { say('Rejstřík se teď nepodařilo zastihnout. Zkuste to za chvíli.', true); }
    finally { go.disabled = false; }
  };
  form.addEventListener('submit', (e) => { e.preventDefault(); run(); });
});

// Dům nalezený v náhledu na úvodu se nemusí hledat znovu: odkazy na založení webu ho předají registraci (?ico=…).
(() => {
  let ico = '';
  try {
    const m = JSON.parse(localStorage.getItem('svj-nahled-domu') || 'null');
    if (m && m.d && m.d.ok && !m.d.exists && !m.d.obor && Date.now() - m.at <= 86400000 && /^\d{8}$/.test(m.d.ico || '')) ico = m.d.ico;
  } catch (e) { /* bez úložiště se dům jen nepředá */ }
  if (!ico) return;
  document.querySelectorAll('a[href]').forEach((a) => {
    let u; try { u = new URL(a.getAttribute('href'), location.href); } catch (e) { return; }
    if (u.origin !== location.origin || !['/registrace', '/registrace/pro-vybor'].includes(u.pathname) || u.search || a.closest('[data-keep-link]')) return;   // „Jiný dům“ vede na nové hledání
    u.searchParams.set('ico', ico); a.setAttribute('href', u.pathname + u.search + u.hash);
  });
})();

// Menu administrace: klepnutí na jinou oblast (např. Přehled) rovnou otevře její první stránku – dřív se oblast jen rozbalila
// a bylo potřeba klepnout znovu. Oblast, ve které správce je, se dál rozbaluje a sbaluje.
// Menu administrace: všechny oblasti rozbalené. Klepnutí na rozbalenou oblast ji sbalí; klepnutí na sbalenou ji rozbalí
// a otevře její první stránku. Které oblasti si správce sbalil, si prohlížeč pamatuje (oblast, ve které právě je, zůstává rozbalená).
(() => {
  const KEY = 'svj-menu-sbalene';
  let closed = [];
  try { closed = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { closed = []; }
  if (!Array.isArray(closed)) closed = [];
  const store = () => { try { localStorage.setItem(KEY, JSON.stringify(closed)); } catch (e) { /* bez paměti */ } };
  document.querySelectorAll('details.admin-area[data-area]').forEach((d) => {
    const k = d.dataset.area;
    if (d.hasAttribute('data-area-current')) { closed = closed.filter((x) => x !== k); return; }
    if (closed.includes(k)) d.open = false;
  });
  store();
  document.querySelectorAll('details.admin-area[data-area] > summary').forEach((s) => s.addEventListener('click', (e) => {
    const d = s.parentElement; const k = d.dataset.area;
    if (e.metaKey || e.ctrlKey || e.shiftKey) { window.open(d.dataset.areaHref, '_blank'); e.preventDefault(); return; }
    if (d.open) { closed = [...closed.filter((x) => x !== k), k]; store(); return; }   // sbalit (výchozí chování prvku)
    e.preventDefault(); d.open = true; closed = closed.filter((x) => x !== k); store();
    cekani.odkaz(); location.href = d.dataset.areaHref;
  }));
})();

// Tlačítko, které vyplní pole (např. jméno ze seznamu členů výboru)
document.querySelectorAll('[data-fill-target]').forEach((b) => b.addEventListener('click', () => {
  const f = document.querySelector(b.dataset.fillTarget); if (!f) return;
  f.value = b.dataset.fillValue; f.dispatchEvent(new Event('input', { bubbles: true })); f.focus();
}));

// Výsledek akce uprostřed dlouhé stránky (např. zkouška spojení s AI): po načtení ho dorovnat do okna,
// protože obsah nad ním se může ještě dopočítat a skok na kotvu by ho odsunul pod okraj.
(() => {
  const el = document.querySelector('[data-scroll-into-view]');
  if (!el) return;
  const show = () => el.scrollIntoView({ block: 'center', behavior: 'instant' });
  if (document.readyState === 'complete') show(); else window.addEventListener('load', show, { once: true });
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(show);
})();

// Nastavení webu: „Najít v nastavení“ – při hledání ukáže ze všech záložek jen části, kde se hledaný text vyskytuje
// (bez ohledu na velikost písmen a diakritiku); po smazání pole se vrátí otevřená záložka. Bez JavaScriptu pole není
// vidět a všechny části jsou pod sebou. Záložky: skript „data-set-tabs“ níže (stejný jako v konzoli).
(() => {
  const box = document.querySelector('[data-settings-find]');
  if (!box) return;
  const input = box.querySelector('input');
  const none = document.querySelector('[data-settings-none]');
  const tabs = document.querySelector('[data-set-tabs]');
  const norm = (t) => t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const parts = [...document.querySelectorAll('.set-part')];
  const reopen = () => { const cur = tabs && tabs.querySelector('[data-set-tab][aria-current]'); if (cur) cur.click(); else parts.forEach((p) => { p.hidden = false; }); };
  const apply = () => {
    const q = norm(input.value.trim());
    if (none) none.hidden = true;
    if (q === '') { reopen(); return; }
    let shown = 0;
    parts.forEach((part) => {
      const hit = norm(part.textContent + ' ' + (part.dataset.find || '')).includes(q);
      part.hidden = !hit;
      if (hit) shown++;
    });
    if (tabs) tabs.classList.add('is-searching');
    const pick = document.querySelector('[data-set-pick] strong'); if (pick) pick.textContent = 'Všechny (hledání)';
    if (none) none.hidden = shown > 0;
  };
  box.hidden = false;
  input.addEventListener('input', apply);
  input.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
  // Klepnutí na záložku hledání ukončí.
  if (tabs) tabs.addEventListener('click', (e) => { if (e.target.closest('[data-set-tab]')) { tabs.classList.remove('is-searching'); input.value = ''; if (none) none.hidden = true; } }, true);
})();

// Zvětšení obrázku (např. snímek u hlášení) v okně nad stránkou. Odkaz na samotný obrázek by ve webu
// přidaném na plochu telefonu otevřel obrázek bez tlačítka Zpět a nešlo by se vrátit.
document.addEventListener('click', (e) => {
  const a = e.target.closest('a[data-zoom]');
  if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
  e.preventDefault();
  const dlg = document.createElement('dialog');
  dlg.className = 'zoom';
  dlg.setAttribute('aria-label', 'Zvětšený obrázek');
  const close = document.createElement('button');
  close.type = 'button'; close.className = 'zoom-x'; close.setAttribute('aria-label', 'Zavřít'); close.textContent = '×';
  const img = document.createElement('img');
  img.src = a.href; img.alt = (a.querySelector('img') || {}).alt || 'Obrázek';
  dlg.append(close, img);
  document.body.append(dlg);
  const done = () => { dlg.close(); dlg.remove(); };
  close.addEventListener('click', done);
  dlg.addEventListener('click', (ev) => { if (ev.target === dlg || ev.target === img) done(); });
  dlg.addEventListener('cancel', (ev) => { ev.preventDefault(); done(); });
  dlg.showModal();
  close.focus();
});

// Prohlížeč souborů uvnitř webu (hlášení provozovatele 24. 12. 2026): web z plochy telefonu nemá tlačítko Zpět ani druhé okno, takže
// z obrázku nebo přílohy otevřené přes celou obrazovku nevedla cesta zpět. Obrázky s náhledem se tak otevírají na každém telefonu,
// ostatní soubory jen v aplikaci z plochy – v prohlížeči je zobrazí nové okno celé.
(() => {
  if (typeof HTMLDialogElement !== 'function') return;
  const phone = window.matchMedia('(max-width: 1000px) and (pointer: coarse)').matches;
  if (!standalone && !phone) return;
  const FILE = /\/(soubor|priloha|foto|snimek|scan|plna-moc|export|stahnout)(\/|$|\?)|[?&](stahnout|export|format|csv|pdf)\b|\.(pdf|jpe?g|png|webp|csv|xlsx?|docx?|zip|xml|json|txt)(\?|$)/i;
  const isFile = (a) => a.origin === window.location.origin && /^https?:$/.test(a.protocol) && !a.matches('[data-zoom], .lst-photo, [data-file-dl], [href*=".ics"]')   // .ics otevře přidání do kalendáře, to se zavřít dá
    && (standalone ? a.target === '_blank' || a.hasAttribute('download') || FILE.test(a.pathname + a.search) : a.target === '_blank' && !!a.querySelector('img'));
  let dlg = null, no = 0;
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; };
  const build = () => {
    dlg = el('dialog', 'fv');
    dlg.setAttribute('aria-label', 'Soubor');
    const bar = el('div', 'fv-bar');
    const close = el('button', 'btn fv-close', 'Zavřít'); close.type = 'button';
    dlg.nameEl = el('strong', 'fv-name');
    dlg.share = el('button', 'btn fv-share', 'Sdílet'); dlg.share.type = 'button';
    dlg.body = el('div', 'fv-body');
    bar.append(close, dlg.nameEl, dlg.share); dlg.append(bar, dlg.body); document.body.append(dlg);
    close.addEventListener('click', () => dlg.close());
    dlg.addEventListener('close', () => { no += 1; dlg.body.replaceChildren(); dlg.file = null; });
    dlg.share.addEventListener('click', () => {
      const f = dlg.file; if (!f) return;
      if (navigator.canShare && navigator.canShare({ files: [f] })) navigator.share({ files: [f], title: f.name }).catch(() => {}); else fileDownload.save(f);
    });
    let x0 = null;
    dlg.body.addEventListener('touchstart', (e) => { x0 = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
    dlg.body.addEventListener('touchend', (e) => {
      if (x0 === null || (window.visualViewport && window.visualViewport.scale > 1.05)) return;
      const dx = e.changedTouches[0].clientX - x0; x0 = null;
      if (Math.abs(dx) > 60 && dlg.links.length > 1) show(dlg.links[(dlg.links.indexOf(dlg.link) + (dx < 0 ? 1 : -1) + dlg.links.length) % dlg.links.length]);
    });
  };
  // Další fotky téhož seznamu: posun prstem do strany.
  const photos = (a) => { const box = a.closest('ul, ol, .cin-photos'); return a.querySelector('img') && box ? [...box.querySelectorAll('a')].filter((x) => isFile(x) && x.querySelector('img')) : [a]; };
  const image = (src, alt) => { const i = el('img', 'fv-img'); i.src = src; i.alt = alt; dlg.body.replaceChildren(i); };
  const show = async (a) => {
    if (!dlg) build();
    const my = no += 1, thumb = a.querySelector('img');
    dlg.link = a; dlg.links = photos(a); dlg.file = null; dlg.share.hidden = true;
    dlg.nameEl.textContent = thumb ? thumb.alt.replace(/^Příloha: /, '') : '';
    dlg.body.replaceChildren(el('p', 'fv-msg', 'Načítám…'));
    dlg.body.firstChild.prepend(cekani.znak());
    if (thumb) image(a.href, thumb.alt || 'Obrázek');
    if (!dlg.open) dlg.showModal();
    try {
      const f = await fileDownload.get(a);
      if (my !== no) return;
      if (/^text\/html/.test(f.type)) { dlg.close(); window.location.href = a.href; return; }   // obyčejná stránka (třeba tisková sestava)
      dlg.file = f; dlg.share.hidden = false; dlg.share.textContent = navigator.canShare && navigator.canShare({ files: [f] }) ? 'Sdílet' : 'Stáhnout';
      if (!thumb) dlg.nameEl.textContent = f.name;
      if (/^image\//.test(f.type)) { if (!thumb) image(a.href, f.name); return; }
      if (f.type === 'application/pdf') {
        const fr = el('iframe', 'fv-frame'); fr.src = a.href; fr.title = f.name;
        dlg.body.replaceChildren(fr, el('p', 'fv-msg', 'Vidíte jen první stránku? Celý dokument otevře ' + dlg.share.textContent + '.'));
        return;
      }
      dlg.body.replaceChildren(el('p', 'fv-msg', 'Tento soubor tu nejde zobrazit. Uložíte ho nebo otevřete tlačítkem ' + dlg.share.textContent + '.'));
    } catch (err) {
      if (my !== no || !dlg.open) return;
      if (!thumb) dlg.body.replaceChildren(el('p', 'fv-msg', 'Soubor se nepodařilo načíst. Zkontrolujte připojení a zkuste to znovu.'));
    }
  };
  // Capture: dřív než ostatní obsluha odkazů, která by soubor pustila do okna bez cesty zpět.
  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a || e.button > 0 || !isFile(a)) return;
    e.preventDefault(); e.stopPropagation();
    show(a);
  }, true);
})();

// Živý náhled textu pod polem (stejná pravidla jako format_text() na serveru: odstavce, „- “ odrážky, ## nadpis, **tučně**, odkazy).
(() => {
  const esc = (t) => t.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const inline = (s) => esc(s).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/https?:\/\/[^\s<]+[^\s<.,;:!?)]/g, (u) => '<a href="' + u + '" rel="noopener noreferrer">' + u + '</a>');
  const format = (text, notes) => {
    let html = ''; let par = []; let list = [];
    const flush = () => {
      if (par.length) html += '<p>' + par.map(inline).join('<br>') + '</p>';
      if (list.length) html += '<ul>' + list.map((l) => '<li>' + [].concat(l).map(inline).join('<br><span class="li-note">') + '</span>'.repeat([].concat(l).length - 1) + '</li>').join('') + '</ul>';
      par = []; list = [];
    };
    text.replace(/\r/g, '').trim().split('\n').forEach((raw) => {
      const line = raw.trim();
      if (line === '') flush();
      else if (line.startsWith('## ')) { flush(); html += '<h3>' + inline(line.slice(3)) + '</h3>'; }
      else if (line.startsWith('- ')) { if (par.length) flush(); list.push(line.slice(2)); }
      else if (notes && list.length) list[list.length - 1] = [].concat(list[list.length - 1], line);
      else { if (list.length) flush(); par.push(line); }
    });
    flush();
    return html;
  };
  document.querySelectorAll('[data-preview-for]').forEach((box) => {
    const form = box.closest('form');
    const field = form && form.querySelector('[name="' + box.dataset.previewFor + '"]');
    const out = box.querySelector('.prose');
    if (!field || !out) return;
    const update = () => { const v = field.value.trim(); box.hidden = v === ''; out.innerHTML = v ? format(v, box.hasAttribute('data-preview-notes')) : ''; };
    field.addEventListener('input', update);
    update();
  });
})();

// Čtení nahraných dokumentů po jednom: dokud nějaký čeká, stránka si o další řekne sama.
document.querySelectorAll('form[data-autoread]').forEach((f) => { cekani.odeslani(f.dataset.autoread); f.requestSubmit ? f.requestSubmit() : f.submit(); });

// Výběr, který rovnou odešle svůj formulář (filtr seznamu).
document.querySelectorAll('select[data-autosubmit]').forEach((s) => s.addEventListener('change', () => s.form.requestSubmit ? s.form.requestSubmit() : s.form.submit()));

// Přehled správy: výška sloupců grafu (styl z dat, ne vložený do stránky – CSP), popisek při najetí a filtr časové osy.
document.querySelectorAll('.dash-bar[data-h]').forEach((el) => { el.style.height = el.dataset.h + '%'; });
(() => {
  const cols = document.querySelectorAll('[data-tip]');
  if (!cols.length) return;
  const tip = document.createElement('div'); tip.className = 'dash-tip'; tip.setAttribute('role', 'tooltip'); tip.hidden = true; document.body.append(tip);
  const show = (el) => {
    tip.textContent = el.dataset.tip; tip.hidden = false;
    const r = el.getBoundingClientRect(), t = tip.getBoundingClientRect();
    tip.style.left = Math.max(8, Math.min(window.innerWidth - t.width - 8, r.left + r.width / 2 - t.width / 2)) + 'px';
    tip.style.top = (r.top + window.scrollY - t.height - 8) + 'px';
  };
  cols.forEach((el) => {
    el.addEventListener('mouseenter', () => show(el)); el.addEventListener('focus', () => show(el));
    el.addEventListener('mouseleave', () => { tip.hidden = true; }); el.addEventListener('blur', () => { tip.hidden = true; });
  });
})();
document.querySelectorAll('[data-only-staff]').forEach((cb) => cb.addEventListener('change', () => {
  document.querySelectorAll('.dash-timeline li:not(.is-staff)').forEach((li) => { li.hidden = cb.checked; });
}));

// Šablona textu (správcovská firma): vybraná šablona vyplní nadpis a text formuláře.
document.querySelectorAll('select[data-template-fill]').forEach((sel) => sel.addEventListener('change', () => {
  const o = sel.selectedOptions[0]; if (!o || !o.value) return;
  const form = sel.closest('form') || document;
  const t = form.querySelector(sel.dataset.titleTarget), b = form.querySelector(sel.dataset.bodyTarget);
  if (b && b.value.trim() !== '' && !confirm('Nahradit současný text šablonou?')) { sel.value = ''; return; }
  if (t && o.dataset.title) { t.value = o.dataset.title; t.dispatchEvent(new Event('input', { bubbles: true })); }
  if (b) { b.value = o.dataset.body; b.dispatchEvent(new Event('input', { bubbles: true })); }
}));

// ---------- Modul H: shromáždění online a hybridně (app/ext/hybrid_lib.php) ----------
// Formulář termínu: pole pro videohovor jen u hybridní a online formy; tlačítko vytvoří místnost Jitsi s náhodným názvem.
document.querySelectorAll('[data-hybrid-fields]').forEach((box) => {
  const remote = box.querySelector('[data-hybrid-remote]');
  const sync = () => { const v = (box.querySelector('input[name=hybrid_form]:checked') || {}).value || 'prezencni'; remote.hidden = v === 'prezencni'; };
  box.querySelectorAll('input[name=hybrid_form]').forEach((r) => r.addEventListener('change', sync));
  sync();
  box.querySelectorAll('[data-jitsi-room]').forEach((btn) => btn.addEventListener('click', () => {
    const input = box.querySelector('input[name=hybrid_video_url]');
    if (input.value.trim() !== '' && !confirm('Nahradit současný odkaz novou místností Jitsi?')) return;
    input.value = btn.dataset.jitsiRoom;
    input.focus();
  }));
});
// Připojení vlastníka: spolu s odesláním formuláře se otevře videohovor v nové kartě (jde o klik, prohlížeč okno nezablokuje).
document.querySelectorAll('form[data-hybrid-video]').forEach((form) => form.addEventListener('submit', () => {
  window.open(form.dataset.hybridVideo, '_blank', 'noopener');
}));
// Stránka vlastníka: každé 4 s se zeptá na stav; když předsedající pustí nebo uzavře návrh, stránka se obnoví.
document.querySelectorAll('[data-hybrid-poll]').forEach((page) => {
  let busy = false;
  document.addEventListener('submit', () => { busy = true; });
  window.setInterval(async () => {
    if (busy || document.hidden) return;
    try {
      const res = await fetch(page.dataset.hybridPoll, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const s = await res.json();
      if (s.sig && s.sig !== page.dataset.hybridSig) { busy = true; window.location.reload(); }
    } catch (e) { /* výpadek spojení – zkusí se znovu za chvíli */ }
  }, 4000);
});
// Prezence na místě: průběžně přepočítá přítomné (na místě i online) a výsledky otevřených návrhů.
document.querySelectorAll('[data-hybrid-admin-poll]').forEach((panel) => {
  const tick = panel.querySelector('[data-hybrid-tick]');
  window.setInterval(async () => {
    if (document.hidden) return;
    try {
      const res = await fetch(panel.dataset.hybridAdminPoll, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const s = await res.json();
      const box = document.querySelector('[data-presence-summary]');
      if (box) {
        ['percent', 'verdict', 'self', 'proxy', 'online', 'absent', 'missingDocs'].forEach((k) => { const el = box.querySelector('[data-p=' + k + ']'); if (el) el.textContent = s[k]; });
        const fill = box.querySelector('.meter-fill'); if (fill) fill.style.width = s.width + '%';
        box.classList.toggle('is-ok', s.quorate);
      }
      Object.entries(s.modes || {}).forEach(([id, mode]) => {
        const row = document.getElementById('j' + id);
        if (!row || row.dataset.mode === mode) return;
        row.dataset.mode = mode;
        row.classList.toggle('is-present', mode !== '');
        row.querySelectorAll('input[name=mode]').forEach((r) => { r.checked = r.value === mode; });
        const badge = row.querySelector('[data-online-badge]'); if (badge) badge.hidden = mode !== 'online';
        document.querySelectorAll('.vote-list li[data-unit="' + id + '"]').forEach((li) => { li.hidden = mode === ''; });
      });
      document.querySelectorAll('[data-none-present]').forEach((el) => { el.hidden = (s.self + s.proxy + s.online) > 0; });
      Object.entries(s.motions || {}).forEach(([id, m]) => {
        updateMotion(id, m);
        const el = document.querySelector('[data-motion="' + id + '"] [data-m=online]'); if (el) el.textContent = m.online || '';
      });
      // Ovládání hlasování online (odpočet, kdo ještě nehlasoval, žádosti o víc času): nahradí se, jen když se změnilo a výbor v něm zrovna nic nevybírá.
      const liveBox = document.querySelector('[data-hybrid-live]');
      if (liveBox && typeof s.livehtml === 'string' && liveBox.dataset.html !== s.livehtml && !liveBox.contains(document.activeElement)) {
        const strip = (h) => h.replace(/data-countdown="\d+"/g, '').replace(/>\d+ s</g, '><');
        if (!liveBox.dataset.html || strip(liveBox.dataset.html) !== strip(s.livehtml)) {
          liveBox.innerHTML = s.livehtml;
          if (window.svjInitCountdowns) window.svjInitCountdowns(liveBox);
        }
        liveBox.dataset.html = s.livehtml;
      }
      if (tick) tick.textContent = '(naposledy ' + new Date().toLocaleTimeString('cs-CZ') + ')';
    } catch (e) { if (tick) tick.textContent = '(spojení se nepodařilo – zkouším znovu)'; }
  }, 4000);
});
// Modul F – výhled fondu oprav: poloha a výška sloupců z data-b/data-h (styl z dat, ne vložený do stránky – CSP).
document.querySelectorAll('.modf-chart [data-b]').forEach((el) => { el.style.bottom = el.dataset.b + '%'; if (el.dataset.h !== undefined) el.style.height = el.dataset.h + '%'; });
// Inzerát: prohlížeč fotek přes celou obrazovku (předchozí / další, šipky, posun prstem, Esc). Bez skriptu vede odkaz na samotnou fotku.
document.querySelectorAll('.lst-gallery').forEach((gal) => {
  const links = [...gal.querySelectorAll('a.lst-photo')];
  if (!links.length || typeof HTMLDialogElement !== 'function') return;
  const dlg = document.createElement('dialog');
  dlg.className = 'lst-viewer';
  dlg.setAttribute('aria-label', 'Prohlížeč fotek');
  dlg.innerHTML = '<figure><img alt=""><figcaption></figcaption></figure>'
    + '<button type="button" class="lst-v-btn lst-v-prev" aria-label="Předchozí fotka">‹</button>'
    + '<button type="button" class="lst-v-btn lst-v-next" aria-label="Další fotka">›</button>'
    + '<button type="button" class="lst-v-btn lst-v-close" aria-label="Zavřít">×</button><span class="lst-v-count" aria-live="polite"></span>';
  document.body.append(dlg);
  const img = dlg.querySelector('img'), cap = dlg.querySelector('figcaption'), count = dlg.querySelector('.lst-v-count');
  let i = 0;
  const show = (n) => {
    i = (n + links.length) % links.length;
    const a = links[i], src = a.querySelector('img');
    img.src = a.href; img.alt = src ? src.alt : '';
    const c = a.querySelector('.lst-caption'); cap.textContent = c ? c.textContent : ''; cap.hidden = !c;
    count.textContent = (i + 1) + ' / ' + links.length;
  };
  links.forEach((a, n) => a.addEventListener('click', (e) => { e.preventDefault(); show(n); dlg.showModal(); }));
  dlg.querySelector('.lst-v-prev').addEventListener('click', () => show(i - 1));
  dlg.querySelector('.lst-v-next').addEventListener('click', () => show(i + 1));
  dlg.querySelector('.lst-v-close').addEventListener('click', () => dlg.close());
  dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });   // klik vedle fotky zavře
  dlg.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') show(i - 1); if (e.key === 'ArrowRight') show(i + 1); });
  let x0 = null;
  dlg.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
  dlg.addEventListener('touchend', (e) => { if (x0 === null) return; const dx = e.changedTouches[0].clientX - x0; if (Math.abs(dx) > 40) show(i + (dx < 0 ? 1 : -1)); x0 = null; });
  if (links.length < 2) dlg.querySelectorAll('.lst-v-prev, .lst-v-next').forEach((b) => { b.hidden = true; });
});

// Konzole → Nastavení služby a Ceník a edice: části v záložkách na stránce (bez JS se ukáže vše pod sebou). Každá část
// je vlastní formulář s tlačítkem Uložit (app/console_settings_lib.php). Staré odkazy na ceny (#ceny…) vedou na Ceník a edice.
document.addEventListener('DOMContentLoaded', () => {
  const tabs = document.querySelector('[data-set-tabs]');
  if (!tabs) return;
  let moved = {};
  try { moved = JSON.parse(tabs.dataset.setMoved || '{}'); } catch (e) { moved = {}; }
  const hashId = () => decodeURIComponent(location.hash.slice(1));
  if (moved[hashId()]) { location.replace(moved[hashId()]); return; }
  const parts = [...document.querySelectorAll('.set-part')];
  const groups = [...tabs.querySelectorAll('[data-set-tab]')].map((a) => a.dataset.setTab);
  const crumbs = [...document.querySelectorAll('[data-set-crumb]')];
  const pick = document.querySelector('[data-set-pick] strong'), rows = [...document.querySelectorAll('[data-set-go]')];   // telefon: řádek s výběrem části
  const store = 'set-tab:' + location.pathname;
  const groupOf = (id) => {
    if (groups.includes(id)) return id;
    const el = id && document.getElementById(id);
    const part = el && el.closest('.set-part');
    return part ? part.dataset.group : null;
  };
  const show = (g, scrollTo) => {
    parts.forEach((p) => { p.hidden = p.dataset.group !== g; });
    let label = '';
    tabs.querySelectorAll('[data-set-tab]').forEach((a) => {
      if (a.dataset.setTab === g) { a.setAttribute('aria-current', 'page'); label = a.textContent.trim(); } else a.removeAttribute('aria-current');
    });
    if (pick) pick.textContent = label;
    rows.forEach((a) => { if (a.dataset.setGo === g) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
    crumbs.forEach((c) => { c.hidden = !label; if (c.hasAttribute('aria-current')) c.textContent = label; });
    try { sessionStorage.setItem(store, g); } catch (e) { /* bez úložiště */ }
    const target = scrollTo && document.getElementById(scrollTo);
    if (target && !groups.includes(scrollTo)) target.scrollIntoView({ block: 'start' });
  };
  const fromHash = () => {
    const id = hashId();
    if (moved[id]) { location.replace(moved[id]); return true; }
    const g = groupOf(id);
    if (g) { show(g, id); return true; }
    const el = id && document.getElementById(id);   // např. #spusteni: seznam mimo záložky – rozbalit a ukázat
    if (el && el.tagName === 'DETAILS') { el.open = true; el.scrollIntoView({ block: 'start' }); }
    return false;
  };
  tabs.addEventListener('click', (e) => {
    const a = e.target.closest('[data-set-tab]');
    if (!a) return;
    e.preventDefault();
    show(a.dataset.setTab);
    history.replaceState(null, '', '#' + a.dataset.setTab);
  });
  // Výběr v nabídce na telefonu dělá totéž co klepnutí na záložku (i ukončí hledání v nastavení).
  rows.forEach((a) => a.addEventListener('click', (e) => {
    e.preventDefault();
    const s = a.closest('.app-sheet'); if (s.hidePopover) s.hidePopover(); else s.classList.remove('is-open');
    tabs.querySelector(`[data-set-tab="${a.dataset.setGo}"]`).click();
  }));
  window.addEventListener('hashchange', fromHash);
  let saved = null;
  try { saved = sessionStorage.getItem(store); } catch (e) { /* bez úložiště */ }
  const open = tabs.dataset.setOpen;   // po chybě při ukládání: část, kterou provozovatel ukládal
  if (open && groupOf(open)) show(groupOf(open), open);
  else if (!fromHash()) show(groups.includes(saved) ? saved : groups[0]);
});

// Hlášení po uložení s návratem na oddíl (#kotva) – úspěch i chyba – patří tam, kde uživatel klikal: přesune se
// do oddílu a nahoře nezůstane, ať stránka neskáče nahoru a dolů (11/2026; dřív jen chyba a jako kopie).
document.addEventListener('DOMContentLoaded', () => {
  const msg = document.querySelector('main [data-flash]');
  const id = decodeURIComponent(location.hash.slice(1));
  const target = id && document.getElementById(id);
  if (!msg || !target || target.contains(msg)) return;
  const wrap = msg.parentElement && msg.parentElement.classList.contains('wrap') && msg.parentElement.children.length === 1 ? msg.parentElement : null;
  if (msg.classList.contains('flash-error')) msg.setAttribute('role', 'alert');
  msg.classList.add('flash-here');
  const host = target.matches('form, section, fieldset, .card') ? target : target.closest('form, section, .card') || target;
  const first = host.querySelector('legend, h2, h3');
  if (first && first.parentElement === host) first.after(msg); else host.prepend(msg);
  if (wrap) wrap.remove();
  // Až po vlastním skoku prohlížeče na kotvu – jinak by ho přebil.
  const show = () => msg.scrollIntoView({ block: 'center', behavior: 'instant' });
  show();
  if (document.readyState === 'complete') setTimeout(show, 30); else window.addEventListener('load', () => setTimeout(show, 30), { once: true });
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(show);
});

// Hlídání insolvencí: po výběru jednotky nabídne její vlastníky a uživatele; klepnutí doplní jméno, „Jiná osoba“ otevře ruční vyplnění.
document.querySelectorAll('[data-person-form]').forEach((form) => {
  let people = {};
  try { people = JSON.parse(form.dataset.people || '{}'); } catch (e) { people = {}; }
  const unit = form.querySelector('[data-person-unit]');
  const pick = form.querySelector('[data-person-pick]');
  const list = form.querySelector('[data-person-list]');
  const manual = form.querySelector('[data-person-manual]');
  const sur = form.querySelector('[name=surname]');
  const first = form.querySelector('[name=first_name]');
  if (!unit || !pick || !list || !manual || !sur || !first) return;
  const choose = (btn, p) => {
    list.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'));
    if (p) { sur.value = p.surname; first.value = p.first; manual.hidden = true; } else { sur.value = ''; first.value = ''; manual.hidden = false; sur.focus(); }
  };
  const render = () => {
    const ps = people[unit.value] || [];
    list.textContent = '';
    pick.hidden = ps.length === 0;
    manual.hidden = false;
    if (!ps.length) return;
    ps.forEach((p) => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'asst-chip'; b.setAttribute('aria-pressed', 'false');
      b.textContent = (p.surname + ' ' + p.first).trim();
      b.addEventListener('click', () => choose(b, p));
      list.appendChild(b);
    });
    const other = document.createElement('button');
    other.type = 'button'; other.className = 'asst-chip'; other.setAttribute('aria-pressed', 'false'); other.textContent = 'Jiná osoba…';
    other.addEventListener('click', () => choose(other, null));
    list.appendChild(other);
    if (ps.length === 1) { choose(list.querySelector('button'), ps[0]); } else { manual.hidden = true; }
  };
  unit.addEventListener('change', render);
  render();
});

/* Blok A: výběr příjemců hromadné zprávy – počet podle zvolené části domu a potvrzení před odesláním */
document.querySelectorAll('[data-rcpt-pick]').forEach((box) => {
  let counts = {};
  try { counts = JSON.parse(box.dataset.counts || '{}'); } catch (err) { counts = {}; }
  const who = box.querySelector('[data-rcpt-who]');
  const where = box.querySelector('[data-rcpt-where]');
  const out = box.querySelector('[data-rcpt-count]');
  const text = (sel) => (sel && sel.options ? sel.options[sel.selectedIndex].text : '');
  const update = () => {
    const w = who ? who.value : 'owners';
    if (where) where.disabled = w === 'committee';
    const place = where && !where.disabled ? where.value : '';
    const n = counts[w + '|' + place] ?? 0;
    if (out) out.textContent = n + (n === 1 ? ' příjemci' : ' příjemcům');
    box.dataset.summary = (text(who) || 'Vlastníci') + (place ? ' – ' + text(where) : '') + ' (' + n + ')';
  };
  if (who) who.addEventListener('change', update);
  if (where) where.addEventListener('change', update);
  update();
});
document.addEventListener('submit', (e) => {
  if (!e.submitter || !e.submitter.hasAttribute('data-rcpt-confirm')) return;
  const box = e.target.querySelector('[data-rcpt-pick]');
  if (box && !window.confirm('Opravdu odeslat zprávu? Příjemci: ' + (box.dataset.summary || '') + '. Odeslání nelze vzít zpět.')) e.preventDefault();
});

// Skupiny příjemců: rychlý výběr jednotek podle druhu (byty, garáže…) nebo vchodu – přidá je k zaškrtnutým; „Zrušit výběr“ vše odškrtne.
document.querySelectorAll('[data-rcpt-units]').forEach((box) => {
  box.querySelectorAll('[data-rcpt-select]').forEach((btn) => btn.addEventListener('click', () => {
    const [type, value] = btn.dataset.rcptSelect.split(/:(.*)/s);
    box.querySelectorAll('input[name="units[]"]').forEach((cb) => {
      if (type === 'none') cb.checked = false;
      else if ((type === 'kind' && cb.dataset.kind === value) || (type === 'entrance' && cb.dataset.entrance === value)) cb.checked = true;
    });
    const name = box.closest('form')?.querySelector('[name=name]');
    if (name && !name.value && type === 'kind') name.value = btn.textContent.trim();
  }));
});

/* AI blok H: rozpoznání havárie už během psaní hlášení závady (bez AI). Vzory a pravidla jsou stejné jako na serveru
   (app/ext/havarie_lib.php havarie_detect) – přicházejí v data-havarie. Ukáže upozornění s havarijními čísly a pokyny. */
document.querySelectorAll('form[data-havarie]').forEach((form) => {
  let rules;
  try { rules = JSON.parse(form.dataset.havarie); } catch (err) { return; }
  const box = form.querySelector('[data-havarie-box]');
  if (!box || !rules.kinds) return;
  const neg = new RegExp(rules.neg);
  const stale = new RegExp(rules.stale);
  const staleBut = new RegExp(rules.staleBut);
  const kinds = Object.entries(rules.kinds).map(([k, ps]) => [k, ps.map((p) => new RegExp(p, 'g'))]);
  const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[ \t ]+/g, ' ');
  const detect = (text) => {
    const found = new Set();
    norm(text).split(/[.!?;\n]+/).forEach((raw) => {
      const s = raw.trim();
      if (s === '' || (stale.test(s) && !staleBut.test(s))) return;
      kinds.forEach(([k, ps]) => {
        if (found.has(k)) return;
        ps.some((re) => [...s.matchAll(re)].some((m) => {
          const before = s.slice(0, m.index).trim().split(/\s+/).slice(-3).join(' ');
          if (neg.test(before + ' ' + m[0])) return false;
          found.add(k);
          return true;
        }));
      });
    });
    return Object.keys(rules.kinds).filter((k) => found.has(k));
  };
  form.havarieDetect = detect;
  const fields = ['subject', 'body'].map((n) => form.querySelector('[name=' + n + ']')).filter(Boolean);
  let timer = null;
  const update = () => {
    const found = detect(fields.map((f) => f.value).join('.\n'));
    box.hidden = found.length === 0;
    box.querySelectorAll('[data-havarie-kind]').forEach((li) => { li.hidden = !found.includes(li.dataset.havarieKind); });
  };
  fields.forEach((f) => f.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(update, 250); }));
  update();
});
/* AI blok H: „Navrhnout úkoly ze zápisu“ u zápisu ze shromáždění – zápis se neukládá, proto se text ze stránky
   (průběh jednání a poznámky) přiloží k formuláři až při odeslání. */
document.querySelectorAll('form[data-zu-minutes]').forEach((form) => form.addEventListener('submit', () => {
  const parts = [];
  const notes = document.querySelector('.minutes-ai textarea[name=notes]');
  const body = document.getElementById('minutes-body');
  if (body) parts.push(body.innerText.trim());
  if (notes && notes.value.trim() !== '') parts.push(notes.value.trim());
  form.querySelector('input[name=text]').value = parts.join('\n\n');
}));

// Dokumenty: hromadná změna viditelnosti – vybrat vše, počet vybraných, tlačítka až po výběru.
document.querySelectorAll('[data-bulk]').forEach((form) => {
  // Jen řádky, které jsou vidět (po hledání nebo filtru v tabulce se skryté nevybírají).
  const boxes = () => [...document.querySelectorAll('input[type=checkbox][form="' + form.id + '"]')].filter((b) => !b.closest('tr[hidden]'));
  const all = form.querySelector('[data-bulk-all]');
  const count = form.querySelector('[data-bulk-count]');
  const buttons = form.querySelectorAll('button[type=submit]');
  const update = () => {
    const n = boxes().filter((b) => b.checked).length;
    count.textContent = n ? 'Vybráno: ' + n : 'Nic není vybráno';
    buttons.forEach((b) => { b.disabled = n === 0; });
    if (all) { all.checked = n > 0 && n === boxes().length; all.indeterminate = n > 0 && n < boxes().length; }
  };
  if (all) all.addEventListener('change', () => { boxes().forEach((b) => { b.checked = all.checked; }); update(); });
  boxes().forEach((b) => b.addEventListener('change', update));
  document.addEventListener('table-filtered', () => {
    document.querySelectorAll('tr[hidden] input[type=checkbox][form="' + form.id + '"]').forEach((b) => { b.checked = false; });
    update();
  });
  update();
});

// Tabulky se záhlavím: hledání, filtr podle sloupců s několika hodnotami a řazení kliknutím na záhlaví (12/2026).
// Platí pro table.table s aspoň 6 řádky (data-no-filters = bez filtrů podle sloupců); tabulka s atributem data-no-tools, tisková tabulka (.print-table, .print-doc), ceníková tabulka a web služby (data-site="sluzba") nástroje nedostanou.
(() => {
  const L = { cs: ['Hledat v tabulce', 'Vše', 'Nalezeno %n z %m', 'Seřadit', 'Zobrazit vše', 'Stránka'], sk: ['Hľadať v tabuľke', 'Všetko', 'Nájdené %n z %m', 'Zoradiť', 'Zobraziť všetko', 'Strana'],
    en: ['Search the table', 'All', 'Showing %n of %m', 'Sort', 'Show all', 'Page'], uk: ['Пошук у таблиці', 'Усе', 'Знайдено %n з %m', 'Сортувати', 'Показати все', 'Сторінка'], vi: ['Tìm trong bảng', 'Tất cả', 'Tìm thấy %n / %m', 'Sắp xếp', 'Hiện tất cả', 'Trang'] };
  const PAGE = 25;
  const t = L[(document.documentElement.lang || 'cs').slice(0, 2)] || L.cs;
  const norm = (s) => s.toLocaleLowerCase('cs').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ').trim();
  const cellText = (td) => (td ? (td.dataset.sort || td.innerText) : '').replace(/\s+/g, ' ').trim();
  const key = (s) => {
    const d = s.match(/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/);
    if (d) return [0, Number(d[3]) * 10000 + Number(d[2]) * 100 + Number(d[1])];
    const n = s.replace(/\s| /g, '').replace(/(Kč|%|m²|m³|kWh)$/i, '').replace(',', '.');
    if (/^-?\d+(\.\d+)?$/.test(n)) return [0, Number(n)];
    return [1, s];
  };
  document.querySelectorAll('table.table').forEach((table, ti) => {
    const head = table.tHead && table.tHead.rows[0];
    const body = table.tBodies[0];
    // Ne na prezentačním webu služby (ceník, landing) a ne u ceníkových tabulek – tam hledání nedává smysl.
    // Ani u tiskových dokumentů: stránkování po 25 řádcích by zbytek řádků z tisku vynechalo.
    if (!head || !body || table.hasAttribute('data-no-tools') || table.closest('[data-no-tools], .print-doc') || table.matches('.price-table, .limits-table, .print-table')
      || document.documentElement.dataset.site === 'sluzba') return;
    const rows = [...body.rows].filter((r) => r.cells.length === head.cells.length);
    if (rows.length < 6) return;
    const cols = [...head.cells].map((th, i) => ({ th, i, label: th.textContent.replace(/\s+/g, ' ').trim(), values: [...new Set(rows.map((r) => cellText(r.cells[i])).filter(Boolean))] }));
    const bar = document.createElement('div');
    bar.className = 'table-tools';
    const search = document.createElement('input');
    search.type = 'search'; search.placeholder = t[0]; search.setAttribute('aria-label', t[0]);
    bar.appendChild(search);
    const filters = [];
    // Sloupec, který už filtrují odkazy nahoře na stránce (např. kategorie dokumentů), druhý filtr nedostane.
    const chipTexts = new Set([...document.querySelectorAll('nav.chips a, .chips a')].map((a) => a.textContent.replace(/\s+/g, ' ').trim()));
    // data-no-filters: stránka má vlastní filtr nad tabulkou (např. Faktury a výdaje) – zůstane jen hledání, řazení a stránkování.
    if (!table.hasAttribute('data-no-filters')) cols.forEach((c) => {
      if (!c.label || c.values.length < 2 || c.values.length > 12 || c.values.length >= rows.length || c.values.some((v) => v.length > 40)) return;
      if (c.values.filter((v) => chipTexts.has(v)).length >= 2) return;
      const sel = document.createElement('select');
      sel.setAttribute('aria-label', c.label);
      const all = document.createElement('option'); all.value = ''; all.textContent = c.label + ': ' + t[1]; sel.appendChild(all);
      c.values.sort((a, b) => a.localeCompare(b, 'cs')).forEach((v) => { const o = document.createElement('option'); o.value = v; o.textContent = v; sel.appendChild(o); });
      bar.appendChild(sel);
      filters.push([c.i, sel]);
    });
    const count = document.createElement('span');
    count.className = 'table-tools-count muted';
    bar.appendChild(count);
    table.before(bar);
    // Stránkování: po PAGE řádcích; počítá se z řádků, které prošly hledáním a filtrem.
    const pager = document.createElement('nav');
    pager.className = 'table-pager';
    pager.setAttribute('aria-label', t[5]);
    table.after(pager);
    let page = 0;
    let showAll = false;
    const apply = (resetPage = true) => {
      if (resetPage === true) page = 0;
      const q = norm(search.value);
      const match = rows.filter((r) => (!q || norm(r.innerText).includes(q)) && filters.every(([i, sel]) => !sel.value || cellText(r.cells[i]) === sel.value));
      const pages = showAll ? 1 : Math.max(1, Math.ceil(match.length / PAGE));
      page = Math.min(page, pages - 1);
      const set = new Set(showAll ? match : match.slice(page * PAGE, page * PAGE + PAGE));
      rows.forEach((r) => { r.hidden = !set.has(r); });
      count.textContent = q || filters.some(([, s]) => s.value) ? t[2].replace('%n', match.length).replace('%m', rows.length) : '';
      pager.innerHTML = '';
      if (pages > 1) {
        const btn = (label, p, current) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-small' + (current ? '' : ' btn-ghost'); b.textContent = label;
          if (current) b.setAttribute('aria-current', 'page'); b.addEventListener('click', () => { page = p; apply(false); table.scrollIntoView({ block: 'start', behavior: 'smooth' }); }); pager.appendChild(b); };
        if (page > 0) btn('‹', page - 1, false);
        for (let p = 0; p < pages; p++) { if (pages <= 9 || p === 0 || p === pages - 1 || Math.abs(p - page) <= 2) btn(String(p + 1), p, p === page); else if (Math.abs(p - page) === 3) { const s = document.createElement('span'); s.textContent = '…'; pager.appendChild(s); } }
        if (page < pages - 1) btn('›', page + 1, false);
        const all = document.createElement('button'); all.type = 'button'; all.className = 'link'; all.textContent = t[4]; all.addEventListener('click', () => { showAll = true; apply(false); }); pager.appendChild(all);
      }
      document.dispatchEvent(new CustomEvent('table-filtered', { detail: table }));
    };
    search.addEventListener('input', () => apply());
    filters.forEach(([, sel]) => sel.addEventListener('change', () => apply()));
    cols.forEach((c) => {
      if (!c.label || c.values.length < 2) return;
      const btn = document.createElement('button');
      btn.type = 'button'; btn.className = 'th-sort'; btn.title = t[3];
      btn.innerHTML = c.th.innerHTML + '<span class="th-arrow" aria-hidden="true"></span>';
      c.th.innerHTML = ''; c.th.appendChild(btn);
      btn.addEventListener('click', () => {
        const dir = c.th.getAttribute('aria-sort') === 'ascending' ? -1 : 1;
        head.querySelectorAll('th[aria-sort]').forEach((th) => th.removeAttribute('aria-sort'));
        c.th.setAttribute('aria-sort', dir === 1 ? 'ascending' : 'descending');
        rows.sort((a, b) => {
          const ta = cellText(a.cells[c.i]); const tb = cellText(b.cells[c.i]);
          if (!ta !== !tb) return ta ? -1 : 1;   // prázdná hodnota (např. bez data) vždy na konec, v obou směrech
          const [ka, va] = key(ta); const [kb, vb] = key(tb);
          if (ka !== kb) return (ka - kb) * dir;
          return (ka === 0 ? va - vb : String(va).localeCompare(String(vb), 'cs')) * dir;
        }).forEach((r) => body.appendChild(r));
        apply();
      });
    });
    apply();
  });
})();

// Odpočet hlasování online (shromáždění): [data-countdown] = zbývající sekundy; po vypršení stránka vlastníka sama ukáže konec (dotaz na stav).
const initCountdowns = (root) => root.querySelectorAll('[data-countdown]').forEach((el) => {
  const end = Date.now() + Number(el.dataset.countdown) * 1000;
  const tick = () => {
    const s = Math.max(0, Math.round((end - Date.now()) / 1000));
    el.textContent = s > 0 ? (s >= 60 ? Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0') + ' min' : s + ' s') : 'čas vypršel';
    el.closest('.hybrid-countdown, .tag')?.classList.toggle('is-ending', s > 0 && s <= 10);
    if (s > 0 && el.isConnected) window.setTimeout(tick, 250);
  };
  tick();
});
initCountdowns(document);
window.svjInitCountdowns = initCountdowns;


// Katalog funkcí (/funkce): filtr podle toho, pro koho funkce je.
document.querySelectorAll('[data-cat-for]').forEach(function (b) {
  b.addEventListener('click', function () {
    var f = b.getAttribute('data-cat-for');
    document.querySelectorAll('[data-cat-for]').forEach(function (x) { var on = x === b; x.setAttribute('aria-pressed', on ? 'true' : 'false'); x.classList.toggle('btn-ghost', !on); });
    document.querySelectorAll('.cat-card').forEach(function (c) { c.hidden = f !== '' && (' ' + c.getAttribute('data-for') + ' ').indexOf(' ' + f + ' ') < 0; });
    document.querySelectorAll('.cat-grid').forEach(function (g) { var h = g.previousElementSibling; if (h) { h.hidden = !g.querySelector('.cat-card:not([hidden])'); } });
  });
});

// Převod ze starého webu: vyplněná adresa starého webu se dosadí do zadání pro asistenta (text i kopírovací tlačítka).
document.querySelectorAll('[data-old-web]').forEach((input) => {
  const phrase = input.dataset.oldWebPhrase || '';
  const apply = () => {
    let url = input.value.trim();
    if (url !== '' && !/^https?:\/\//i.test(url)) { url = 'https://' + url; }
    const repl = url === '' ? phrase : 'našeho starého webu ' + url;
    document.querySelectorAll('[data-old-web-tpl]').forEach((el) => {
      const text = el.dataset.oldWebTpl.split(phrase).join(repl);
      if (el.tagName === 'TEXTAREA') { el.value = text; } else { el.dataset.copy = text; }
    });
  };
  input.addEventListener('input', apply);
  apply();
});

// Spuštění webu: návrat z kroku (?z=…#krok-…) – sjet na krok, ze kterého správce přichází.
document.addEventListener('DOMContentLoaded', () => {
  const id = decodeURIComponent(location.hash.slice(1));
  const target = id.startsWith('krok-') && document.querySelector('.st-page #' + CSS.escape(id));
  if (!target) return;
  const d = target.closest('details'); if (d) d.open = true;
  target.scrollIntoView({ block: 'center' });
  target.classList.add('st-focus');
});

// Vzhled webu v patičce (přepínače: tmavý režim, podle zařízení, Vánoce, světýlka, sníh). Přepíná se na místě, bez načtení
// stránky; bez skriptu nebo při chybě fungují přepínače jako odkazy.
const themeDark = () => { const t = document.documentElement.getAttribute('data-theme'); return t ? t === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches; };
const themeSync = () => document.querySelectorAll('[data-tset]').forEach((r) => {
  const k = r.dataset.tset;
  if (k === 'dark') r.setAttribute('aria-checked', themeDark());
  if (k === 'auto') r.setAttribute('aria-checked', !document.documentElement.hasAttribute('data-theme'));
  r.href = r.getAttribute('aria-checked') !== 'true' ? r.dataset.on : (k === 'auto' ? r.dataset.off.replace(/svetly$/, themeDark() ? 'tmavy' : 'svetly') : r.dataset.off);
});
themeSync();
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', themeSync);
document.addEventListener('keydown', (ev) => {
  const open = document.querySelector('[data-theme-menu][open]');
  if (ev.key === ' ' && ev.target.matches && ev.target.matches('[data-tset]')) { ev.preventDefault(); ev.target.click(); }
  if (ev.key === 'Escape' && open) { open.open = false; open.querySelector('summary').focus(); }
});
document.addEventListener('click', (ev) => document.querySelectorAll('[data-theme-menu][open]').forEach((d) => { if (ev.target.isConnected && !d.contains(ev.target)) d.open = false; }));
// Nový vzhled se odkryje v kruhu od místa klepnutí; kde to prohlížeč neumí nebo je omezený pohyb, přepne se hned.
const themeReveal = (el, apply) => {
  if (!document.startViewTransition || matchMedia('(prefers-reduced-motion: reduce)').matches) { apply(); return; }
  const root = document.documentElement, b = el.getBoundingClientRect(), x = b.left + b.width / 2, y = b.top + b.height / 2;
  root.classList.add('vzhled-kruh');
  const vt = document.startViewTransition(apply);
  vt.ready.then(() => root.animate({ clipPath: [`circle(0 at ${x}px ${y}px)`, `circle(${Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y))}px at ${x}px ${y}px)`] },
    { duration: 550, easing: 'cubic-bezier(.4,0,.2,1)', pseudoElement: '::view-transition-new(root)' })).catch(() => {});
  vt.finished.finally(() => root.classList.remove('vzhled-kruh'));
};
document.addEventListener('click', (ev) => {
  const a = ev.target.closest('[data-theme-menu] a');
  if (!a) return;
  if (a.dataset.look && window.fetch && !ev.metaKey && !ev.ctrlKey && !ev.shiftKey) {
    ev.preventDefault();
    themeReveal(a, () => {
      document.documentElement.setAttribute('data-look', a.dataset.look);
      document.querySelector('meta[name="theme-color"]')?.setAttribute('content', a.dataset.color);
      a.parentNode.querySelectorAll('a').forEach((x) => x.removeAttribute('aria-current'));
      a.setAttribute('aria-current', 'true');
    });
    fetch(a.href, { credentials: 'same-origin' }).catch(() => { location.href = a.href; });
    return;
  }
  // Volbu si server zapamatuje dotazem na pozadí; bez něj se odkaz otevře. Na iPadu stránka po načtení odskakovala k poli pro IČO.
  const mode = /\/vzhled\/(svetly|tmavy|system)$/.exec(a.getAttribute('href') || '');
  if (mode && window.fetch && !ev.metaKey && !ev.ctrlKey && !ev.shiftKey) {
    ev.preventDefault();
    const root = document.documentElement;
    const val = { svetly: 'light', tmavy: 'dark', system: '' }[mode[1]];
    const was = themeDark(), href = a.href;   // adresa se bere před přepnutím: themeSync() ji pak otočí na opačnou volbu
    const apply = () => { if (val) root.setAttribute('data-theme', val); else root.removeAttribute('data-theme'); themeSync(); };
    const will = val ? val === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
    if (was !== will) themeReveal(a.querySelector('.tset-sw') || a, apply); else apply();
    fetch(href, { credentials: 'same-origin' }).catch(() => { location.href = href; });
    return;
  }
  // Vánoce, sníh a světýlka: totéž bez načtení stránky. Server vrátí tuto stránku v novém stavu a z ní se převezmou jen
  // ozdoby a nabídka voleb – stránka zůstane tam, kde je. Když to nejde, odkaz se otevře jako dřív.
  if (window.fetch && window.DOMParser && !ev.metaKey && !ev.ctrlKey && !ev.shiftKey) {
    ev.preventDefault();
    if (a.dataset.tset) a.setAttribute('aria-checked', a.getAttribute('aria-checked') !== 'true');
    else { a.parentNode.querySelectorAll('a').forEach((x) => x.removeAttribute('aria-current')); a.setAttribute('aria-current', 'true'); }
    const deco = '.festive-lights, .festive-chain, .festive-snow';
    fetch(a.href, { credentials: 'same-origin' }).then((r) => (r.ok ? r.text() : Promise.reject(new Error('stav ' + r.status)))).then((html) => {
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const menu = doc.querySelector('[data-theme-menu] .theme-switches');
      if (!menu) throw new Error('bez nabídky vzhledu');
      const root = document.documentElement;
      if (doc.documentElement.hasAttribute('data-festive')) root.setAttribute('data-festive', '1'); else root.removeAttribute('data-festive');
      document.querySelectorAll(deco).forEach((x) => x.remove());
      [...doc.querySelectorAll(deco)].reverse().forEach((x) => document.body.insertBefore(document.importNode(x, true), document.body.firstChild));
      document.querySelectorAll('[data-theme-menu] .theme-switches').forEach((m) => {
        const f = document.activeElement && m.contains(document.activeElement) ? document.activeElement.dataset.tset || document.activeElement.getAttribute('href') : '';
        m.innerHTML = menu.innerHTML;
        if (f) [...m.querySelectorAll('a')].find((x) => x.dataset.tset === f || x.getAttribute('href') === f)?.focus({ preventScroll: true });
      });
      themeSync();
    }).catch(() => { location.href = a.href; });
    return;
  }
  try { sessionStorage.setItem('vzhled-scroll', JSON.stringify({ p: location.pathname, b: document.documentElement.scrollHeight - window.scrollY, t: Date.now(), o: 1 })); } catch (e) { /* bez úložiště */ }
});
(() => {
  let s = null;
  try { s = JSON.parse(sessionStorage.getItem('vzhled-scroll') || 'null'); sessionStorage.removeItem('vzhled-scroll'); } catch (e) { return; }
  if (!s || s.p !== location.pathname || Date.now() - s.t > 20000) return;
  if (s.o) document.querySelectorAll('[data-theme-menu]').forEach((d) => { d.open = true; });   // panel „Vzhled webu“ zůstane otevřený
  // Měří se od konce stránky: volby jsou v patičce a obrázky výš se mohou načíst později (stránka se prodlouží).
  const go = () => window.scrollTo({ top: document.documentElement.scrollHeight - s.b, behavior: 'instant' });   // bez plynulého posunu (web má scroll-behavior: smooth)
  go();
  window.addEventListener('load', () => { go(); setTimeout(go, 300); }, { once: true });
})();


// Rozepsaný text: když se formulář neodeslal (chyba, vypršení, odhlášení), server text vrátí (data-old-input) a skript ho
// doplní zpět do formuláře, který se odesílal na stejnou adresu.
(() => {
  const box = document.querySelector('[data-old-input]');
  if (!box) return;
  let d;
  try { d = JSON.parse(box.dataset.oldInput); } catch (e) { return; }
  const want = new URL(d.action, location.href).pathname;
  const forms = [...document.querySelectorAll('form')].filter((f) => (f.getAttribute('method') || '').toLowerCase() === 'post'
    && new URL(f.getAttribute('action') || location.href, location.href).pathname === want);
  const fill = (form) => {
    let n = 0;
    Object.entries(d.fields).forEach(([name, v]) => {
      const it = form.elements.namedItem(name);
      if (!it) return;
      const list = it instanceof RadioNodeList ? [...it] : [it];
      list.forEach((el) => {
        const type = (el.type || '').toLowerCase();
        if (['hidden', 'file', 'password', 'submit', 'button', 'reset'].includes(type) || el.disabled || el.readOnly) return;
        if (type === 'radio' || type === 'checkbox') {
          if (el.value === v && !el.checked) { el.checked = true; n++; }
          return;
        }
        if (el.tagName === 'SELECT') {
          if ([...el.options].some((o) => o.value === v) && el.value !== v) { el.value = v; n++; }
          return;
        }
        if (el.value !== v && (el.value === '' || el.value === el.defaultValue)) {
          el.value = v; n++;
          el.dispatchEvent(new Event('input', { bubbles: true }));
        }
      });
    });
    return n;
  };
  const form = forms.find((f) => fill(f) > 0);
  if (!form) return;
  for (let p = form.parentElement; p; p = p.parentElement) if (p.tagName === 'DETAILS') p.open = true;
  const note = document.createElement('p');
  note.className = 'flash flash-info form-restored';
  note.setAttribute('role', 'status');
  note.textContent = box.dataset.msg + (form.querySelector('input[type=file]') ? ' ' + box.dataset.msgFiles : '');
  form.prepend(note);
})();

// Odesílání formulářů: viditelné „Odesílám…“, druhé kliknutí se neodešle (dvě stejná hlášení závady), bez připojení
// se formulář vůbec neodešle a text zůstane na místě.
(() => {
  const b = document.body;
  const say = (form, msg) => {
    let p = form.querySelector(':scope > [data-form-note]');
    if (!p) { p = document.createElement('p'); p.className = 'flash flash-error'; p.setAttribute('role', 'alert'); p.dataset.formNote = ''; form.prepend(p); }
    p.textContent = msg;
    p.scrollIntoView({ block: 'nearest' });
  };
  const reset = (form) => {
    clearTimeout(form._busyT); clearTimeout(form._busyEnd);
    delete form.dataset.busy;
    form.classList.remove('is-busy');
    form.querySelectorAll('button[data-busy-label]').forEach((btn) => { btn.innerHTML = btn.dataset.busyLabel; delete btn.dataset.busyLabel; btn.removeAttribute('aria-busy'); });
  };
  document.addEventListener('submit', (e) => {
    const f = e.target;
    if (e.defaultPrevented || !(f instanceof HTMLFormElement) || (f.getAttribute('method') || '').toLowerCase() !== 'post' || f.target || f.hasAttribute('data-no-busy')
      || (e.submitter && e.submitter.getAttribute('formtarget'))) return;   // např. Náhled do nové záložky: stránka zůstává a formulář se musí dát odeslat dál
    if (navigator.onLine === false) { e.preventDefault(); say(f, b.dataset.offlineMsg); return; }
    if (f.dataset.busy) { e.preventDefault(); return; }
    f.dataset.busy = '1';
    const btn = e.submitter && e.submitter.tagName === 'BUTTON' ? e.submitter : f.querySelector('button[type=submit], button:not([type])');
    f._busyT = setTimeout(() => {   // rychlé odeslání nebliká, pomalé dá najevo, že se něco děje
      f.classList.add('is-busy');
      if (btn && !btn.dataset.busyLabel) { btn.dataset.busyLabel = btn.innerHTML; btn.textContent = b.dataset.sending || 'Odesílám…'; btn.prepend(cekani.znak()); btn.setAttribute('aria-busy', 'true'); }
    }, 400);
    cekani.odeslani(f.dataset.autoread);
    f._busyEnd = setTimeout(() => reset(f), 70000);   // svítí, dokud server neodpoví (hosting čekání utne po 64 s)
  });
  // Návrat tlačítkem Zpět, nebo stažený soubor (stránku neopustí): formulář se zase uvolní.
  ['pageshow', 'stazeno'].forEach((n) => window.addEventListener(n, (e) => { if (e.type === 'stazeno' || e.persisted) document.querySelectorAll('form[data-busy]').forEach(reset); }));
  if (document.querySelector('[data-offline-banner]')) return;   // shromáždění má vlastní pruh s frontou změn
  const bar = document.createElement('div');
  bar.className = 'net-bar'; bar.setAttribute('role', 'status'); bar.hidden = true;
  bar.textContent = b.dataset.offlineBar || 'Bez připojení k internetu.';
  b.append(bar);
  const upd = () => { bar.hidden = navigator.onLine !== false; };
  window.addEventListener('online', upd); window.addEventListener('offline', upd); upd();
})();

// Animace v dlaždicích úvodu (data-tile-anim): hraje ve smyčce, dokud je dlaždice vidět, mimo obrazovku se zastaví.
// Soubor se stahuje až při zobrazení. Video leží nad obrázkem posledního snímku a ukáže se (is-on) teprve když opravdu
// hraje – dokud se načítá nebo když ho prohlížeč nepřehraje, zůstane vidět obrázek. Kdo chce omezit pohyb, vidí jen obrázek.
(() => {
  const vids = document.querySelectorAll('video[data-tile-anim], video[data-lazy-video]');   // data-lazy-video = videa postupů níž na stránce (app/views/platform/_video.php)
  if (!vids.length || !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  // Video postupu má v HTML ovládání pro případ, že se samo nespustí (bez skriptu, omezený pohyb). Když ho pouštíme sami,
  // lišta přehrávání zmizí – stejně jako u videa o shromáždění (rozhodnutí provozovatele 23. 12. 2026).
  vids.forEach((v) => { if (v.hasAttribute('data-lazy-video')) v.controls = false; });
  vids.forEach((v) => {
    v.addEventListener('playing', () => v.classList.add('is-on'));
    v.addEventListener('error', () => v.classList.remove('is-on'), true);
  });
  const io = new IntersectionObserver((es) => es.forEach((e) => {
    const v = e.target;
    if (e.isIntersecting) { const p = v.play(); if (p && p.catch) p.catch(() => {}); } else if (!v.paused) v.pause();
  }), { threshold: 0.35 });
  vids.forEach((v) => io.observe(v));
})();

// Video na úvodní stránce služby: bez zvuku se přehrává samo (jen když návštěvník nechce omezit pohyb);
// tlačítko ho pustí od začátku se zvukem a s ovládáním.
(() => {
  const v = document.querySelector('video[data-promo-video][autoplay]');   // na stránce je nejvýš jedno samo se přehrávající video
  if (!v) return;
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { v.removeAttribute('autoplay'); v.pause(); v.controls = true; }
  const btn = document.querySelector('[data-promo-sound]');
  if (btn) btn.addEventListener('click', () => {
    v.loop = false; v.muted = false; v.controls = true; v.currentTime = 0;
    const p = v.play(); if (p && p.catch) p.catch(() => {});
    btn.hidden = true;
  });
})();

// Heslo: tlačítko Zobrazit / Skrýt u každého pole pro heslo (bez JavaScriptu zůstane obyčejné pole).
(() => {
  const say = document.body.dataset;
  const show = say.pwShow || 'Zobrazit heslo', hide = say.pwHide || 'Skrýt heslo';
  document.querySelectorAll('input[type="password"]:not([data-no-reveal])').forEach((input) => {
    if (input.closest('.pw-wrap')) return;
    const wrap = document.createElement('span');
    wrap.className = 'pw-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pw-toggle';
    btn.setAttribute('aria-pressed', 'false');
    btn.setAttribute('aria-label', show);
    btn.title = show;
    btn.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path class="pw-slash" d="M4 4l16 16"/></svg>';
    btn.addEventListener('click', () => {
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      btn.setAttribute('aria-pressed', String(visible));
      btn.setAttribute('aria-label', visible ? hide : show);
      btn.title = visible ? hide : show;
      input.focus();
    });
    wrap.appendChild(btn);
    // Před odesláním formuláře heslo zase skrýt (prohlížeč ho pak neuloží do historie vyplněného textu).
    if (input.form) input.form.addEventListener('submit', () => { input.type = 'password'; });
  });
})();

// Dlouhé stránky: tenký ukazatel, kolik je přečteno, a tlačítko Nahoru (jen když je stránka aspoň na tři obrazovky).
(() => {
  if (document.body.classList.contains('bare')) return;
  const say = document.body.dataset;
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
  let bar = null, top = null, ticking = false;
  const update = () => {
    ticking = false;
    const doc = document.documentElement;
    const max = doc.scrollHeight - window.innerHeight;
    const long = doc.scrollHeight > window.innerHeight * 3;
    if (!long) { if (bar) bar.hidden = true; if (top) top.hidden = true; return; }
    if (!bar) {
      bar = document.createElement('div');
      bar.className = 'read-progress';
      bar.setAttribute('aria-hidden', 'true');
      document.body.appendChild(bar);
      top = document.createElement('button');
      top.type = 'button';
      top.className = 'to-top';
      top.setAttribute('aria-label', say.toTop || 'Nahoru');
      top.title = say.toTop || 'Nahoru';
      top.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg>';
      top.addEventListener('click', () => {
        // Fokus na začátek obsahu (čtečka i klávesnice pokračují odtud), teprve pak posun – fokus posun nepřeruší.
        const target = document.getElementById('obsah') || document.querySelector('main');
        if (target) { if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1'); target.focus({ preventScroll: true }); }
        window.scrollTo({ top: 0, behavior: reduce.matches ? 'auto' : 'smooth' });
      });
      document.body.appendChild(top);
    }
    bar.hidden = false;
    bar.style.transform = 'scaleX(' + Math.min(1, Math.max(0, window.scrollY / max)) + ')';
    top.hidden = window.scrollY < window.innerHeight * 1.5;
  };
  const queue = () => { if (!ticking) { ticking = true; requestAnimationFrame(update); } };
  window.addEventListener('scroll', queue, { passive: true });
  window.addEventListener('resize', queue);
  window.addEventListener('load', queue);
  queue();
})();

// Kalkulačka úspory na úvodní stránce služby (app/views/platform/_savings.php): stejný model jako server (app/ext/uspora_lib.php)
document.querySelectorAll('[data-savings]').forEach((box) => {
  let model;
  try { model = JSON.parse(box.dataset.savings); } catch (e) { return; }
  const units = box.querySelector('[data-savings-units]'), rate = box.querySelector('[data-savings-rate]');
  const r100 = (n) => Math.round(n / 100) * 100;
  const kc = (n) => r100(n).toLocaleString('cs-CZ').replace(/\s/g, ' ') + ' Kč';
  const calc = () => {
    const u = Math.max(2, Math.min(500, parseInt(units.value, 10) || 0)), r = Math.max(0, parseInt(rate.value, 10) || 0);
    const h = [0, 1, 2].map((i) => model.m.reduce((s, t) => s + t[i][0] + t[i][1] * u, 0));
    const money = h.map((x, i) => x * r + (i === 0 ? model.print * u : 0));
    ['paper', 'web', 'ai'].forEach((k, i) => {
      box.querySelector('[data-savings-h="' + k + '"]').textContent = Math.round(h[i]);
      box.querySelector('[data-savings-kc="' + k + '"]').textContent = kc(money[i]);
    });
    box.querySelector('[data-savings-diff]').textContent = Math.round(h[0]) - Math.round(h[2]);
    const dk = box.querySelector('[data-savings-diff-kc]');
    if (dk) { dk.textContent = kc(r100(money[0]) - r100(money[2])); }
  };
  units.addEventListener('input', calc);
  rate.addEventListener('input', calc);
});

// Vzory dokumentů (/vzory): co návštěvník vyplní vlevo, se hned propíše do dokumentu k tisku vpravo.
// Odešle se jen tlačítkem „Stáhnout ve Wordu“; server soubor složí a nic neuloží. Enter v poli nic neodesílá.
(() => {
  const root = document.querySelector('[data-vzor]');
  if (!root) return;
  const form = root.querySelector('form');
  const czDate = (v) => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v); return m ? `${+m[3]}. ${+m[2]}. ${m[1]}` : v; };
  const val = (n) => { const f = form.elements[n]; return f ? f.value.trim() : ''; };
  const fill = () => {
    root.querySelectorAll('[data-vz]').forEach((el) => {
      let v = val(el.dataset.vz);
      if (v && el.hasAttribute('data-vz-date')) v = czDate(v);
      if (v && el.hasAttribute('data-vz-cap')) v = v.charAt(0).toUpperCase() + v.slice(1);
      el.textContent = v || el.dataset.vzEmpty || '';
    });
    root.querySelectorAll('[data-vz-text]').forEach((el) => { el.textContent = val(el.dataset.vzText) || el.dataset.vzEmpty || ''; });
    root.querySelectorAll('[data-vz-list]').forEach((el) => {
      el.replaceChildren(...val(el.dataset.vzList).split('\n').map((l) => l.trim()).filter(Boolean).map((l) => { const li = document.createElement('li'); li.textContent = l; return li; }));
    });
    root.querySelectorAll('[data-vz-if]').forEach((el) => { el.hidden = !val(el.dataset.vzIf); });
    root.querySelectorAll('[data-vz-ifnot]').forEach((el) => { el.hidden = !!val(el.dataset.vzIfnot); });
    root.querySelectorAll('[data-vz-rows]').forEach((tb) => {
      const n = Math.max(1, Math.min(200, parseInt(val(tb.dataset.vzRows), 10) || 1));
      const tpl = tb.firstElementChild;
      while (tb.children.length < n) tb.append(tpl.cloneNode(true));
      while (tb.children.length > n) tb.lastElementChild.remove();
    });
  };
  form.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault(); });
  form.addEventListener('input', fill);
  fill();
})();

/* Velká čísla v dlaždicích přehledu (staré dlaždice i Stav domu v číslech) se zmenší, aby nepřetekla z dlaždice */
(() => {
  const fit = () => {
    document.querySelectorAll('.stat-num, .dsh-kpi-num').forEach((el) => {
      el.style.fontSize = '';
      let size = parseFloat(getComputedStyle(el).fontSize);
      while (el.scrollWidth > el.clientWidth + 1 && size > 12) { size -= 1; el.style.fontSize = size + 'px'; }
    });
  };
  const run = () => { try { fit(); } catch (_) { /* bez zmenšení zůstane původní velikost */ } };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(run);
  let t; window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(run, 150); });
})();

// Úvod na telefonu: tlačítko „Založit web zdarma“ přichycené dole – nenápadně (12/2026): jen pod úvodem, jen když
// na obrazovce není jiné tlačítko pro založení a jen při posunu nahoru (při čtení dolů nepřekáží).
(() => {
  const bar = document.querySelector('[data-sticky-cta]'), hero = document.querySelector('[data-hero-form]');
  if (!bar || !hero || !('IntersectionObserver' in window)) return;
  const watch = [hero, ...document.querySelectorAll('a[href*="/registrace"], [data-final-cta]')].filter((el) => !bar.contains(el));
  const seen = new Set();
  let lastY = window.scrollY, up = false, pastHero = false;
  const update = () => {
    const show = pastHero && up && seen.size === 0;
    bar.classList.toggle('is-shown', show);
    bar.setAttribute('aria-hidden', show ? 'false' : 'true');
    bar.querySelectorAll('a').forEach((a) => { a.tabIndex = show ? 0 : -1; });
  };
  const io = new IntersectionObserver((es) => {
    es.forEach((e) => {
      if (e.isIntersecting) seen.add(e.target); else seen.delete(e.target);
      if (e.target === hero) pastHero = !e.isIntersecting && e.boundingClientRect.top < 0;
    });
    update();
  });
  watch.forEach((el) => io.observe(el));
  window.addEventListener('scroll', () => {
    const y = window.scrollY;
    if (Math.abs(y - lastY) < 8) return;
    up = y < lastY; lastY = y; update();
  }, { passive: true });
  bar.hidden = false;
  update();
})();

// Odkaz s kotvou do sbaleného oddílu (např. Platby na jednotku → #upominky): oddíl se rozbalí, ať je cíl i hlášení po uložení vidět.
(() => {
  const openTarget = () => {
    const id = decodeURIComponent(location.hash.slice(1));
    const target = id && document.getElementById(id);
    if (!target || !target.closest('details:not([open])')) return;
    for (let d = target.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) d.open = true;
    target.scrollIntoView({ block: 'start' });
  };
  openTarget();   // skript je „defer“: stránka je načtená a ostatní obsluhy (hlášení po uložení) poběží až po rozbalení
  window.addEventListener('hashchange', openTarget);
})();

// Formulář uživatele – „Kdo to je“ (12/2026): podle volby se ukáže výběr bytu, nabídnou se funkce, které k ní patří,
// a shrnutí řekne, jaký přístup do administrace účet dostane. Bez skriptu formulář funguje také (rozhoduje server).
document.querySelectorAll('[data-who]').forEach((box) => {
  const form = box.closest('form');
  const owns = form.querySelector('[data-owns]');
  const units = form.querySelector('[data-who-units]');
  const pos = form.querySelector('[data-who-position]');
  const access = form.querySelector('[data-who-access]');
  const summary = box.querySelector('[data-who-summary] strong');
  const update = (changed) => {
    const r = box.querySelector('input[name=who]:checked');
    const who = r ? r.value : 'owner';
    const body = ['board', 'chair', 'kk', 'acct'].includes(who);
    form.querySelectorAll('[data-who-only]').forEach((el) => { el.hidden = !el.dataset.whoOnly.split(' ').includes(who); });
    if (owns && changed === owns && !owns.checked && units) units.querySelectorAll('input[name="units[]"]').forEach((c) => { c.checked = false; });
    if (units) units.hidden = who === 'admin' || (body && owns && !owns.checked);
    if (pos) {
      pos.querySelectorAll('option').forEach((o) => { const ok = o.dataset.for.split(' ').includes(who); o.hidden = !ok; o.disabled = !ok; });
      const def = [...pos.options].find((o) => o.dataset.default.split(' ').includes(who));
      if (def && (changed && changed.name === 'who' || (pos.selectedOptions[0] && pos.selectedOptions[0].disabled))) pos.value = def.value;
    }
    const more = box.querySelector('[data-who-more]');
    if (more) more.hidden = who === 'acct';
    if (summary && who === 'acct') {
      summary.textContent = summary.parentElement.dataset.acct;
    } else if (summary && access) {
      const role = who === 'admin' ? 'admin' : (access.value || (r ? r.dataset.access : 'resident'));
      const opt = access.querySelector('option[value="' + role + '"]');
      if (opt) summary.textContent = opt.textContent.toLowerCase();
    }
  };
  form.addEventListener('change', (e) => { if (e.target.name === 'who' || e.target === owns || e.target === access) update(e.target); });
  update(null);
});

// Smazat v řádku seznamu (row_delete(), 12/2026): rozbalené „…“ je nejvýš jedno; kliknutí jinam nebo Escape ho zavře.
(() => {
  const open = () => [...document.querySelectorAll('[data-row-more][open]')];
  document.addEventListener('toggle', (e) => {
    if (e.target.matches && e.target.matches('[data-row-more]') && e.target.open) open().forEach((d) => { if (d !== e.target) d.open = false; });
  }, true);
  document.addEventListener('click', (e) => open().forEach((d) => { if (!d.contains(e.target)) d.open = false; }));
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    open().forEach((d) => { d.open = false; if (d.contains(document.activeElement)) d.querySelector('summary').focus(); });
  });
})();

// Nahrát dokument (12/2026): po výběru souboru předvyplní Název z názvu souboru (bez přípony, _ a - jako mezery)
// a navrhne kategorii podle slov v názvu (DOC_CATEGORY_WORDS, stejně jako doc_title_from_filename() a doc_category_guess()).
// Co správce sám přepsal, se už nemění.
(() => {
  const file = document.querySelector('[data-doc-prefill]');
  if (!file) return;
  const form = file.closest('form');
  const title = form.querySelector('[data-doc-title]');
  const cat = form.querySelector('[data-doc-category]');
  let words = [];
  try { words = JSON.parse(file.dataset.docPrefill) || []; } catch (e) { words = []; }
  const norm = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  let autoTitle = '';
  let catTouched = false;
  if (cat) cat.addEventListener('change', () => { catTouched = true; });
  file.addEventListener('change', () => {
    const f = file.files && file.files[0];
    if (!f) return;
    const base = f.name.replace(/^.*[\\/]/, '').replace(/\.[A-Za-z0-9]{1,5}$/, '');
    const t = base.replace(/[_-]/g, ' ').replace(/\s+/g, ' ').trim();
    const nice = t ? t.charAt(0).toUpperCase() + t.slice(1) : '';
    if (title && (title.value.trim() === '' || title.value === autoTitle)) { title.value = nice; autoTitle = nice; }
    if (cat && !catTouched) {
      const n = ' ' + norm(nice) + ' ';
      const hit = words.find(([w]) => n.includes(w));
      if (hit && cat.querySelector('option[value="' + hit[1] + '"]')) cat.value = hit[1];
    }
  });
})();

// Novinky po měsících: odkaz z obsahu (nebo adresa s kotvou) rozbalí sbalený měsíc či den, na který míří.
(() => {
  if (!document.querySelector('details.novinky-month')) return;
  const openTarget = () => {
    const d = location.hash.length > 1 ? document.getElementById(decodeURIComponent(location.hash.slice(1))) : null;
    if (!d || !d.matches('details.novinky-day, details.novinky-month')) return;
    const month = d.closest('details.novinky-month');
    if (month && !month.open) month.open = true;
    d.scrollIntoView();
  };
  window.addEventListener('hashchange', openTarget);
  openTarget();
})();

// Pole ve schovaném panelu registrace, které prohlížeč při odeslání odmítne (adresa webu): panel se ukáže, ať je chyba vidět.
document.addEventListener('invalid', (e) => { const p = e.target.closest('.signup-panel'); if (p) p.classList.add('is-open'); }, true);

// Návštěvnost webu služby: stránku započítá až prohlížeč člověka – po sekundě zobrazení nebo při prvním doteku. Prohlížeč
// ovládaný programem (roboti, naši agenti) se nehlásí. Bez cookies, nic se neukládá (app/ext/navstevnost_lib.php).
// V ukázce (bez data-visit-page) stejně hlásí vstup a průchod průvodcem; co započítat, ví relace ukázky (app/ext/ukazka_lib.php).
(() => {
  const b = document.body.dataset;
  if (!b.visit || navigator.webdriver || !window.fetch) return;
  const events = ['pointerdown', 'keydown', 'touchstart'];
  let timer = 0, done = false;
  const send = () => {
    if (done) return; done = true; clearTimeout(timer);
    events.forEach((n) => removeEventListener(n, send, true));
    fetch(b.visit, { method: 'POST', credentials: b.visitPage ? 'omit' : 'same-origin', keepalive: true, body: new URLSearchParams({ p: b.visitPage || '', s: b.visitSign || '', _csrf: b.visitCsrf || '',
      r: document.referrer.split(/[?#]/)[0], u: new URLSearchParams(location.search).get('utm_source') || '' }) }).catch(() => {});
  };
  const wait = () => { clearTimeout(timer); if (!done && document.visibilityState === 'visible') timer = setTimeout(send, 1000); };
  events.forEach((n) => addEventListener(n, send, { capture: true, passive: true }));
  document.addEventListener('visibilitychange', wait);
  wait();
})();

// Průvodce ukázkou (app/ext/ukazka_lib.php): stránka se sama neposouvá; klepnuté tlačítko hned ukáže, že se další krok otevírá.
(() => {
  const bar = document.querySelector('.tour-bar');
  if (!bar) return;
  const free = () => bar.querySelectorAll('[aria-busy]').forEach((a) => a.removeAttribute('aria-busy'));
  bar.addEventListener('click', (e) => {
    const a = e.target.closest('a');
    if (!a || e.button > 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
    if (a.hasAttribute('aria-busy')) { e.preventDefault(); return; }
    a.setAttribute('aria-busy', 'true');
    setTimeout(free, 12000);
  });
  addEventListener('pageshow', free);
})();

// Podklad pro účetní a právníka (/pro-ucetni, /pro-pravnika, app/ext/ucetnidotaz_lib.php): každá odpověď se uloží hned, bez tlačítka.
document.querySelectorAll('form[data-udot]').forEach((form) => {
  const csrf = form.querySelector('[name=_csrf]');
  const state = form.querySelector('[data-udot-state]');
  const count = form.querySelector('[data-udot-count]');
  const timers = new Map();
  const failed = new Set();
  let queue = Promise.resolve();
  const values = (box) => { const r = box.querySelector('input[type=radio]:checked'); return { item: box.dataset.udotItem, answer: r ? r.value : '', note: box.querySelector('textarea').value }; };
  const send = (box) => fetch(form.action, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ _csrf: csrf.value, ...values(box) }), headers: { Accept: 'application/json' } })
    .then((r) => { if (!r.ok || r.redirected) throw new Error(String(r.status)); return r.json(); });
  const save = async (box) => {
    cekani.pis(state, 'Ukládám…');
    try {
      let d;
      try { d = await send(box); } catch (e) {   // stránka otevřená přes noc: nový formulářový token a ještě jednou
        const t = await (await fetch(form.dataset.udotCsrf, { credentials: 'same-origin', cache: 'no-store' })).json();
        csrf.value = t.token;
        d = await send(box);
      }
      failed.delete(box);
      count.textContent = 'Zodpovězeno ' + d.done + ' z ' + d.total;
    } catch (e) { failed.add(box); }
    state.textContent = failed.size ? 'Neuložilo se. Zkontrolujte připojení, zkusíme to s další odpovědí.' : 'Uloženo';
    state.classList.toggle('st-problem', failed.size > 0);
  };
  const plan = (box, ms) => { clearTimeout(timers.get(box)); timers.set(box, setTimeout(() => { timers.delete(box); [...new Set([box, ...failed])].forEach((b) => { queue = queue.then(() => save(b)); }); }, ms)); };
  form.addEventListener('change', (ev) => { const box = ev.target.closest('[data-udot-item]'); if (box) plan(box, 0); });
  form.addEventListener('input', (ev) => { const box = ev.target.closest('[data-udot-item]'); if (box && ev.target.tagName === 'TEXTAREA') plan(box, 1200); });
  window.addEventListener('beforeunload', (ev) => { if (timers.size || failed.size) ev.preventDefault(); });
  form.addEventListener('submit', () => { timers.forEach((t) => clearTimeout(t)); timers.clear(); failed.clear(); });
});

// Čtení souborů pomocí AI na webech spolků: posílá po jednom (hosting dlouhý požadavek utne) a výsledek jen doplní do formuláře, uloží ho člověk.
document.querySelectorAll('form[data-ai-files]').forEach((form) => {
  const target = document.querySelector(form.dataset.aiFiles), status = form.querySelector('.ai-status'), input = form.querySelector('input[type=file]'), btn = form.querySelector('button[type=submit]');
  if (!target || !status || !window.fetch) return;
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault(); ev.stopImmediatePropagation();
    const files = Array.from(input.files), max = +form.dataset.aiMax;
    if (files.length > max) { status.className = 'ai-status is-bad'; status.textContent = 'Najednou jde přečíst nejvýš ' + max + ' souborů. Zbytek nahrajte potom.'; return; }
    btn.disabled = true;
    const notes = []; let done = 0;
    for (let i = 0; i < files.length; i++) {
      status.className = 'ai-status'; status.textContent = 'AI čte soubor ' + (i + 1) + ' z ' + files.length + '. Nechte stránku otevřenou.'; status.prepend(cekani.znak());
      const body = new FormData(); body.append('_csrf', form.querySelector('[name=_csrf]').value); body.append('soubor[]', files[i], files[i].name);
      let d;
      try {
        const r = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
        try { d = await r.json(); } catch (e) { d = { error: r.status === 413 ? 'Soubor je moc velký.' : r.status === 403 || r.status === 419 ? 'Přihlášení vypršelo. Obnovte stránku.' : 'AI ho nestihla přečíst. Zkuste menší část.' }; }
      } catch (e) { d = { error: 'Spojení se přerušilo. Zkuste to znovu.' }; }
      if (d.error) { notes.push(files.length > 1 ? files[i].name + ': ' + d.error : d.error); continue; }
      if (d.text) { target.value = (target.value.trim() ? target.value.trim() + '\n' : '') + d.text; target.dispatchEvent(new Event('input', { bubbles: true })); done += d.count; }
      ['sv', 'el'].forEach((k) => Object.entries(d[k] || {}).forEach(([id, v]) => {
        const f = target.querySelector('[name="' + k + '[' + id + ']"]');
        if (!f) return;
        if (f.value.trim() && f.value.trim() !== v) { notes.push(files[i].name + ': stav ' + v + ', ale ' + f.getAttribute('aria-label') + ' už je vyplněný'); return; }
        f.value = v; f.dispatchEvent(new Event('input', { bubbles: true })); done++;
      }));
      Object.values(d.unknown || {}).forEach((x) => notes.push(x));
    }
    btn.disabled = false; if (done) input.value = '';
    status.className = 'ai-status' + (notes.length ? (done ? ' is-warn' : ' is-bad') : '');
    status.textContent = (done ? 'Doplněno do formuláře níže (' + done + '). Porovnejte to s předlohou a uložte. ' : '') + (notes.length ? (done ? 'Doplňte ručně: ' : '') + notes.join('; ') : '');
    if (done) target.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  }, true);
});
