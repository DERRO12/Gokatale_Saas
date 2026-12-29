/* Shops and supermarkets: the pages come from a restaurant system, so this swaps restaurant words
   for shop words (menu → items, ingredients → stock items, restaurant → business), hides fields a
   shop never uses and, on the item form, makes take-away and delivery prices follow the selling
   price. Loaded only when the outlet in use is a shop (gk_is_retail / Tenant::isRetail). */
(function () {
  // Longest phrases first. [pattern, replacement]; strings are matched case-sensitively.
  var P = [
    ['Here is how your restaurant is doing.', 'Here is how your business is doing.'],
    ['Dine in, take away, delivery', 'Sales by type'],
    ['Categories are the tabs on the POS, for example Food, Drinks, Snacks.', 'Categories are the tabs on the POS, for example Groceries, Drinks, Household.'],
    ['Name or Code or Category or VEG or BEV or BAR', 'Name, code, barcode or category'],
    ['Food Menu Sale By Category', 'Sales by category'], ['Food Menu Wise Sales', 'Sales by item'],
    ['Total Food Sales', 'Total item sales'], ['Food Sales Report', 'Item sales report'],
    ['Food Menu Barcode', 'Item barcodes'], ['Food Menu Tooltip', 'Item tooltip'], ['Food Menu Category', 'Item category'],
    ['Food Menu Stock', 'Item stock'], ['Food Menu Type', 'Item type'], ['Upload Food Menu', 'Upload items'],
    ['Available Online Foods', 'Items sold online'], ['Pre-Made Food', 'Pre-packed items'],
    ['Add Food Menu', 'Add item'], ['Edit Food Menu', 'Edit item'], ['Food Menus', 'Items'], ['Food Menu', 'Item'],
    ['food menu', 'item'], ['Food menu', 'Item'], ['All Menu', 'All items'],
    ['Search menu items', 'Search items'], ['Menu items', 'Items'], ['Menu categories', 'Item categories'], ['Menu item', 'Item'],
    ['Sale Price (Dine In)', 'Selling price'], ['Dine-in Service Charge', 'Service charge'], ['Purchase Price', 'Buying price'],
    ['Ingredient Count', 'Stock count'], ['Ingredient categories', 'Stock categories'], ['Ingredient Category', 'Stock category'],
    ['Ingredient Units', 'Units'], ['Upload Ingredient', 'Upload stock items'], ['Ingredients used', 'Stock used'],
    ['Ingredients', 'Stock items'], ['Ingredient', 'Stock item'], ['ingredients', 'stock items'], ['ingredient', 'stock item'],
    ['Low Quantity', 'Warn me when stock is below'], ['Add Purchase', 'Receive stock'], ['Edit Purchase', 'Edit stock received'],
    ['Modifier Wise Sales', 'Sales of extras'], ['Total Modifier Sales', 'Total extras sales'],
    ['Waiter Tips Report', 'Tips report'], ['Waiter Tip', 'Tip'], ['Waiter:', 'Served by:'],
    ['Restaurant details', 'Business settings'], ['Restaurant Setting', 'Business settings'], ['Restaurant Name', 'Business name'],
    ['of this restaurant', 'of this business'], ['your restaurant', 'your business'], ['the restaurant', 'the business'],
    ['Menu Access', 'What this role can do'], ['Stock itemCategory', 'Stock category'], ['Remove Kitchen Notification', 'Remove notification'],
    ['Take Away Service Charge', 'Service charge on sales'], ['No data available in table', 'Nothing here yet'], ['Average bill', 'Average sale'],
    ['Order Details', 'Sale details'], ['Mobile Number or Token Number', 'phone number'], ['Finalize Sale', 'Take payment'],
    ['Default Order Type', 'Default sale type'], ['No Auto KOT Print', 'Do not print by itself'], ['Set as Running Order in Future Sale', 'Move a saved sale to the till'],
    ['Photos, recipes, extras and tax', 'Photos, barcode and tax'], ['Pre-Made', 'Pre-packed'], ['Consumption Report', 'Items sold'], ['Import my products', 'Import my items'], ['Import products', 'Import items'], ['Foods', 'items']
  ];
  var EXACT = { 'Common Menu': 'Other pages', 'Menu and stock': 'Items and stock', 'Take Away': 'Counter sale', 'Take away': 'Counter sale', 'Dine In': 'Counter sale', 'Dine in': 'Counter sale', 'Main Menu': 'Open the menu',
    'What is your favorite food?': 'What is your favorite colour?', 'Menu': 'Items', 'Your menu': 'Your items', 'Waiter': 'Served by', 'Purchases': 'Stock received', 'Purchase': 'Stock received',
    'Kitchen screens': 'Kitchen screens (restaurants)', 'Tables and areas': 'Tables (restaurants)' };
  // Rows a shop never needs: hidden with their form group.
  var HIDE_LABEL = /^(Kitchens?|Re-?print KOT|Reset Table|KOT Print.*|Upload Recipe|Waiter Screen|Kitchen Panel|Select Waiter|Change Delivery Status|Assign Modifier|Modify Service\/Delivery Charge|(Accept|Decline|Modify) Self Order|Enter Tips|Default Waiter|Pre-Made Food|Veg Item|Beverage Item|Calories?)\s*\*?$/i;

  function word(t) {
    var core = t.replace(/^[\s✓✗]+|[\s*:]+$/g, '');
    if (EXACT[core]) return t.replace(core, EXACT[core]);
    for (var i = 0; i < P.length; i++) if (t.indexOf(P[i][0]) !== -1) t = t.split(P[i][0]).join(P[i][1]);
    return t;
  }
  function swap(root) {
    var w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null), n, list = [];
    while ((n = w.nextNode())) list.push(n);
    list.forEach(function (n) {
      var el = n.parentElement; if (!el || /^(SCRIPT|STYLE|TEXTAREA)$/.test(el.tagName) || el.isContentEditable || el.closest('input,textarea,[data-gk-keep]')) return;
      var v = n.nodeValue; if (!v.trim() || v.length > 300) return;
      var nv = word(v); if (nv !== v) n.nodeValue = nv;
      if (HIDE_LABEL.test(v.trim()) && /^(LABEL|A|BUTTON)$/.test(el.tagName)) {
        // On the roles form only the one right goes, never the whole box it sits in.
        if (el.closest('.role-access-card')) { el.style.display = 'none'; return; }
        var box = el.closest('.form-group, .col-md-4, .col-md-6, .col-sm-12, .col-lg-4, li'); if (box && !box.closest('#gk-sidenav')) box.style.display = 'none';
        else if (el.tagName !== 'LABEL') el.style.display = 'none';
      }
    });
    (root.querySelectorAll ? root : document).querySelectorAll('input[placeholder], textarea[placeholder]').forEach(function (e) { var v = word(e.placeholder); if (v !== e.placeholder) e.placeholder = v; });
    (root.querySelectorAll ? root : document).querySelectorAll('option').forEach(function (o) { if (/^(Chef|Waiter|4010 Room income|Room income)$/.test(o.text.trim()) && !o.selected) o.remove(); });
    if (root === document.body) document.title = word(document.title);
  }
  function productForm() {
    var sale = document.querySelector('input[name="sale_price"]');
    if (!sale || !document.querySelector('select[name="product_type"]')) return;
    var hideField = function (sel) {
      var el = document.querySelector(sel); if (!el) return;
      var box = el.closest('.col-md-4, .col-sm-12, .col-md-6, .col-lg-4, .form-group'); (box || el).style.display = 'none';
    };
    ['input[name="sale_price_take_away"]', '#sale_price_delivery', 'input[name="calories"]', 'select[name="veg_item"]',
     'select[name="beverage_item"]'].forEach(hideField);
    var follow = function () {
      var ta = document.querySelector('input[name="sale_price_take_away"]'); if (ta) ta.value = sale.value;
      var dl = document.getElementById('sale_price_delivery'); if (dl) dl.value = sale.value;
      document.querySelectorAll('input[name="sale_price_delivery_json[]"]').forEach(function (d) { if (!d.value) d.value = sale.value; });
    };
    sale.addEventListener('input', follow); follow();
    var form = sale.form; if (form) form.addEventListener('submit', follow, true);
    var cat = document.querySelector('select[name="ing_category_id"]');
    if (cat && !cat.value) {
      for (var i = 0; i < cat.options.length; i++) {
        if (/^products$/i.test(cat.options[i].text.trim())) { cat.value = cat.options[i].value; if (window.jQuery) jQuery(cat).trigger('change'); break; }
      }
    }
  }
  function hideBox(el) { var b = el && (el.closest('.col-md-3, .col-lg-3, .col-md-4, .col-lg-4, .col-md-6') || el.closest('.form-group')); if (b) b.style.display = 'none'; }
  // Settings: what a shop never sets is hidden; a charge that is already set stays in view, because it is added to sales.
  function settingsPage() {
    var g = function (n) { return document.querySelector('[name="' + n + '"]'); };
    if (!g('default_order_type')) return;
    ['default_order_type', 'default_order_type_delivery_p', 'default_waiter', 'place_order_tooltip', 'pre_or_post_payment', 'split_bill', 'kot_print_online_self_order'].forEach(function (n) { hideBox(g(n)); });
    ['service_amount', 'take_away_service_charge', 'delivery_amount'].forEach(function (n) { var e = g(n); if (e && !(parseFloat(e.value) > 0)) hideBox(e); });
    var z = g('zatca_otp'), cur = g('currency');   // electronic invoices of Saudi Arabia
    if (z && !z.value && cur && !/SAR|ر/.test(cur.value)) { var c = z.closest('.card, .panel, fieldset') || z.closest('.row'); if (c) c.style.display = 'none'; }
  }
  // Outlets: one selling price for each item, and no kind of business to pick.
  function outletPage() {
    var form = document.querySelector('form input[name="outlet_name"]'); form = form && form.form; if (!form) return;
    ['gk_business_type', 'default_waiter'].forEach(function (n) { hideBox(form.querySelector('[name="' + n + '"]')); });
    form.querySelectorAll('input[name^="price_"]').forEach(function (p) {
      var id = (p.name.match(/^price_(\d+)$/) || [])[1]; if (!id) return;
      var l = p.parentElement.querySelector('label'); if (l) l.textContent = 'Selling price'; p.placeholder = 'Selling price';
      var others = [].slice.call(form.querySelectorAll('[name="price_ta_' + id + '"], [name="price_de_' + id + '"], [name="sale_price_delivery_json' + id + '[]"]'));
      others.forEach(function (o) {
        var b = o.closest('.outlet-price-field'); if (!b) return; b.style.display = 'none';
        if (b.previousElementSibling && b.previousElementSibling.tagName === 'LABEL' && !b.previousElementSibling.querySelector('input')) b.previousElementSibling.style.display = 'none';
      });
      var follow = function () { others.forEach(function (o) { o.value = p.value; }); };
      p.addEventListener('input', follow); follow();
    });
  }
  // Roles and rights: no boxes for restaurant-only modules, and no kitchens column in the staff list.
  function staffPages() {
    document.querySelectorAll('.role-access-card').forEach(function (c) {
      var b = c.querySelector('label b'); if (!b) return;
      if (/^(Kitchens?|Waiter|Served by|Tables?|Areas?(\/Floors)?|Reservation Setting|Self Order Setting|Modifiers?|Pre-?made (Food|items)|Kitchen Performance Report|Stock items|Stock item category|Stock category|Production( Report)?|Tips Report|Service\/Delivery Charge Report|Pre-packed items|Common Menu|Website Order Setting|Delivery Partners?)$/i.test(b.textContent.trim())) c.parentElement.style.display = 'none';
    });
    document.querySelectorAll('table th').forEach(function (th) {
      if (!/^Kitchens$/.test(th.textContent.trim())) return;
      var t = th.closest('table'), n = [].indexOf.call(th.parentElement.children, th) + 1, st = document.createElement('style');
      if (!t.id) t.id = 'gk-staff-table';
      st.textContent = '#' + t.id + ' tr > :nth-child(' + n + '){display:none}'; document.head.appendChild(st);
    });
  }
  var busy = false;
  function run() {
    swap(document.body); productForm(); settingsPage(); outletPage(); staffPages();
    // Tables, popups and lists that load later (DataTables, ajax) get the same words.
    new MutationObserver(function (ms) {
      if (busy) return; busy = true;
      ms.forEach(function (m) { m.addedNodes.forEach(function (nd) { if (nd.nodeType === 1) swap(nd); else if (nd.nodeType === 3 && nd.parentElement) swap(nd.parentElement); }); });
      busy = false;
    }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
