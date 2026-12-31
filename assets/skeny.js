// Čtení naskenovaných dokumentů v prohlížeči člena výboru (app/ext/skeny_lib.php). Soubor se stáhne z webu domu, text rozpozná
// tesseract přímo v zařízení a na server se pošle jen text pro hledání. Knihovny (asi 8 MB) se stáhnou, až když je co číst.
(() => {
  'use strict';
  const box = document.querySelector('[data-scan]');
  if (!box || !window.fetch || !window.Worker || typeof WebAssembly !== 'object') return;
  const d = box.dataset, lib = JSON.parse(d.lib), only = d.scanOnly !== '0';
  const status = box.querySelector('[data-scan-status]'), bar = box.querySelector('progress');
  const start = box.querySelector('[data-scan-start]'), stop = box.querySelector('[data-scan-stop]');
  const SIDE = 2400;   // delší strana stránky v bodech, asi 200 DPI na A4
  let queue = [], running = false, stopped = false, worker = null, pdfjs = null, onPage = () => {};
  const say = (t, wait) => { if (wait && typeof cekani !== 'undefined') cekani.pis(status, t); else status.textContent = t; };
  const docs = (n) => n + ' ' + (n === 1 ? 'dokument' : n < 5 ? 'dokumenty' : 'dokumentů');

  const load = async () => {
    const r = await fetch(d.queue, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
    if (!r.ok) throw new Error('fronta');
    return (await r.json()).docs || [];
  };
  const script = (src) => new Promise((ok, fail) => { const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = () => fail(new Error('knihovna')); document.head.append(s); });
  const engine = async () => {
    if (worker) return worker;
    if (!window.Tesseract) await script(lib.tess);
    const abs = (u) => new URL(u, location.href).href;
    // Když se knihovna nestáhne, createWorker se nemusí ozvat vůbec – po 90 s to vzdáme (pomalé připojení telefonu ještě stihne).
    const limit = new Promise((_, fail) => { setTimeout(() => fail(new Error('knihovna')), 90000); });
    worker = await Promise.race([limit, window.Tesseract.createWorker('ces', 1, { workerPath: abs(lib.worker), corePath: abs(lib.core).replace(/\?.*$/, ''), langPath: abs(d.lang), workerBlobURL: false,
      logger: (m) => { if (m.status === 'recognizing text') onPage(m.progress); }, errorHandler: () => {} })]);
    return worker;
  };
  const canvas = (w, h) => { const c = document.createElement('canvas'); c.width = Math.round(w); c.height = Math.round(h); const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); return [c, x]; };
  const read = async (c) => {
    const { data } = await (await engine()).recognize(c);
    c.width = c.height = 0;   // telefon má na obrázky málo paměti
    return data.confidence >= 45 ? data.text : '';   // nižší jistota = fotka bez textu nebo nečitelný sken
  };

  // Vrací text; chyba souboru (poškozený, zamčený heslem) = prázdný text, chyba sítě nebo knihovny vyhodí výjimku.
  const readDoc = async (doc, progress) => {
    const r = await fetch(d.file.replace('ID', doc.id), { credentials: 'same-origin' });
    if (!r.ok) throw new Error('soubor');
    const blob = await r.blob();
    await engine();
    if (doc.ext !== 'pdf') {
      let img;
      try { img = await createImageBitmap(blob); } catch (e) { return ''; }
      const k = Math.min(1, SIDE / Math.max(img.width, img.height)), [c, x] = canvas(img.width * k, img.height * k);
      x.drawImage(img, 0, 0, c.width, c.height); img.close();
      onPage = progress;
      return read(c);
    }
    if (!pdfjs) { pdfjs = await import(new URL(lib.pdf, location.href).href); pdfjs.GlobalWorkerOptions.workerSrc = new URL(lib.pdfWorker, location.href).href; }
    let pdf;
    try { pdf = await pdfjs.getDocument({ data: await blob.arrayBuffer(), isEvalSupported: false }).promise; } catch (e) { return ''; }
    const n = Math.min(pdf.numPages, +d.pages), out = [];
    for (let i = 1; i <= n && !stopped; i += 1) {
      onPage = (p) => progress((i - 1 + p) / n);
      try {
        const page = await pdf.getPage(i), v = page.getViewport({ scale: 1 }), viewport = page.getViewport({ scale: SIDE / Math.max(v.width, v.height) });
        const [c, x] = canvas(viewport.width, viewport.height);
        await page.render({ canvasContext: x, viewport }).promise;
        page.cleanup();
        out.push(await read(c));
      } catch (e) { out.push(''); }
    }
    pdf.destroy();
    return out.join('\n\n');
  };

  const run = async () => {
    if (running) return;
    running = true; stopped = false;
    start.hidden = true; stop.hidden = false; bar.hidden = false; bar.value = 0;
    let done = 0, found = 0, total = queue.length;
    const seen = new Set();
    say('Připravuji čtení…', true);
    try {
      while (queue.length && !stopped) {
        const doc = queue.shift();
        seen.add(doc.id);
        say('Čtu „' + doc.title + '“' + (total > 1 ? ' (' + (done + 1) + ' z ' + total + ')' : '') + '. Nechte stránku otevřenou.', true);
        const text = await readDoc(doc, (p) => { bar.value = Math.round((done + p) / total * 100); });
        if (stopped) break;
        const r = await fetch(d.save.replace('ID', doc.id), { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams({ _csrf: d.csrf, file: doc.file, text }) });
        if (!r.ok && r.status !== 409) throw new Error('uložení');   // 409: mezitím ho přečetl nebo vyměnil někdo jiný
        if (r.ok && (await r.json()).chars >= 30) found += 1;
        done += 1; bar.value = Math.round(done / total * 100);
        if (!queue.length && !only) { queue = (await load()).filter((x) => !seen.has(x.id)); total += queue.length; }
      }
      if (stopped) say('Čtení je zastavené. Přečtené dokumenty už hledání najde.');
      else if (only) {
        if (found) { say('Přečteno, obnovuji stránku…', true); location.reload(); return; }
        say('V dokumentu jsme nenašli čitelný text. Údaje vyplňte ručně.');
      } else say(found ? 'Hotovo. Přečtené dokumenty: ' + found + '.' + (done > found ? ' Bez čitelného textu: ' + (done - found) + '.' : '') + (d.ai === '0' ? ' Teď je najde hledání.' : ' Teď je najde hledání i AI pomocník.') : 'Hotovo. Čitelný text jsme v nich nenašli.');
      if (stopped) queue = await load();
      start.hidden = !stopped;
    } catch (e) {
      say('Čtení se nepovedlo dokončit. Zkontrolujte připojení a zkuste to znovu.');
      try { queue = await load(); } catch (x) { /* zkusí se po klepnutí */ }
      start.hidden = false;
    }
    start.textContent = 'Pokračovat ve čtení';
    stop.hidden = true; bar.hidden = true; running = false;
    if (worker) { const w = worker; worker = null; w.terminate(); }
  };
  start.addEventListener('click', async () => { if (!queue.length) { try { queue = await load(); } catch (e) { /* řekne to run() */ } } run(); });
  stop.addEventListener('click', () => { stopped = true; stop.hidden = true; say('Zastavuji…', true); });
  window.addEventListener('beforeunload', () => { stopped = true; });

  load().then((q) => {
    queue = q;
    if (!q.length) return;
    box.hidden = false;
    const pc = window.matchMedia('(pointer: fine)').matches;
    say(only ? 'Text z něj umíme přečíst přímo ve Vašem zařízení. Pak ho najde hledání a AI z něj navrhne údaje.'
      : (q.length < 20 ? docs(q.length) : '20 a více dokumentů') + ' bez textu: sken nebo fotka. Přečteme je přímo ve Vašem zařízení, zdarma. Pak v nich půjde hledat.' + (pc ? '' : ' Stáhne se asi 8 MB.'));
    // Na počítači začne samo; na telefonu až po klepnutí (stahuje se asi 8 MB a čtení zatíží baterii).
    if (pc && !(navigator.connection && navigator.connection.saveData)) run();
  }).catch(() => {});
})();
