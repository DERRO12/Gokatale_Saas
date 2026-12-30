// Receipt and kitchen ticket (KOT) pages, printed silently by the app.
const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

function money(n, co) {
  const p = Number(co.precision || 0);
  const parts = Number(n || 0).toFixed(p).split('.');
  parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, co.thousands_separator || ',');
  const v = parts.join(co.decimals_separator || '.');
  return co.currency_position === 'After Amount' ? v + ' ' + (co.currency || '') : (co.currency || '') + ' ' + v;
}

const lineAmount = (it) => Number(it.menu_price_with_discount || 0) + String(it.modifiers_price || '').split(',').reduce((a, x) => a + (Number(x) || 0), 0);

const TYPES = { 1: 'Dine in', 2: 'Take away', 3: 'Delivery' };

function page(width, body) {
  const w = width === '56mm' ? '52mm' : '72mm';
  return `<!DOCTYPE html><html><head><meta charset="utf-8"><style>
    @page { margin: 0; } body { margin: 0; padding: 4px 6px; width: ${w}; font: 12px/1.35 Arial, sans-serif; color: #000; }
    h1 { font-size: 16px; margin: 2px 0; text-align: center; } .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
    table { width: 100%; border-collapse: collapse; } td { padding: 1px 0; vertical-align: top; } .line { border-top: 1px dashed #000; margin: 5px 0; }
    .big { font-size: 15px; } .muted { font-size: 11px; }
  </style></head><body>${body}</body></html>`;
}

function receipt(sale, cat, opts = {}) {
  const co = cat.company, out = cat.outlet, o = sale.order;
  const rows = o.items.map((it) => `<tr><td>${esc(it.menu_name)}${it.modifiers_name ? `<div class="muted">+ ${esc(it.modifiers_name)}</div>` : ''}${it.item_note ? `<div class="muted">${esc(it.item_note)}</div>` : ''}</td>
    <td class="r">${esc(it.qty)}</td><td class="r">${money(lineAmount(it), co)}</td></tr>`).join('');
  const taxes = (o.sale_vat_objects || []).map((t) => `<tr><td>${esc(t.tax_field_type)}</td><td class="r">${money(t.tax_field_amount, co)}</td></tr>`).join('');
  const pays = (sale.payments || []).map((p) => `<tr><td>${esc(p.name)}</td><td class="r">${money(p.amount, co)}</td></tr>`).join('');
  const body = `
    <h1>${esc(co.business_name)}</h1>
    <div class="c muted">${esc(out.outlet_name !== co.business_name ? out.outlet_name : '')}${out.address ? '<br>' + esc(out.address) : ''}${(out.phone || co.phone) ? '<br>' + esc(out.phone || co.phone) : ''}</div>
    ${co.collect_tax === 'Yes' && co.tax_registration_no ? `<div class="c muted">${esc(co.tax_title)} no: ${esc(co.tax_registration_no)}</div>` : ''}
    <div class="line"></div>
    ${Number(o.due_amount) ? '<div class="c b big">CREDIT RECEIPT</div>' : ''}
    <table><tr><td>Receipt: <b>${esc(o.sale_no)}</b></td></tr><tr><td>${esc(new Date(o.date_time.replace(' ', 'T')).toLocaleString())}</td></tr>
      <tr><td>${co.gk_business_type === 'retail' ? 'Served by ' : esc(TYPES[o.order_type] || '') + (o.orders_table_text ? ' · ' + esc(o.orders_table_text) : '') + ' · '}${esc(o.waiter_name || o.user_name)}</td></tr>
      ${o.customer_name && o.customer_id !== String(co.default_customer) ? `<tr><td>Customer: ${esc(o.customer_name)}</td></tr>` : ''}</table>
    <div class="line"></div>
    <table><tr class="b"><td>Item</td><td class="r">Qty</td><td class="r">Amount</td></tr>${rows}</table>
    <div class="line"></div>
    <table><tr><td>Subtotal</td><td class="r">${money(o.sub_total, co)}</td></tr>
      ${Number(o.total_discount_amount) ? `<tr><td>Discount</td><td class="r">-${money(o.total_discount_amount, co)}</td></tr>` : ''}
      ${taxes}
      <tr class="b big"><td>Total</td><td class="r">${money(o.total_payable, co)}</td></tr>
      ${pays}
      ${Number(o.hidden_change_amount) ? `<tr><td>Change</td><td class="r">${money(o.hidden_change_amount, co)}</td></tr>` : ''}
      ${Number(o.due_amount) ? `${pays ? '' : `<tr><td>Paid</td><td class="r">${money(0, co)}</td></tr>`}<tr class="b"><td>Still to pay</td><td class="r">${money(o.due_amount, co)}</td></tr>` : ''}</table>
    ${Number(o.due_amount) ? '<div class="c muted" style="margin-top:34px;border-top:1px solid #000;padding-top:2px">Customer\'s name and signature</div>' : ''}
    <div class="line"></div>
    ${co.invoice_footer ? `<div class="c">${esc(co.gk_business_type === 'retail' ? co.invoice_footer.replace('dining with us', 'shopping with us') : co.invoice_footer)}</div>` : ''}
    ${opts.copy ? '<div class="c b">COPY</div>' : ''}
    <div class="c muted" style="margin-top:4px">Powered by Gokatale POS · gokatale.tech</div>`;
  return page(co.print_format_invoice, body);
}

