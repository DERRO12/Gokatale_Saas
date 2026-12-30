// Gokatale POS for Windows: a till with its own database on this computer.
//  - Sign in once with the business account (email + password, or business code + PIN).
//  - Items, prices, customers, payment methods and tables are copied from the website into the app's
//    database (SQLite), so selling works with or without internet.
//  - Every sale is saved on the computer first, printed, and sent to the website as soon as there is
//    internet (POST /api/v1/pos/sales; a retry never makes a second sale).
//  - Back office and reports open inside the app, already signed in (POST /api/v1/app/session).
//  - Silent printing (receipt printer, kitchen printers), updates from Super admin > App versions.
const { app, BrowserWindow, Menu, ipcMain, shell, dialog, net, safeStorage } = require('electron');
const path = require('path');
const fs = require('fs');
const crypto = require('crypto');
const { spawn } = require('child_process');
const Db = require('./db');
const Calc = require('./calc');
const Print = require('./receipt');

const DEFAULT_SERVER = 'https://gokatale.tech';
const PARTITION = 'persist:gokatale';
let win = null;
let db = null;
let cfgPath = '';
let cfg = {};
let online = null;          // null = not known yet
let lastError = '';
let needsLogin = false;     // the website refused the saved sign-in (password changed, device removed)
let blocked = '';           // subscription / plan message from the website

/* ------------------------------------------------------------------ settings */

function loadCfg() {
  cfgPath = path.join(app.getPath('userData'), 'config.json');
  try { cfg = JSON.parse(fs.readFileSync(cfgPath, 'utf8')); } catch (e) { cfg = {}; }
  cfg = Object.assign({ server: DEFAULT_SERVER, silent: true, receiptPrinter: '', kitchenPrinter: '', kitchenPrinters: {}, receiptCopies: 1, kitchenCopies: 1,
    printKot: true, deviceId: crypto.randomUUID(), channel: 'stable', zoom: 1, autoUpdate: true }, cfg);
  saveCfg();
}
function saveCfg() { try { fs.writeFileSync(cfgPath, JSON.stringify(cfg, null, 2)); } catch (e) {} }
function server() { return String(process.env.GK_SERVER || cfg.server || DEFAULT_SERVER).replace(/\/+$/, ''); }
function sameSite(url) { try { return new URL(url).origin === new URL(server()).origin; } catch (e) { return false; } }
function icon() { return path.join(__dirname, 'icon.png'); }

/* ------------------------------------------------------------------ sign-in token (encrypted on disk) */

function saveToken(t) {
  const v = safeStorage.isEncryptionAvailable() ? 'enc:' + safeStorage.encryptString(t).toString('base64') : 'raw:' + t;
  db.set('token', v);
}
function token() {
  return unlock(db.get('token'));
}
function unlock(v) {
  if (!v) return '';
  try { return v.startsWith('enc:') ? safeStorage.decryptString(Buffer.from(v.slice(4), 'base64')) : v.slice(4); } catch (e) { return ''; }
}

/* Staff PINs: kept encrypted by Windows, apart from the items, and never given to the till screen. It only learns who has one. */
function takePins(cat) {
  const pins = {};
  (cat.staff || []).forEach((u) => { if (u.login_pin) pins[u.id] = String(u.login_pin); u.has_pin = u.login_pin ? 1 : 0; delete u.login_pin; });
  const t = JSON.stringify(pins);
  db.set('pins', safeStorage.isEncryptionAvailable() ? 'enc:' + safeStorage.encryptString(t).toString('base64') : 'raw:' + t);
  return cat;
}
let wrongPins = 0, pinWait = 0;
function checkPin(id, pin) {
  if (Date.now() < pinWait) return { ok: false, error: 'Too many wrong PINs. Wait ' + Math.ceil((pinWait - Date.now()) / 1000) + ' seconds.' };
  let pins = {};
  try { pins = JSON.parse(unlock(db.get('pins')) || '{}'); } catch (e) {}
  const cat = db.catalog(), u = ((cat && cat.staff) || []).find((x) => pins[x.id] && pins[x.id] === String(pin || '').trim() && (!id || String(x.id) === String(id)));
  if (u) { wrongPins = 0; return { ok: true, id: u.id, name: u.full_name }; }
  if (++wrongPins >= 5) { wrongPins = 0; pinWait = Date.now() + 30000; }
  return { ok: false, error: 'Wrong PIN.' };
}

/* ------------------------------------------------------------------ website calls */

async function api(method, p, body) {
  const headers = { Accept: 'application/json', 'X-Gokatale-App': 'windows/' + app.getVersion() };
  const t = token();
  if (t) headers.Authorization = 'Bearer ' + t;
  if (body) headers['Content-Type'] = 'application/json';
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), 25000);
  let r;
  try {
    r = await net.fetch(server() + '/api/v1/' + p, { method, headers, body: body ? JSON.stringify(body) : undefined, signal: ctrl.signal });
  } catch (e) {
    setOnline(false, 'No internet');
    throw Object.assign(new Error('No internet connection.'), { offline: true });
  } finally { clearTimeout(timer); }
  setOnline(true);
  let j = null;
  try { j = await r.json(); } catch (e) { j = null; }
  if (!j) throw Object.assign(new Error('The website did not answer properly (' + r.status + ').'), { status: r.status });
  // The business was deleted on the website: "waiting" while it can be restored, then "erased".
  if (j.removed) { db.set('removed', j.removed); blocked = j.error; push(); }
  else if (t && r.ok && p !== 'auth/login' && db.get('removed')) { db.del('removed'); blocked = ''; push(); }
  return { status: r.status, j };
}

function setOnline(v, why) {
  if (online !== v) { online = v; push(); }
  if (why) lastError = why;
}

/* ------------------------------------------------------------------ state for the till screen */

function profile() { return db.get('profile'); }

