/* Retail shops and supermarkets: the stock and product pages come from a restaurant system, so
   rename restaurant words to shop words and, on the product form, hide fields a shop never uses
   (take-away and delivery prices follow the selling price). Loaded only for retail businesses. */
(function () {
  var words = [
    [/^Add Food Menu$/i, 'Add product'], [/^Edit Food Menu$/i, 'Edit product'], [/^Food Menus?$/i, 'Products'],
    [/^Food Menu Type$/i, 'Product type'], [/^Ingredients?$/i, 'Products'], [/^Ingredient\s*\(Code\)$/i, 'Product (code)'],
    [/^Ingredient Category$/i, 'Stock category'], [/^Sale Price \(Dine In\)$/i, 'Selling price'], [/^Purchase Price$/i, 'Buying price'],
    [/^Low Quantity$/i, 'Warn me when stock is below'], [/^Add Purchase$/i, 'Receive stock'], [/^Edit Purchase$/i, 'Edit stock received'],
    [/^Purchases?$/i, 'Stock received'], [/^Food Menu Sales$/i, 'Product sales'], [/^Consumption Report$/i, 'Products sold']
  ];
  function swap(root) {
    var els = (root || document).querySelectorAll('.content-wrapper h1, .content-wrapper h2, .content-wrapper h3, .content-wrapper label, .content-wrapper th, .content-wrapper .box-title, .content-wrapper option, .gk-tb-title');
    for (var i = 0; i < els.length; i++) {
      var el = els[i];
      for (var n = el.firstChild; n; n = n.nextSibling) {
        if (n.nodeType !== 3) continue;
        var t = n.nodeValue.trim().replace(/\s*\*$/, '');
        if (!t) continue;
        for (var w = 0; w < words.length; w++) {
          if (words[w][0].test(t)) { n.nodeValue = n.nodeValue.replace(t, words[w][1]); break; }
        }
      }
    }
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
  function run() { swap(); productForm(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