function kot(order, kitchenName, items, cat) {
  const rows = items.map((it) => `<tr><td class="big b" style="width:34px">${esc(it.qty)}×</td><td class="big">${esc(it.menu_name)}${it.modifiers_name ? `<div>+ ${esc(it.modifiers_name)}</div>` : ''}${it.item_note ? `<div class="b">→ ${esc(it.item_note)}</div>` : ''}</td></tr>`).join('');
  const body = `<h1>${esc(kitchenName || 'Kitchen')}</h1>
    <div class="c b big">${esc(TYPES[order.order_type] || '')}${order.orders_table_text ? ' · ' + esc(order.orders_table_text) : ''}</div>
    <div class="c">${esc(order.sale_no)} · ${esc(new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }))} · ${esc(order.waiter_name || order.user_name)}</div>
    <div class="line"></div><table data-gk-print="kot">${rows}</table><div class="line"></div>`;
  return page(cat.company.print_format_kot, body);
}

function dayReport(r, cat) {
  const co = cat.company, tr = (a, b, cls) => `<tr class="${cls || ''}"><td>${esc(a)}</td><td class="r">${b}</td></tr>`;
  const body = `<h1>${esc(co.business_name)}</h1><div class="c b">Day report · ${esc(r.day)}</div><div class="c muted">This computer · printed ${esc(new Date().toLocaleString())}</div>
    <div class="line"></div><table>${tr('Sales', r.count)}${tr('Total', money(r.total, co), 'b big')}${r.discount ? tr('Discounts', money(r.discount, co)) : ''}${r.tax ? tr('Tax', money(r.tax, co)) : ''}${r.due ? tr('On credit (not paid)', money(r.due, co)) : ''}</table>
    <div class="line"></div><div class="b">Payments</div><table>${r.payments.map((p) => tr(p.name, money(p.amount, co))).join('')}</table>
    <div class="line"></div><div class="b">Staff</div><table>${r.staff.map((p) => tr(p.name, money(p.amount, co))).join('')}</table>
    <div class="line"></div><div class="b">Items sold</div><table>${r.items.map((i) => tr(i.qty + ' × ' + i.name, money(i.amount, co))).join('')}</table>
    ${r.waiting ? '<div class="line"></div><div class="c b">' + r.waiting + ' sale(s) not yet on the website</div>' : ''}`;
  return page(co.print_format_invoice, body);
}

module.exports = { receipt, kot, dayReport, money, lineAmount };
