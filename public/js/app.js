// HV CRM — small progressive enhancements. Everything works without JS;
// this file only adds dialogs, auto-submit, GPS check-in and the "log this call?" prompt.
// No inline scripts are allowed (CSP script-src 'self').
(function () {
  'use strict';

  function $(sel, root) { return (root || document).querySelector(sel); }
  function $all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  // Dialogs: <button data-open="dlg-id">, <button data-close>
  document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-open]');
    if (opener) {
      var d = document.getElementById(opener.getAttribute('data-open'));
      if (d && d.showModal) { e.preventDefault(); d.showModal(); var f = $('input,select,textarea', d); if (f) f.focus(); }
    }
    var closer = e.target.closest('[data-close]');
    if (closer) { var dd = closer.closest('dialog'); if (dd) { e.preventDefault(); dd.close(); } }

    // Close other open <details> menus
    $all('details.menu[open]').forEach(function (m) { if (!m.contains(e.target)) m.removeAttribute('open'); });
  });

  // Confirm before destructive submits: <form data-confirm="Text">
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); return; }
    var btn = e.submitter;
    if (btn && !btn.hasAttribute('data-keep')) { setTimeout(function () { btn.disabled = true; }, 0); }
  });

  // <button data-print> opens the print dialog (Save as PDF).
  $all('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // Auto-submit filters: <select data-autosubmit>
  $all('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { el.form && el.form.submit(); });
  });

  // GPS check-in: <button data-geo> fills [name=lat]/[name=lng] in the same form
  $all('[data-geo]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var form = btn.closest('form'); var out = $('[data-geo-status]', form);
      if (!navigator.geolocation) { out.textContent = 'This device cannot share location.'; return; }
      out.textContent = 'Getting location…';
      navigator.geolocation.getCurrentPosition(function (pos) {
        $('[name=lat]', form).value = pos.coords.latitude.toFixed(6);
        $('[name=lng]', form).value = pos.coords.longitude.toFixed(6);
        out.textContent = 'Location added (±' + Math.round(pos.coords.accuracy) + ' m).';
      }, function () { out.textContent = 'Location not shared. You can still save the visit.'; }, { enableHighAccuracy: true, timeout: 15000 });
    });
  });

  // Site check-in: <details data-geo-auto> asks for the location as soon as it opens.
  $all('details[data-geo-auto]').forEach(function (d) {
    d.addEventListener('toggle', function () {
      var btn = d.open && $('[data-geo]', d);
      if (btn && !$('[name=lat]', d).value) btn.click();
    });
  });

  // Photos only make sense for site visits: show the photo field for that type.
  $all('[data-photo-field]').forEach(function (field) {
    var form = field.closest('form'); var sel = $('[name=type]', form);
    var sync = function () {
      var visit = sel.value === 'site_visit';
      field.hidden = !visit;
      if (!visit) { $('input[type=file]', field).value = ''; }
    };
    sel.addEventListener('change', sync); sync();
  });

  // After tapping Call or WhatsApp, offer to log it when the person comes back.
  $all('[data-log]').forEach(function (a) {
    a.addEventListener('click', function () {
      try { sessionStorage.setItem('hv-log', JSON.stringify({ type: a.getAttribute('data-log'), at: Date.now(), path: location.pathname })); } catch (_) {}
    });
  });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState !== 'visible') return;
    var raw; try { raw = sessionStorage.getItem('hv-log'); } catch (_) { return; }
    if (!raw) return;
    var info = JSON.parse(raw);
    if (info.path !== location.pathname || Date.now() - info.at < 3000) return;
    sessionStorage.removeItem('hv-log');
    var d = document.getElementById('dlg-log');
    if (d && d.showModal) {
      var sel = $('[name=type]', d); if (sel) sel.value = info.type;
      var h = $('h2', d); if (h) h.textContent = 'How did the ' + (info.type === 'whatsapp' ? 'WhatsApp chat' : 'call') + ' go?';
      d.showModal();
    }
  });

  // Chips that set a form value: <button data-set="name" data-value="v">
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-set]');
    if (!b) return;
    e.preventDefault();
    var form = b.closest('form'); var input = $('[name="' + b.getAttribute('data-set') + '"]', form);
    if (!input) return;
    input.value = b.getAttribute('data-value');
    $all('[data-set="' + b.getAttribute('data-set') + '"]', form).forEach(function (x) { x.setAttribute('aria-current', x === b ? 'true' : 'false'); });
  });

  // Quote editor: add a row from the <template id="row-tpl">
  var addRow = $('[data-add-row]');
  if (addRow) {
    addRow.addEventListener('click', function () {
      var tpl = document.getElementById('row-tpl'); var body = $('#quote-rows');
      var idx = Date.now();
      var html = tpl.innerHTML.replace(/__i__/g, 'n' + idx);
      body.insertAdjacentHTML('beforeend', html);
      var first = body.lastElementChild && $('input[name$="[description]"]', body.lastElementChild);
      if (first) first.focus();
    });
  }

  // Quote editor: add a line from the price list (fills a new row from the option's data-*).
  var pickBtn = $('[data-add-product]');
  if (pickBtn) {
    pickBtn.addEventListener('click', function () {
      var sel = $('[data-product-pick]'); var opt = sel && sel.options[sel.selectedIndex];
      if (!opt || !opt.value) return;
      var tpl = document.getElementById('row-tpl'); var body = $('#quote-rows');
      body.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, 'n' + Date.now()));
      var row = body.lastElementChild;
      function set(name, v) { var el = $('[name$="[' + name + ']"]', row); if (el && v != null) el.value = v; }
      set('product_id', opt.value); set('description', opt.dataset.description); set('make', opt.dataset.make);
      set('hsn', opt.dataset.hsn); set('unit', opt.dataset.unit); set('rate', opt.dataset.rate);
      set('gst_pct', opt.dataset.gst); set('section', opt.dataset.section); set('qty', '1');
      if (opt.dataset.cost !== undefined) set('cost', opt.dataset.cost);
      sel.selectedIndex = 0;
      var q = $('[name$="[qty]"]', row); if (q) { q.focus(); q.select(); }
    });
  }

  // Money inputs: show Indian grouping as you type (server strips non-digits).
  $all('input[data-money]').forEach(function (el) {
    function fmt() {
      var d = el.value.replace(/\D/g, ''); if (!d) { el.value = ''; return; }
      var last3 = d.slice(-3), rest = d.slice(0, -3);
      el.value = (rest ? rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' : '') + last3;
    }
    el.addEventListener('input', fmt); fmt();
  });

  // Idle warning two minutes before the server signs the person out.
  var idleMin = parseInt(document.body.getAttribute('data-idle') || '0', 10);
  if (idleMin > 3) {
    var warnAt = (idleMin - 2) * 60 * 1000; var timer;
    var reset = function () { clearTimeout(timer); timer = setTimeout(function () { var d = document.getElementById('dlg-idle'); if (d && d.showModal && !d.open) d.showModal(); }, warnAt); };
    ['click', 'keydown'].forEach(function (ev) { document.addEventListener(ev, reset, { passive: true }); });
    reset();
    var stay = document.getElementById('idle-stay');
    if (stay) stay.addEventListener('click', function () { location.reload(); });
  }
})();
