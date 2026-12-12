// Gokatale POS for Windows.
// The till, back office and reports are the Gokatale website (same features and rights as on the web),
// opened in an app window that adds what a browser cannot do well on a till:
//   - silent printing: receipts go to the receipt printer and kitchen tickets (KOT) to the kitchen printer,
//     with no print dialog;
//   - a friendly "no internet" screen that reconnects by itself (the POS keeps selling offline once loaded,
//     and sends the sales when the internet is back);
//   - automatic updates from Super admin > App releases (/api/v1/app/update);
//   - WhatsApp, maps and other outside links open in the normal browser.
const { app, BrowserWindow, Menu, ipcMain, shell, dialog, net } = require('electron');
const path = require('path');
const fs = require('fs');
const crypto = require('crypto');
const { spawn } = require('child_process');

const DEFAULT_SERVER = 'https://gokatale.tech';
const PARTITION = 'persist:gokatale';
let win = null;
let cfgPath = '';
let cfg = {};

/* ------------------------------------------------------------------ settings */

function loadCfg() {
  cfgPath = path.join(app.getPath('userData'), 'config.json');
  try { cfg = JSON.parse(fs.readFileSync(cfgPath, 'utf8')); } catch (e) { cfg = {}; }
  cfg = Object.assign({ server: DEFAULT_SERVER, silent: true, receiptPrinter: '', kitchenPrinter: '', receiptCopies: 1, kitchenCopies: 1,
    deviceId: crypto.randomUUID(), channel: 'stable', zoom: 1 }, cfg);
  saveCfg();
}
function saveCfg() { try { fs.writeFileSync(cfgPath, JSON.stringify(cfg, null, 2)); } catch (e) {} }
function server() { return String(process.env.GK_SERVER || cfg.server || DEFAULT_SERVER).replace(/\/+$/, ''); }
function sameSite(url) { try { return new URL(url).origin === new URL(server()).origin; } catch (e) { return false; } }

/* ------------------------------------------------------------------ windows */

const webPrefs = () => ({ preload: path.join(__dirname, 'preload.js'), partition: PARTITION, contextIsolation: true, nodeIntegration: false, spellcheck: false });

function guard(contents) {
  // Print pop-ups (about:blank) and pages of the site open inside the app; anything else in the browser.
  contents.setWindowOpenHandler(({ url }) => {
    if (url === 'about:blank' || url === '' || sameSite(url)) {
      return { action: 'allow', overrideBrowserWindowOptions: { width: 420, height: 680, autoHideMenuBar: true, show: true, title: 'Gokatale POS', icon: icon(), webPreferences: webPrefs() } };
    }
    if (/^(https?|mailto|tel|whatsapp):/i.test(url)) shell.openExternal(url);
    return { action: 'deny' };
  });
  contents.on('will-navigate', (e, url) => {
    if (!sameSite(url) && !url.startsWith('file:') && !url.startsWith('about:')) { e.preventDefault(); shell.openExternal(url); }
  });
  // Ctrl + / Ctrl - / Ctrl 0 on any keyboard layout or the number pad.
  contents.on('before-input-event', (e, i) => {
    if (i.type !== 'keyDown' || !i.control || i.alt) return;
    if (i.key === '+' || i.key === '=' || i.code === 'NumpadAdd') { zoom(0.1); e.preventDefault(); }
    else if (i.key === '-' || i.code === 'NumpadSubtract') { zoom(-0.1); e.preventDefault(); }
    else if (i.key === '0' || i.code === 'Numpad0') { zoom(0); e.preventDefault(); }
  });
  contents.on('did-create-window', (child) => { guard(child.webContents); child.setMenuBarVisibility(false); });
}

function icon() { return path.join(__dirname, 'icon.png'); }

function createWindow() {
  win = new BrowserWindow({ width: 1366, height: 820, minWidth: 900, minHeight: 600, show: false, title: 'Gokatale POS', icon: icon(),
    backgroundColor: '#0b3d2c', autoHideMenuBar: true, webPreferences: webPrefs() });
  win.maximize();
  win.once('ready-to-show', () => win.show());
  guard(win.webContents);
  win.webContents.on('did-fail-load', (_e, code, desc, url, isMain) => {
    if (!isMain || code === -3) return;   // -3 = navigation replaced by another one
    win.loadFile(path.join(__dirname, 'offline.html'), { query: { to: url && url.startsWith('http') ? url : server() + '/Authentication/index', why: desc } });
  });
  // Zoom (Ctrl + / Ctrl - / Ctrl 0 / Ctrl + mouse wheel) is kept for next time.
  win.webContents.on('did-finish-load', () => win.webContents.setZoomFactor(Number(cfg.zoom) || 1));
  win.webContents.on('zoom-changed', (_e, dir) => zoom(dir === 'in' ? 0.1 : -0.1));
  win.webContents.on('page-title-updated', (e) => { e.preventDefault(); win.setTitle('Gokatale POS'); });
  win.loadURL(server() + '/Authentication/index');
}

