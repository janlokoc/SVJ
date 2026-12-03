// Passkeys (WebAuthn): přidání v Můj účet a přihlášení. Volby z webu, výsledek se odešle běžným formulářem.
(function () {
  'use strict';
  var ok = !!(window.PublicKeyCredential && navigator.credentials);
  var b64u = {
    dec: function (s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) s += '='; var b = atob(s), a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i); return a.buffer; },
    enc: function (buf) { var a = new Uint8Array(buf), s = ''; for (var i = 0; i < a.length; i++) s += String.fromCharCode(a[i]); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  };
  function options(form) {
    var body = new URLSearchParams();
    body.set('_csrf', form.querySelector('input[name=_csrf]').value);
    return fetch(form.getAttribute('data-options'), { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) {
        if (!(r.headers.get('Content-Type') || '').includes('application/json')) throw new Error('Passkey teď nejde použít. Obnovte stránku a zkuste to znovu.');
        return r.json();
      })
      .then(function (o) { if (o.error) throw new Error(o.error); return o; });
  }
  function fail(form, e) {
    if (e && e.name === 'NotAllowedError') return;   // uživatel okno zavřel
    if (e && e.name === 'InvalidStateError' && form.hasAttribute('data-passkey-register')) {
      // Passkey pro tento web na zařízení už je: zapamatovat si to (nabídka po přihlášení se už neukáže) a říct to lidsky.
      var skip = form.querySelector('[data-pk-skip]');
      if (skip) {
        var body = new URLSearchParams();
        body.set('_csrf', form.querySelector('input[name=_csrf]').value);
        body.set('mam', '1');
        fetch(skip.getAttribute('formaction'), { method: 'POST', body: body, credentials: 'same-origin' }).catch(function () {});
      }
      e = new Error('Na tomto zařízení už přihlášení otiskem prstu nebo obličejem máte. Příště na přihlašovací stránce zvolte „Přihlásit se otiskem prstu nebo obličejem“ – heslo nebude potřeba.');
      var info = form.querySelector('.passkey-error') || form.appendChild(document.createElement('p'));
      info.className = 'flash flash-info passkey-error';
      info.setAttribute('role', 'status');
      info.textContent = e.message;
      form.querySelectorAll('.actions').forEach(function (a) { a.hidden = true; });
      return;
    }
    var p = form.querySelector('.passkey-error') || form.appendChild(document.createElement('p'));
    p.className = 'flash flash-error passkey-error';
    p.setAttribute('role', 'alert');
    p.textContent = (e && e.message) || 'Passkey se nepodařilo použít.';
  }
  function fillLogin(form, c) {
    form.elements.id.value = b64u.enc(c.rawId);
    form.elements.client.value = b64u.enc(c.response.clientDataJSON);
    form.elements.authdata.value = b64u.enc(c.response.authenticatorData);
    form.elements.signature.value = b64u.enc(c.response.signature);
  }
  var conditional = null;
  document.querySelectorAll('[data-passkey-unsupported]').forEach(function (el) { el.hidden = ok; });
  if (!ok) return;
  document.querySelectorAll('[data-passkey-register],[data-passkey-login]').forEach(function (form) {
    form.hidden = false;
    var reg = form.hasAttribute('data-passkey-register');
    form.addEventListener('submit', function (ev) {
      if (form.getAttribute('data-ready') === '1') return;
      if (ev.submitter && ev.submitter.hasAttribute('data-pk-skip')) return;   // „Teď ne“ – běžné odeslání bez passkey
      ev.preventDefault();
      options(form).then(function (o) {
        o.challenge = b64u.dec(o.challenge);
        if (reg) {
          o.user.id = b64u.dec(o.user.id);
          (o.excludeCredentials || []).forEach(function (c) { c.id = b64u.dec(c.id); });
          return navigator.credentials.create({ publicKey: o }).then(function (c) {
            form.elements.client.value = b64u.enc(c.response.clientDataJSON);
            form.elements.attestation.value = b64u.enc(c.response.attestationObject);
          });
        }
        if (conditional) { conditional.abort(); conditional = null; }   // nabídka v poli e-mail se ruší, platí tlačítko
        return navigator.credentials.get({ publicKey: o }).then(function (c) { fillLogin(form, c); });
      }).then(function () {
        form.setAttribute('data-ready', '1');
        form.submit();
      }).catch(function (e) { fail(form, e); });
    });
  });
  // Passkey v nabídce automatického vyplnění (pole e-mail s autocomplete="username webauthn"): telefon nabídne
  // Face ID / otisk přímo tam, kde by jinak nabídl uložené heslo – passkey tak dostane přednost.
  var loginForm = document.querySelector('[data-passkey-login]');
  if (loginForm && document.querySelector('input[autocomplete~="webauthn"]') && PublicKeyCredential.isConditionalMediationAvailable) {
    PublicKeyCredential.isConditionalMediationAvailable().then(function (yes) {
      if (!yes) return;
      conditional = new AbortController();
      var signal = conditional.signal;
      return options(loginForm).then(function (o) {
        if (signal.aborted) return;
        o.challenge = b64u.dec(o.challenge);
        return navigator.credentials.get({ publicKey: o, mediation: 'conditional', signal: signal }).then(function (c) {
          if (!c) return;
          fillLogin(loginForm, c);
          loginForm.setAttribute('data-ready', '1');
          loginForm.submit();
        });
      });
    }).catch(function () {});   // zrušeno nebo nepodporováno – zůstává tlačítko
  }
})();
