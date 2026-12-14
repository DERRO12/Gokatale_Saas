// Runs in every Gokatale page and print pop-up inside the app.
// window.print() from a receipt or kitchen-ticket pop-up goes to the app, which prints silently to the
// printer chosen in Printers and settings (receipt printer or kitchen printer).
const { contextBridge, ipcRenderer, webFrame } = require('electron');

contextBridge.exposeInMainWorld('gkApp', {
  desktop: true,
  print: (kind, parts) => ipcRenderer.invoke('gk:print', kind === 'kot' ? 'kot' : 'receipt', Array.isArray(parts) ? parts.slice(0, 20).map((p) => ({ kitchen: String(p.kitchen || '').slice(0, 120), html: String(p.html || '').slice(0, 400000) })) : null),
  info: () => ipcRenderer.invoke('gk:info'),
});

const hook = `(function(){
  if (window.__gkPrintHooked) return; window.__gkPrintHooked = true;
  // A KOT page holds one ticket per kitchen (each starts with .kot-print-title "KOT: <kitchen>"); each goes to its own kitchen's printers.
  function kotParts(){
    try {
      var src = '<!doctype html>' + document.documentElement.outerHTML, n = document.querySelectorAll('.kot-print-title').length, out = [];
      if (n < 1) return null;
      for (var i = 0; i < n; i++) {
        var doc = new DOMParser().parseFromString(src, 'text/html'), titles = doc.querySelectorAll('.kot-print-title');
        var name = (titles[i].textContent || '').replace(/\\s+/g, ' ').trim().replace(/^[^:]*:\\s*/, '');
        var end = doc.getElementById('receipt-data');
        for (var j = titles.length - 1; j >= 0; j--) {
          if (j === i) continue;
          var r = doc.createRange(); r.setStartBefore(titles[j]);
          if (titles[j + 1]) r.setEndBefore(titles[j + 1]);
          else if (end && end.lastChild) r.setEndAfter(end.lastChild);
          else r.setEndAfter(doc.body.lastChild);
          r.deleteContents();
        }
        doc.querySelectorAll('script').forEach(function(s){ s.remove(); });
        out.push({ kitchen: name, html: '<!doctype html>' + doc.documentElement.outerHTML });
      }
      return out;
    } catch (e) { return null; }
  }
  var busy = false;
  window.print = function(){
    if (busy || !window.gkApp) return; busy = true;
    var d = document, kot = !!d.querySelector('.kot-print-qty, .kot-print-modifier, [data-gk-print="kot"]') || /\\bKOT\\b/i.test(d.title || '');
    window.gkApp.print(kot ? 'kot' : 'receipt', kot ? kotParts() : null).finally(function(){ busy = false; });
  };
  document.documentElement && document.documentElement.classList.add('gk-desktop');
})();`;

webFrame.executeJavaScript(hook);
window.addEventListener('DOMContentLoaded', () => webFrame.executeJavaScript(hook));