function settingsWindow() {
  const w = new BrowserWindow({ width: 560, height: 640, parent: win, modal: true, title: 'Gokatale POS settings', icon: icon(), autoHideMenuBar: true,
    webPreferences: { preload: path.join(__dirname, 'settings-preload.js'), contextIsolation: true } });
  w.loadFile(path.join(__dirname, 'settings.html'));
}

function zoom(step) {
  const f = step === 0 ? 1 : Math.min(2.5, Math.max(0.5, Math.round(((Number(cfg.zoom) || 1) + step) * 10) / 10));
  cfg.zoom = f; saveCfg();
  BrowserWindow.getAllWindows().forEach((w) => { if (!w.isDestroyed() && w.webContents.getURL().startsWith('http')) w.webContents.setZoomFactor(f); });
}

function buildMenu() {
  const t = [
    { label: 'Gokatale POS', submenu: [
      { label: 'Home', accelerator: 'Alt+Home', click: () => win && win.loadURL(server() + '/Authentication/index') },
      { label: 'Open POS', accelerator: 'F2', click: () => win && win.loadURL(server() + '/POSChecker/posAndWaiterMiddleman') },
      { type: 'separator' },
      { label: 'Printers and settings…', accelerator: 'Ctrl+Shift+P', click: settingsWindow },
      { label: 'Check for updates', click: () => checkUpdate(true) },
      { type: 'separator' },
      { label: 'Quit', accelerator: 'Ctrl+Q', role: 'quit' },
    ] },
    { label: 'View', submenu: [
      { role: 'reload', accelerator: 'F5' }, { role: 'togglefullscreen', accelerator: 'F11' },
      { type: 'separator' }, { label: 'Zoom in', accelerator: 'Ctrl+=', click: () => zoom(0.1) },
      { label: 'Zoom in', accelerator: 'Ctrl+Shift+=', visible: false, click: () => zoom(0.1) },
      { label: 'Zoom in', accelerator: 'Ctrl+numadd', visible: false, click: () => zoom(0.1) },
      { label: 'Zoom out', accelerator: 'Ctrl+-', click: () => zoom(-0.1) },
      { label: 'Zoom out', accelerator: 'Ctrl+numsub', visible: false, click: () => zoom(-0.1) },
      { label: 'Actual size', accelerator: 'Ctrl+0', click: () => zoom(0) },
      { label: 'Actual size', accelerator: 'Ctrl+num0', visible: false, click: () => zoom(0) },
      { type: 'separator' }, { role: 'toggleDevTools', accelerator: 'Ctrl+Shift+I', visible: false },
    ] },
    { label: 'Help', submenu: [
      { label: 'Get help on WhatsApp or by ticket', click: () => win && win.loadURL(server() + '/support') },
      { label: 'About Gokatale POS', click: () => dialog.showMessageBox(win, { type: 'info', title: 'Gokatale POS', message: 'Gokatale POS ' + app.getVersion(), detail: 'Connected to ' + server() }) },
    ] },
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(t));
}

/* ------------------------------------------------------------------ printing */

// The page asks to print (window.print in the receipt or kitchen ticket pop-up): print to the right printer.
ipcMain.handle('gk:print', async (e, kind) => {
  const contents = e.sender;
  const kot = kind === 'kot';
  const device = kot ? cfg.kitchenPrinter : cfg.receiptPrinter;
  const copies = Math.max(1, Number(kot ? cfg.kitchenCopies : cfg.receiptCopies) || 1);
  if (process.env.GK_PRINT_LOG) {   // used by the automatic test: note the job instead of printing
    fs.appendFileSync(process.env.GK_PRINT_LOG, kind + ' ' + (await contents.executeJavaScript('document.body.innerText.length')) + '\n');
  }
  const ok = process.env.GK_PRINT_LOG ? true : await new Promise((resolve) => {
    contents.print({ silent: !!cfg.silent, printBackground: true, deviceName: device || undefined, copies, margins: { marginType: 'none' } },
      (success) => resolve(success));
  });
  const owner = BrowserWindow.fromWebContents(contents);
  if (owner && owner !== win && !owner.isDestroyed()) setTimeout(() => { if (!owner.isDestroyed()) owner.close(); }, 400);
  return ok;
});

ipcMain.handle('gk:info', () => ({ version: app.getVersion(), server: server() }));

