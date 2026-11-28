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
    document.querySelectorAll('[data-print]').forEach(function (b) {
      b.addEventListener('click', function () { window.print(); });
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
