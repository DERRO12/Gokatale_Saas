// Runs in every Gokatale page and print pop-up inside the app.
// window.print() from a receipt or kitchen-ticket pop-up goes to the app, which prints silently to the
// printer chosen in Printers and settings (receipt printer or kitchen printer).
const { contextBridge, ipcRenderer, webFrame } = require('electron');

contextBridge.exposeInMainWorld('gkApp', {
  desktop: true,
  print: (kind) => ipcRenderer.invoke('gk:print', kind === 'kot' ? 'kot' : 'receipt'),
  info: () => ipcRenderer.invoke('gk:info'),
});

const hook = `(function(){
  if (window.__gkPrintHooked) return; window.__gkPrintHooked = true;
  var busy = false;
  window.print = function(){
    if (busy || !window.gkApp) return; busy = true;
    var d = document, kot = !!d.querySelector('.kot-print-qty, .kot-print-modifier, [data-gk-print="kot"]') || /\\bKOT\\b/i.test(d.title || '');
    window.gkApp.print(kot ? 'kot' : 'receipt').finally(function(){ busy = false; });
  };
  document.documentElement && document.documentElement.classList.add('gk-desktop');
})();`;

webFrame.executeJavaScript(hook);
window.addEventListener('DOMContentLoaded', () => webFrame.executeJavaScript(hook));
