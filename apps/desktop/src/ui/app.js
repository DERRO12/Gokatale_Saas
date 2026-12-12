// Till screen of Gokatale POS for Windows. Works from the app's own database; never needs internet to sell.
(function () {
  const $ = (id) => document.getElementById(id);
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const TYPES = [{ id: 1, name: 'Dine in' }, { id: 2, name: 'Take away' }, { id: 3, name: 'Delivery' }];

  let S = null;            // app state (profile, catalog, counts, online...)
  let cat = null;          // catalog from the website (copy kept in the app's database)
  let menus = [];          // sellable items
  let catFilter = 'all';
  let held = [];
  let cart = newCart();

  function newCart() { return { uid: null, label: '', items: [], order_type: null, customer: null, table: null, discount: { type: 'percentage', value: 0 } }; }
  const retail = () => cat && cat.company.gk_business_type === 'retail';
  const co = () => cat.company;
  const money = (n) => {
    const c = co(), p = Number(c.precision || 0);
    const parts = Number(n || 0).toFixed(p).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, c.thousands_separator || ',');
    const v = parts.join(c.decimals_separator || '.');
    return c.currency_position === 'After Amount' ? v + ' ' + c.currency : c.currency + ' ' + v;
  };

  function toast(text, kind) {
    const t = document.createElement('div'); t.className = 'toast ' + (kind || ''); t.textContent = text;
    $('toasts').appendChild(t); setTimeout(() => t.remove(), kind === 'error' ? 6000 : 3000);
  }

  /* ------------------------------------------------------------- start */

  async function boot() {
    S = await gk.call('app:state');
    if (S.signedIn && S.catalog) showTill(); else showLogin();
  }

  gk.on('status', (st) => { if (!S) return; Object.assign(S, st); renderStatus(); });
  gk.on('catalog', (c) => { if (!S) return; S.catalog = c; cat = c; prepareCatalog(); renderCats(); renderItems(); renderTypes(); renderCart(); });
  gk.on('toast', (t) => toast(t.text, t.kind));

  /* ------------------------------------------------------------- sign in */

  let loginTab = 'email';
  function showLogin() {
    $('till').hidden = true; $('login').hidden = false;
    setTimeout(() => (loginTab === 'email' ? document.querySelector('[name=email]') : document.querySelector('[name=code]')).focus(), 50);
  }
  document.querySelectorAll('.tab').forEach((b) => b.onclick = () => {
    loginTab = b.dataset.tab;
    document.querySelectorAll('.tab').forEach((x) => x.classList.toggle('on', x === b));
    document.querySelectorAll('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== loginTab; });
  });
  $('loginForm').onsubmit = async (e) => {
    e.preventDefault();
    const f = new FormData(e.target);
    const data = loginTab === 'email' ? { email: f.get('email'), password: f.get('password') } : { code: f.get('code'), pin: f.get('pin') };
    $('loginErr').hidden = true; $('loginBtn').disabled = true; $('loginBtn').textContent = 'Signing in…';
    const r = await gk.call('auth:login', data);
    $('loginBtn').disabled = false; $('loginBtn').textContent = 'Sign in';
    if (!r.ok) { $('loginErr').textContent = r.error; $('loginErr').hidden = false; return; }
    e.target.reset();
    S = r.state; showTill();
  };
  $('signupLink').onclick = (e) => { e.preventDefault(); gk.call('site:signup'); };
  $('loginSettings').onclick = (e) => { e.preventDefault(); gk.call('settings:open'); };

  /* ------------------------------------------------------------- till */

  async function showTill() {
    cat = S.catalog;
    $('login').hidden = true; $('till').hidden = false;
    prepareCatalog();
    held = await gk.call('held:list');
    cart = newCart();
    renderHeader(); renderStatus(); renderCats(); renderItems(); renderTypes(); renderCart();
    $('search').focus();
  }

  function prepareCatalog() {
    const ids = new Set();
    menus = (cat.menus || []).filter((m) => !(Number(m.is_variation) === 0 && (cat.menus || []).some((v) => String(v.parent_id) === String(m.id))))
      .filter((m) => { if (ids.has(m.id)) return false; ids.add(m.id); return true; });
  }

  function renderHeader() {
    const pr = S.profile;
    const outlet = (pr.outlets || []).find((o) => String(o.id) === String(pr.outlet_id)) || {};
    $('bizName').textContent = pr.restaurant.name;
    $('outletName').textContent = (outlet.outlet_name && outlet.outlet_name !== pr.restaurant.name ? outlet.outlet_name + ' · ' : '') + pr.user.name;
    $('outletAct').hidden = (pr.outlets || []).length < 2;
    $('kotBtn').hidden = retail();
    $('tableBtn').hidden = retail() || !(cat.tables || []).length;
    document.title = 'Gokatale POS · ' + pr.restaurant.name;
  }

  function renderStatus() {
    const p = $('syncPill'), c = S.counts || { waiting: 0, problem: 0 };
    let cls = 'ok', text = 'All sales sent';
    if (S.online === false) { cls = 'off'; text = 'Offline · selling continues' + (c.waiting ? ' · ' + c.waiting + ' waiting' : ''); }
    else if (c.problem) { cls = 'bad'; text = c.problem + ' sale' + (c.problem > 1 ? 's' : '') + ' need attention'; }
    else if (c.waiting) { cls = 'wait'; text = c.waiting + ' sale' + (c.waiting > 1 ? 's' : '') + ' waiting to send'; }
    p.className = 'pill ' + cls; p.textContent = text;
    const n = $('notice');
    if (S.needsLogin) { n.className = 'notice bad'; n.innerHTML = 'The website asks you to sign in again. Selling continues; sales are kept until you do. <a href="#" id="reLogin">Sign in again</a>'; n.hidden = false;
      $('reLogin').onclick = (e) => { e.preventDefault(); showLogin(); }; }
    else if (S.blocked) { n.className = 'notice bad'; n.innerHTML = esc(S.blocked) + ' <a href="#" id="planLink">See my plan</a>'; n.hidden = false;
      $('planLink').onclick = (e) => { e.preventDefault(); gk.call('backoffice:open', 'plan'); }; }
    else n.hidden = true;
    $('heldCount').hidden = !held.length; $('heldCount').textContent = held.length;
  }
  $('syncPill').onclick = () => openSales();

  function renderCats() {
    const cats = (cat.categories || []).filter((c) => menus.some((m) => String(m.category_id) === String(c.id)));
    $('cats').innerHTML = `<button data-c="all" class="${catFilter === 'all' ? 'on' : ''}">All</button>` + cats.map((c) => `<button data-c="${esc(c.id)}" class="${String(catFilter) === String(c.id) ? 'on' : ''}">${esc(c.category_name)}</button>`).join('');
    $('cats').querySelectorAll('button').forEach((b) => b.onclick = () => { catFilter = b.dataset.c; renderCats(); renderItems(); });
  }

  function orderType() { return retail() ? 2 : (cart.order_type || Number(co().default_order_type) || 1); }

  function renderItems() {
    const q = $('search').value.trim().toLowerCase();
    const list = menus.filter((m) => (catFilter === 'all' || String(m.category_id) === String(catFilter))
      && (!q || m.name.toLowerCase().includes(q) || String(m.code || '').toLowerCase() === q || String(m.alternative_name || '').toLowerCase().includes(q)));
    const base = S.server.replace(/\/$/, '') + '/images/';
    $('items').innerHTML = list.length ? list.map((m) => `<button class="item" data-id="${esc(m.id)}">
        ${m.photo && S.online ? `<img src="${esc(base + m.photo)}" alt="" onerror="this.remove()">` : ''}
        <b>${esc(m.name)}</b><span>${money(GkCalc.price(m, cat.outlet, orderType()))}</span></button>`).join('')
      : `<div class="empty">${q ? 'No item matches “' + esc(q) + '”.' : 'No items yet. Add items in the back office, then Refresh items and prices.'}</div>`;
    $('items').querySelectorAll('.item').forEach((b) => b.onclick = () => add(b.dataset.id));
  }

  $('search').oninput = () => renderItems();
  $('search').onkeydown = (e) => {
    if (e.key !== 'Enter') return;
    const q = e.target.value.trim().toLowerCase();
    if (!q) return;
    const exact = menus.find((m) => String(m.code || '').toLowerCase() === q) || menus.filter((m) => m.name.toLowerCase().includes(q))[0];
    if (exact) { add(exact.id); e.target.value = ''; renderItems(); }
  };

  function kitchenOf(m) {
    const k = (cat.kitchen_categories || []).find((x) => String(x.cat_id) === String(m.category_id));
    const kit = k && (cat.kitchens || []).find((x) => String(x.id) === String(k.kitchen_id));
    return kit ? { id: kit.id, name: kit.name } : { id: '', name: '' };
  }

  function add(id) {
    const m = menus.find((x) => String(x.id) === String(id));
    if (!m) return;
    const line = cart.items.find((l) => String(l.id) === String(m.id) && !l.note && !l.sent);
    if (line) line.qty = Number(line.qty) + 1;
    else { const k = kitchenOf(m); cart.items.push({ id: m.id, name: m.name, qty: 1, price: GkCalc.price(m, cat.outlet, orderType()), note: '', taxes: GkCalc.taxesOf(m), kitchen_id: k.id, kitchen_name: k.name }); }
    renderCart();
  }

  function repriceAll() {
    cart.items.forEach((l) => { const m = menus.find((x) => String(x.id) === String(l.id)); if (m) l.price = GkCalc.price(m, cat.outlet, orderType()); });
  }

  function renderTypes() {
    if (retail()) { $('types').innerHTML = ''; return; }
    $('types').innerHTML = TYPES.map((t) => `<button data-t="${t.id}" class="${orderType() === t.id ? 'on' : ''}">${t.name}</button>`).join('');
    $('types').querySelectorAll('button').forEach((b) => b.onclick = () => { cart.order_type = Number(b.dataset.t); repriceAll(); renderTypes(); renderItems(); renderCart(); });
  }

  function totals() { return GkCalc.totals({ ...cart, order_type: orderType() }, co()); }

  function renderCart() {
    const t = totals();
    $('lines').innerHTML = cart.items.length ? t.lines.map((l, i) => `<div class="line">
        <div><div class="nm">${esc(l.name)}</div><div class="nt" data-note="${i}">${l.note ? '✎ ' + esc(l.note) : money(l.price) + ' · add note'}${l.sent ? ' · sent to kitchen' : ''}</div></div>
        <div class="qty"><button data-dec="${i}">−</button><input data-qty="${i}" value="${esc(l.qty)}"><button data-inc="${i}">+</button></div>
        <div class="am">${money(l.amount)}</div></div>`).join('')
      : '<div class="empty">Tap an item to start a sale.</div>';
    $('lines').querySelectorAll('[data-inc]').forEach((b) => b.onclick = () => { cart.items[b.dataset.inc].qty = Number(cart.items[b.dataset.inc].qty) + 1; renderCart(); });
    $('lines').querySelectorAll('[data-dec]').forEach((b) => b.onclick = () => { const l = cart.items[b.dataset.dec]; l.qty = Number(l.qty) - 1; if (l.qty <= 0) cart.items.splice(b.dataset.dec, 1); renderCart(); });
    $('lines').querySelectorAll('[data-qty]').forEach((inp) => inp.onchange = () => { const v = Number(inp.value); if (v > 0) cart.items[inp.dataset.qty].qty = Math.round(v * 1000) / 1000; else cart.items.splice(inp.dataset.qty, 1); renderCart(); });
    $('lines').querySelectorAll('[data-note]').forEach((d) => d.onclick = () => noteDialog(Number(d.dataset.note)));
    $('tSub').textContent = money(t.sub);
    $('tDisc').textContent = t.discount ? '−' + money(t.discount) : money(0);
    $('tTaxRow').hidden = !t.vat.length;
    if (t.vat.length) { $('tTaxName').textContent = t.vat.map((v) => v.tax_field_type).join(', ') + (String(co().tax_type) === '1' ? '' : ' (included)'); $('tTax').textContent = money(t.vatTotal); }
    $('tTotal').textContent = money(t.total);
    $('payBtn').textContent = cart.items.length ? 'Pay ' + money(t.total) : 'Pay';
    $('payBtn').disabled = !cart.items.length;
    $('custName').textContent = cart.customer ? cart.customer.name : 'Walk-in customer';
    $('tableName').textContent = cart.table ? cart.table.name : 'No table';
  }

  /* ------------------------------------------------------------- dialogs */

  function modal(title, html, onOpen) {
    $('mTitle').textContent = title; $('mBody').innerHTML = html; $('modal').hidden = false;
    if (onOpen) onOpen($('mBody'));
  }
  function closeModal() { $('modal').hidden = true; $('mBody').innerHTML = ''; $('search').focus(); }
  $('mClose').onclick = closeModal;
  $('modal').onclick = (e) => { if (e.target === $('modal')) closeModal(); };

  function noteDialog(i) {
    const l = cart.items[i];
    modal('Note for ' + l.name, `<input id="noteIn" value="${esc(l.note)}" placeholder="e.g. no onions, extra hot"><div class="split"><button class="btn primary" id="noteOk">Save</button></div>`, (b) => {
      const inp = b.querySelector('#noteIn'); inp.focus();
      const ok = () => { l.note = inp.value.trim().slice(0, 120); closeModal(); renderCart(); };
      b.querySelector('#noteOk').onclick = ok; inp.onkeydown = (e) => { if (e.key === 'Enter') ok(); };
    });
  }

  $('discBtn').onclick = (e) => {
    e.preventDefault();
    const d = cart.discount;
    modal('Discount', `<div class="row"><select id="dType"><option value="percentage">Percent (%)</option><option value="fixed">Amount (${esc(co().currency)})</option></select>
      <input id="dVal" type="number" min="0" value="${esc(d.value || '')}" placeholder="0"></div><div class="split"><button class="btn" id="dNone">No discount</button><button class="btn primary" id="dOk">Apply</button></div>`, (b) => {
      b.querySelector('#dType').value = d.type; const v = b.querySelector('#dVal'); v.focus();
      const ok = () => { cart.discount = { type: b.querySelector('#dType').value, value: Math.max(0, Number(v.value) || 0) }; closeModal(); renderCart(); };
      b.querySelector('#dOk').onclick = ok; v.onkeydown = (e2) => { if (e2.key === 'Enter') ok(); };
      b.querySelector('#dNone').onclick = () => { cart.discount = { type: 'percentage', value: 0 }; closeModal(); renderCart(); };
    });
  };

  $('custBtn').onclick = () => {
    const list = cat.customers || [];
    modal('Customer', `<input id="cQ" placeholder="Search name or phone"><div class="list" id="cList" style="margin-top:10px;max-height:300px;overflow:auto"></div>
      <h3 style="margin:16px 0 4px;font-size:15px">New customer</h3><div class="row"><input id="cName" placeholder="Name"><input id="cPhone" placeholder="Phone"></div>
      <div class="split"><button class="btn" id="cWalk">Walk-in customer</button><button class="btn primary" id="cAdd">Add customer</button></div>`, (b) => {
      const q = b.querySelector('#cQ');
      const draw = () => {
        const s = q.value.trim().toLowerCase();
        const rows = list.filter((c) => !s || String(c.name).toLowerCase().includes(s) || String(c.phone || '').includes(s)).slice(0, 60);
        b.querySelector('#cList').innerHTML = rows.length ? rows.map((c) => `<div data-id="${esc(c.id)}" style="cursor:pointer"><span class="grow"><b>${esc(c.name)}</b> <span class="muted">${esc(c.phone || '')}</span></span></div>`).join('') : '<div class="muted">No customer found.</div>';
        b.querySelectorAll('#cList [data-id]').forEach((r) => r.onclick = () => { const c = list.find((x) => String(x.id) === r.dataset.id); cart.customer = { id: String(c.id), name: c.name }; closeModal(); renderCart(); });
      };
      q.oninput = draw; draw(); q.focus();
      b.querySelector('#cWalk').onclick = () => { cart.customer = null; closeModal(); renderCart(); };
      b.querySelector('#cAdd').onclick = async () => {
        const r = await gk.call('customer:add', { name: b.querySelector('#cName').value, phone: b.querySelector('#cPhone').value });
        if (!r.ok) return toast(r.error, 'error');
        list.unshift(r.customer); cart.customer = { id: r.customer.id, name: r.customer.name };
        if (r.offline) toast('Customer saved on this computer; it goes to the website with the next sync.');
        closeModal(); renderCart();
      };
    });
  };

  $('tableBtn').onclick = () => {
    const tables = cat.tables || [];
    modal('Table', `<div class="methods">${tables.map((t) => `<button data-id="${esc(t.id)}" class="${cart.table && String(cart.table.id) === String(t.id) ? 'on' : ''}">${esc(t.name)}</button>`).join('')}</div>
      <div class="split"><button class="btn" id="tNone">No table</button></div>`, (b) => {
      b.querySelectorAll('[data-id]').forEach((x) => x.onclick = () => { const t = tables.find((y) => String(y.id) === x.dataset.id); cart.table = { id: t.id, name: t.name }; if (!cart.order_type) cart.order_type = 1; closeModal(); renderTypes(); renderCart(); });
      b.querySelector('#tNone').onclick = () => { cart.table = null; closeModal(); renderCart(); };
    });
  };

  $('clearBtn').onclick = () => {
    if (!cart.items.length) return;
    if (cart.uid && !confirm('Remove this held order?')) return;
    if (cart.uid) gk.call('held:drop', cart.uid).then((h) => { held = h; renderStatus(); });
    cart = newCart(); renderTypes(); renderItems(); renderCart();
  };

  function cartLabel() {
    return cart.label || (cart.table ? cart.table.name : cart.customer ? cart.customer.name : 'Order ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
  }

  async function holdCart(silent) {
    if (!cart.items.length) return;
    cart.label = cartLabel();
    held = await gk.call('held:save', { uid: cart.uid, label: cart.label, cart });
    if (!silent) toast('Held: ' + cart.label);
    cart = newCart(); renderTypes(); renderItems(); renderCart(); renderStatus();
  }
  $('holdBtn').onclick = () => holdCart();

  $('kotBtn').onclick = async () => {
    const fresh = cart.items.filter((l) => !l.sent);
    if (!fresh.length) return toast('Everything in this order was already sent to the kitchen.');
    await gk.call('kot:print', { ...cart, label: cartLabel(), order_type: orderType(), items: fresh });
    cart.items.forEach((l) => { l.sent = true; });
    toast('Sent to the kitchen');
    holdCart(true);
  };

  $('heldBtn').onclick = async () => {
    held = await gk.call('held:list');
    modal('Held orders', held.length ? `<div class="list">${held.map((h) => {
      const t = GkCalc.totals(h.cart, co());
      return `<div><span class="grow"><b>${esc(h.label)}</b><br><span class="muted small">${h.cart.items.length} item(s) · ${esc(new Date(h.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }))}</span></span><b>${money(t.total)}</b><button class="btn primary" data-open="${esc(h.uid)}">Open</button></div>`;
    }).join('')}</div>` : '<p class="muted">No held orders.</p>', (b) => {
      b.querySelectorAll('[data-open]').forEach((x) => x.onclick = async () => {
        if (cart.items.length && !cart.uid) await holdCart(true);
        const h = held.find((y) => y.uid === x.dataset.open);
        cart = { ...newCart(), ...h.cart, uid: h.uid, label: h.label };
        closeModal(); renderTypes(); renderItems(); renderCart();
      });
    });
  };

  /* ------------------------------------------------------------- payment */

  function payDialog() {
    if (!cart.items.length) return;
    const t = totals(), methods = (cat.payment_methods || []).length ? cat.payment_methods : [{ id: co().default_payment || 1, name: 'Cash' }];
    let method = methods.find((m) => String(m.id) === String(co().default_payment)) || methods[0];
    const notes = (cat.denominations || []).map((d) => Number(d.amount)).filter((n) => n > t.total).slice(0, 5);
    modal('Payment', `<div class="pay-total">${money(t.total)}</div>
      <div class="methods">${methods.map((m) => `<button data-m="${esc(m.id)}">${esc(m.name)}</button>`).join('')}</div>
      <label>Amount received</label><input id="given" type="number" min="0" step="any" value="${t.total}">
      <div class="cash"><button data-g="${t.total}">Exact</button>${notes.map((n) => `<button data-g="${n}">${money(n)}</button>`).join('')}</div>
      <div class="change" id="chg"><span>Change</span><b>${money(0)}</b></div>
      <label class="muted small" ${retail() ? 'hidden' : ''}><input type="checkbox" id="payKot" style="width:auto"> Also send new items to the kitchen</label>
      <div class="split"><button class="btn" id="pCancel">Cancel</button><button class="btn primary big" id="pOk">Complete sale (Enter)</button></div>`, (b) => {
      const given = b.querySelector('#given');
      const draw = () => {
        b.querySelectorAll('[data-m]').forEach((x) => x.classList.toggle('on', String(x.dataset.m) === String(method.id)));
        const g = Number(given.value) || 0, c = b.querySelector('#chg');
        if (g >= t.total) { c.className = 'change'; c.innerHTML = `<span>Change</span><b>${money(g - t.total)}</b>`; }
        else { c.className = 'change due'; c.innerHTML = `<span>Still to pay (credit)</span><b>${money(t.total - g)}</b>`; }
      };
      b.querySelectorAll('[data-m]').forEach((x) => x.onclick = () => { method = methods.find((m) => String(m.id) === x.dataset.m); draw(); given.focus(); });
      b.querySelectorAll('[data-g]').forEach((x) => x.onclick = () => { given.value = x.dataset.g; draw(); });
      given.oninput = draw; given.select(); given.focus(); draw();
      const kotBox = b.querySelector('#payKot'); if (kotBox) kotBox.checked = !retail() && S.printKot && cart.items.some((l) => !l.sent);
      b.querySelector('#pCancel').onclick = closeModal;
      const ok = async () => {
        const g = Math.max(0, Number(given.value) || 0);
        if (g < t.total && (!cart.customer || String(cart.customer.id) === String(co().default_customer))) return toast('For a sale on credit, choose the customer first.', 'error');
        const btn = b.querySelector('#pOk'); btn.disabled = true;
        const fresh = cart.items.filter((l) => !l.sent);
        const r = await gk.call('sale:save', { ...cart, order_type: orderType(), given: g, payments: [{ id: method.id, name: method.name, amount: Math.min(g, t.total) }],
          sendKot: !!(kotBox && kotBox.checked && fresh.length) });
        if (!r.ok) { btn.disabled = false; return toast(r.error, 'error'); }
        if (cart.uid) held = await gk.call('held:drop', cart.uid);
        closeModal();
        toast('Sale ' + r.sale_no + ' saved' + (r.change > 0 ? ' · change ' + money(r.change) : ''));
        cart = newCart(); renderTypes(); renderItems(); renderCart(); renderStatus();
      };
      b.querySelector('#pOk').onclick = ok;
      given.onkeydown = (e) => { if (e.key === 'Enter') ok(); };
    });
  }
  $('payBtn').onclick = payDialog;

  /* ------------------------------------------------------------- sales list */

  async function openSales(day) {
    day = day || new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    const rows = await gk.call('sales:list', day);
    const total = rows.reduce((a, r) => a + Number(r.total), 0);
    modal('Sales on this computer', `<div class="row" style="align-items:center;margin-bottom:10px"><input type="date" id="sDay" value="${day}" style="max-width:180px">
        <span class="muted">${rows.length} sale(s) · <b>${money(total)}</b></span><button class="btn" id="sSync" style="flex:0 0 auto">Send now</button></div>
      ${rows.length ? `<div class="list">${rows.map((r) => `<div><span class="grow"><b>${esc(r.sale_no)}</b> <span class="muted small">${esc(new Date(r.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }))} · ${esc(r.payment)}${r.customer && r.customer !== 'Walk-in Customer' ? ' · ' + esc(r.customer) : ''}</span>
        ${r.error && r.status !== 'sent' ? `<br><span class="small" style="color:#c0392b">${esc(r.error)}</span>` : ''}</span>
        <span class="badge ${r.status === 'sent' ? '' : r.status === 'problem' ? 'bad' : 'wait'}">${r.status === 'sent' ? 'On the website' : r.status === 'problem' ? 'Problem' : 'Waiting'}</span>
        <b>${money(r.total)}</b><button class="btn" data-re="${esc(r.uid)}">Reprint</button></div>`).join('')}</div>` : '<p class="muted">No sales on this day.</p>'}
      <p class="muted small">Full reports for all tills are in the back office.</p>`, (b) => {
      b.querySelector('#sDay').onchange = (e) => openSales(e.target.value);
      b.querySelector('#sSync').onclick = async () => { await gk.call('sync:now'); openSales(day); };
      b.querySelectorAll('[data-re]').forEach((x) => x.onclick = async () => { await gk.call('sale:reprint', x.dataset.re); toast('Receipt reprinted'); });
    });
  }
  $('salesBtn').onclick = () => openSales();

  /* ------------------------------------------------------------- top menu */

  $('officeBtn').onclick = async () => { const r = await gk.call('backoffice:open', 'overview'); if (r && !r.ok) toast(r.error, 'error'); };
  $('moreBtn').onclick = (e) => { e.stopPropagation(); $('moreMenu').hidden = !$('moreMenu').hidden; };
  document.addEventListener('click', () => { $('moreMenu').hidden = true; });
  $('moreMenu').onclick = async (e) => {
    const act = e.target.dataset.act;
    if (act === 'refresh') { toast('Refreshing items and prices…'); const r = await gk.call('data:refresh'); if (r.ok) { S = r.state; toast('Items and prices are up to date'); } else toast(r.error, 'error'); }
    if (act === 'sync') { S = await gk.call('sync:now'); renderStatus(); toast(S.counts.waiting ? S.counts.waiting + ' sale(s) still waiting' : 'All sales sent'); }
    if (act === 'settings') gk.call('settings:open');
    if (act === 'outlet') {
      const pr = S.profile;
      modal('Switch outlet', `<div class="methods">${pr.outlets.map((o) => `<button data-o="${esc(o.id)}" class="${String(o.id) === String(pr.outlet_id) ? 'on' : ''}">${esc(o.outlet_name)}</button>`).join('')}</div>`, (b) => {
        b.querySelectorAll('[data-o]').forEach((x) => x.onclick = async () => { const r = await gk.call('auth:outlet', x.dataset.o); if (!r.ok) return toast(r.error, 'error'); S = r.state; closeModal(); showTill(); });
      });
    }
    if (act === 'logout') {
      if (!confirm('Sign out of ' + S.profile.restaurant.name + ' on this computer?')) return;
      const r = await gk.call('auth:logout'); if (!r.ok) return toast(r.error, 'error');
      S = await gk.call('app:state'); showLogin();
    }
  };

  /* ------------------------------------------------------------- keys */

  document.addEventListener('keydown', (e) => {
    if ($('till').hidden) return;
    if (e.key === 'Escape' && !$('modal').hidden) { closeModal(); return; }
    if (!$('modal').hidden) return;
    if (e.key === 'F2') { e.preventDefault(); $('search').focus(); $('search').select(); }
    if (e.key === 'F8') { e.preventDefault(); payDialog(); }
    if (e.key === 'F9') { e.preventDefault(); gk.call('sync:now').then((s) => { S = s; renderStatus(); }); }
    if (e.key === 'F3') { e.preventDefault(); $('officeBtn').click(); }
  });

  boot();
})();
