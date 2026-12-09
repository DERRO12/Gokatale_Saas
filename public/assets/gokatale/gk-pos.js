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
