// Cart totals and the Restora order format. Used by the till screen (totals shown) and by the app
// (the sale saved and sent to the website), so both always agree.
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.GkCalc = factory();
}(typeof self !== 'undefined' ? self : this, function () {
  const round = (n, p) => { const f = Math.pow(10, p); return Math.round((Number(n) || 0) * f) / f; };
  const fix = (n, p) => round(n, p).toFixed(p);

  /** Price of a menu item for an order type (1 dine in, 2 take away, 3 delivery) in this outlet. */
  function price(menu, outlet, type) {
    let prices = {};
    try { prices = JSON.parse(outlet.food_menu_prices || '{}') || {}; } catch (e) { prices = {}; }
    const row = prices['tmp' + menu.id];
    if (row) {
      const p = String(row).split('||');
      const v = Number(p[type === 2 ? 1 : type === 3 ? 2 : 0]);
      if (!isNaN(v) && p[0] !== '') return v;
    }
    return Number(type === 2 ? menu.sale_price_take_away || menu.sale_price : type === 3 ? menu.sale_price_delivery || menu.sale_price : menu.sale_price) || 0;
  }

  function taxesOf(menu) {
    try { const t = JSON.parse(menu.tax_information || '[]'); return Array.isArray(t) ? t : []; } catch (e) { return []; }
  }

  /**
   * cart: { items: [{ id, name, qty, price, note, taxes }], order_type, discount: { type: 'fixed'|'percentage', value } }
   * company: bootstrap company (collect_tax, tax_type 1 = added on top, otherwise included, precision)
   */
  function totals(cart, company) {
    const p = Number(company.precision || 0);
    const collect = company.collect_tax === 'Yes';
    const exclusive = String(company.tax_type) === '1';
    let sub = 0, qty = 0;
    const lines = cart.items.map((it) => {
      const unitMods = (it.mods || []).reduce((a, m) => a + Number(m.price || 0), 0);
      const itemAmount = round(Number(it.price) * Number(it.qty), p);
      const modsAmount = round(unitMods * Number(it.qty), p);
      const amount = round(itemAmount + modsAmount, p);
      sub += amount; qty += Number(it.qty);
      return { ...it, amount, itemAmount, modsAmount };
    });
    sub = round(sub, p);
    const d = cart.discount || {};
    let discount = 0;
    if (Number(d.value) > 0) discount = d.type === 'percentage' ? round(sub * Math.min(100, Number(d.value)) / 100, p) : Math.min(sub, round(d.value, p));
    const ratio = sub > 0 ? (sub - discount) / sub : 0;
    const vat = {};
    lines.forEach((l) => {
      l.vat = [];
      if (!collect) return;
      (l.taxes || []).forEach((t) => {
        const base = l.amount * ratio, pct = Number(t.tax_field_percentage) || 0;
        const amt = exclusive ? base * pct / 100 : base - base / (1 + pct / 100);
        l.vat.push({ ...t, item_vat_amount_for_unit_item: fix(amt / l.qty, p), item_vat_amount_for_all_quantity: fix(amt, p) });
        const name = t.tax_field_name || 'Tax';
        vat[name] = (vat[name] || 0) + amt;
      });
    });
    const vatList = Object.keys(vat).map((k, i) => ({ tax_field_id: String(i + 1), tax_field_type: k, tax_field_amount: fix(vat[k], p) }));
    const vatTotal = round(Object.values(vat).reduce((a, b) => a + b, 0), p);
    const total = round(sub - discount + (collect && exclusive ? vatTotal : 0), p);
    return { lines, qty, sub, discount, vat: vatList, vatTotal, total };
  }

  /** The order JSON the website's POS sends (Sale/push_online), for a paid sale. */
  function order(cart, t, ctx) {
    const p = Number(ctx.company.precision || 0);
    const paid = round((cart.payments || []).reduce((a, x) => a + Number(x.amount || 0), 0), p);
    const given = Number(cart.given || 0) > 0 ? round(cart.given, p) : paid;
    const due = Math.max(0, round(t.total - paid, p));
    const change = Math.max(0, round(given - t.total, p));
    const pay = (cart.payments || []).filter((x) => Number(x.amount) > 0).map((x) => ({ payment_id: String(x.id), payment_name: x.name, usage_point: fix(x.amount, p), amount: fix(x.amount, p) }));   // amounts applied to the bill; cash handed over is cart.given
    const items = t.lines.map((l, i) => ({
      food_menu_id: String(l.id), cart_row_key: 'cart_' + l.id + '_' + Date.now() + '_' + i, is_print: '1', is_kot_print: '1', menu_name: l.name,
      kitchen_id: l.kitchen_id ? String(l.kitchen_id) : '', kitchen_name: l.kitchen_name || '', is_free: '0', rounding_amount_hidden: '0',
      item_vat: l.vat, menu_discount_value: '', discount_type: 'fixed', menu_price_without_discount: fix(l.itemAmount, p), menu_unit_price: fix(l.price, p),
      qty: String(l.qty), tmp_qty: String(l.qty), p_qty: '0', item_previous_id: '', item_cooking_done_time: '', item_cooking_start_time: '',
      item_cooking_status: '', item_type: '', menu_price_with_discount: fix(l.itemAmount, p), item_discount_amount: '0',
      modifiers_id: (l.mods || []).map((m) => m.id).join(','), modifiers_name: (l.mods || []).map((m) => m.name).join(', '),
      modifiers_price: (l.mods || []).map((m) => fix(Number(m.price) * Number(l.qty), p)).join(','), modifier_vat: '', item_note: l.note || '', discount_reason: '', menu_combo_items: '',
    }));
    const dt = ctx.date_time;
    return {
      sale_no: ctx.sale_no, is_merge: '', is_online_order: '', edit_sale_id: '0', waiter_app_status: 'No',
      hidden_given_amount: fix(given, p), hidden_change_amount: fix(change, p), counter_id: String(ctx.counter_id || ''), counter_name: ctx.counter_name || '',
      random_code: ctx.uid.replace(/-/g, '').slice(0, 15), token_number: '', customer_id: String(cart.customer ? cart.customer.id : ctx.company.default_customer || 1),
      customer_address: '', customer_gst_number: '', status: 'Pending', user_name: ctx.user_name, user_id: String(ctx.user_id), zatca_invoice_value: '',
      customer_name: cart.customer ? cart.customer.name : 'Walk-in Customer', delivery_partner_id: '', self_order_table_id: '0', self_order_table_person: '',
      rounding_amount_hidden: '0', previous_due_tmp: '', waiter_id: String(ctx.waiter_id || ctx.user_id), waiter_name: ctx.waiter_name || ctx.user_name,
      open_invoice_date_hidden: dt.slice(0, 10), total_items_in_cart: String(t.lines.length), total_items_in_cart_qty: String(t.qty),
      sub_total: fix(t.sub, p), sale_date: dt.slice(0, 10), date_time: dt, order_time: dt.slice(11), charge_type: 'service',
      total_vat: fix(t.vatTotal, p), total_payable: fix(t.total, p), total_item_discount_amount: '0', sub_total_with_discount: fix(t.sub - t.discount, p),
      sub_total_discount_amount: fix(t.discount, p), total_discount_amount: fix(t.discount, p), delivery_charge: '', tips_amount: '',
      delivery_charge_actual_charge: '', tips_amount_actual_charge: '0',
      sub_total_discount_value: cart.discount && Number(cart.discount.value) > 0 ? String(cart.discount.value) : '',
      sub_total_discount_type: cart.discount && cart.discount.type === 'fixed' ? 'fixed' : 'percentage',
      order_type: String(cart.order_type || 2), order_status: 3, sale_vat_objects: t.vat,
      orders_table: [{ table_id: cart.table ? String(cart.table.id) : '', persons: '' }], table_id: cart.table ? String(cart.table.id) : '',
      orders_table_text: cart.table ? cart.table.name : '', items,
      payment_method_type: pay[0] ? pay[0].payment_id : String(ctx.company.default_payment || ''), paid_amount: fix(Math.min(paid, t.total), p), due_amount: fix(due, p),
      is_multi_currency: '', multi_currency: '', multi_currency_rate: '', multi_currency_amount: '',
      payment_object: JSON.stringify(JSON.stringify(pay)), paid_date_time: dt, send_sms_status: '', send_email_status: '', send_whatsapp_status: '',
    };
  }

  return { price, taxesOf, totals, order, round, fix };
}));
