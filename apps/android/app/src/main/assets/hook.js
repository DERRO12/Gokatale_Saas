// Gokatale POS for Android: injected into every page of the site.
// - window.print() prints through Android.
// - Receipts and bills are read as text and sent straight to the receipt printer, when one is set.
// - Kitchen tickets (KOT pop-ups) are read and sent straight to each kitchen's own printer, without a print screen.
//   Kitchens with no printer set still open the usual print screen.
// - A small printer button opens the kitchen printer settings.
(function () {
  if (window.__gkHooked) return;
  window.__gkHooked = true;
  var A = window.GokataleAndroid;
  if (!A) return;
  document.documentElement.classList.add('gk-android');
  // Receipts and bills go straight to the receipt printer when one is set; everything else opens the print screen.
  var printPage = function () {
    if (sendReceipt(document)) { try { window.close(); } catch (e) {} return; }
    A.print(document.title || 'Gokatale');
  };
  window.gkApp = { android: true, print: printPage };
  window.print = printPage;

  var text = function (el) { return (el.textContent || '').replace(/\s+/g, ' ').trim(); };

  // The text of an element, one entry per <br>-separated line.
  var lines = function (el) {
    var c = el.cloneNode(true), brs = c.querySelectorAll('br');
    for (var i = 0; i < brs.length; i++) brs[i].parentNode.replaceChild(document.createTextNode('\u0001'), brs[i]);
    return (c.textContent || '').split('\u0001').map(function (x) { return x.replace(/\s+/g, ' ').trim(); }).filter(Boolean);
  };

  // Reads the kitchen tickets in a KOT page: one entry per kitchen, in order.
  function readKot(doc) {
    var titles = doc.querySelectorAll('.kot-print-title');
    if (!titles.length) return null;
    var out = [], cur = null;
    var els = doc.querySelectorAll('.kot-print-title, .kot-print-meta, .kot-print-info, td.kot-print-item-name, td.kot-print-modifier');
    for (var i = 0; i < els.length; i++) {
      var e = els[i], c = e.classList;
      if (c.contains('kot-print-title')) {
        var t = text(e);
        cur = { title: t, kitchen: t.replace(/^[^:]*:\s*/, ''), meta: [], info: '', items: [] };
        out.push(cur);
      } else if (!cur) {
        continue;
      } else if (c.contains('kot-print-meta')) {
        if (text(e)) cur.meta.push(text(e));
      } else if (c.contains('kot-print-info')) {
        cur.info = lines(e).join('\n');
      } else if (c.contains('kot-print-item-name')) {
        var row = e.parentNode, q = row && row.querySelector('.kot-print-qty');
        var name = e.cloneNode(true), extras = [];
        var ex = name.querySelectorAll('.kot-print-item-extra');
        for (var x = 0; x < ex.length; x++) { extras.push(text(ex[x])); ex[x].parentNode.removeChild(ex[x]); }
        cur.items.push({ name: text(name).replace(/^#\s*\d+\s*:\s*/, ''), qty: q ? text(q) : '', extras: extras, mods: [] });
      } else if (c.contains('kot-print-modifier') && !c.contains('text-right')) {
        var last = cur.items[cur.items.length - 1];
        if (last && text(e)) last.mods.push(text(e));
      }
    }
    return out;
  }

  // Reads a receipt or bill page as printable lines: {l, r, c (centred), b (bold), big} or {hr: 1} or {qr: 'text'}.
  function readReceipt(doc) {
    var root = doc.getElementById('receipt-data');
    if (!root || doc.querySelector('.kot-print-title')) return null;
    var out = [];
    var hr = function () { if (out.length && !out[out.length - 1].hr) out.push({ hr: 1 }); };
    var centred = function (el) {
      for (var e = el; e && e.getAttribute; e = e.parentNode) {
        var st = (e.getAttribute('style') || '').replace(/\s/g, '');
        if (/text-align:center/i.test(st) || (e.classList && e.classList.contains('text-center')) || (e.getAttribute('align') || '') === 'center') return true;
        if (/text-align:(left|right)/i.test(st) || e === root) return false;
      }
      return false;
    };
    var walk = function (n) {
      for (var k = n.firstChild; k; k = k.nextSibling) {
        if (k.nodeType === 3) { var tx = text(k); if (tx) out.push({ l: tx, c: centred(n) ? 1 : 0 }); continue; }
        if (k.nodeType !== 1) continue;
        var tag = k.tagName, cl = k.classList;
        if (/^(SCRIPT|STYLE|LINK|IMG|BUTTON|CANVAS|SVG|BR)$/i.test(tag) || cl.contains('no-print')) continue;
        if (tag === 'HR') { hr(); continue; }
        if (tag === 'TR') {
          var cells = [], bold = true;
          for (var x = k.firstElementChild; x; x = x.nextElementSibling) if (/^T[DH]$/.test(x.tagName)) { cells.push(lines(x)); if (x.tagName !== 'TH' && lines(x).length) bold = false; }
          if (k.querySelector('[style*="border-top"]')) hr();
          var right = cells.length > 1 ? cells.pop().join(' ') : '';
          var left = [].concat.apply([], cells);
          if (!left.length && !right) continue;
          if (cells.length > 1) left = [left.join('  ')];
          for (var y = 0; y < Math.max(1, left.length); y++) out.push({ l: left[y] || '', r: y === 0 ? right : '', b: bold ? 1 : 0, c: !right && centred(k.firstElementChild) ? 1 : 0 });
          continue;
        }
        if (k.querySelector('div, p, table, tr, hr, h1, h2, h3, h4, li')) { walk(k); continue; }
        var ls = lines(k), head = /^H[1-6]$/.test(tag);
        for (var z = 0; z < ls.length; z++) out.push({ l: ls[z], c: centred(k) ? 1 : 0, b: head ? 1 : 0, big: cl.contains('invoice-print-title') || /^H[1-3]$/.test(tag) ? 1 : 0 });
      }
    };
    walk(root);
    if (!out.length) return null;
    // The QR code of the online invoice is drawn by a script after the page opens; read what it will show.
    if (doc.getElementById('barcode_invoice')) {
      var sc = doc.querySelectorAll('script');
      for (var i = 0; i < sc.length; i++) { var m = /\.qrcode\((["'])([^"']{4,700})\1\)/.exec(sc[i].textContent || ''); if (m) out.push({ qr: m[2] }); }
    }
    return out;
  }

  function sendReceipt(doc) {
    try {
      if (!A.receipt) return false;
      var r = readReceipt(doc);
      return !!r && A.receipt(JSON.stringify(r)) === '1';
    } catch (e) { return false; }
  }

  // Takes the kitchens that were printed out of the page, so the print screen only shows the rest.
  function dropPrinted(doc, printed) {
    var titles = doc.querySelectorAll('.kot-print-title');
    var end = doc.getElementById('receipt-data');
    for (var i = titles.length - 1; i >= 0; i--) {
      if (printed.indexOf(i) < 0) continue;
      var r = doc.createRange();
      r.setStartBefore(titles[i]);
      if (titles[i + 1]) r.setEndBefore(titles[i + 1]);
      else if (end && end.lastChild) r.setEndAfter(end.lastChild);
      else r.setEndAfter(doc.body.lastChild);
      r.deleteContents();
    }
    return '<!doctype html>' + doc.documentElement.outerHTML;
  }

  // The POS writes receipts and kitchen tickets into a blank pop-up: window.open('', 'popup') + document.write.
  var realOpen = window.open;
  window.open = function (url, name, features) {
    if (url && url !== 'about:blank') return realOpen.apply(window, arguments);
    var buf = '', done = false;
    var show = function (html) {
      var w = realOpen.call(window, url, name, features);
      if (w) { w.document.write(html); w.document.close(); try { w.focus(); } catch (e) {} }
    };
    var flush = function () {
      if (done) return;
      done = true;
      var html = buf;
      try {
        var doc = new DOMParser().parseFromString(buf, 'text/html');
        var kot = readKot(doc);
        if (kot && kot.length) {
          var printed = JSON.parse(A.kot(JSON.stringify(kot)) || '[]');
          if (printed.length >= kot.length) return;
          if (printed.length) html = dropPrinted(doc, printed);
        } else if (sendReceipt(doc)) return;
      } catch (e) { html = buf; }
      show(html);
    };
    return {
      closed: false,
      focus: function () {}, blur: function () {}, print: function () {},
      close: function () { this.closed = true; },
      document: {
        write: function (s) { buf += s; },
        writeln: function (s) { buf += s + '\n'; },
        open: function () { buf = ''; },
        close: flush
      }
    };
  };

  // Printer settings button (bottom left).
  if (!document.getElementById('gkPrinterBtn') && document.body) {
    var b = document.createElement('button');
    b.id = 'gkPrinterBtn';
    b.type = 'button';
    b.title = 'Printers';
    b.textContent = '🖨';
    b.style.cssText = 'position:fixed;left:10px;bottom:10px;z-index:2147483000;width:42px;height:42px;border-radius:21px;border:0;'
      + 'background:#0d6b4f;color:#fff;font-size:20px;line-height:42px;padding:0;box-shadow:0 2px 8px rgba(0,0,0,.3);opacity:.85';
    b.onclick = function () { A.printers(); };
    document.body.appendChild(b);
  }
})();
