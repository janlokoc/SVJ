// Tisk štítků na zvonky a schránky (app/views/ext/stitky/print.php): delší jméno se zmenší, aby se vešlo na štítek.
(function () {
  'use strict';
  function fit() {
    document.querySelectorAll('.stitky-l').forEach(function (el) {
      el.style.fontSize = '';
      var size = parseFloat(getComputedStyle(el).fontSize);
      var min = size * 0.45;
      // Obsah se nesmí přetéct do šířky ani výšky štítku (rozměry jsou v mm, na obrazovce i na papíře stejné).
      while ((el.scrollWidth > el.clientWidth + 0.5 || el.scrollHeight > el.clientHeight + 0.5) && size > min) {
        size -= 0.5;
        el.style.fontSize = size + 'px';
      }
    });
  }
  function init() {
    fit();
    // Aplikace z plochy na iPhonu tisknout neumí: místo tisku se připraví PDF (assets/pdf.js, jako v app.js).
    // Totéž platí pro obal aplikace pro iPhone (data-aplikace na <body>); stránka k tisku nemá app.js, proto pravidlo i tady.
    var iosApp = document.body.dataset.aplikace === 'ios' || (/iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1)) && (window.navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches);
    var me = document.querySelector('script[src*="stitky.js"]');
    document.querySelectorAll('[data-print]').forEach(function (b) {
      if (iosApp) b.textContent = 'Vytvořit PDF';
      b.addEventListener('click', function () {
        if (!iosApp) { window.print(); return; }
        if (window.svjMakePdf) { window.svjMakePdf(); return; }
        var s = document.createElement('script');
        s.src = me.src.replace(/stitky\.js(\?.*)?$/, 'pdf.js');
        s.onload = function () { window.svjMakePdf(); };
        document.head.appendChild(s);
      });
    });
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(fit);
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
