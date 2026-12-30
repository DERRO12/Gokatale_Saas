// Till screen (local page): the only door to the app.
const { contextBridge, ipcRenderer } = require('electron');
const CALLS = new Set(['app:state', 'auth:login', 'auth:logout', 'auth:outlet', 'data:refresh', 'sync:now', 'sale:save', 'kot:print', 'held:list', 'held:save',
  'held:drop', 'customer:add', 'sales:list', 'sale:reprint', 'report:day', 'report:print', 'backoffice:open', 'site:signup', 'settings:open', 'app:zoom', 'printers:status', 'print:again', 'update:button', 'update:state', 'net:back', 'app:used', 'staff:pin', 'cart:save']);
const EVENTS = new Set(['status', 'catalog', 'toast', 'printfail', 'recheck', 'update', 'zoom']);
contextBridge.exposeInMainWorld('gk', {
  call: (ch, ...a) => (CALLS.has(ch) ? ipcRenderer.invoke(ch, ...a) : Promise.reject(new Error('unknown call ' + ch))),
  on: (ev, cb) => { if (EVENTS.has(ev)) ipcRenderer.on(ev, (_e, d) => cb(d)); },
});
