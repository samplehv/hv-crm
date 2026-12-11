// HV CRM — small progressive enhancements. Everything works without JS;
// this file only adds dialogs, auto-submit, GPS check-in, the "log this call?" prompt,
// quick view, board drag-and-drop, recently viewed and keyboard shortcuts.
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

  // Dialogs that open themselves after a redirect: <dialog data-autoopen>
  $all('dialog[data-autoopen]').forEach(function (d) { if (d.showModal) { d.showModal(); var f = $('input:not([type=hidden])', d); if (f) f.focus(); } });

  // Recently viewed under the top search box: shown while the box is focused and empty.
  var qTop = document.getElementById('q-top'); var recents = document.getElementById('recents');
  if (qTop && recents) {
    var sync = function () { recents.hidden = !(document.activeElement === qTop && qTop.value === ''); };
    qTop.addEventListener('focus', sync); qTop.addEventListener('input', sync);
    qTop.addEventListener('blur', function () { setTimeout(function () { if (!recents.contains(document.activeElement)) recents.hidden = true; }, 150); });
    qTop.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' && !recents.hidden) { e.preventDefault(); var a = $('a', recents); if (a) a.focus(); }
      if (e.key === 'Escape') { recents.hidden = true; }
    });
  }

  // Keyboard shortcuts: "/" search, "n" new project. Ignored while typing.
  document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented) return;
    var t = e.target; var tag = t && t.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (t && t.isContentEditable) || $('dialog[open]')) return;
    if (e.key === '/' && qTop && qTop.offsetParent !== null) { e.preventDefault(); qTop.focus(); }
    else if (e.key === 'n' && document.body.dataset.new) { location.href = document.body.dataset.new; }
  });

  // Quick view: a click on a project card on a wide screen opens a side panel.
  // Ctrl/Cmd-click, middle-click and phones open the project as usual.
  var peek = document.getElementById('dlg-peek');
  if (peek && peek.showModal) {
    document.addEventListener('click', function (e) {
      var card = e.target.closest('a[data-peek]');
      if (!card || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0 || window.innerWidth < 900) return;
      e.preventDefault();
      var body = $('.peek-body', peek);
      body.textContent = 'Loading…';
      peek.showModal();
      fetch(card.getAttribute('data-peek'), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok || r.redirected) throw new Error(); return r.text(); })
        .then(function (html) { body.innerHTML = html; })
        .catch(function () { location.href = card.href; });
    });
    peek.addEventListener('click', function (e) { if (e.target === peek) peek.close(); });
  }

  // Board: drag a card to another stage. The server opens the checklist if the stage needs anything.
  var dragged = null;
  document.addEventListener('dragstart', function (e) {
    var card = e.target.closest && e.target.closest('[data-move]');
    if (!card) return;
    dragged = card; card.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', card.href);
  });
  document.addEventListener('dragend', function () {
    if (dragged) dragged.classList.remove('dragging');
    dragged = null; $all('.col.drop').forEach(function (c) { c.classList.remove('drop'); });
  });
  $all('.col[data-stage]').forEach(function (col) {
    col.addEventListener('dragover', function (e) { if (dragged && !col.contains(dragged)) { e.preventDefault(); col.classList.add('drop'); } });
    col.addEventListener('dragleave', function (e) { if (!col.contains(e.relatedTarget)) col.classList.remove('drop'); });
    col.addEventListener('drop', function (e) {
      if (!dragged || col.contains(dragged)) return;
      e.preventDefault();
      var token = $('input[name=_token]');
      var f = document.createElement('form'); f.method = 'post'; f.action = dragged.getAttribute('data-move');
      [['_token', token ? token.value : ''], ['stage', col.getAttribute('data-stage')], ['from_board', '1']].forEach(function (kv) {
        var i = document.createElement('input'); i.type = 'hidden'; i.name = kv[0]; i.value = kv[1]; f.appendChild(i);
      });
      col.appendChild(dragged); document.body.appendChild(f); f.submit();
    });
  });

  // Bulk actions: show only the fields the chosen action needs.
  var bAct = document.getElementById('b-act');
  if (bAct) {
    var bSync = function () {
      var re = bAct.value === 'reassign';
      document.getElementById('b-owner').closest('.field').hidden = !re;
      document.getElementById('b-title').closest('.field').hidden = re;
      document.getElementById('b-due').closest('.field').hidden = re;
    };
    bAct.addEventListener('change', bSync); bSync();
  }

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
