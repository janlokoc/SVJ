// PDF z tiskové sestavy přímo v telefonu (12/2026). Web přidaný na plochu iPhonu neumí tisknout (window.print() tam nic
// neudělá) a hosting PDF vyrábět neumí, proto se stránka převede do PDF v prohlížeči: dočasně se zapnou tiskové styly
// (@media print), obsah se rozdělí na stránky A4 v místech, kde nepřetne řádek textu, každá stránka se vykreslí jako
// obrázek (assets/vendor/modern-screenshot.js, MIT) a složí se jednoduché PDF. Hotové PDF jde sdílet → Tisk / Uložit do Souborů.
// Volá app.js (a stitky.js): window.svjMakePdf().
(function () {
  'use strict';
  var PX_PER_MM = 96 / 25.4;
  var me = document.currentScript ? document.currentScript.src : '';

  function loadLib() {
    if (window.modernScreenshot) return Promise.resolve();
    return new Promise(function (ok, fail) {
      var s = document.createElement('script');
      s.src = me.replace(/pdf\.js(\?.*)?$/, 'vendor/modern-screenshot.js');
      s.onload = ok;
      s.onerror = function () { fail(new Error('Nepodařilo se načíst nástroj pro PDF.')); };
      document.head.appendChild(s);
    });
  }

  // Šířková podmínka @media vyhodnocená pro šířku tiskové stránky (jako při skutečném tisku).
  function widthMatches(text, width) {
    var ok = true;
    text.replace(/\((min|max)-width:\s*([\d.]+)(px|rem|em)\)/g, function (_, kind, n, unit) {
      var px = parseFloat(n) * (unit === 'px' ? 1 : 16);
      if (kind === 'min' ? width < px : width > px) ok = false;
    });
    return ok;
  }

  // Zapne tiskové styly na obrazovce; vrací funkci, která vše vrátí zpět.
  function enterPrint(contentWidth) {
    var saved = [];
    function walk(rules) {
      for (var i = 0; i < rules.length; i++) {
        var r = rules[i];
        if (r.media && r.cssRules && r.type === 4) {
          var m = r.media.mediaText, next = m;
          if (/\bprint\b/.test(m)) next = 'all';
          else if (/\bscreen\b/.test(m) || /prefers-color-scheme:\s*dark/.test(m)) next = 'not all';
          else if (/-width/.test(m)) next = widthMatches(m, contentWidth) ? 'all' : 'not all';
          if (next !== m) { saved.push([r, m]); r.media.mediaText = next; }
          walk(r.cssRules);
        } else if (r.cssRules) {
          walk(r.cssRules);
        }
      }
    }
    for (var i = 0; i < document.styleSheets.length; i++) {
      try { walk(document.styleSheets[i].cssRules); } catch (e) { /* cizí styly nejdou číst */ }
    }
    var root = document.documentElement, body = document.body;
    var theme = root.getAttribute('data-theme');
    root.setAttribute('data-theme', 'light');
    var old = [root.style.width, body.style.width, body.style.minWidth, body.style.margin];
    root.style.width = contentWidth + 'px';
    body.style.width = contentWidth + 'px';
    body.style.minWidth = contentWidth + 'px';
    body.style.margin = '0';
    return function () {
      saved.forEach(function (s) { s[0].media.mediaText = s[1]; });
      if (theme === null) root.removeAttribute('data-theme'); else root.setAttribute('data-theme', theme);
      root.style.width = old[0]; body.style.width = old[1]; body.style.minWidth = old[2]; body.style.margin = old[3];
    };
  }

  function visible(el) {
    if (el.id === 'pdf-overlay' || el.closest('#pdf-overlay')) return false;
    var cs = getComputedStyle(el);
    return cs.display !== 'none' && cs.visibility !== 'hidden' && cs.position !== 'fixed';
  }

  // Rozdělení na stránky: řez jen tam, kde nepřetne řádek textu, řádek tabulky ani obrázek; vynucené zlomy (break-after: page) platí.
  function paginate(pageH) {
    var bodyTop = document.body.getBoundingClientRect().top;
    var atoms = [], edges = [], forced = [], end = 0;
    document.body.querySelectorAll('*').forEach(function (el) {
      if (!visible(el)) return;
      var r = el.getBoundingClientRect();
      if (!r.height) return;
      var top = r.top - bodyTop, bottom = r.bottom - bodyTop;
      edges.push(top, bottom);
      var cs = getComputedStyle(el), tag = el.tagName;
      if (cs.breakAfter === 'page' || cs.pageBreakAfter === 'always') forced.push(bottom);
      if (cs.breakBefore === 'page' || cs.pageBreakBefore === 'always') forced.push(top);
      var text = false;
      for (var n = el.firstChild; n; n = n.nextSibling) if (n.nodeType === 3 && n.nodeValue.trim()) { text = true; break; }
      var avoid = cs.breakInside === 'avoid' || cs.pageBreakInside === 'avoid';
      if ((text && !/^inline/.test(cs.display)) || /^(TR|IMG|SVG|CANVAS|HR|LI|H[1-6])$/i.test(tag) || (avoid && r.height < pageH)) atoms.push([top, bottom]);
      // Konec obsahu jen podle textu, obrázků a rámečků s pozadím – vysoké prázdné prvky (postranní panel na iPadu) by přidaly prázdnou stránku.
      var painted = text || /^(IMG|SVG|CANVAS|HR|TR)$/i.test(tag) || (cs.backgroundColor !== 'rgba(0, 0, 0, 0)' && cs.backgroundColor !== 'transparent' && tag !== 'BODY' && tag !== 'HTML') || parseFloat(cs.borderTopWidth) > 0;
      if (painted) end = Math.max(end, bottom);
    });
    edges.sort(function (a, b) { return a - b; });
    forced.sort(function (a, b) { return a - b; });
    function safe(y) { return !atoms.some(function (a) { return a[0] < y - 1 && a[1] > y + 1; }); }
    var pages = [], y0 = 0;
    // Začátek obsahu (bez prázdného místa nahoře)
    var first = edges.find(function (e) { return e > 0; });
    y0 = Math.max(0, Math.min(first || 0, end) - 2);
    while (y0 < end - 2 && pages.length < 200) {
      var limit = y0 + pageH, cut = null;
      var f = forced.find(function (y) { return y > y0 + 4 && y <= limit; });
      if (f !== undefined) cut = f;
      else if (limit >= end) cut = end;
      else {
        for (var i = edges.length - 1; i >= 0; i--) {
          var y = edges[i];
          if (y > limit) continue;
          if (y <= y0 + pageH * 0.3) break;
          if (safe(y)) { cut = y; break; }
        }
        if (cut === null) cut = limit;   // nic bezpečného – řez natvrdo
      }
      var a0 = y0, a1 = cut;
      if (cut - y0 > 4 && atoms.some(function (a) { return a[1] > a0 + 1 && a[0] < a1 - 1; })) pages.push([y0, cut]);   // prázdnou stránku vynechat
      y0 = cut;
      // vynechat prázdné místo na začátku další stránky
      var nextEdge = edges.find(function (e) { return e > y0 + 1; });
      if (nextEdge !== undefined && nextEdge - y0 < pageH) { /* obsah pokračuje */ } else if (nextEdge === undefined) break;
    }
    return pages;
  }

  function dataUrlBytes(url) {
    var b = atob(url.split(',')[1]), a = new Uint8Array(b.length);
    for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i);
    return a;
  }

  // Minimální PDF: každá stránka A4 nese jeden obrázek JPEG v okrajích stránky.
  function buildPdf(images, margin) {
    var enc = new TextEncoder(), parts = [], offsets = [], length = 0;
    function add(x) { var b = typeof x === 'string' ? enc.encode(x) : x; parts.push(b); length += b.length; }
    function obj(n, body) { offsets[n] = length; add(n + ' 0 obj\n'); body(); add('\nendobj\n'); }
    var W = 595.28, H = 841.89, mm = 72 / 25.4;
    add('%PDF-1.4\n%\xE2\xE3\xCF\xD3\n');
    var n = images.length, kids = [];
    for (var i = 0; i < n; i++) kids.push((3 + i * 3) + ' 0 R');
    obj(1, function () { add('<< /Type /Catalog /Pages 2 0 R >>'); });
    obj(2, function () { add('<< /Type /Pages /Count ' + n + ' /Kids [' + kids.join(' ') + '] >>'); });
    images.forEach(function (im, i) {
      var p = 3 + i * 3, w = W - 2 * margin[1] * mm, h = w * im.h / im.w;
      var x = margin[1] * mm, y = H - margin[0] * mm - h;
      var content = 'q ' + w.toFixed(2) + ' 0 0 ' + h.toFixed(2) + ' ' + x.toFixed(2) + ' ' + y.toFixed(2) + ' cm /Im0 Do Q';
      obj(p, function () { add('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + W + ' ' + H + '] /Resources << /XObject << /Im0 ' + (p + 2) + ' 0 R >> >> /Contents ' + (p + 1) + ' 0 R >>'); });
      obj(p + 1, function () { add('<< /Length ' + content.length + ' >>\nstream\n' + content + '\nendstream'); });
      obj(p + 2, function () {
        add('<< /Type /XObject /Subtype /Image /Width ' + im.w + ' /Height ' + im.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + im.bytes.length + ' >>\nstream\n');
        add(im.bytes);
        add('\nendstream');
      });
    });
    var xref = length, count = 3 + n * 3;
    add('xref\n0 ' + count + '\n0000000000 65535 f \n');
    for (var k = 1; k < count; k++) add(String(offsets[k]).padStart(10, '0') + ' 00000 n \n');
    add('trailer\n<< /Size ' + count + ' /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF');
    return new Blob(parts, { type: 'application/pdf' });
  }

  function overlay() {
    var o = document.getElementById('pdf-overlay');
    if (!o) {
      o = document.createElement('div');
      o.id = 'pdf-overlay';
      o.className = 'pdf-overlay no-print';
      o.setAttribute('role', 'dialog');
      o.setAttribute('aria-live', 'polite');
      o.innerHTML = '<div class="pdf-box"><p class="pdf-msg"></p><p class="pdf-actions"></p></div>';
      document.body.appendChild(o);
    }
    o.hidden = false;
    return o;
  }
  function say(o, text) { o.querySelector('.pdf-msg').textContent = text; o.querySelector('.pdf-actions').textContent = ''; }
  function button(o, label, cls, fn) {
    var b = document.createElement(fn ? 'button' : 'a');
    b.className = 'btn ' + cls;
    b.textContent = label;
    if (fn) { b.type = 'button'; b.addEventListener('click', fn); }
    o.querySelector('.pdf-actions').appendChild(b);
    return b;
  }

  function fileName() {
    var t = (document.title || 'sestava').split(/[·|–-]/)[0].trim().toLowerCase();
    t = t.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    return (t || 'sestava') + '.pdf';
  }

  var busy = false;
  window.svjMakePdf = function () {
    if (busy) return;
    busy = true;
    var o = overlay();
    say(o, 'Připravuji PDF…');
    var noMargin = !!document.querySelector('[data-pdf-margin0], .leaflet');
    var margin = noMargin ? [0, 0] : [14, 12];
    var contentW = Math.round((210 - 2 * margin[1]) * PX_PER_MM);
    var pageH = Math.floor((297 - 2 * margin[0]) * PX_PER_MM);
    var restore = null;
    var scale = 2;
    loadLib().then(function () {
      restore = enterPrint(contentW);
      return document.fonts && document.fonts.ready ? document.fonts.ready : null;
    }).then(function () {
      var pages = paginate(pageH), images = [], i = 0;
      if (!pages.length) throw new Error('Na stránce není nic k tisku.');
      function next() {
        if (i >= pages.length) return images;
        var p = pages[i];
        say(o, 'Připravuji PDF… stránka ' + (i + 1) + ' z ' + pages.length);
        var h = Math.ceil(p[1] - p[0]);
        return window.modernScreenshot.domToCanvas(document.body, {
          width: contentW, height: h, scale: scale, backgroundColor: '#ffffff', workerNumber: 0,
          style: { transform: 'translateY(' + (-p[0]) + 'px)', transformOrigin: 'top left', margin: '0', width: contentW + 'px' },
          filter: function (n) { return !(n.nodeType === 1 && (n.id === 'pdf-overlay' || (n.matches && n.matches('script, .no-print')))); }
        }).then(function (cv) {
          // Bílý podklad pod celou stránku (konec dokumentu by jinak v JPEG zčernal).
          var page = document.createElement('canvas');
          page.width = Math.round(contentW * scale); page.height = Math.round(h * scale);
          var g = page.getContext('2d');
          g.fillStyle = '#ffffff'; g.fillRect(0, 0, page.width, page.height);
          g.drawImage(cv, 0, 0, page.width, page.height);
          var url = page.toDataURL('image/jpeg', 0.92);
          images.push({ bytes: dataUrlBytes(url), w: Math.round(contentW * scale), h: Math.round(h * scale) });
          i++;
          return next();
        });
      }
      return next();
    }).then(function (images) {
      restore(); restore = null;
      var blob = buildPdf(images, margin), name = fileName();
      var file = typeof File === 'function' ? new File([blob], name, { type: 'application/pdf' }) : null;
      say(o, 'PDF je připravené (' + images.length + (images.length === 1 ? ' stránka' : images.length < 5 ? ' stránky' : ' stránek') + '). Vytisknete ho přes Sdílet → Tisk, nebo ho uložte.');
      if (file && navigator.canShare && navigator.canShare({ files: [file] })) {
        button(o, 'Sdílet / vytisknout', '', function () {
          navigator.share({ files: [file], title: name }).catch(function () {});
        });
      }
      var a = button(o, 'Otevřít PDF', 'btn-ghost');
      a.href = URL.createObjectURL(blob);
      a.download = name;
      button(o, 'Zavřít', 'btn-ghost', function () { o.hidden = true; });
    }).catch(function (e) {
      if (restore) restore();
      say(o, (e && e.message) || 'PDF se nepodařilo připravit.');
      button(o, 'Zavřít', 'btn-ghost', function () { o.hidden = true; });
    }).then(function () { busy = false; });
  };
})();
