const { contextBridge, ipcRenderer } = require('electron');
contextBridge.exposeInMainWorld('gkSet', {
  get: () => ipcRenderer.invoke('set:get'),
  save: (c) => ipcRenderer.invoke('set:save', c),
  test: (w) => ipcRenderer.invoke('set:test', w),
});
