// Kompas – stavy rozhraní: hlášení bez připojení, odezva tlačítek při odesílání a test na čas
// (odpočet, průběžné ukládání, odevzdání na pozadí s opakováním, tisk zadání).
(function () {
  'use strict';

  // Bez připojení: pruh nahoře na každé stránce.
  var offline = document.getElementById('k-offline');
  function net() { if (offline) { offline.hidden = navigator.onLine !== false; } }
  window.addEventListener('offline', net); window.addEventListener('online', net); net();

  // Odezva při odesílání běžných formulářů: tlačítko ukáže, že se pracuje, a druhé kliknutí se ignoruje.
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (f.id === 'kx-form') { return; }
    if (f.getAttribute('data-busy')) { ev.preventDefault(); return; }
    f.setAttribute('data-busy', '1');
    var b = ev.submitter || f.querySelector('button[type=submit]');
    if (b) { b.setAttribute('aria-busy', 'true'); b.classList.add('k-busy'); }
  });
  window.addEventListener('pageshow', function () {   // návrat tlačítkem Zpět: formulář musí jít odeslat znovu
    Array.prototype.forEach.call(document.querySelectorAll('form[data-busy]'), function (f) { f.removeAttribute('data-busy'); });
    Array.prototype.forEach.call(document.querySelectorAll('.k-busy'), function (b) { b.classList.remove('k-busy'); b.removeAttribute('aria-busy'); });
  });

  var form = document.getElementById('kx-form');
  if (!form) { return; }
  var clock = document.getElementById('kx-clock');
  var timer = document.getElementById('kx-timer');
  var saved = document.getElementById('kx-saved');
  var note = document.getElementById('kx-note');
  var button = form.querySelector('button[value=odevzdat]');
  var end = Date.now() + 1000 * parseInt(form.getAttribute('data-left'), 10);
  var dirty = false, sending = false, submitting = false, finished = false, typing = null;

  function send(action) {
    var data = new FormData(form);
    data.set('akce', action);
    return fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' });
  }
  function save() {
    if (!dirty || sending || submitting || finished) { return; }
    sending = true; dirty = false; saved.textContent = '· ukládám…';
    send('ulozit').then(function (r) {
      saved.textContent = r.status === 204 ? '· uloženo' : '· uložení se nepovedlo';
      if (r.status !== 204) { dirty = true; }
    }).catch(function () { saved.textContent = '· bez připojení, zkusím to znovu'; dirty = true; }).then(function () { sending = false; });
  }
  function say(text) { note.textContent = text; note.hidden = text === ''; }
  function submitNow() {
    if (submitting || finished) { return; }
    submitting = true;
    if (button) { button.setAttribute('aria-busy', 'true'); button.classList.add('k-busy'); button.textContent = 'Odevzdávám…'; }
    say('Odevzdávám test…');
    send('odevzdat').then(function (r) {
      if (r.ok && r.url.indexOf('/kompas/test/') !== -1) { finished = true; window.location.replace(r.url); return; }
      submitting = false;
      say(r.ok ? 'Přihlášení mezitím skončilo. Odpovědi jsou uložené – přihlas se v novém okně a pak klikni znovu na Odevzdat.' : 'Odevzdání se nepovedlo (chyba serveru). Zkouším to znovu…');
      if (!r.ok) { setTimeout(submitNow, 5000); }
    }).catch(function () {
      submitting = false;
      say('Jsi bez připojení. Odpovědi zůstávají na této stránce – nezavírej ji. Jakmile se připojení vrátí, test se odevzdá sám.');
      setTimeout(submitNow, 5000);
    }).then(function () {
      if (!submitting && !finished && button) { button.removeAttribute('aria-busy'); button.classList.remove('k-busy'); button.textContent = 'Odevzdat test'; }
    });
  }
  function tick() {
    var left = Math.max(0, Math.round((end - Date.now()) / 1000));
    clock.textContent = Math.floor(left / 60) + ':' + ('0' + (left % 60)).slice(-2);
    timer.classList.toggle('kx-timer-low', left <= 300);
    if (left <= 0) { submitNow(); }
  }
  function changed() { dirty = true; clearTimeout(typing); typing = setTimeout(save, 3000); }
  form.addEventListener('input', changed);
  form.addEventListener('change', changed);
  form.addEventListener('submit', function (ev) { ev.preventDefault(); submitNow(); });
  window.addEventListener('online', function () { save(); });
  window.addEventListener('beforeunload', function (ev) { if ((dirty || submitting) && !finished) { ev.preventDefault(); ev.returnValue = ''; } });
  setInterval(tick, 1000); setInterval(save, 10000); tick();
  var print = document.getElementById('kx-print');
  if (print) { print.addEventListener('click', function () { window.print(); }); }
})();

