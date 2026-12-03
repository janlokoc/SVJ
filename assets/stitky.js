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
    // Aplikace z plochy na iPhonu tisknout neumí: stránka se otevře v Safari s ?tisk=1 a tisk se spustí tam (jako v app.js).
    var iosApp = /iPhone|iPad|iPod/.test(navigator.userAgent) && (window.navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches);
    document.querySelectorAll('[data-print]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (!iosApp) { window.print(); return; }
        if (!window.confirm('Aplikace z plochy na iPhonu tisknout neumí. Otevřeme stránku v Safari, kde se tisk spustí sám (může být potřeba se tam přihlásit). Pokračovat?')) return;
        var u = new URL(window.location.href);
        u.searchParams.set('tisk', '1');
        window.open(u.href, '_blank', 'noopener');
      });
    });
    if (!iosApp && new URLSearchParams(window.location.search).get('tisk') === '1') {
      window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });
    }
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