function state() {
  return {
    signedIn: !!token() && !!profile(), profile: profile(), catalog: db.catalog(), counts: db.counts(), online, needsLogin, blocked, removed: db.get('removed'),
    version: app.getVersion(), server: server(), lastSync: db.get('last_sync'), stock: stockNow(), printKot: cfg.printKot, recovered: db.recovered, cart: db.get('cart'),
  };
}
function push() { if (win && !win.isDestroyed()) win.webContents.send('status', { counts: db.counts(), online, needsLogin, blocked, removed: db.get('removed'), lastSync: db.get('last_sync'), stock: stockNow() }); }

/* Shops: what is left of each item. The website counts it; sales made here since that count are taken off. */
function stockNow() {
  const s = db.get('stock');
  if (!s || !s.items) return null;
  const items = { ...s.items };
  Object.entries(db.soldSince(s.at)).forEach(([id, n]) => { if (items[id]) items[id] = [Math.round((items[id][0] - n) * 1000) / 1000, items[id][1]]; });
  return { sell_zero: s.sell_zero, items };
}
// Also asks if an item, price, customer or right was changed on the website, and copies them again only then.
let pulling = false;
async function pullStock() {
  if (pulling || !token() || needsLogin || !db.catalog()) return;
  pulling = true;
  try {
    const at = new Date().toISOString();
    const { status, j } = await api('GET', 'pos/stock?outlet_id=' + profile().outlet_id);
    if (status === 401) { needsLogin = true; push(); return; }
    if (!j.ok) return;
    if (j.version && j.version !== db.get('catalog_version')) { await pullCatalog(); db.set('catalog_version', j.version); }
    else db.set('stock', j.stock ? { ...j.stock, at } : null);
    db.set('last_sync', new Date().toISOString());
    push();
  } finally { pulling = false; }
}

// How often to ask: every 20 seconds while the till is used, every minute when nobody touches it, every 10 seconds when
// the internet is gone, so that waiting sales leave as soon as it is back.
let lastPull = 0, lastUse = Date.now();
function tick() {
  if (!token() || needsLogin) return;
  const wait = online === false ? 10000 : Date.now() - lastUse < 180000 ? 20000 : 60000;
  if (Date.now() - lastPull < wait) return;
  fullSync();
}
function fullSync() { lastPull = Date.now(); return syncNow().then(() => pullStock()).catch(() => {}); }

async function pullCatalog() {
  const at = new Date().toISOString();
  const { status, j } = await api('GET', 'pos/bootstrap?outlet_id=' + (profile() ? profile().outlet_id : ''));
  if (status === 401) { needsLogin = true; push(); throw new Error('Please sign in again.'); }
  if (status === 402 || status === 403) { blocked = j.error || 'Your plan does not include the app.'; push(); throw new Error(blocked); }
  if (!j.ok) throw new Error(j.error || 'Could not load items.');
  blocked = '';
  db.saveCatalog(takePins(j));
  db.set('stock', j.stock ? { ...j.stock, at } : null);
  push();
  if (win && !win.isDestroyed()) win.webContents.send('catalog', db.catalog());
  return j;
}

/* ------------------------------------------------------------------ sales */

