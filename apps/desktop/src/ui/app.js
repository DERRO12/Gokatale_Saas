// Till screen of Gokatale POS for Windows. Works from the app's own database; never needs internet to sell.
(function () {
  const $ = (id) => document.getElementById(id);
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const TYPES = [{ id: 1, name: 'Dine in' }, { id: 2, name: 'Take away' }, { id: 3, name: 'Delivery' }];

  let S = null;            // app state (profile, catalog, counts, online...)
  let cat = null;          // catalog from the website (copy kept in the app's database)
  let menus = [];          // items shown on the till (no variations)
  let allMenus = [];       // every item, variations included
  let staff = null;        // who is selling now (staff PIN lock)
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

  gk.on('status', (st) => { if (!S) return; const before = JSON.stringify(S.stock); Object.assign(S, st); renderStatus(); if (cat && !$('till').hidden && JSON.stringify(S.stock) !== before) renderItems(); });
  gk.on('catalog', (c) => { if (!S) return; S.catalog = c; cat = c; prepareCatalog(); renderCats(); renderItems(); renderTypes(); renderCart(); });
  gk.on('toast', (t) => toast(t.text, t.kind));
  gk.on('zoom', (f) => {   // Ctrl and + or -: say the size, one message only
    document.querySelectorAll('.toast.zoom').forEach((t) => t.remove());
    toast('Screen size ' + Math.round(f * 100) + '%', 'zoom');
  });
  window.addEventListener('online', () => gk.call('net:back'));

  /* ------------------------------------------------------------- sign in */

  let loginTab = 'email';
  function showLogin() {
    $('till').hidden = true; $('login').hidden = false;
    // The business code used last on this computer stays, so staff type only their PIN.
    const code = localStorage.getItem('gk_code');
    if (code) document.querySelector('[name=code]').value = code;
    if (code && localStorage.getItem('gk_login_tab') === 'code') { document.querySelector('.tab[data-tab=code]').click(); setTimeout(() => document.querySelector('[name=pin]').focus(), 60); return; }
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
    S = r.state;
    if (S.profile.restaurant.code) localStorage.setItem('gk_code', S.profile.restaurant.code);
    localStorage.setItem('gk_login_tab', loginTab);
    showTill();
  };
  $('signupLink').onclick = (e) => { e.preventDefault(); gk.call('site:signup'); };
  $('loginSettings').onclick = (e) => { e.preventDefault(); gk.call('settings:open'); };

  /* ------------------------------------------------------------- till */

  async function showTill() {
    cat = S.catalog;
    $('login').hidden = true; $('till').hidden = false;
    prepareCatalog();
    held = await gk.call('held:list');
    // A sale that was open when the app closed (power cut, restart) is still there.
    const left = S.cart; S.cart = null;
    cart = left && left.items && left.items.length ? { ...newCart(), ...left } : newCart();
    restoreStaff();
    renderHeader(); renderStatus(); renderCats(); renderItems(); renderTypes(); renderCart();
    if ($('lock').hidden) $('search').focus();
    checkPrinters(false);
    showUpdate(await gk.call('update:state'));
    if (S.recovered) { modal('The till\'s database was repaired', '<p>The file on this computer was damaged, for example by a power cut. ' + (S.recovered === 'backup' ? 'The till went back to its last daily copy.' : 'The till started with a new one.')
      + '</p><p>Please compare today\'s sales here with the back office. The damaged file was kept, so call support if a sale is missing.</p>'); S.recovered = ''; }
  }

  /* ------------------------------------------------------------- printers (as in Rojey POS) */

  // After sign-in: "Printers ready", or a window listing the printers that are off, unplugged, out of paper or missing.
  async function checkPrinters(always) {
    const list = await gk.call('printers:status').catch(() => []);
    const bad = list.filter((p) => !p.ok);
    $('prnDot').hidden = !bad.length;
    if (!always && !bad.length) return toast('Printers ready');
    modal(bad.length ? 'Printer problem' : 'Printers ready', '<table class="prn-list">' + list.map((p) => '<tr><td>' + esc(p.use) + '</td><td>' + esc(p.printer) + '</td><td class="'
      + (p.ok ? 'ok">Ready' : 'bad">' + esc(p.problem)) + '</td></tr>').join('') + '</table>'
      + (bad.length ? '<p class="muted small">Switch the printer on, connect it or add paper, or pick another printer in Settings.</p>' : '')
      + '<div class="split"><button class="btn" id="prnSet">⚙ Settings</button><button class="btn primary" id="prnAgain">Check again</button></div>', (b) => {
      b.querySelector('#prnSet').onclick = () => { closeModal(); gk.call('settings:open'); };
      b.querySelector('#prnAgain').onclick = () => checkPrinters(true);
    });
  }
  $('prnBtn').onclick = () => checkPrinters(true);
  gk.on('recheck', () => { if (!$('till').hidden) checkPrinters(false); });
  $('setBtn').onclick = () => gk.call('settings:open');

  /* ------------------------------------------------------------- updates */
  // Admins see the update button (green dot when a new version is downloaded).
  function showUpdate(u) {
    const admin = !!(S && S.profile && S.profile.user && S.profile.user.role === 'Admin');
    $('updBtn').hidden = !admin; $('updDot').hidden = !(u && u.ready);
    $('updBtn').title = u && u.ready ? 'Version ' + u.ready + ' is ready: click to install now' : 'Check for a new version';
    if (u && u.ready && !showUpdate.told) { showUpdate.told = true; toast('A new version (' + u.ready + ') is ready. It installs by itself when the till is idle.'); }
  }
  gk.on('update', showUpdate);
  $('updBtn').onclick = () => gk.call('update:button');
  // The till is idle (safe to update): nothing in the cart, no window open, nobody has touched it for a minute.
  let lastTouch = Date.now();
  ['mousedown', 'keydown', 'touchstart', 'wheel'].forEach((ev) => document.addEventListener(ev, () => { if (Date.now() - lastTouch > 15000) gk.call('app:used'); lastTouch = Date.now(); }, true));
  window.gkIdle = () => !!($('modal').hidden && !(cart && cart.items && cart.items.length) && Date.now() - lastTouch > 60000);
  // A ticket that did not print: red box at the top right with a beep (main), until someone closes it.
  gk.on('printfail', (f) => {
    const d = document.createElement('div'); d.className = 'prn-fail';
    d.innerHTML = '<b>Printing failed</b>' + esc(f.what) + ' did not print on <b style="display:inline">' + esc(f.printer) + '</b>' + (f.reason ? ' (' + esc(f.reason) + ')' : '') + '.'
      + '<div class="row"><button class="btn primary">Print again</button><button class="btn">Close</button></div>';
    const [again, close] = d.querySelectorAll('button');
    again.onclick = async () => { d.remove(); await gk.call('print:again', f.id); };
    close.onclick = () => d.remove();
    $('prnFails').prepend(d); $('prnDot').hidden = false;
  });

  function prepareCatalog() {
    // Items with sizes/flavours (variations) show once; the size is chosen after tapping.
    const ids = new Set();
    allMenus = (cat.menus || []).filter((m) => { if (ids.has(m.id)) return false; ids.add(m.id); return true; });
    menus = allMenus.filter((m) => !Number(m.parent_id));
  }

  function renderHeader() {
    const pr = S.profile;
    const outlet = (pr.outlets || []).find((o) => String(o.id) === String(pr.outlet_id)) || {};
    $('bizName').textContent = pr.restaurant.name;
    $('outletName').textContent = (outlet.outlet_name && outlet.outlet_name !== pr.restaurant.name ? outlet.outlet_name + ' · ' : '') + (staff ? staff.name : pr.user.name);
    $('lockBtn').hidden = !pinStaff().length;
    $('outletAct').hidden = (pr.outlets || []).length < 2;
    $('kotBtn').hidden = retail();
    $('tableBtn').hidden = retail() || !(cat.tables || []).length;
    $('setBtn').title = retail() ? 'Settings: printers and website (Ctrl+Shift+P)' : 'Settings: printers, kitchens, website (Ctrl+Shift+P)';
    document.title = 'Gokatale POS · ' + pr.restaurant.name;
  }

  function renderStatus() {
    const p = $('syncPill'), c = S.counts || { waiting: 0, problem: 0 };
    let cls = 'ok', text = 'Up to date' + (S.lastSync ? ' · ' + (new Date(S.lastSync).toDateString() === new Date().toDateString() ? '' : new Date(S.lastSync).toLocaleDateString([], { day: 'numeric', month: 'short' }) + ' ') + new Date(S.lastSync).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '');
    if (S.online === false) { cls = 'off'; text = 'Offline · selling continues' + (c.waiting ? ' · ' + c.waiting + ' waiting' : ''); }
    else if (S.needsLogin) { cls = 'bad'; text = 'Sign in again' + (c.waiting ? ' · ' + c.waiting + ' waiting' : ''); }
    else if (S.blocked) { cls = 'bad'; text = 'Not sending' + (c.waiting ? ' · ' + c.waiting + ' waiting' : ''); }
    else if (c.problem) { cls = 'bad'; text = c.problem + ' sale' + (c.problem > 1 ? 's' : '') + ' need attention'; }
    else if (c.waiting) { cls = 'wait'; text = c.waiting + ' sale' + (c.waiting > 1 ? 's' : '') + ' waiting to send'; }
    p.className = 'pill ' + cls; p.textContent = text;
    const n = $('notice');
    if (S.needsLogin) { n.className = 'notice bad'; n.innerHTML = 'The website asks you to sign in again. Selling continues; sales are kept until you do. <a href="#" id="reLogin">Sign in again</a>'; n.hidden = false;
      $('reLogin').onclick = (e) => { e.preventDefault(); showLogin(); }; }
    else if (S.blocked) { n.className = 'notice bad'; n.innerHTML = esc(S.blocked) + (S.removed ? '' : ' <a href="#" id="planLink">See my plan</a>'); n.hidden = false;
      if (!S.removed) $('planLink').onclick = (e) => { e.preventDefault(); gk.call('backoffice:open', 'plan'); }; }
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

  /* Shops: what is left of an item, and the owner's rule about selling at zero stock. */
  const stockOf = (id) => (S.stock && S.stock.items ? S.stock.items[id] : null);
  const num = (n) => String(Math.round(n * 100) / 100).replace(/\B(?=(\d{3})+(?!\d)(?!\.))/g, ',');
  function leftTag(id) {
    const s = stockOf(id);
    if (!s) return '';
    return `<i class="left ${s[0] <= 0 ? 'out' : s[0] <= s[1] ? 'low' : ''}">${s[0] === 0 ? 'Out of stock' : num(s[0]) + (s[0] < 0 ? ' (out of stock)' : ' in stock')}</i>`;
  }
  // May the cart hold this many of an item? `line` is the cart line being changed, left out of the count.
  function room(id, qty, line) {
    const s = stockOf(id);
    if (!s || S.stock.sell_zero) return true;
    const other = cart.items.reduce((a, l) => a + (l !== line && String(l.id) === String(id) ? Number(l.qty) : 0), 0);
    if (other + qty <= s[0] + 0.0005) return true;
    const m = allMenus.find((x) => String(x.id) === String(id));
    toast((m ? m.name : 'This item') + (s[0] > 0 ? ': only ' + num(s[0]) + ' in stock' : ' is out of stock'), 'error');
    return false;
  }

  function renderItems() {
    const q = $('search').value.trim().toLowerCase();
    const list = menus.filter((m) => (catFilter === 'all' || String(m.category_id) === String(catFilter))
      && (!q || m.name.toLowerCase().includes(q) || String(m.code || '').toLowerCase() === q || String(m.alternative_name || '').toLowerCase().includes(q)));
    const base = S.server.replace(/\/$/, '') + '/images/';
    $('items').innerHTML = list.length ? list.map((m) => `<button class="item" data-id="${esc(m.id)}">
        ${m.photo && S.online ? `<img src="${esc(base + m.photo)}" alt="" onerror="this.remove()">` : ''}
        <b>${esc(m.name)}</b><span>${money(GkCalc.price(m, cat.outlet, orderType()))}</span>${leftTag(m.id)}</button>`).join('')
      : `<div class="empty">${q ? 'No item matches “' + esc(q) + '”.' : 'No items yet. Add items in the back office, then Refresh items and prices.'}</div>`;
    $('items').querySelectorAll('.item').forEach((b) => b.onclick = () => add(b.dataset.id));
  }

  $('search').oninput = () => renderItems();
  $('search').onkeydown = (e) => {
    if (e.key !== 'Enter') return;
    const q = e.target.value.trim().toLowerCase();
    if (!q) return;
    const exact = allMenus.find((m) => String(m.code || '').toLowerCase() === q) || menus.filter((m) => m.name.toLowerCase().includes(q))[0];
    if (exact) { add(exact.id); e.target.value = ''; renderItems(); }
  };

  function kitchenOf(m) {
    const k = (cat.kitchen_categories || []).find((x) => String(x.cat_id) === String(m.category_id));
    const kit = k && (cat.kitchens || []).find((x) => String(x.id) === String(k.kitchen_id));
    return kit ? { id: kit.id, name: kit.name } : { id: '', name: '' };
  }

  const variationsOf = (m) => allMenus.filter((v) => String(v.parent_id) === String(m.id));
  const extrasOf = (m) => {
    const ids = (cat.menu_modifiers || []).filter((x) => String(x.food_menu_id) === String(m.id) || String(x.food_menu_id) === String(m.parent_id)).map((x) => String(x.modifier_id));
    return (cat.modifiers || []).filter((x) => ids.includes(String(x.id)));
  };

  // Tap an item: choose the size (variations) and extras (modifiers) when it has them, then add it.
  function add(id) {
    const m = allMenus.find((x) => String(x.id) === String(id));
    if (!m) return;
    const vars = variationsOf(m);
    if (vars.length) {
      return modal(m.name + ': choose', `<div class="methods">${vars.map((v) => `<button data-v="${esc(v.id)}">${esc(v.name.replace(m.name, '').trim() || v.name)}<br><span class="muted small">${money(GkCalc.price(v, cat.outlet, orderType()))}</span>${leftTag(v.id)}</button>`).join('')}</div>`, (b) => {
        b.querySelectorAll('[data-v]').forEach((x) => x.onclick = () => { closeModal(); add(x.dataset.v); });
      });
    }
    const extras = extrasOf(m);
    if (extras.length) {
      return modal(m.name + ': extras', `<div class="list">${extras.map((x) => `<div><label class="grow" style="margin:0;color:inherit;display:flex;gap:10px;align-items:center"><input type="checkbox" value="${esc(x.id)}" style="width:auto"> ${esc(x.name)}</label><b>${Number(x.price) ? '+' + money(x.price) : ''}</b></div>`).join('')}</div>
        <div class="split"><button class="btn" id="xNone">No extras</button><button class="btn primary" id="xOk">Add</button></div>`, (b) => {
        b.querySelector('#xNone').onclick = () => { closeModal(); addLine(m, []); };
        b.querySelector('#xOk').onclick = () => {
          const picked = [...b.querySelectorAll('input:checked')].map((c) => extras.find((x) => String(x.id) === c.value)).map((x) => ({ id: x.id, name: x.name, price: Number(x.price) || 0 }));
          closeModal(); addLine(m, picked);
        };
      });
    }
    addLine(m, []);
  }

  function addLine(m, mods) {
    if (!room(m.id, 1)) return;
    const key = mods.map((x) => x.id).sort().join(',');
    const parent = Number(m.parent_id) ? allMenus.find((p) => String(p.id) === String(m.parent_id)) : null;
    const name = parent && !m.name.includes(parent.name) ? parent.name + ' ' + m.name : m.name;
    const line = cart.items.find((l) => String(l.id) === String(m.id) && !l.note && !l.sent && (l.mods || []).map((x) => x.id).sort().join(',') === key);
    if (line) line.qty = Number(line.qty) + 1;
    else { const k = kitchenOf(parent || m); cart.items.push({ id: m.id, name, qty: 1, price: GkCalc.price(m, cat.outlet, orderType()), note: '', mods, taxes: GkCalc.taxesOf(m), kitchen_id: k.id, kitchen_name: k.name }); }
    renderCart();
  }

  function repriceAll() {
    cart.items.forEach((l) => { const m = allMenus.find((x) => String(x.id) === String(l.id)); if (m) l.price = GkCalc.price(m, cat.outlet, orderType()); });
  }

  function renderTypes() {
    if (retail()) { $('types').innerHTML = ''; return; }
    $('types').innerHTML = TYPES.map((t) => `<button data-t="${t.id}" class="${orderType() === t.id ? 'on' : ''}">${t.name}</button>`).join('');
    $('types').querySelectorAll('button').forEach((b) => b.onclick = () => { cart.order_type = Number(b.dataset.t); repriceAll(); renderTypes(); renderItems(); renderCart(); });
  }

  function totals() { return GkCalc.totals({ ...cart, order_type: orderType() }, co()); }

  let cartSaved = '';
  function keepCart() {
    const c = cart.items.length ? cart : null, s = JSON.stringify(c);
    if (s !== cartSaved) { cartSaved = s; gk.call('cart:save', c); }
  }
  function renderCart() {
    keepCart();
    const t = totals();
    $('lines').innerHTML = cart.items.length ? t.lines.map((l, i) => `<div class="line">
        <div><div class="nm">${esc(l.name)}</div>${(l.mods || []).length ? `<div class="nt">+ ${esc(l.mods.map((x) => x.name).join(', '))}</div>` : ''}<div class="nt" data-note="${i}">${l.note ? '✎ ' + esc(l.note) : money(l.price) + ' · add note'}${l.sent ? ' · sent to kitchen' : ''}</div></div>
        <div class="qty"><button data-dec="${i}">−</button><input data-qty="${i}" value="${esc(l.qty)}"><button data-inc="${i}">+</button></div>
        <div class="am">${money(l.amount)}</div></div>`).join('')
      : '<div class="empty">Tap an item to start a sale.</div>';
    $('lines').querySelectorAll('[data-inc]').forEach((b) => b.onclick = () => { const l = cart.items[b.dataset.inc]; if (room(l.id, Number(l.qty) + 1, l)) l.qty = Number(l.qty) + 1; renderCart(); });
    $('lines').querySelectorAll('[data-dec]').forEach((b) => b.onclick = () => { const l = cart.items[b.dataset.dec]; l.qty = Number(l.qty) - 1; if (l.qty <= 0) cart.items.splice(b.dataset.dec, 1); renderCart(); });
    $('lines').querySelectorAll('[data-qty]').forEach((inp) => inp.onchange = () => { const v = Number(inp.value); const l = cart.items[inp.dataset.qty];
      // A barcode scanned while the cursor stood in the quantity is an item, not a number of pieces.
      const scanned = inp.value.trim().length > 5 && allMenus.find((m) => String(m.code || '').toLowerCase() === inp.value.trim().toLowerCase());
      if (scanned) { renderCart(); add(scanned.id); $('search').focus(); return; }
      if (v > 99999) { toast('That quantity is too big.', 'error'); renderCart(); return; } if (v > 0) { if (room(l.id, v, l)) l.qty = Math.round(v * 1000) / 1000; } else cart.items.splice(inp.dataset.qty, 1); renderCart(); });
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
    modal('Note for ' + l.name, `<input id="noteIn" value="${esc(l.note)}" placeholder="${retail() ? 'e.g. serial number or warranty' : 'e.g. no onions, extra hot'}"><div class="split"><button class="btn primary" id="noteOk">Save</button></div>`, (b) => {
      const inp = b.querySelector('#noteIn'); inp.focus();
      const ok = () => { l.note = inp.value.trim().slice(0, 120); closeModal(); renderCart(); };
      b.querySelector('#noteOk').onclick = ok; inp.onkeydown = (e) => { if (e.key === 'Enter') ok(); };
    });
  }

  // The person selling (PIN) or signed in needs the "give discount" right of their role.
  function mayDiscount() {
    const u = (cat.staff || []).find((x) => String(x.id) === String(staff ? staff.id : S.profile.user.id));
    return !u || u.may_discount === undefined || Number(u.may_discount) === 1;
  }
  $('discBtn').onclick = (e) => {
    e.preventDefault();
    if (!mayDiscount()) return toast('Your role does not allow discounts. Ask the owner.', 'error');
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
    if (cart.uid && !confirm(retail() ? 'Remove this held sale?' : 'Remove this held order?')) return;
    if (cart.uid) gk.call('held:drop', cart.uid).then((h) => { held = h; renderStatus(); });
    cart = newCart(); renderTypes(); renderItems(); renderCart();
  };

  function cartLabel() {
    return cart.label || (cart.table ? cart.table.name : cart.customer ? cart.customer.name : (retail() ? 'Sale ' : 'Order ') + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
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
    modal(retail() ? 'Held sales' : 'Held orders', held.length ? `<div class="list">${held.map((h) => {
      const t = GkCalc.totals(h.cart, co());
      return `<div><span class="grow"><b>${esc(h.label)}</b><br><span class="muted small">${h.cart.items.length} item(s) · ${esc(new Date(h.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }))}</span></span><b>${money(t.total)}</b><button class="btn primary" data-open="${esc(h.uid)}">Open</button></div>`;
    }).join('')}</div>` : '<p class="muted">Nothing is held.</p>', (b) => {
      b.querySelectorAll('[data-open]').forEach((x) => x.onclick = async () => {
        if (cart.items.length && !cart.uid) await holdCart(true);
        const h = held.find((y) => y.uid === x.dataset.open);
        cart = { ...newCart(), ...h.cart, uid: h.uid, label: h.label };
        closeModal(); renderTypes(); renderItems(); renderCart();
      });
    });
  };

  /* ------------------------------------------------------------- payment */

  // Loyalty points need the website's count of them, so they are taken there.
  const payMethods = () => (cat.payment_methods || []).filter((m) => !/loyal|points/i.test(m.name));
  const named = () => !!cart.customer && String(cart.customer.id) !== String(co().default_customer) && !/^walk-?\s?in\b/i.test(cart.customer.name);

  function payDialog() {
    if (!cart.items.length) return;
    const t = totals(), methods = payMethods().length ? payMethods() : [{ id: co().default_payment || 1, name: 'Cash' }];
    let method = methods.find((m) => String(m.id) === String(co().default_payment)) || methods[0];
    const notes = (cat.denominations || []).map((d) => Number(d.amount)).filter((n) => n > t.total).slice(0, 5);
    modal('Payment', `<div class="pay-total">${money(t.total)}</div>
      <div class="methods">${methods.map((m) => `<button data-m="${esc(m.id)}">${esc(m.name)}</button>`).join('')}</div>
      <label>Amount received</label><input id="given" type="number" min="0" step="any" value="${t.total}">
      <div class="cash"><button data-g="${t.total}">Exact</button>${notes.map((n) => `<button data-g="${n}">${money(n)}</button>`).join('')}</div>
      <p class="small" style="margin:8px 0 0"><a href="#" id="splitBtn">Split between payment methods</a></p>
      <div id="splitBox" hidden><div class="list">${methods.map((m) => `<div><span class="grow">${esc(m.name)}</span><input data-split="${esc(m.id)}" type="number" min="0" step="any" placeholder="0" style="max-width:160px"></div>`).join('')}</div></div>
      <div class="change" id="chg"><span>Change</span><b>${money(0)}</b></div>
      <label class="muted small" ${retail() ? 'hidden' : ''}><input type="checkbox" id="payKot" style="width:auto"> Also send new items to the kitchen</label>
      <div class="split"><button class="btn" id="pCancel">Cancel</button>${named() ? '<button class="btn warn big" id="pCredit">Sell on credit</button>' : ''}<button class="btn primary big" id="pOk">Complete sale (Enter)</button></div>`, (b) => {
      const given = b.querySelector('#given');
      let split = false;
      const splitRows = () => [...b.querySelectorAll('[data-split]')].map((i) => ({ m: methods.find((x) => String(x.id) === i.dataset.split), amount: Number(i.value) || 0 })).filter((r) => r.amount > 0);
      const received = () => (split ? splitRows().reduce((a, r) => a + r.amount, 0) : Number(given.value) || 0);
      b.querySelector('#splitBtn').onclick = (e) => {
        e.preventDefault(); split = !split;
        b.querySelector('#splitBox').hidden = !split;
        [given, ...b.querySelectorAll('.methods [data-m], .cash button')].forEach((x) => { x.disabled = split; });
        e.target.textContent = split ? 'Pay with one method' : 'Split between payment methods';
        if (split) { const first = b.querySelector('[data-split]'); first.value = ''; first.focus(); }
        draw();
      };
      b.querySelectorAll('[data-split]').forEach((i) => { i.oninput = () => draw(); i.onkeydown = (e) => { if (e.key === 'Enter') ok(); }; });
      const draw = () => {
        b.querySelectorAll('[data-m]').forEach((x) => x.classList.toggle('on', !split && String(x.dataset.m) === String(method.id)));
        const g = received(), c = b.querySelector('#chg');
        if (g >= t.total) { c.className = 'change'; c.innerHTML = `<span>Change</span><b>${money(g - t.total)}</b>`; }
        else { c.className = 'change due'; c.innerHTML = `<span>Still to pay (credit)</span><b>${money(t.total - g)}</b>`; }
      };
      b.querySelectorAll('[data-m]').forEach((x) => x.onclick = () => { method = methods.find((m) => String(m.id) === x.dataset.m); draw(); given.focus(); });
      b.querySelectorAll('[data-g]').forEach((x) => x.onclick = () => { given.value = x.dataset.g; draw(); });
      given.oninput = draw; given.select(); given.focus(); draw();
      const kotBox = b.querySelector('#payKot'); if (kotBox) kotBox.checked = !retail() && S.printKot && cart.items.some((l) => !l.sent);
      b.querySelector('#pCancel').onclick = closeModal;
      const ok = async (credit) => {
        // On credit: what was typed below the total is paid now, the rest is owed. The untouched full amount means nothing is paid.
        const g = credit === true && !split && received() >= t.total ? 0 : Math.max(0, received());
        if (credit === true && g >= t.total) return toast('The whole amount is typed as paid. Press Complete sale.', 'error');
        if (g < t.total && !named()) return toast('For a sale on credit, choose the customer first.', 'error');
        const btn = b.querySelector('#pOk'); if (btn.disabled) return; btn.disabled = true;
        const fresh = cart.items.filter((l) => !l.sent);
        // Amounts applied to the bill: any change comes out of the cash part (or the first method).
        let payments;
        if (split) {
          const rows = splitRows(); let change = Math.max(0, g - t.total);
          const cashFirst = [...rows].sort((a, z) => (/cash/i.test(z.m.name) ? 1 : 0) - (/cash/i.test(a.m.name) ? 1 : 0));
          cashFirst.forEach((r) => { const take = Math.min(change, r.amount); r.amount -= take; change -= take; });
          payments = rows.filter((r) => r.amount > 0).map((r) => ({ id: r.m.id, name: r.m.name, amount: r.amount }));
          if (!payments.length && credit !== true) { btn.disabled = false; return toast('Type the amount paid with each method.', 'error'); }
        } else payments = [{ id: method.id, name: method.name, amount: Math.min(g, t.total) }];
        const r = await gk.call('sale:save', { ...cart, staff, order_type: orderType(), given: g, payments,
          sendKot: !!(kotBox && kotBox.checked && fresh.length) });
        if (!r.ok) { btn.disabled = false; return toast(r.error, 'error'); }
        if (cart.uid) held = await gk.call('held:drop', cart.uid);
        closeModal();
        toast('Sale ' + r.sale_no + ' saved' + (r.change > 0 ? ' · change ' + money(r.change) : ''));
        cart = newCart(); renderTypes(); renderItems(); renderCart(); renderStatus();
      };
      b.querySelector('#pOk').onclick = () => ok();
      if (b.querySelector('#pCredit')) b.querySelector('#pCredit').onclick = () => ok(true);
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
        <span class="badge ${r.status === 'sent' ? '' : r.status === 'waiting' ? 'wait' : 'bad'}">${r.status === 'sent' ? 'On the website' : r.status === 'problem' ? 'Problem' : r.status === 'removed' ? 'Only on this computer' : 'Waiting'}</span>
        <b>${money(r.total)}</b><button class="btn" data-re="${esc(r.uid)}">Reprint</button></div>`).join('')}</div>` : '<p class="muted">No sales on this day.</p>'}
      <p class="muted small">Full reports for all tills are in the back office.</p>`, (b) => {
      b.querySelector('#sDay').onchange = (e) => openSales(e.target.value);
      b.querySelector('#sSync').onclick = async () => { await gk.call('sync:now'); openSales(day); };
      b.querySelectorAll('[data-re]').forEach((x) => x.onclick = async () => { await gk.call('sale:reprint', x.dataset.re); toast('Receipt reprinted'); });
    });
  }
  $('salesBtn').onclick = () => openSales();

  /* ------------------------------------------------------------- staff lock (PINs from the back office: Users) */

  const pinStaff = () => (cat.staff || []).filter((u) => u.has_pin);
  function restoreStaff() {
    try { const s0 = JSON.parse(localStorage.getItem('gk_staff') || 'null'); staff = s0 && pinStaff().some((u) => String(u.id) === String(s0.id)) ? s0 : null; } catch (e) { staff = null; }
    if (localStorage.getItem('gk_locked') === '1' && pinStaff().length) lock();
  }
  let lockPick = null;
  function lock() {
    localStorage.setItem('gk_locked', '1');
    const list = pinStaff();
    lockPick = list.length === 1 ? list[0] : null;
    $('lockBiz').textContent = S.profile.restaurant.name;
    $('lockStaff').innerHTML = list.map((u) => `<button data-u="${esc(u.id)}" class="${lockPick && lockPick.id === u.id ? 'on' : ''}">${esc(u.full_name)}<br><span class="muted small">${esc(u.designation || '')}</span></button>`).join('');
    $('lockStaff').querySelectorAll('[data-u]').forEach((b) => b.onclick = () => { lockPick = list.find((u) => String(u.id) === b.dataset.u); $('lockStaff').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b)); $('lockPin').focus(); });
    $('lockErr').hidden = true; $('lockPin').value = ''; $('lock').hidden = false;
    setTimeout(() => $('lockPin').focus(), 50);
  }
  $('lockPin').onkeydown = async (e) => {
    if (e.key !== 'Enter') return;
    const u = await gk.call('staff:pin', lockPick ? lockPick.id : null, $('lockPin').value);
    if (!u.ok) { $('lockErr').textContent = u.error; $('lockErr').hidden = false; $('lockPin').value = ''; return; }
    staff = { id: u.id, name: u.name };
    localStorage.setItem('gk_staff', JSON.stringify(staff)); localStorage.removeItem('gk_locked');
    $('lock').hidden = true; renderHeader(); $('search').focus();
    toast('Selling as ' + u.name);
  };
  $('lockBtn').onclick = () => lock();

  /* ------------------------------------------------------------- day report */

  async function openReport(day) {
    day = day || new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    const r = await gk.call('report:day', day);
    const rows = (list) => list.map((x) => `<div><span class="grow">${esc(x.name)}</span><b>${money(x.amount)}</b></div>`).join('') || '<div class="muted">None</div>';
    modal('Day report', `<div class="row" style="align-items:center;margin-bottom:10px"><input type="date" id="rDay" value="${day}" style="max-width:180px"><span class="muted">This computer</span><button class="btn primary" id="rPrint" style="flex:0 0 auto">Print</button></div>
      <div class="pay-total">${money(r.total)}</div><p class="muted" style="text-align:center;margin-top:-8px">${r.count} sale(s)${r.due ? ' · ' + money(r.due) + ' on credit' : ''}${r.discount ? ' · ' + money(r.discount) + ' discounts' : ''}</p>
      <h3 style="font-size:15px;margin:12px 0 6px">Payments</h3><div class="list">${rows(r.payments)}</div>
      <h3 style="font-size:15px;margin:12px 0 6px">Staff</h3><div class="list">${rows(r.staff)}</div>
      <h3 style="font-size:15px;margin:12px 0 6px">Items sold</h3><div class="list">${r.items.map((i) => `<div><span class="grow">${esc(i.qty)} × ${esc(i.name)}</span><b>${money(i.amount)}</b></div>`).join('') || '<div class="muted">None</div>'}</div>
      ${r.waiting ? `<p class="err">${r.waiting} sale(s) are not on the website yet.</p>` : ''}<p class="muted small">Reports for all tills and days are in the back office.</p>`, (b) => {
      b.querySelector('#rDay').onchange = (e) => openReport(e.target.value);
      b.querySelector('#rPrint').onclick = async () => { await gk.call('report:print', day); toast('Day report printed'); };
    });
  }

  /* ------------------------------------------------------------- top menu */

  $('officeBtn').onclick = async () => { const r = await gk.call('backoffice:open', 'overview'); if (r && !r.ok) toast(r.error, 'error'); };
  $('moreBtn').onclick = (e) => { e.stopPropagation(); $('moreMenu').hidden = !$('moreMenu').hidden; };
  document.addEventListener('click', () => { $('moreMenu').hidden = true; });
  $('moreMenu').onclick = async (e) => {
    const act = e.target.dataset.act;
    if (act === 'refresh') { toast('Refreshing items and prices…'); const r = await gk.call('data:refresh'); if (r.ok) { S = r.state; toast('Items and prices are up to date'); } else toast(r.error, 'error'); }
    if (act === 'sync') { S = await gk.call('sync:now'); renderStatus(); toast(S.counts.waiting ? S.counts.waiting + ' sale(s) still waiting' : 'All sales sent'); }
    if (act === 'bigger' || act === 'smaller') { e.stopPropagation(); gk.call('app:zoom', act === 'bigger' ? 0.1 : -0.1); }
    if (act === 'settings') gk.call('settings:open');
    if (act === 'report') openReport();
    if (act === 'outlet') {
      const pr = S.profile;
      modal('Switch outlet', `<div class="methods">${pr.outlets.map((o) => `<button data-o="${esc(o.id)}" class="${String(o.id) === String(pr.outlet_id) ? 'on' : ''}">${esc(o.outlet_name)}</button>`).join('')}</div>`, (b) => {
        b.querySelectorAll('[data-o]').forEach((x) => x.onclick = async () => { const r = await gk.call('auth:outlet', x.dataset.o); if (!r.ok) return toast(r.error, 'error'); S = r.state; closeModal(); showTill(); });
      });
    }
    if (act === 'logout') {
      if (!confirm('Sign out of ' + S.profile.restaurant.name + ' on this computer?')) return;
      const r = await gk.call('auth:logout'); if (!r.ok) return toast(r.error, 'error');
      localStorage.removeItem('gk_staff'); localStorage.removeItem('gk_locked'); staff = null;
      S = await gk.call('app:state'); showLogin();
    }
  };

  /* ------------------------------------------------------------- keys */

  document.addEventListener('keydown', (e) => {
    if ($('till').hidden || !$('lock').hidden) return;
    if (e.key === 'Escape' && !$('modal').hidden) { closeModal(); return; }
    if (!$('modal').hidden) return;
    // Typing or scanning always goes to the search box, also just after an item or a button was tapped.
    if (e.key.length === 1 && e.key !== ' ' && !e.ctrlKey && !e.altKey && !e.metaKey && !/^(INPUT|SELECT|TEXTAREA)$/.test(e.target.tagName)) { $('search').value = ''; $('search').focus(); }
    if (e.key === 'F2') { e.preventDefault(); $('search').focus(); $('search').select(); }
    if (e.key === 'F8') { e.preventDefault(); payDialog(); }
    if (e.key === 'F9') { e.preventDefault(); gk.call('sync:now').then((s) => { S = s; renderStatus(); }); }
    if (e.key === 'F3') { e.preventDefault(); $('officeBtn').click(); }
  });

  boot();
})();