// Přihlášení otiskem prstu nebo obličejem (WebAuthn): volby ze serveru, výsledek se odešle běžným formulářem.
(function () {
  'use strict';
  var ok = !!(window.PublicKeyCredential && navigator.credentials);
  Array.prototype.forEach.call(document.querySelectorAll('[data-kpk-unsupported]'), function (el) { el.hidden = ok; });
  Array.prototype.forEach.call(document.querySelectorAll('[data-select]'), function (el) { el.addEventListener('focus', function () { el.select(); }); });
  if (!ok) { return; }
  function dec(s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) { s += '='; } var b = atob(s), a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) { a[i] = b.charCodeAt(i); } return a.buffer; }
  function enc(buf) { var a = new Uint8Array(buf), s = ''; for (var i = 0; i < a.length; i++) { s += String.fromCharCode(a[i]); } return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  var TEXT = {
    NotAllowedError: 'Ověření se nedokončilo – okno jste zavřeli nebo vypršel čas. Zkuste to znovu, nebo použijte heslo.',
    InvalidStateError: 'Toto zařízení už zapnuté je. Na přihlašovací stránce zvolte „Přihlásit otiskem prstu nebo obličejem“.',
    NotSupportedError: 'Toto zařízení nebo prohlížeč to neumí. Použijte heslo.',
    SecurityError: 'Funguje jen na zabezpečené adrese webu (https).'
  };
  Array.prototype.forEach.call(document.querySelectorAll('form[data-kpk]'), function (form) {
    form.hidden = false;
    var reg = form.getAttribute('data-kpk') === 'register';
    var msg = form.querySelector('[data-kpk-msg]');
    form.addEventListener('submit', function (ev) {
      if (form.getAttribute('data-ready')) { return; }
      ev.preventDefault(); ev.stopImmediatePropagation();
      var body = new URLSearchParams();
      body.set('_csrf', form.querySelector('input[name=_csrf]').value);
      fetch(form.getAttribute('data-options'), { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
        if ((r.headers.get('Content-Type') || '').indexOf('application/json') === -1) { throw new Error('Teď to nejde. Obnovte stránku a zkuste to znovu.'); }
        return r.json();
      }).then(function (o) {
        o.challenge = dec(o.challenge);
        if (reg) {
          o.user.id = dec(o.user.id);
          (o.excludeCredentials || []).forEach(function (c) { c.id = dec(c.id); });
          return navigator.credentials.create({ publicKey: o }).then(function (c) {
            form.elements.client.value = enc(c.response.clientDataJSON);
            form.elements.attestation.value = enc(c.response.attestationObject);
          });
        }
        return navigator.credentials.get({ publicKey: o }).then(function (c) {
          form.elements.id.value = enc(c.rawId);
          form.elements.client.value = enc(c.response.clientDataJSON);
          form.elements.authdata.value = enc(c.response.authenticatorData);
          form.elements.signature.value = enc(c.response.signature);
        });
      }).then(function () { form.setAttribute('data-ready', '1'); form.submit(); }).catch(function (e) {
        var browser = e && e.name && e.name !== 'Error';
        msg.textContent = browser ? (TEXT[e.name] || 'Nepodařilo se to. Zkuste to znovu, nebo použijte heslo.') : (e && e.message) || 'Nepodařilo se to. Zkuste to znovu.';
        msg.hidden = false;
      });
    }, true);
  });
})();

// Potvrzení před odebráním přístupu (data-confirm na formuláři).
document.addEventListener('submit', function (e) {
  var msg = e.target && e.target.getAttribute && e.target.getAttribute('data-confirm');
  if (msg && !window.confirm(msg)) { e.preventDefault(); e.stopImmediatePropagation(); }
}, true);