function nowLocal() {
  const d = new Date(), z = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${z(d.getMonth() + 1)}-${z(d.getDate())} ${z(d.getHours())}:${z(d.getMinutes())}:${z(d.getSeconds())}`;
}

// Receipt numbers made on this computer: <device letters><yymmdd>-<number of the day>, e.g. DK7261212-004.
function nextSaleNo() {
  const day = nowLocal().slice(2, 10).replace(/-/g, '');
  const seq = db.get('seq') || {};
  const n = (seq.day === day ? seq.n : 0) + 1;
  db.set('seq', { day, n });
  const tag = 'D' + cfg.deviceId.replace(/[^a-z0-9]/gi, '').slice(0, 2).toUpperCase();
  return `${tag}${day}-${String(n).padStart(3, '0')}`;
}

function saveSale(cart) {
  const cat = db.catalog(), pr = profile();
  if (!cat || !pr) throw new Error('Not signed in.');
  if (!cart.items || !cart.items.length) throw new Error('The cart is empty.');
  const t = Calc.totals(cart, cat.company);
  const st = stockNow();
  if (st && !st.sell_zero) {   // the owner's rule: nothing is sold beyond what is left
    const want = {};
    cart.items.forEach((l) => { want[l.id] = (want[l.id] || 0) + Number(l.qty); });
    const short = cart.items.find((l) => st.items[l.id] && want[l.id] > st.items[l.id][0] + 0.0005);
    if (short) throw new Error(short.name + ': only ' + Math.max(0, st.items[short.id][0]) + ' in stock.');
  }
  const uid = crypto.randomUUID();
  const counter = (cat.counters || [])[0] || {};
  const o = Calc.order(cart, t, { company: cat.company, uid, sale_no: nextSaleNo(), date_time: nowLocal(), user_id: pr.user.id, user_name: pr.user.name,
    counter_id: counter.id, counter_name: counter.name, waiter_id: cart.staff && cart.staff.id, waiter_name: cart.staff && cart.staff.name });
  const payments = (cart.payments || []).filter((x) => Number(x.amount) > 0).map((x) => ({ name: x.name, amount: Number(x.amount) }));
  db.addSale({ uid, sale_no: o.sale_no, created_at: new Date().toISOString(), total: t.total, customer: o.customer_name,
    payment: payments.map((x) => x.name).join(', ') || 'On credit', order: o });
  db.del('cart');
  printReceipt({ uid, order: o, payments });
  if (cart.sendKot) printKot(o);
  setTimeout(fullSync, 300);
  push();
  return { uid, sale_no: o.sale_no, total: t.total, change: Number(o.hidden_change_amount) };
}

let syncing = false;
async function syncNow() {
  if (syncing || !token() || needsLogin) return;
  syncing = true;
  try {
    // New customers made while offline are created first, then their sales point at the real customer.
    for (const c of db.newCustomers().filter((x) => !x.server_id)) {
      const { status, j } = await api('POST', 'customers', { name: c.name, phone: c.phone });
      if (status === 401) { needsLogin = true; break; }
      if (j.ok && j.id) db.customerSent(c.uid, j.id);
    }
    const map = Object.fromEntries(db.newCustomers().filter((x) => x.server_id).map((x) => ['new:' + x.uid, String(x.server_id)]));
    for (const s of needsLogin ? [] : db.waitingSales(25)) {
      let order = JSON.parse(s.order_json);
      if (String(order.customer_id).startsWith('new:')) {
        if (!map[order.customer_id]) continue;           // customer not created yet; next round
        order = { ...order, customer_id: map[order.customer_id] };
        db.updateOrder(s.uid, order);
      }
      let status, j;
      try { ({ status, j } = await api('POST', 'pos/sales', { client_uid: s.uid, outlet_id: Number(profile().outlet_id), order })); }
      catch (e) { if (e.offline) throw e; db.markProblem(s.uid, e.message, false); continue; }   // one sale never holds up the others
      if (j.ok) db.markSent(s.uid, j.sale_id);
      else if (status === 401) { needsLogin = true; break; }
      else if (status === 402) { blocked = j.error || 'Subscription ended.'; break; }
      else db.markProblem(s.uid, j.error || ('Error ' + status), status === 403 || status === 422);
    }
    db.set('last_sync', new Date().toISOString());
    db.prune();
  } catch (e) {
    if (!e.offline) lastError = e.message;
  } finally {
    syncing = false;
    push();
  }
}

/* ------------------------------------------------------------------ printing */

async function printHtml(html, deviceName, copies, label) {
  if (process.env.GK_PRINT_LOG) { fs.appendFileSync(process.env.GK_PRINT_LOG, label + ' ' + html.length + ' @' + (deviceName || 'default') + '\n'); return true; }
  const w = new BrowserWindow({ show: false });
  try {
    await w.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
    return await new Promise((resolve) => w.webContents.print({ silent: !!cfg.silent, printBackground: false, deviceName: deviceName || undefined,
      copies: Math.max(1, Number(copies) || 1), margins: { marginType: 'none' } }, (ok, err) => {
      if (!ok && err && !/cancel/i.test(err)) printFailed(label, deviceName, err, () => printHtml(html, deviceName, copies, label));
      resolve(ok);
    }));
  } finally { setTimeout(() => { if (!w.isDestroyed()) w.destroy(); }, 1500); }
}

function printReceipt(sale, copy) {
  return printHtml(Print.receipt(sale, db.catalog(), { copy }), cfg.receiptPrinter, copy ? 1 : cfg.receiptCopies, 'receipt');
}

/* Kitchen printers: each kitchen can have several Windows printers (the same ticket prints on each).
   A kitchen with none chosen here uses the printer named in the back office for that kitchen when Windows
   has a printer with that name, otherwise the default KOT printer. */
let winPrinters = [];
async function loadWinPrinters() { try { if (win && !win.isDestroyed()) winPrinters = (await win.webContents.getPrintersAsync()).map((p) => p.name); } catch (e) {} return winPrinters; }
function ownPrinters(kid) { const v = (cfg.kitchenPrinters || {})[kid]; return (Array.isArray(v) ? v : [v]).map((x) => String(x || '').trim()).filter(Boolean); }
function sitePrinterName(kid, cat) {
  cat = cat || db.catalog();
  const k = cat && (cat.kitchens || []).find((x) => String(x.id) === String(kid));
  const p = k && (cat.printers || []).find((x) => String(x.id) === String(k.printer_id));
  const want = p && String(p.title || '').trim().toLowerCase();
  if (!want) return '';
  return winPrinters.find((n) => n.toLowerCase() === want) || winPrinters.find((n) => n.toLowerCase().includes(want) || want.includes(n.toLowerCase())) || '';
}
function kitchenDevices(kid, cat) {
  const own = ownPrinters(kid);
  if (own.length) return own;
  const s = sitePrinterName(kid, cat);
  return [s || cfg.kitchenPrinter || ''];
}
function kitchenIdByName(name, cat) {
  cat = cat || db.catalog();
  const n = String(name || '').trim().toLowerCase();
  const k = cat && (cat.kitchens || []).find((x) => String(x.name || '').trim().toLowerCase() === n);
  return k ? k.id : null;
}

// A ticket that did not print stays on screen until someone deals with it, with a button to print it again.
function printFailed(label, device, err, again) {
  if (!win || win.isDestroyed()) return;
  try { fs.appendFileSync(path.join(app.getPath('userData'), 'print.log'), new Date().toISOString() + ' FAILED ' + label + ' on ' + (device || 'default printer') + ': ' + err + '\n'); } catch (e) {}
  if (process.platform === 'win32') shell.beep();
  const what = /^kot-/.test(label) ? 'Kitchen ticket (' + label.slice(4) + ')' : label === 'receipt' ? 'Receipt' : label;
  const id = String(++failSeq); failed.set(id, again);
  printerReason(device).then((why) => win.webContents.send('printfail', { id, what, printer: device || 'Windows default printer', reason: why || plainError(err) })).catch(() => {});
}
const failed = new Map(); let failSeq = 0;
function plainError(e) { e = String(e || ''); return /not.*found|invalid.*printer/i.test(e) ? 'not found' : /offline/i.test(e) ? 'offline' : /paper/i.test(e) ? 'out of paper' : e; }

/* Printer state from Windows (offline, out of paper, jammed, paused, not found). Electron does not say, so ask Windows once
   (Get-Printer) and keep the answer for 20 seconds. */
let winState = { at: 0, map: {} };
function windowsPrinterStates() {
  if (Date.now() - winState.at < 20000) return Promise.resolve(winState.map);
  return new Promise((resolve) => {
    require('child_process').execFile('powershell.exe', ['-NoProfile', '-NonInteractive', '-Command',
      'Get-CimInstance Win32_Printer | Select-Object Name,Default,WorkOffline,PrinterStatus,DetectedErrorState | ConvertTo-Json -Compress'], { timeout: 8000, windowsHide: true }, (e, out) => {
      const map = {};
      try { [].concat(JSON.parse(out || '[]') || []).forEach((p) => { map[String(p.Name).toLowerCase()] = { name: p.Name, isDefault: !!p.Default, offline: !!p.WorkOffline, status: Number(p.PrinterStatus), err: Number(p.DetectedErrorState) }; }); } catch (x) {}
      winState = { at: Date.now(), map }; resolve(map);
    });
  });
}
// Win32_Printer DetectedErrorState and PrinterStatus, in plain words (only the ones that stop printing).
const ERRS = { 4: 'out of paper', 6: 'out of ink or toner', 7: 'door open', 8: 'paper jammed', 9: 'offline', 10: 'needs attention', 11: 'output tray full' };
async function printerReason(device) {
  const states = await windowsPrinterStates();
  const names = (win && !win.isDestroyed() ? await win.webContents.getPrintersAsync() : []).map((x) => x.name);
  const st = device ? states[device.toLowerCase()] : Object.values(states).find((x) => x.isDefault);
  if (device && !names.includes(device) && !st) return 'not found on this computer';
  if (!device && !st) return Object.keys(states).length ? 'no Windows default printer' : '';
  if (!st) return '';
  if (st.offline || st.status === 7) return 'offline';
  if (ERRS[st.err]) return ERRS[st.err];
  return st.status === 6 ? 'stopped' : '';
}
async function defaultPrinterName() { const d = Object.values(await windowsPrinterStates()).find((x) => x.isDefault); return d ? d.name : ''; }
// The printers this till uses, and whether each one is ready.
async function printerStatus() {
  const uses = [{ use: 'Receipts and bills', device: cfg.receiptPrinter }];
  const cat = db.catalog();
  if (cfg.printKot && cat && cat.company.gk_business_type !== 'retail') {
    await loadWinPrinters();
    (cat.kitchens || []).forEach((k) => kitchenDevices(k.id, cat).forEach((d) => uses.push({ use: 'Kitchen: ' + k.name, device: d })));
  }
  winState.at = 0;
  const out = [];
  const def = await defaultPrinterName();
  for (const u of uses) { const why = await printerReason(u.device); out.push({ use: u.use, printer: u.device || ('Windows default printer' + (def ? ' (' + def + ')' : '')), ok: !why, problem: why }); }
  return out;
}

// One ticket per kitchen, by the items' categories (Kitchens in the back office).
function printKot(order) {
  if (!cfg.printKot) return;
  const cat = db.catalog();
  if (!cat || cat.company.gk_business_type === 'retail') return;
  const kitchens = cat.kitchens || [];
  const byCat = {};
  (cat.kitchen_categories || []).forEach((k) => { byCat[k.cat_id] = k.kitchen_id; });
  const menus = Object.fromEntries((cat.menus || []).map((m) => [String(m.id), m]));
  const groups = {};
  order.items.forEach((it) => {
    const m = menus[String(it.food_menu_id)];
    const kid = m ? byCat[m.category_id] || (kitchens[0] && kitchens[0].id) : null;
    if (!kid) return;
    (groups[kid] = groups[kid] || []).push(it);
  });
  Object.entries(groups).forEach(([kid, items]) => {
    const k = kitchens.find((x) => String(x.id) === String(kid)) || {};
    const html = Print.kot(order, k.name, items, cat);
    kitchenDevices(kid, cat).forEach((printer) => printHtml(html, printer, cfg.kitchenCopies, 'kot-' + (k.name || kid)));
  });
}
// End-of-day figures from the sales made on this computer (all tills together are in the back office).
function dayReport(day) {
  const rows = db.sales(day).map((r) => db.sale(r.uid));
  const pay = {}, items = {}, staff = {};
  let total = 0, due = 0, disc = 0, tax = 0;
  rows.forEach((s) => {
    const o = s.order;
    total += Number(o.total_payable); due += Number(o.due_amount); disc += Number(o.total_discount_amount); tax += Number(o.total_vat);
    try { JSON.parse(JSON.parse(o.payment_object)).forEach((p) => { pay[p.payment_name] = (pay[p.payment_name] || 0) + Number(p.amount); }); } catch (e) {}
    o.items.forEach((it) => { const k = it.menu_name; items[k] = items[k] || { qty: 0, amount: 0 }; items[k].qty += Number(it.qty); items[k].amount += Print.lineAmount(it); });
    const w = o.waiter_name || o.user_name; staff[w] = (staff[w] || 0) + Number(o.total_payable);
  });
  return { day, count: rows.length, total, due, discount: disc, tax, waiting: rows.filter((s) => s.status !== 'sent').length,
    payments: Object.entries(pay).map(([name, amount]) => ({ name, amount })),
    items: Object.entries(items).map(([name, v]) => ({ name, ...v })).sort((a, b) => b.qty - a.qty),
    staff: Object.entries(staff).map(([name, amount]) => ({ name, amount })) };
}

/* ------------------------------------------------------------------ till screen calls */

const handlers = {
  'app:state': () => state(),
  'auth:login': async (_e, f) => {
    const body = { device_name: require('os').hostname(), device_type: 'windows', app_version: app.getVersion() };
    if (f.code) Object.assign(body, { restaurant_code: String(f.code).trim(), pin: String(f.pin || '').trim() });
    else Object.assign(body, { email: String(f.email || '').trim(), password: String(f.password || '') });
    const prevToken = db.get('token');
    let res;
    try { res = await api('POST', 'auth/login', body); } catch (e) { return { ok: false, error: e.offline ? 'No internet. The first sign-in needs internet; after that the app works offline.' : e.message }; }
    if (!res.j.ok) return { ok: false, error: res.j.error || 'Wrong login details.' };
    const prev = profile();
    if (db.get('removed') === 'erased') { db.leaveUnsent(); db.del('removed'); }
    if (prev && db.counts().waiting && String(prev.restaurant && prev.restaurant.id) !== String(res.j.restaurant && res.j.restaurant.id)) {
      return { ok: false, error: 'This computer still has sales of ' + (prev.restaurant ? prev.restaurant.name : 'another business') + ' waiting to be sent. Connect and let them send first.' };
    }
    saveToken(res.j.token);
    const outlet = (res.j.outlets || []).find((o) => String(o.id) === String(res.j.user.outlet_id)) || (res.j.outlets || [])[0] || {};
    db.set('profile', { user: res.j.user, restaurant: res.j.restaurant, outlets: res.j.outlets, outlet_id: outlet.id, permissions: res.j.permissions, subscription: res.j.subscription });
    needsLogin = false; blocked = '';
    try { await pullCatalog(); } catch (e) { if (prevToken === null) db.del('token'); return { ok: false, error: e.message }; }
    syncNow();
    return { ok: true, state: state() };
  },
  'auth:logout': async () => {
    if (db.get('removed') === 'erased') { db.leaveUnsent(); db.del('removed'); }
    const c = db.counts();
    if (c.waiting || c.problem) return { ok: false, error: 'Some sales are not on the website yet. Connect to the internet and wait until they are sent.' };
    try { await api('POST', 'auth/logout'); } catch (e) {}
    db.wipe();
    return { ok: true };
  },
  'auth:outlet': async (_e, id) => {
    const pr = profile();
    if (!pr || !(pr.outlets || []).some((o) => String(o.id) === String(id))) return { ok: false, error: 'Unknown outlet.' };
    if (db.counts().waiting) return { ok: false, error: 'Send the waiting sales before switching outlet.' };
    db.set('profile', { ...pr, outlet_id: id }); db.del('catalog_version');
    try { await pullCatalog(); } catch (e) { return { ok: false, error: e.message }; }
    return { ok: true, state: state() };
  },
  'data:refresh': async () => { try { await pullCatalog(); await syncNow(); return { ok: true, state: state() }; } catch (e) { return { ok: false, error: e.message, state: state() }; } },
  'sync:now': async () => { await syncNow(); return state(); },
  'net:back': () => { fullSync(); return true; },
  'app:used': () => { lastUse = Date.now(); if (Date.now() - lastPull > 20000) tick(); return true; },
  'sale:save': (_e, cart) => { try { return { ok: true, ...saveSale(cart) }; } catch (e) { return { ok: false, error: e.message }; } },
  'kot:print': (_e, cart) => {
    const cat = db.catalog(), pr = profile();
    const t = Calc.totals(cart, cat.company);
    const o = Calc.order(cart, t, { company: cat.company, uid: crypto.randomUUID(), sale_no: cart.label || 'Order', date_time: nowLocal(), user_id: pr.user.id, user_name: pr.user.name });
    printKot(o);
    return { ok: true };
  },
  'staff:pin': (_e, id, pin) => checkPin(id, pin),
  'cart:save': (_e, c) => { if (c) db.set('cart', c); else db.del('cart'); return true; },
  'held:list': () => db.held(),
  'held:save': (_e, h) => { db.saveHeld(h.uid || crypto.randomUUID(), h.label, h.cart); return db.held(); },
  'held:drop': (_e, uid) => { db.dropHeld(uid); return db.held(); },
  'customer:add': async (_e, c) => {
    const name = String(c.name || '').trim().slice(0, 50), phone = String(c.phone || '').trim().slice(0, 30);
    if (!name) return { ok: false, error: 'Type the customer name.' };
    try {
      const { j } = await api('POST', 'customers', { name, phone });
      if (j.ok) return { ok: true, customer: { id: String(j.id), name, phone } };
    } catch (e) { /* offline: keep it here and create it on the website later */ }
    const uid = crypto.randomUUID();
    db.addCustomer({ uid, name, phone });
    return { ok: true, customer: { id: 'new:' + uid, name, phone }, offline: true };
  },
  'sales:list': (_e, day) => db.sales(day),
  'sale:reprint': (_e, uid) => {
    const s = db.sale(uid);
    if (!s) return false;
    let pay = [];
    try { pay = JSON.parse(JSON.parse(s.order.payment_object)).map((x) => ({ name: x.payment_name, amount: Number(x.amount) })); } catch (e) {}
    printReceipt({ uid, order: s.order, payments: pay }, true);
    return true;
  },
  'report:day': (_e, day) => dayReport(day),
  'report:print': (_e, day) => printHtml(Print.dayReport(dayReport(day), db.catalog()), cfg.receiptPrinter, 1, 'day-report'),
  'backoffice:open': (_e, next) => openSite(next),
  'site:signup': () => { const w = new BrowserWindow({ width: 1100, height: 820, title: 'Create your Gokatale account', icon: icon(), autoHideMenuBar: true, parent: win, webPreferences: sitePrefs() }); guard(w.webContents); w.loadURL(server() + '/signup'); return true; },
  'settings:open': () => { settingsWindow(); return true; },
  'update:button': () => updateButton(),
  'update:state': () => ({ ready: pending ? pending.version : null, portable }),
  'printers:status': () => printerStatus(),
  'print:again': (_e, id) => { const f = failed.get(String(id)); failed.delete(String(id)); if (f) f(); return !!f; },
  'app:zoom': (_e, step) => zoom(step),
};
Object.entries(handlers).forEach(([ch, fn]) => ipcMain.handle(ch, fn));

/* ------------------------------------------------------------------ website window (back office) */

const sitePrefs = () => ({ preload: path.join(__dirname, 'site-preload.js'), partition: PARTITION, contextIsolation: true, nodeIntegration: false });

function guard(contents) {
  contents.setWindowOpenHandler(({ url }) => {
    if (url === 'about:blank' || url === '' || sameSite(url)) {
      return { action: 'allow', overrideBrowserWindowOptions: { width: 420, height: 680, autoHideMenuBar: true, title: 'Gokatale POS', icon: icon(), webPreferences: sitePrefs() } };
    }
    if (/^(https?|mailto|tel|whatsapp):/i.test(url)) shell.openExternal(url);
    return { action: 'deny' };
  });
  contents.on('will-navigate', (e, url) => {
    if (!sameSite(url) && !url.startsWith('file:') && !url.startsWith('data:')) { e.preventDefault(); shell.openExternal(url); }
  });
  contents.on('before-input-event', (e, i) => {
    if (i.type !== 'keyDown' || !i.control || i.alt) return;
    if (i.key === '+' || i.key === '=' || i.code === 'NumpadAdd') { zoom(0.1); e.preventDefault(); }
    else if (i.key === '-' || i.code === 'NumpadSubtract') { zoom(-0.1); e.preventDefault(); }
    else if (i.key === '0' || i.code === 'Numpad0') { zoom(0); e.preventDefault(); }
  });
  contents.on('did-finish-load', () => contents.setZoomFactor(Number(cfg.zoom) || 1));
  contents.on('zoom-changed', (_e, dir) => zoom(dir === 'in' ? 0.1 : -0.1));
  contents.on('did-create-window', (child) => { guard(child.webContents); child.setMenuBarVisibility(false); });
}

let site = null;
async function openSite(next) {
  next = /^[A-Za-z0-9_\-/]{1,120}$/.test(next || '') ? next : 'overview';
  let url;
  try {
    const { status, j } = await api('POST', 'app/session');
    if (status === 401) { needsLogin = true; push(); return { ok: false, error: 'Please sign in again.' }; }
    if (!j.ok) return { ok: false, error: j.error || 'Could not open the back office.' };
    url = j.url + '?next=' + encodeURIComponent(next);
  } catch (e) {
    return { ok: false, error: 'The back office needs internet. Selling keeps working without it.' };
  }
  if (!site || site.isDestroyed()) {
    site = new BrowserWindow({ width: 1300, height: 820, title: 'Gokatale back office', icon: icon(), autoHideMenuBar: true, webPreferences: sitePrefs() });
    guard(site.webContents);
    site.webContents.on('page-title-updated', (e) => { e.preventDefault(); site.setTitle('Gokatale back office'); });
    site.on('closed', () => { site = null; pullCatalog().catch(() => {}); });   // items may have changed
  }
  site.loadURL(url);
  site.show(); site.focus();
  return { ok: true };
}

// Print pop-ups inside the back office (receipts reprinted there) also print silently.
ipcMain.handle('gk:print', async (e, kind, parts) => {
  const contents = e.sender;
  const kot = kind === 'kot';
  if (kot && Array.isArray(parts) && parts.length) {
    if (!winPrinters.length) await loadWinPrinters();
    const cat = db.catalog();
    for (const p of parts.slice(0, 20)) {
      const kid = kitchenIdByName(p.kitchen, cat);
      const devices = kid ? kitchenDevices(kid, cat) : [cfg.kitchenPrinter || ''];
      for (const d of devices) await printHtml(String(p.html || ''), d, cfg.kitchenCopies, 'kot-' + (p.kitchen || 'kitchen'));
    }
    const owner = BrowserWindow.fromWebContents(contents);
    if (owner && owner !== site && owner !== win && !owner.isDestroyed()) setTimeout(() => { if (!owner.isDestroyed()) owner.close(); }, 400);
    return true;
  }
  const device = kot ? cfg.kitchenPrinter : cfg.receiptPrinter, label = kot ? 'kot-kitchen' : 'receipt';
  const html = await contents.executeJavaScript("'<!doctype html>' + document.documentElement.outerHTML.replace(/<script[\\s\\S]*?<\\/script>/gi, '')").catch(() => '');
  // Like the till's own receipts: one that did not print is reported, with a button to print it again.
  const report = (err) => printFailed(label, device, err, () => printHtml(html, device, 1, label));
  let ok = true;
  if (process.env.GK_PRINT_LOG) fs.appendFileSync(process.env.GK_PRINT_LOG, 'site-' + kind + '\n');
  else ok = await new Promise((resolve) => contents.print({ silent: !!cfg.silent, printBackground: true, deviceName: device || undefined, copies: 1, margins: { marginType: 'none' } }, (s, err) => {
    if (!s && err && !/cancel/i.test(err)) report(err);
    resolve(s);
  }));
  const owner = BrowserWindow.fromWebContents(contents);
  if (owner && owner !== site && owner !== win && !owner.isDestroyed()) setTimeout(() => { if (!owner.isDestroyed()) owner.close(); }, 400);
  return ok;
});
ipcMain.handle('gk:info', () => ({ version: app.getVersion(), server: server() }));

/* ------------------------------------------------------------------ main window, menu, zoom */

function createWindow() {
  win = new BrowserWindow({ width: 1366, height: 820, minWidth: 1000, minHeight: 620, show: false, title: 'Gokatale POS', icon: icon(),
    backgroundColor: '#0b3d2c', autoHideMenuBar: true,
    webPreferences: { preload: path.join(__dirname, 'preload.js'), contextIsolation: true, nodeIntegration: false, spellcheck: false } });
  win.maximize();
  win.once('ready-to-show', () => { win.show(); loadWinPrinters(); if (!cfg.setupDone && !token()) setTimeout(settingsWindow, 600); });   // a new till starts in Settings
  guard(win.webContents);
  win.webContents.on('page-title-updated', (e) => e.preventDefault());
  win.loadFile(path.join(__dirname, 'ui', 'index.html'));
}

function zoom(step) {
  const f = step === 0 ? 1 : Math.min(2.5, Math.max(0.5, Math.round(((Number(cfg.zoom) || 1) + step) * 10) / 10));
  cfg.zoom = f; saveCfg();
  BrowserWindow.getAllWindows().forEach((w) => { if (!w.isDestroyed()) w.webContents.setZoomFactor(f); });
  if (win && !win.isDestroyed()) win.webContents.send('zoom', f);
  return f;
}

function settingsWindow() {
  const w = new BrowserWindow({ width: 640, height: 780, parent: win, modal: true, title: 'Settings', icon: icon(), autoHideMenuBar: true,
    webPreferences: { preload: path.join(__dirname, 'settings-preload.js'), contextIsolation: true } });
  w.loadFile(path.join(__dirname, 'settings.html'));
  w.on('closed', () => { if (win && !win.isDestroyed()) win.webContents.send('recheck'); });   // printers may have changed
}

ipcMain.handle('set:get', async () => {
  const def = await defaultPrinterName();
  const printers = (await win.webContents.getPrintersAsync()).map((p) => ({ name: p.name, isDefault: p.name === def }));
  winPrinters = printers.map((p) => p.name);
  const cat = db.catalog();
  const kitchens = cat && cat.company.gk_business_type !== 'retail' ? (cat.kitchens || []).map((k) => ({ id: k.id, name: k.name, own: ownPrinters(k.id), site: sitePrinterName(k.id, cat) })) : [];
  return { cfg, printers, version: app.getVersion(), kitchens, firstRun: !cfg.setupDone && !token(), retail: !!(cat && cat.company.gk_business_type === 'retail') };
});
// Settings > 1. Website > Check: is there a Gokatale website at this address?
ipcMain.handle('set:check', async (_e, s) => {
  s = String(s || '').trim().replace(/\/+$/, '');
  if (!/^https?:\/\/[^\s]+$/i.test(s)) return { ok: false, error: 'The address must start with https://' };
  const ctrl = new AbortController(); const t = setTimeout(() => ctrl.abort(), 12000);
  try {
    const r = await net.fetch(s + '/api/v1/app/update?platform=windows&version=' + encodeURIComponent(app.getVersion()), { headers: { Accept: 'application/json' }, signal: ctrl.signal });
    const j = await r.json().catch(() => null);
    if (!j || typeof j.ok === 'undefined') return { ok: false, error: 'That address answers, but it is not a Gokatale website.' };
    return { ok: true, text: 'Connected to ' + new URL(s).host + '. Press Save, then sign in.' };
  } catch (e) { return { ok: false, error: 'No answer from that address. Check the internet and the spelling.' }; } finally { clearTimeout(t); }
});
ipcMain.handle('set:save', (_e, c) => {
  ['receiptPrinter', 'kitchenPrinter'].forEach((k) => { cfg[k] = String(c[k] || ''); });
  cfg.kitchenPrinters = {};
  if (typeof c.kitchenPrinters === 'object' && c.kitchenPrinters) Object.entries(c.kitchenPrinters).forEach(([k, v]) => {
    const l = (Array.isArray(v) ? v : [v]).map((x) => String(x || '').trim()).filter(Boolean).slice(0, 5);
    if (l.length) cfg.kitchenPrinters[k] = [...new Set(l)];
  });
  cfg.silent = !!c.silent;
  cfg.printKot = !!c.printKot;
  cfg.receiptCopies = Math.min(5, Math.max(1, Number(c.receiptCopies) || 1));
  cfg.kitchenCopies = Math.min(5, Math.max(1, Number(c.kitchenCopies) || 1));
  cfg.channel = c.channel === 'beta' ? 'beta' : 'stable';
  cfg.autoUpdate = c.autoUpdate !== false;
  cfg.setupDone = true;
  const s = String(c.server || '').trim().replace(/\/+$/, '');
  if (s && s !== cfg.server) {
    if (!/^https?:\/\/[^\s]+$/i.test(s)) return { ok: false, error: 'The website address must start with https://' };
    if (token()) return { ok: false, error: 'Sign out first to change the website address.' };
    cfg.server = s;
  }
  saveCfg();
  return { ok: true };
});
ipcMain.handle('set:test', async (_e, which) => {
  const device = which === 'receipt' ? cfg.receiptPrinter : which === 'kitchen' ? cfg.kitchenPrinter : String(which).startsWith('dev:') ? String(which).slice(4) : kitchenDevices(which)[0];
  const html = '<html><body style="font-family:Arial;width:72mm;margin:0;padding:6px"><h3 style="margin:0 0 6px">Gokatale POS</h3><p>Test print: '
    + (which === 'receipt' ? 'receipt printer' : 'kitchen printer') + '</p><p>' + new Date().toLocaleString() + '</p><p>If you can read this, printing works.</p></body></html>';
  const w = new BrowserWindow({ show: false });
  await w.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
  return new Promise((resolve) => w.webContents.print({ silent: true, deviceName: device || undefined, margins: { marginType: 'none' } }, (ok, err) => { w.destroy(); resolve(ok ? 'ok' : (err || 'failed')); }));
});

function buildMenu() {
  const t = [
    { label: 'Gokatale POS', submenu: [
      { label: 'Back office', accelerator: 'F3', click: () => openSite('overview') },
      { label: 'Online orders and QR code', accelerator: 'F4', click: () => openSite('whatsapp-orders') },
      { label: 'Settings (printers)…', accelerator: 'Ctrl+Shift+P', click: settingsWindow },
      { label: 'Send sales now', accelerator: 'F9', click: () => syncNow() },
      { label: 'Check for updates', click: () => updateButton() },
      { type: 'separator' },
      { label: 'Quit', accelerator: 'Ctrl+Q', role: 'quit' },
    ] },
    { label: 'View', submenu: [
      { label: 'Zoom in', accelerator: 'Ctrl+=', click: () => zoom(0.1) },
      { label: 'Zoom out', accelerator: 'Ctrl+-', click: () => zoom(-0.1) },
      { label: 'Actual size', accelerator: 'Ctrl+0', click: () => zoom(0) },
      { role: 'togglefullscreen', accelerator: 'F11' },
      { role: 'reload', accelerator: 'F5' },
      { role: 'toggleDevTools', accelerator: 'Ctrl+Shift+I', visible: false },
    ] },
    { label: 'Help', submenu: [
      { label: 'Get help', click: () => openSite('support') },
      { label: 'About Gokatale POS', click: () => dialog.showMessageBox(win, { type: 'info', title: 'Gokatale POS', message: 'Gokatale POS ' + app.getVersion(),
        detail: 'Website: ' + server() + '\nApp data: ' + db.file }) },
    ] },
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(t));
}

/* ------------------------------------------------------------------ updates */

/* Updates, as in Rojey POS: every till checks about every 10 minutes and downloads a new version in the background (checked
   against its SHA-256, so a broken download is never installed). It then installs by itself, no admin needed: at once when
   nobody is signed in, otherwise as soon as the till is idle (empty cart, no window open, untouched for a minute). The app
   opens again on its own and the person stays signed in. Admins also get an update button on the top bar. */
let updating = false, pending = null, installing = false;
const portable = !!process.env.PORTABLE_EXECUTABLE_DIR;
function pushUpdate() { if (win && !win.isDestroyed()) win.webContents.send('update', { ready: pending ? pending.version : null, portable }); }
async function checkUpdate(manual) {
  if (updating || installing) return pending ? 'ready' : 'busy';
  try {
    const { j } = await api('GET', 'app/update?platform=windows&version=' + encodeURIComponent(app.getVersion()) + '&device_id=' + encodeURIComponent(cfg.deviceId) + '&channel=' + cfg.channel);
    if (!j.ok || !j.update_available || !j.latest || !j.latest.download_url) return 'none';
    if (pending && pending.version === j.latest.version) return 'ready';
    if (!app.isPackaged || portable) return 'available:' + j.latest.version;
    if (!manual && cfg.autoUpdate === false && !j.mandatory) return 'available:' + j.latest.version;
    updating = true;
    const file = path.join(app.getPath('temp'), 'Gokatale-POS-Setup-' + j.latest.version.replace(/[^0-9.]/g, '') + '.exe');
    const res = await net.fetch(j.latest.download_url);
    if (!res.ok) throw new Error('download failed (' + res.status + ')');
    const buf = Buffer.from(await res.arrayBuffer());
    if (j.latest.sha256 && crypto.createHash('sha256').update(buf).digest('hex') !== String(j.latest.sha256).toLowerCase()) throw new Error('the download was damaged; it will try again later');
    fs.writeFileSync(file, buf);
    pending = { version: j.latest.version, file, mandatory: !!j.mandatory };
    updating = false; pushUpdate();
    return 'ready';
  } catch (e) {
    updating = false;
    return 'error:' + String(e.message || e);
  }
}
// Installs quietly and reopens the app (the installer's /S --force-run). Sales waiting on this computer and the sign-in are kept.
function installNow() {
  if (!pending || installing) return false;
  installing = true;
  try { fs.appendFileSync(path.join(app.getPath('userData'), 'update.log'), new Date().toISOString() + ' installing ' + pending.version + '\n'); } catch (e) {}
  spawn(pending.file, ['/S', '--force-run'], { detached: true, stdio: 'ignore' }).unref();
  setTimeout(() => app.quit(), 300);
  return true;
}
async function installWhenIdle() {
  if (!pending || installing) return;
  if (!token()) return installNow();                         // nobody signed in
  if (syncing || !win || win.isDestroyed() || BrowserWindow.getAllWindows().length > 1) return;   // another window open
  const idle = await win.webContents.executeJavaScript('window.gkIdle ? window.gkIdle() : false').catch(() => false);
  if (idle) installNow();
}
// The admins' update button: install a downloaded version now, or look for one.
async function updateButton() {
  if (pending) {
    const { response } = await dialog.showMessageBox(win, { type: 'info', buttons: ['Install now', 'Later'], defaultId: 0, cancelId: 1, title: 'Update ready',
      message: 'Gokatale POS ' + pending.version + ' is ready.', detail: 'The app closes for a moment and opens again by itself. Sales and the sign-in are kept. If you choose Later, it installs by itself when the till is idle.' });
    if (response === 0) installNow();
    return 'ready';
  }
  const r = await checkUpdate(true);
  const msg = r === 'ready' ? null : r === 'none' ? 'Gokatale POS is up to date (' + app.getVersion() + ').'
    : r.startsWith('available:') ? 'Version ' + r.slice(10) + ' is available.' + (portable ? ' This portable copy does not update itself: use the Setup file on tills.' : '')
    : r.startsWith('error:') ? 'Could not check for updates: ' + r.slice(6) : 'Already downloading the new version.';
  if (msg) dialog.showMessageBox(win, { type: r.startsWith('error') ? 'warning' : 'info', message: msg });
  else return updateButton();
  return r;
}

/* ------------------------------------------------------------------ start */

if (process.env.GK_DATA) app.setPath('userData', process.env.GK_DATA);   // tests use their own data folder

if (!app.requestSingleInstanceLock()) {
  app.quit();
} else {
  app.on('second-instance', () => { if (win) { if (win.isMinimized()) win.restore(); win.focus(); } });
  app.whenReady().then(() => {
    app.setAppUserModelId('tech.gokatale.pos');
    loadCfg();
    db = new Db(app.getPath('userData'));
    const old = db.catalog();   // saved by a version that kept PINs with the items
    if (old && (old.staff || []).some((u) => 'login_pin' in u)) db.saveCatalog(takePins(old));
    setTimeout(() => { try { db.backup(); } catch (e) { console.error(e); } }, 60000);
    setInterval(() => { try { db.backup(); } catch (e) { console.error(e); } }, 6 * 3600000);
    buildMenu();
    createWindow();
    setInterval(tick, 5000);
    setInterval(() => { if (token() && !needsLogin) pullCatalog().catch(() => {}); }, 30 * 60000);
    setTimeout(() => { if (token()) pullCatalog().catch(() => {}).then(fullSync); }, 2000);
    setTimeout(() => checkUpdate(false), 20000);
    setInterval(() => checkUpdate(false), 10 * 60000);
    setInterval(installWhenIdle, 15000);
  });
  app.on('window-all-closed', () => app.quit());
}