// Settings window.
ipcMain.handle('set:get', async () => ({ cfg, printers: (await (win || BrowserWindow.getAllWindows()[0]).webContents.getPrintersAsync()).map((p) => ({ name: p.name, isDefault: p.isDefault })), version: app.getVersion() }));
ipcMain.handle('set:save', (_e, c) => {
  const before = server();
  ['receiptPrinter', 'kitchenPrinter'].forEach((k) => { cfg[k] = String(c[k] || ''); });
  cfg.silent = !!c.silent;
  cfg.receiptCopies = Math.min(5, Math.max(1, Number(c.receiptCopies) || 1));
  cfg.kitchenCopies = Math.min(5, Math.max(1, Number(c.kitchenCopies) || 1));
  cfg.channel = c.channel === 'beta' ? 'beta' : 'stable';
  if (c.server && /^https?:\/\/[^\s]+$/i.test(c.server)) cfg.server = c.server.replace(/\/+$/, '');
  saveCfg();
  if (server() !== before && win) win.loadURL(server() + '/Authentication/index');
  return true;
});
ipcMain.handle('set:test', async (_e, which) => {
  const device = which === 'kot' ? cfg.kitchenPrinter : cfg.receiptPrinter;
  const w = new BrowserWindow({ show: false, webPreferences: { partition: PARTITION } });
  const html = '<html><body style="font-family:Arial;width:72mm;margin:0;padding:6px"><h3 style="margin:0 0 6px">Gokatale POS</h3><p>Test print: '
    + (which === 'kot' ? 'kitchen printer' : 'receipt printer') + '</p><p>' + new Date().toLocaleString() + '</p><p>If you can read this, printing works.</p></body></html>';
  await w.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
  return new Promise((resolve) => w.webContents.print({ silent: true, deviceName: device || undefined, margins: { marginType: 'none' } }, (ok, err) => { w.destroy(); resolve(ok ? 'ok' : (err || 'failed')); }));
});
ipcMain.handle('offline:retry', () => true);

/* ------------------------------------------------------------------ updates */

let updating = false;
async function checkUpdate(manual) {
  if (updating) return;
  try {
    const u = server() + '/api/v1/app/update?platform=windows&version=' + encodeURIComponent(app.getVersion()) + '&device_id=' + encodeURIComponent(cfg.deviceId) + '&channel=' + cfg.channel;
    const r = await net.fetch(u, { headers: { Accept: 'application/json' } });
    const j = await r.json();
    if (!j.ok || !j.update_available || !j.latest || !j.latest.download_url) {
      if (manual) dialog.showMessageBox(win, { type: 'info', message: 'Gokatale POS is up to date (' + app.getVersion() + ').' });
      return;
    }
    if (!app.isPackaged) { if (manual) dialog.showMessageBox(win, { message: 'Version ' + j.latest.version + ' is available (updates install only in the installed app).' }); return; }
    updating = true;
    const file = path.join(app.getPath('temp'), 'Gokatale-POS-Setup-' + j.latest.version.replace(/[^0-9.]/g, '') + '.exe');
    const res = await net.fetch(j.latest.download_url);
    if (!res.ok) throw new Error('download failed (' + res.status + ')');
    const buf = Buffer.from(await res.arrayBuffer());
    if (j.latest.sha256 && crypto.createHash('sha256').update(buf).digest('hex') !== String(j.latest.sha256).toLowerCase()) throw new Error('the download was damaged; it will try again later');
    fs.writeFileSync(file, buf);
    const buttons = j.mandatory ? ['Install now'] : ['Install now', 'Later'];
    const { response } = await dialog.showMessageBox(win, { type: 'info', buttons, defaultId: 0, cancelId: 1, title: 'Update ready',
      message: 'Gokatale POS ' + j.latest.version + ' is ready to install.', detail: (j.latest.notes || '').slice(0, 600) + '\n\nThe app closes for a moment and opens again. Sales waiting to be sent are kept.' });
    if (response === 0) {
      spawn(file, [], { detached: true, stdio: 'ignore' }).unref();
      app.quit();
    } else updating = false;
  } catch (e) {
    updating = false;
    if (manual) dialog.showMessageBox(win, { type: 'warning', message: 'Could not check for updates.', detail: String(e.message || e) });
  }
}

/* ------------------------------------------------------------------ start */

if (!app.requestSingleInstanceLock()) {
  app.quit();
} else {
  app.on('second-instance', () => { if (win) { if (win.isMinimized()) win.restore(); win.focus(); } });
  app.whenReady().then(() => {
    app.setAppUserModelId('tech.gokatale.pos');
    loadCfg();
    buildMenu();
    createWindow();
    setTimeout(() => checkUpdate(false), 15000);
    setInterval(() => checkUpdate(false), 6 * 3600 * 1000);
  });
  app.on('window-all-closed', () => app.quit());
}
