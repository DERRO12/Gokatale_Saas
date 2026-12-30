/* The selling screen of shops and supermarkets: headings, totals with thousands separators and button names for
   gk-pos-shop.css. It only reads what the POS shows and presses the POS's own buttons; the numbers the POS counts
   with stay as they are (the readable ones are put beside them as data-gk). */
(function () {
  if (!document.body.classList.contains('gk-retail')) return;
  function $(id) { return document.getElementById(id); }
  function num(t) { var m = String(t == null ? '' : t).replace(/,/g, '').match(/-?\d+(\.\d+)?/); return m ? parseFloat(m[0]) : 0; }
  function money(t) {
    var s = String(t == null ? '' : t).replace(/,/g, '').match(/-?\d+(\.\d+)?/);
    if (!s) return '';
    var p = s[0].split('.'); p[0] = p[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return p.join('.');
  }
  function set(el, v) { if (el.getAttribute('data-gk') !== v) el.setAttribute('data-gk', v); }

  function cards(root) {
    (root.querySelectorAll ? root : document).querySelectorAll('.item_price').forEach(function (p) {
      var t = p.textContent, all = t.match(/\d[\d,]*(\.\d+)?/g);
      if (all && all.length === 1) set(p, money(all[0]));   // anything longer, such as a price with tax, is shown as it is
    });
  }

  var cart = document.querySelector('#main_part .order_holder'), middle = document.querySelector('#main_part .main_middle'), pay = document.querySelector('#bottom_absolute .payable');
  var bill = document.querySelector('.main_bottom .place_order_operation[data-type="1"]'), box, head;

  function build() {
    head = document.createElement('div');
    head.className = 'gk-cart-h';
    head.innerHTML = '<b>Current sale</b><span></span>';
    middle.insertBefore(head, middle.querySelector('.waiter_customer'));
    box = document.createElement('div');
    box.className = 'gk-sum';
    box.innerHTML = '<div><span>Subtotal</span><span data-k="sub"></span></div><div data-r="disc"><button type="button">Discount</button><span data-k="disc"></span></div>'
      + '<div data-r="tax"><span>Tax</span><span data-k="tax"></span></div><div data-r="charge"><span>Delivery and tips</span><span data-k="charge"></span></div><div class="gk-total"><span>Total</span><span data-k="total"></span></div>';
    pay.insertBefore(box, pay.firstChild);
    var icons = pay.querySelector('h1'); if (icons) head.appendChild(icons);   // sale date and details
    var may = $('pos_4');
    if (may && !Number(may.value)) box.querySelector('[data-r="disc"] button').outerHTML = '<span>Discount</span>';
    else box.querySelector('[data-r="disc"] button').addEventListener('click', function () { var b = $('open_discount_modal'); if (b) { window.gkNoCartOptions = true; b.click(); } });
  }
  function put(k, v) { var e = box.querySelector('[data-k="' + k + '"]'); if (e.textContent !== v) e.textContent = v; }
  function row(k, on) { var e = box.querySelector('[data-r="' + k + '"]'), d = on ? '' : 'none'; if (e.style.display !== d) e.style.display = d; }
  function text(id) { var e = $(id); return e ? e.textContent : ''; }

  function totals() {
    var n = 0, lines = cart.querySelectorAll('.single_order');
    lines.forEach(function (l) { var q = l.querySelector('.qty_item_custom'); n += q ? num(q.textContent) : 0; });
    n = Math.round(n * 1000) / 1000;
    var label = lines.length ? n.toLocaleString('en') + (n === 1 ? ' item' : ' items') : 'No items yet', h = head.children[1];
    if (h.textContent !== label) h.textContent = label;
    var tab = document.querySelector('.for-mobile-mode .show_cart_list span'), t = lines.length ? 'Cart (' + n.toLocaleString('en') + ')' : 'Cart';
    if (tab && tab.textContent !== t) tab.textContent = t;
    var disc = num(text('all_items_discount')), tax = num(text('show_vat_modal')), extra = num(text('show_charge_amount')) + num(text('show_tips_amount'));
    put('sub', money(String(Math.round((num(text('sub_total_show')) + num(text('total_item_discount'))) * 100) / 100)) || '0');   // before any discount
    put('disc', disc ? '-' + money(text('all_items_discount')) : '0');
    row('tax', tax); put('tax', money(text('show_vat_modal')));
    row('charge', extra); put('charge', money(String(Math.round(extra * 100) / 100)));
    put('total', money(text('total_payable')) || '0');
    cart.querySelectorAll('.first_portion .second_column > span, .first_portion .fifth_column > span').forEach(function (s) { set(s, money(s.textContent)); });
  }

  var asked = false;
  function later() { if (asked) return; asked = true; requestAnimationFrame(function () { asked = false; totals(); }); }

  function start() {
    if (!cart || !middle || !pay) return;
    build(); cards(document); totals();
    var o = { childList: true, subtree: true, characterData: true }, seen = new MutationObserver(later);
    seen.observe(cart, o);
    ['total_payable', 'sub_total_show', 'all_items_discount', 'show_vat_modal', 'show_charge_amount', 'show_tips_amount'].forEach(function (id) { var e = $(id); if (e) seen.observe(e, o); });
    var grid = document.querySelector('.category_items');
    if (grid) new MutationObserver(function (ms) { ms.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) cards(n); }); }); }).observe(grid, { childList: true, subtree: true });

    var names = { open__menu: 'Menu', go_to_dashboard: 'Dashboard', open_hold_sales: 'Drafts', last_ten_sales_button: 'Recent sales', print_last_invoice: 'Reprint', register_details: 'Till' };
    Object.keys(names).forEach(function (id) { var e = document.querySelector('.top_header_part #' + id); if (e) e.setAttribute('data-gk-label', names[id]); });
    var x = document.querySelector('.top_header_part .open_expense_modal_trigger'); if (x) x.setAttribute('data-gk-label', 'Expense');
    var note = document.querySelector('#item_modal .section6:not(.discount_reason_div) .section5'); if (note) note.textContent = 'Note for this item, for example a serial number:';
    var s = $('search'); if (s) s.placeholder = 'Scan a barcode, or type a name or code';
  }
  // A phone shows the items or the cart: a sale starts with the items.
  window.addEventListener('load', function () { var b = document.querySelector('.for-mobile-mode .show_product'); if (b && window.innerWidth < 768) b.click(); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
