// The app's own database (SQLite file in the user's app data folder). Everything the till needs to sell
// without internet lives here: the last copy of items/prices/customers/staff from the website, open
// (held) orders, and every sale until the website has confirmed it.
const { DatabaseSync } = require('node:sqlite');
const path = require('path');

class Db {
  constructor(dir) {
    this.file = path.join(dir, 'gokatale.db');
    this.d = new DatabaseSync(this.file);
    this.d.exec(`
      PRAGMA journal_mode = WAL;
      PRAGMA synchronous = NORMAL;
      CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT);
      CREATE TABLE IF NOT EXISTS catalog (id INTEGER PRIMARY KEY CHECK (id = 1), data TEXT NOT NULL, fetched_at TEXT NOT NULL);
      CREATE TABLE IF NOT EXISTS sales (
        uid TEXT PRIMARY KEY, sale_no TEXT NOT NULL, created_at TEXT NOT NULL, total REAL NOT NULL,
        customer TEXT, payment TEXT, order_json TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'waiting',          -- waiting | sent | problem | removed (its business was erased from Gokatale)
        server_id INTEGER, error TEXT, tries INTEGER NOT NULL DEFAULT 0, sent_at TEXT);
      CREATE INDEX IF NOT EXISTS sales_status ON sales (status, created_at);
      CREATE TABLE IF NOT EXISTS held (
        uid TEXT PRIMARY KEY, label TEXT, cart_json TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
      CREATE TABLE IF NOT EXISTS customers_new (
        uid TEXT PRIMARY KEY, name TEXT NOT NULL, phone TEXT, server_id INTEGER, created_at TEXT NOT NULL);
    `);
  }

  get(k, def = null) { const r = this.d.prepare('SELECT v FROM meta WHERE k = ?').get(k); return r ? JSON.parse(r.v) : def; }
  set(k, v) { this.d.prepare('INSERT INTO meta (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v').run(k, JSON.stringify(v)); }
  del(k) { this.d.prepare('DELETE FROM meta WHERE k = ?').run(k); }

  catalog() { const r = this.d.prepare('SELECT data, fetched_at FROM catalog WHERE id = 1').get(); return r ? { ...JSON.parse(r.data), fetched_at: r.fetched_at } : null; }
  saveCatalog(data) {
    this.d.prepare('INSERT INTO catalog (id, data, fetched_at) VALUES (1, ?, ?) ON CONFLICT(id) DO UPDATE SET data = excluded.data, fetched_at = excluded.fetched_at')
      .run(JSON.stringify(data), new Date().toISOString());
  }

  addSale(s) {
    this.d.prepare('INSERT INTO sales (uid, sale_no, created_at, total, customer, payment, order_json) VALUES (?, ?, ?, ?, ?, ?, ?)')
      .run(s.uid, s.sale_no, s.created_at, s.total, s.customer || '', s.payment || '', JSON.stringify(s.order));
  }
  waitingSales(limit = 20) { return this.d.prepare("SELECT * FROM sales WHERE status IN ('waiting', 'problem') ORDER BY created_at LIMIT ?").all(limit); }
  markSent(uid, serverId) { this.d.prepare("UPDATE sales SET status = 'sent', server_id = ?, error = NULL, sent_at = ? WHERE uid = ?").run(serverId, new Date().toISOString(), uid); }
  markProblem(uid, err, hard) {
    this.d.prepare('UPDATE sales SET status = ?, error = ?, tries = tries + 1 WHERE uid = ?').run(hard ? 'problem' : 'waiting', String(err).slice(0, 500), uid);
  }
  // Pieces of each item sold here that a stock count from the website (taken at the time given) does not know yet.
  soldSince(at) {
    const n = {};
    this.d.prepare("SELECT order_json FROM sales WHERE status IN ('waiting', 'problem') OR sent_at > ?").all(at).forEach((r) => {
      JSON.parse(r.order_json).items.forEach((i) => { n[i.food_menu_id] = (n[i.food_menu_id] || 0) + Number(i.qty); });
    });
    return n;
  }
  updateOrder(uid, order) { this.d.prepare('UPDATE sales SET order_json = ? WHERE uid = ?').run(JSON.stringify(order), uid); }
  sales(day) {
    return this.d.prepare("SELECT uid, sale_no, created_at, total, customer, payment, status, error, server_id FROM sales WHERE substr(created_at, 1, 10) = ? ORDER BY created_at DESC").all(day);
  }
  sale(uid) { const r = this.d.prepare('SELECT * FROM sales WHERE uid = ?').get(uid); return r ? { ...r, order: JSON.parse(r.order_json) } : null; }
  counts() {
    const r = this.d.prepare("SELECT SUM(status = 'waiting') AS waiting, SUM(status = 'problem') AS problem FROM sales").get();
    return { waiting: Number(r.waiting || 0), problem: Number(r.problem || 0) };
  }
  // Sent sales older than 60 days are removed from the computer (the website keeps them).
  // The business was erased from Gokatale: its unsent sales can never be sent. They stay listed here, but no longer hold up the till.
  leaveUnsent() { this.d.exec("UPDATE sales SET status = 'removed', error = NULL WHERE status IN ('waiting', 'problem')"); }
  prune() { this.d.prepare("DELETE FROM sales WHERE status IN ('sent', 'removed') AND created_at < ?").run(new Date(Date.now() - 60 * 864e5).toISOString()); }

  held() { return this.d.prepare('SELECT uid, label, cart_json, created_at, updated_at FROM held ORDER BY created_at').all().map((r) => ({ ...r, cart: JSON.parse(r.cart_json) })); }
  saveHeld(uid, label, cart) {
    const now = new Date().toISOString();
    this.d.prepare('INSERT INTO held (uid, label, cart_json, created_at, updated_at) VALUES (?, ?, ?, ?, ?) ON CONFLICT(uid) DO UPDATE SET label = excluded.label, cart_json = excluded.cart_json, updated_at = excluded.updated_at')
      .run(uid, label || '', JSON.stringify(cart), now, now);
  }
  dropHeld(uid) { this.d.prepare('DELETE FROM held WHERE uid = ?').run(uid); }

  addCustomer(c) { this.d.prepare('INSERT INTO customers_new (uid, name, phone, created_at) VALUES (?, ?, ?, ?)').run(c.uid, c.name, c.phone || '', new Date().toISOString()); }
  newCustomers() { return this.d.prepare('SELECT * FROM customers_new ORDER BY created_at').all(); }
  customerSent(uid, id) { this.d.prepare('UPDATE customers_new SET server_id = ? WHERE uid = ?').run(id, uid); }

  wipe() { this.d.exec('DELETE FROM catalog; DELETE FROM held; DELETE FROM customers_new;'); ['token', 'profile', 'stock', 'catalog_version'].forEach((k) => this.del(k)); }
}

module.exports = Db;
