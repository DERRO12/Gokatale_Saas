// Gokatale one-page lists: add, edit and delete in place.
(function () {
  var token = document.querySelector('meta[name="csrf-token"]').content;
  var toastEl = document.getElementById('gk-q-toast'), toastT;
  function toast(msg, bad) {
    toastEl.textContent = msg; toastEl.className = 'gk-q-toast' + (bad ? ' bad' : ''); toastEl.hidden = false;
    clearTimeout(toastT); toastT = setTimeout(function () { toastEl.hidden = true; }, 2600);
  }
  function send(method, url, data) {
    return fetch(url, { method: method, credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: data ? JSON.stringify(data) : null })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: 'Something went wrong. Please try again.' }; }).then(function (j) { if (!r.ok) j.ok = false; return j; }); });
  }
  function areaName(id) { var o = document.querySelector('[data-area-select] option[value="' + id + '"]'); return o ? o.textContent : ''; }
  function fill(row, data) {
    row.dataset.id = data.id;
    row.querySelectorAll('[data-col]').forEach(function (cell) {
      var col = cell.dataset.col, v = data[col] == null ? '' : data[col], ed = cell.querySelector('.gk-q-edit');
      if (ed && ed.tagName === 'SELECT') { ed.value = v == null ? '' : v; var o = ed.options[ed.selectedIndex]; cell.querySelector('.gk-q-val').textContent = o && o.value !== '' ? o.textContent : (ed.name === 'area' ? areaName(v) : ''); }
      else {
        if (ed && ed.type === 'number' && v !== '') v = +v;
        if (ed) ed.value = v;
        cell.querySelector('.gk-q-val').textContent = ed && ed.dataset.type === 'money' && v !== '' ? Number(v).toLocaleString() : v;
      }
    });
  }
  function count(sec) {
    var n = sec.querySelectorAll('.gk-q-list .gk-q-row[data-id]:not([data-id="0"])').length;
    sec.querySelector('.gk-q-count').textContent = n; sec.querySelector('.gk-q-empty').hidden = n > 0;
  }
  function editing(row, on) {
    row.classList.toggle('editing', on);
    row.querySelectorAll('.gk-q-val').forEach(function (v) { v.hidden = on; });
    row.querySelectorAll('.gk-q-edit').forEach(function (v) { v.hidden = !on; });
    row.querySelector('[data-act="edit"]').hidden = on;
    row.querySelector('[data-act="save"]').hidden = !on; row.querySelector('[data-act="cancel"]').hidden = !on;
    var del = row.querySelector('[data-act="delete"]'); if (del) del.hidden = on;
    if (on) row.querySelectorAll('.gk-q-edit').forEach(function (ed) { ed.dataset.was = ed.value; });
    if (on) { var f = row.querySelector('.gk-q-edit'); f.focus(); if (f.select) f.select(); }
  }
  // Areas on the tables page: keep every area picker in step.
  function syncAreas(kind, id, name) {
    var sels = [].slice.call(document.querySelectorAll('[data-area-select], .gk-q-edit[name="area"]'));
    document.querySelectorAll('template.gk-q-tpl').forEach(function (t) { sels = sels.concat([].slice.call(t.content.querySelectorAll('.gk-q-edit[name="area"]'))); });
    sels.forEach(function (sel) {
      var o = sel.querySelector('option[value="' + id + '"]');
      if (kind === 'add' && !o) { o = document.createElement('option'); o.value = id; o.textContent = name; sel.appendChild(o); sel.querySelectorAll('option[value=""]').forEach(function (x) { x.remove(); }); }
      else if (kind === 'rename' && o) o.textContent = name;
      else if (kind === 'delete' && o) o.remove();
    });
    if (kind === 'rename') document.querySelectorAll('.gk-q-edit[name="area"]').forEach(function (sel) {
      if (sel.value == id) sel.parentNode.querySelector('.gk-q-val').textContent = name;
    });
  }

  function init(root) { root.querySelectorAll('.gk-q:not([data-ready])').forEach(function (sec) {
    sec.dataset.ready = 1;
    var url = sec.dataset.url, list = sec.querySelector('.gk-q-list'), tpl = sec.querySelector('.gk-q-tpl'), isArea = sec.dataset.list === 'areas';
    var search = sec.querySelector('.gk-q-search');
    if (search) search.addEventListener('input', function () {
      var q = search.value.toLowerCase().trim();
      sec.querySelectorAll('.gk-q-list .gk-q-row[data-id]').forEach(function (r) { r.hidden = q && r.textContent.toLowerCase().indexOf(q) < 0; });
    });
    var form = sec.querySelector('.gk-q-add');
    if (form) form.addEventListener('submit', function (e) {
      e.preventDefault();
      var data = {}; new FormData(form).forEach(function (v, k) { data[k] = v; });
      var btn = form.querySelector('button'); btn.disabled = true;
      send('POST', url, data).then(function (j) {
        btn.disabled = false;
        if (!j.ok) return toast(j.message || 'Could not add.', true);
        (j.rows || []).forEach(function (r) {
          var row = tpl.content.firstElementChild.cloneNode(true); fill(row, r); list.insertBefore(row, sec.querySelector('.gk-q-empty'));
          row.classList.add('fresh'); if (isArea) syncAreas('add', r.id, r.area_name);
        });
        form.querySelectorAll('input[type="text"], input[name="opening"]').forEach(function (i) { i.value = ''; });
        var c = form.querySelector('[name="count"]'); if (c) c.value = 1;
        count(sec); toast(j.message); var f = form.querySelector('input'); if (f) f.focus();
      });
    });
    list.addEventListener('click', function (e) {
      var b = e.target.closest('[data-act]'); if (!b) return;
      var row = b.closest('.gk-q-row'), id = row.dataset.id, act = b.dataset.act;
      if (act === 'edit') editing(row, true);
      else if (act === 'cancel') { row.querySelectorAll('.gk-q-edit').forEach(function (ed) { ed.value = ed.dataset.was; }); editing(row, false); }
      else if (act === 'save') {
        var data = {}; row.querySelectorAll('.gk-q-edit').forEach(function (i) { data[i.name] = i.value; });
        send('PUT', url + '/' + id, data).then(function (j) {
          if (!j.ok) return toast(j.message || 'Could not save.', true);
          fill(row, j.row); editing(row, false); toast(j.message);
          if (isArea) syncAreas('rename', j.row.id, j.row.area_name);
        });
      } else if (act === 'delete') { b.hidden = true; row.querySelector('.gk-q-confirm').hidden = false; var ed = row.querySelector('[data-act="edit"]'); if (ed) ed.hidden = true; }
      else if (act === 'no') { row.querySelector('.gk-q-confirm').hidden = true; row.querySelector('[data-act="delete"]').hidden = false; var ed2 = row.querySelector('[data-act="edit"]'); if (ed2) ed2.hidden = false; }
      else if (act === 'yes') {
        send('DELETE', url + '/' + id).then(function (j) {
          if (!j.ok) { toast(j.message || 'Could not delete.', true); row.querySelector('[data-act="no"]').click(); return; }
          row.remove(); count(sec); toast(j.message); if (isArea) syncAreas('delete', id);
        });
      }
    });
    list.addEventListener('keydown', function (e) {
      if (!e.target.classList.contains('gk-q-edit')) return;
      var row = e.target.closest('.gk-q-row');
      if (e.key === 'Enter') { e.preventDefault(); row.querySelector('[data-act="save"]').click(); }
      if (e.key === 'Escape') row.querySelector('[data-act="cancel"]').click();
    });
    list.addEventListener('dblclick', function (e) {
      var row = e.target.closest('.gk-q-row[data-id]'); if (row && !row.classList.contains('editing') && row.querySelector('[data-act="edit"]')) editing(row, true);
    });
  }); }
  window.gkQuickInit = init;
  init(document);
})();
