/* WhatsApp orders → POS: "Ring up on POS" leaves the order's items in localStorage; once the POS
   is ready (local store open, item tiles drawn) this taps each item tile the right number of times. */
(function () {
  var raw = localStorage.getItem('gk_wa_pos'); if (!raw) return;
  var job; try { job = JSON.parse(raw); } catch (e) { localStorage.removeItem('gk_wa_pos'); return; }
  if (!job || !job.items || Date.now() - (job.at || 0) > 10 * 60 * 1000) { localStorage.removeItem('gk_wa_pos'); return; }
  var tries = 0;
  var t = setInterval(function () {
    tries++;
    var ready = !document.body.classList.contains('gk-db-wait') && document.querySelector('.single_item') && window.jQuery;
    if (!ready) { if (tries > 60) clearInterval(t); return; }
    clearInterval(t); localStorage.removeItem('gk_wa_pos');
    var missing = [];
    job.items.forEach(function (it) {
      var tile = document.getElementById('item_' + it.id);
      if (!tile) { missing.push(it.id); return; }
      for (var i = 0; i < it.qty; i++) jQuery(tile).trigger('click');
    });
    var msg = document.createElement('div');
    msg.textContent = 'WhatsApp order #' + job.id + ' is in the cart' + (job.where ? ' (' + job.where + ')' : '') + (missing.length ? ' (' + missing.length + ' item(s) not found on this POS)' : '') + '.';
    msg.style.cssText = 'position:fixed;left:50%;top:70px;transform:translateX(-50%);background:#25d366;color:#fff;padding:10px 18px;border-radius:10px;font-weight:700;z-index:99999;box-shadow:0 6px 20px rgba(0,0,0,.2)';
    document.body.appendChild(msg); setTimeout(function () { msg.remove(); }, 9000);
  }, 500);
})();
