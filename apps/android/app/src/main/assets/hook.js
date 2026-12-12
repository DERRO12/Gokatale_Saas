// Gokatale POS for Android: injected into every page of the site.
// - window.print() prints through Android.
// - Kitchen tickets (KOT pop-ups) are read and sent straight to each kitchen's own printer, without a print screen.
//   Kitchens with no printer set still open the usual print screen.
// - A small printer button opens the kitchen printer settings.
(function () {
  if (window.__gkHooked) return;
  window.__gkHooked = true;
  var A = window.GokataleAndroid;
  if (!A) return;
  document.documentElement.classList.add('gk-android');
  window.gkApp = { android: true, print: function () { A.print(document.title || 'Gokatale'); } };
  window.print = function () { A.print(document.title || 'Gokatale'); };

  var text = function (el) { return (el.textContent || '').replace(/\s+/g, ' ').trim(); };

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
        cur.info = text(e);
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
        }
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
    b.title = 'Kitchen printers';
    b.textContent = '🖨';
    b.style.cssText = 'position:fixed;left:10px;bottom:10px;z-index:2147483000;width:42px;height:42px;border-radius:21px;border:0;'
      + 'background:#0d6b4f;color:#fff;font-size:20px;line-height:42px;padding:0;box-shadow:0 2px 8px rgba(0,0,0,.3);opacity:.85';
    b.onclick = function () { A.printers(); };
    document.body.appendChild(b);
  }
})();
