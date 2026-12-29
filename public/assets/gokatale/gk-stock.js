/* Shops: every item on the POS shows how many are left, in the grid and in search results alike, and the
   owner's rule for items that are out of stock (Stock and value) is kept while selling. The numbers come
   from the website every 30 seconds while selling and after each sale; without internet the last ones stay. */
(function () {
  var $ = window.gkPosJq || window.jQuery, base = (window.base_url || $('#base_url').val() || '/').replace(/\/?$/, '/');
  var S = null, busy = false, last = 0;
  var st = document.createElement('style');
  st.textContent = '.gk-left{display:block;margin:5px auto 0;font-size:12px;font-weight:700;color:#166534;line-height:1.3}.gk-left.low{color:#92400e}.gk-left.out{color:#b42318}'
    + '.gk-stop .single_item.gk-none{opacity:.5}';
  document.head.appendChild(st);
  function text(n) { return String(Math.round(n * 100) / 100).replace(/\B(?=(\d{3})+(?!\d)(?!\.))/g, ','); }

  function mark(el) {
    if (!S || !el.id) return;
    var s = S.items[el.id.replace('item_', '')], b = el.querySelector('.gk-left');
    if (!s) { if (b) b.remove(); return; }
    var cls = 'gk-left' + (s[0] <= 0 ? ' out' : s[0] <= s[1] ? ' low' : ''), t = s[0] === 0 ? 'Out of stock' : text(s[0]) + (s[0] < 0 ? ' (out of stock)' : ' in stock');
    if (!b) { b = document.createElement('span'); el.appendChild(b); }
    if (b.className !== cls) b.className = cls;
    if (b.textContent !== t) b.textContent = t;
    el.classList.toggle('gk-none', s[0] <= 0);
  }
  function markAll() { document.querySelectorAll('.category_items .single_item').forEach(mark); }

  function load() {
    if (busy) return; busy = true;
    fetch(base + 'stock/left', { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j && j.items) { S = j; last = Date.now(); document.body.classList.toggle('gk-stop', !j.sell_zero); markAll(); } })
      .catch(function () {}).then(function () { busy = false; });
  }

  /* Pieces of an item already in the cart. */
  function inCart(id) {
    var n = 0;
    document.querySelectorAll('.order_holder .single_order').forEach(function (o) {
      var q = o.querySelector('[id="item_quantity_table_' + id + '"]'); if (q) n += parseFloat(q.textContent) || 0;
    });
    return n;
  }
  function name(id) { var e = document.querySelector('#item_' + id + ' .item_name'); return e ? e.textContent.trim() : 'This item'; }
  function room(id, add) {
    if (!S || S.sell_zero || !S.items[id]) return true;
    if (inCart(id) + add <= S.items[id][0] + 0.0005) return true;
    var left = Math.max(0, S.items[id][0]);
    if (window.toastr) toastr.error(name(id).replace(/[<>&]/g, '') + (left ? ': only ' + text(left) + ' in stock' : ' is out of stock'), '');
    if (Date.now() - last > 5000) load();   // perhaps more was received a moment ago
    return false;
  }
  /* Whether a press on this element may go on. */
  function allowed(t) {
    if (!S || S.sell_zero || !t || !t.closest) return true;
    var el;
    if ((el = t.closest('.category_items .single_item'))) return room(el.id.replace('item_', ''), 1);
    if ((el = t.closest('.order_holder .increase_item_table')) && el.id.indexOf('increase_item_table_') === 0) return room(el.id.substr(20), 1);
    if (t.closest('#add_to_cart')) {
      var row = $('#modal_item_row').text() | 0, mid = $('.vr01_modal_class[data-selected="selected"]').attr('data-id') || $('#modal_item_id').text(), want = parseFloat($('#item_quantity_modal').val()) || 1;
      return room(mid, row ? want - inCart(mid) : want);   // row > 0: a line being changed, not a new one
    }
    if (t.closest('#direct_invoice, .place_order_operation')) return Object.keys(S.items).every(function (id) { return !inCart(id) || room(id, 0); });
    return true;
  }
  // Real presses are stopped before the POS's own handlers. Scans and keyboard shortcuts press through jQuery,
  // which runs those handlers without a browser event, so they are stopped there.
  window.addEventListener('click', function (e) {
    if (!$.event.triggered && !allowed(e.target)) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  var trigger = $.event.trigger;
  $.event.trigger = function (event, data, elem) {
    if ((event.type || event) === 'click' && !allowed(elem)) return;
    return trigger.apply(this, arguments);
  };

  function start() {
    var box = document.querySelector('.category_items');
    if (box) new MutationObserver(function (ms) {
      ms.forEach(function (m) { m.addedNodes.forEach(function (n) {
        if (n.nodeType !== 1) return;
        if (n.classList.contains('single_item')) mark(n); else n.querySelectorAll('.single_item').forEach(mark);
      }); });
    }).observe(box, { childList: true, subtree: true });
    load();
    // Every minute instead of every 30 seconds once nobody has touched the till for three minutes.
    var touched = Date.now();
    ['pointerdown', 'keydown'].forEach(function (n) { window.addEventListener(n, function () { touched = Date.now(); if (touched - last > 60000) load(); }, true); });
    setInterval(function () { if (!document.hidden && (Date.now() - touched < 180000 || Date.now() - last > 58000)) load(); }, 30000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - last > 5000) load(); });
    // A finished sale reaches the website through these calls.
    $(document).ajaxSuccess(function (e, x, o) { if (/Sale\/(push_online|add_sale|add_sale_by_ajax)/i.test(o.url || '')) setTimeout(load, 400); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
