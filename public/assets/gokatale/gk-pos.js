// Highlight the chosen menu category on the POS (Restora has no active state for it).
(function () {
  function mark(a) { var t = a.textContent.trim(); document.querySelectorAll('.list-of-item li a').forEach(function (x) { x.classList.toggle('gk-on', x.textContent.trim() === t); }); }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.list-of-item li a');
    if (a) mark(a);
  });
  window.addEventListener('load', function () { setTimeout(function () { var f = document.querySelector('.list-of-item li a'); if (f && !document.querySelector('.list-of-item a.gk-on')) mark(f); }, 400); });
})();

// One-tap payment: pressing Submit with no payment added pays the full amount with the chosen
// method (Cash by default), instead of stopping with "due amount not allowed".
(function () {
  var busy = false;
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('#finalize_order_button');
    if (!btn || busy) return;
    if (btn.dataset.gkAuto) { delete btn.dataset.gkAuto; return; }
    var list = document.getElementById('payment_list_div');
    var hasPayment = list && list.querySelector('.single_payment, li, .payment_row, [class*="single"]');
    if (hasPayment) return;
    var exact = document.querySelector('#order_payment_modal .get_quick_cash.set_default_quick_cach:not(.set_no_access)')
      || document.querySelector('#order_payment_modal .get_quick_cash.set_default_quick_cach');
    var add = document.getElementById('add_payment');
    if (!exact || !add) return;
    e.preventDefault(); e.stopImmediatePropagation();
    busy = true;
    exact.click();
    setTimeout(function () {
      add.click();
      setTimeout(function () { busy = false; btn.dataset.gkAuto = '1'; btn.click(); }, 350);
    }, 200);
  }, true);
})();

// Hotels: guests in the house are customers with their room number, and a bill can go on the room.
// Closing it without payment makes it a sale the guest owes, which the room bill shows (App\Services\Hotel).
document.addEventListener('DOMContentLoaded', function () {
  var url = document.body.getAttribute('data-gk-rooms');
  if (!url) return;
  var guests = {};

  function setOption(id, text) {
    ['walk_in_customer', 'walk_in_customer1'].forEach(function (list) {
      var sel = document.getElementById(list);
      if (!sel) return;
      var old = sel.querySelector('option[value="' + id + '"]');
      if (old && old.textContent.trim() === text) return;
      var o = old ? old.cloneNode(false) : document.createElement('option');   // a new element: the picker remembers the old text
      if (!old) { o.value = id; o.setAttribute('data-default_discount', '0'); o.setAttribute('data-current_due', ''); }
      o.textContent = text;
      if (old) { var on = old.selected; old.replaceWith(o); o.selected = on; } else sel.appendChild(o);
    });
  }
  function load() {
    fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (rows) {
      if (!rows) return;
      var now = {};
      rows.forEach(function (g) { now[g.customer] = g; setOption(g.customer, g.name + ' Room ' + g.room + (g.phone ? ' ' + g.phone : '')); });
      Object.keys(guests).forEach(function (id) { if (!now[id]) setOption(id, guests[id].name + (guests[id].phone ? ' ' + guests[id].phone : '')); });
      guests = now;
    }).catch(function () {});   // offline: keep the last list
  }
  load();
  setInterval(function () { if (!document.hidden) load(); }, 60000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) load(); });

  var submit = document.getElementById('finalize_order_button');
  if (!submit) return;
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.id = 'gk_put_on_room';
  btn.style.display = 'none';
  submit.parentNode.insertBefore(btn, submit);
  setInterval(function () {
    var c = document.getElementById('selected_invoice_sale_customer'), g = c && guests[c.value];
    btn.style.display = g ? '' : 'none';
    if (g && btn.textContent !== 'Put on room ' + g.room) btn.textContent = 'Put on room ' + g.room;
  }, 300);
  btn.addEventListener('click', function () {
    submit.dataset.gkAuto = '1';   // close as it is: what is not paid stays owed
    submit.click();
  });
});
