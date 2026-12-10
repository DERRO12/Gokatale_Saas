/*
 * Gokatale guided tips. A page opened with ?gk_tour=<name> points at the buttons and fields to use,
 * one tip at a time. Tips whose element is not on the page are shown without a pointer.
 * Used by the getting-started checklist (/setup); works on the legacy back office pages.
 */
(function () {
  var TOURS = {
    prices: [
      { sel: ['.menu-item-custom', 'table.table'], text: 'These are your menu items, with their prices. Use the category boxes above to filter them.' },
      { sel: ['.menu-item-custom a.edit', 'a[href*="addEditFoodMenu/"]'], text: 'To change a price, open the item with Edit, type the new price and press Submit.' },
      { sel: ['a[href$="foodMenu/addEditFoodMenu"]', 'a[href$="addEditFoodMenu"]'], text: 'To add something new, click here. Only the name, category and prices are needed.' }
    ],
    receipt: [
      { sel: ['[name="business_name"]', '[name="outlet_name"]'], text: 'This name prints at the top of every receipt.' },
      { sel: ['[name="phone"]'], text: 'Add the phone number customers can call.' },
      { sel: ['[name="address"]'], text: 'And your address or location.' },
      { sel: ['[name="invoice_footer"]'], text: 'A short thank-you note prints at the bottom of the receipt.' },
      { sel: ['button[type="submit"]', 'input[type="submit"]'], text: 'Press Submit to save. Done!' }
    ],
    staff: [
      { sel: ['[name="full_name"]'], text: "Type your staff member's name." },
      { sel: ['[name="role_id"]'], text: 'Pick their role. The role decides what they can see and do, for example only the POS for a waiter.' },
      { sel: ['[name="login_pin"]'], text: 'Give them a 4-digit PIN. They log in with your restaurant code and this PIN.' },
      { sel: ['[name="will_login"]'], text: 'Choose whether they also log in to the back office with email and password.' },
      { sel: ['button[name="submit"]', 'button[type="submit"]'], text: 'Press Submit. Their rights work immediately, and you can change them any time.' }
    ],
    sale: [
      { sel: ['.category_button', '#category_button_holder', '.select_category'], text: 'Pick a category, or search for an item by name.' },
      { sel: ['.single_item', '#main_item_holder', '.item_holder'], text: 'Tap an item to add it to the order. Tap again to add more.' },
      { sel: ['#place_order_operation', '.place_order', '#direct_invoice', '#quick_invoice_button'], text: 'Press Pay (or Place order for the kitchen) to finish the sale.' }
    ]
  };

  var W = window.GK_WELCOME || null;
  var name = new URLSearchParams(location.search).get('gk_tour') || (W && W.tour);
  var steps = name && TOURS[name];
  if (!steps) return;
  if (W && W.tour === name) {
    // First login straight onto the till: greet, then show the till tips once.
    steps = [{ sel: [], text: 'Welcome' + (W.user ? ', ' + W.user.split(' ')[0] : '') + '! This is your till. Here are three quick tips to make your first sale.' }].concat(steps);
  }

  var css = document.createElement('style');
  css.textContent =
    '.gk-tour-ring{position:fixed;z-index:99998;border:3px solid #f2a516;border-radius:10px;box-shadow:0 0 0 9999px rgba(6,78,59,.35);pointer-events:none;transition:all .25s}' +
    '.gk-tour-tip{position:fixed;z-index:99999;left:50%;bottom:20px;transform:translateX(-50%);width:min(420px,calc(100vw - 24px));background:#fff;color:#13201c;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.25);padding:16px 18px;font:15px/1.5 "Segoe UI",system-ui,sans-serif;border-top:5px solid #0b7a4b}' +
    '.gk-tour-tip b{display:block;color:#0b7a4b;font-size:12px;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px}' +
    '.gk-tour-tip .row{display:flex;justify-content:space-between;align-items:center;margin-top:12px;gap:8px}' +
    '.gk-tour-tip button{width:auto!important;border:0!important;border-radius:8px!important;padding:8px 16px!important;font-weight:600!important;cursor:pointer;margin:0!important;line-height:1.4!important;height:auto!important}' +
    '.gk-tour-next{background:#0b7a4b!important;color:#fff!important}.gk-tour-skip{background:transparent!important;color:#6b7a74!important}';
  document.head.appendChild(css);

  var ring = document.createElement('div'); ring.className = 'gk-tour-ring';
  var tip = document.createElement('div'); tip.className = 'gk-tour-tip';
  document.body.appendChild(ring); document.body.appendChild(tip);
  var i = 0, current = null;

  // Fixed to the viewport, so it follows the element whichever box scrolls (the back office scrolls inside panels).
  function place() {
    if (!current || !tip.isConnected) return;
    var r = current.getBoundingClientRect();
    var h = Math.min(r.height, window.innerHeight - 40);
    ring.style.display = 'block';
    ring.style.left = (r.left - 6) + 'px'; ring.style.top = (r.top - 6) + 'px';
    ring.style.width = (r.width + 12) + 'px'; ring.style.height = (h + 12) + 'px';
    var low = r.top > window.innerHeight / 2;
    tip.style.top = low ? '20px' : 'auto';
    tip.style.bottom = low ? 'auto' : '20px';
  }

  function find(sels) {
    for (var k = 0; k < sels.length; k++) {
      var list = document.querySelectorAll(sels[k]);
      for (var n = 0; n < list.length; n++) {
        var r = list[n].getBoundingClientRect();
        if (r.width > 0 && r.height > 0) return list[n];
      }
    }
    return null;
  }

  function show() {
    var s = steps[i], el = find(s.sel);
    if (el) {
      el.scrollIntoView({ block: 'center', behavior: 'smooth' });
      current = el;
      setTimeout(place, 350);
    } else {
      current = null;
      ring.style.display = 'none';
    }
    var last = i === steps.length - 1;
    tip.innerHTML = '<b>Tip ' + (i + 1) + ' of ' + steps.length + '</b><div></div><div class="row">' +
      '<button class="gk-tour-skip" type="button">' + (last ? '' : 'Skip tips') + '</button>' +
      '<button class="gk-tour-next" type="button">' + (last ? 'Got it' : 'Next') + '</button></div>';
    tip.querySelector('div').textContent = s.text;
    tip.querySelector('.gk-tour-next').onclick = function () { if (last) end(); else { i++; show(); } };
    tip.querySelector('.gk-tour-skip').onclick = end;
  }

  function end() {
    ring.remove(); tip.remove();
    if (W && W.mark) { try { fetch(W.mark, { method: 'POST', credentials: 'same-origin' }); } catch (e) {} }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(show, 400); });
  else setTimeout(show, 400);
  window.addEventListener('resize', place);
  window.addEventListener('scroll', place, true);
})();
