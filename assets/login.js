// Přihlašovací obrazovka: rozhodne, co se přehraje. Načítá se uvnitř .auth-stage před vykreslením formuláře (bez probliknutí).
// Celý úvod jen při první návštěvě v tomto prohlížeči; mezi přihlášením a obnovou hesla se jen překlopí hrana. Bez skriptu je vše hned vidět.
(() => {
  const stage = document.currentScript && document.currentScript.closest('.auth-stage');
  if (!stage) return;
  const read = (store, key) => { try { return window[store].getItem(key); } catch (e) { return null; } };
  const write = (store, key, value) => { try { window[store].setItem(key, value); } catch (e) { /* soukromé okno */ } };
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const shape = stage.classList.contains('is-flip') ? 'flip' : 'base';
  const last = read('sessionStorage', 'auth-shape');
  if (!calm && !stage.hasAttribute('data-still')) {
    if (read('localStorage', 'auth-intro') === null) stage.classList.add('is-intro');
    else if (last && last !== shape) stage.classList.add('is-turn');
  }
  write('localStorage', 'auth-intro', '1');
  write('sessionStorage', 'auth-shape', shape);
  // Po odeslání hesla se barva rozlije přes celou obrazovku; kdyby se stránka nenačetla, formulář se vrátí.
  const back = () => stage.classList.remove('is-leaving');
  stage.addEventListener('submit', (ev) => {
    if (calm || !ev.target.hasAttribute('data-auth-enter')) return;
    setTimeout(() => { if (!ev.defaultPrevented) { stage.classList.add('is-leaving'); setTimeout(back, 10000); } }, 0);
  });
  window.addEventListener('pageshow', (ev) => { if (ev.persisted) { back(); stage.classList.remove('is-intro', 'is-turn'); } });
})();
