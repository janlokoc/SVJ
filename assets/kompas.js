// Kompas – test na čas: odpočet, průběžné ukládání odpovědí, odevzdání po vypršení limitu, tisk zadání.
(function () {
  'use strict';
  var form = document.getElementById('kx-form');
  if (!form) { return; }
  var clock = document.getElementById('kx-clock');
  var timer = document.getElementById('kx-timer');
  var saved = document.getElementById('kx-saved');
  var end = Date.now() + 1000 * parseInt(form.getAttribute('data-left'), 10);
  var dirty = false, sending = false, done = false;

  function save() {
    if (!dirty || sending || done) { return; }
    sending = true; dirty = false;
    var data = new FormData(form);
    data.set('akce', 'ulozit');
    fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) {
      saved.textContent = r.status === 204 ? '· uloženo' : '· uložení se nepovedlo';
    }).catch(function () { saved.textContent = '· bez připojení, zkusím to znovu'; dirty = true; }).then(function () { sending = false; });
  }
  function submitNow() {
    if (done) { return; }
    done = true;
    var box = form.querySelector('input[type=checkbox][required]');
    if (box) { box.required = false; }
    var a = document.createElement('input'); a.type = 'hidden'; a.name = 'akce'; a.value = 'odevzdat';
    form.appendChild(a); form.submit();
  }
  function tick() {
    var left = Math.max(0, Math.round((end - Date.now()) / 1000));
    clock.textContent = Math.floor(left / 60) + ':' + ('0' + (left % 60)).slice(-2);
    timer.classList.toggle('kx-timer-low', left <= 300);
    if (left <= 0) { submitNow(); }
  }
  form.addEventListener('input', function () { dirty = true; saved.textContent = ''; });
  form.addEventListener('change', function () { dirty = true; });
  form.addEventListener('submit', function () { done = true; });
  setInterval(tick, 1000); setInterval(save, 20000); tick();
  var print = document.getElementById('kx-print');
  if (print) { print.addEventListener('click', function () { window.print(); }); }
})();
