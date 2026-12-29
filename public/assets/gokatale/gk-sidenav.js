// Gokatale sidebar: collapse (remembered), sub-pages, live figures, and "find a page" (Ctrl K).
(function () {
  var nav = document.getElementById('gk-sidenav');
  if (!nav) return;
  var root = document.documentElement;

  // Collapse to icons, remembered on this device.
  if (localStorage.getItem('gkSnMini') === '1' && window.innerWidth > 860) root.classList.add('gk-sn-mini');
  nav.querySelector('.gk-sn-collapse').addEventListener('click', function () {
    var on = root.classList.toggle('gk-sn-mini');
    localStorage.setItem('gkSnMini', on ? '1' : '0');
  });

  // Sub-pages open and close; in icon mode, a click on a section opens the menu wide first.
  nav.querySelectorAll('.gk-sn-more').forEach(function (b) {
    b.addEventListener('click', function () { b.parentNode.classList.toggle('open'); });
  });

  // Live figures: open orders on POS, today's takings under the name.
  var pulseUrl = nav.getAttribute('data-pulse');
  function pulse() {
    fetch(pulseUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d) return;
        var badge = nav.querySelector('[data-gk-pulse="open"]');
        if (badge) { badge.textContent = d.open; badge.hidden = !d.open; }
        var wa = nav.querySelector('[data-gk-pulse="wa"]');
        if (wa) { wa.textContent = d.wa || ''; wa.hidden = !d.wa; }
        var rooms = nav.querySelector('[data-gk-pulse="rooms"]');
        if (rooms) { rooms.textContent = d.rooms || ''; rooms.hidden = !d.rooms; }
        var today = nav.querySelector('[data-gk-pulse="today"]');
        if (today && d.today) { today.textContent = d.today; today.parentNode.hidden = false; }
      }).catch(function () {});
  }
  // Every minute while somebody works here, every five minutes on a screen left open and on the till, where the menu is closed.
  if (pulseUrl) {
    var touched = Date.now(), asked = Date.now(), till = !!document.getElementById('finalize_order_button');
    ['pointerdown', 'keydown', 'scroll'].forEach(function (n) { window.addEventListener(n, function () { touched = Date.now(); }, { passive: true, capture: true }); });
    pulse();
    setInterval(function () {
      if (document.hidden || ((till || Date.now() - touched > 600000) && Date.now() - asked < 299000)) return;
      asked = Date.now(); pulse();
    }, 60000);
  }

  // Find a page: the sidebar, its sub-pages and (on back-office pages) every page of the full menu.
  var find = document.getElementById('gk-find');
  var input = find.querySelector('input'), list = find.querySelector('ul'), sel = 0, hits = [];
  function index() {
    var seen = {}, out = [];
    function add(label, href, group) {
      label = (label || '').replace(/\s+/g, ' ').trim();
      if (!label || !href || href.indexOf('javascript') === 0 || seen[href]) return;
      seen[href] = 1; out.push({ l: label, h: href, g: group || '' });
    }
    nav.querySelectorAll('.gk-sn-link').forEach(function (a) { add(a.getAttribute('data-label'), a.href, 'Menu'); });
    nav.querySelectorAll('.gk-sn-kids a').forEach(function (a) { add(a.textContent, a.href, a.getAttribute('data-group')); });
    if (nav.hasAttribute('data-retail')) return out;   // the older full menu is a restaurant's
    var legacy = [];
    document.querySelectorAll('.main-sidebar a.child-menu, .main-sidebar2 a.child-menu').forEach(function (a) {
      var tree = a.closest('.treeview'), g = tree ? (tree.querySelector(':scope > a span, :scope > a') || {}).textContent : '';
      legacy.push({ l: a.textContent.replace(/\s+/g, ' ').trim(), h: a.getAttribute('href'), g: (g || '').replace(/\s+/g, ' ').trim() });
    });
    if (legacy.length) { try { localStorage.setItem('gkFindIdx', JSON.stringify(legacy)); } catch (e) {} }
    else { try { legacy = JSON.parse(localStorage.getItem('gkFindIdx') || '[]'); } catch (e) { legacy = []; } }
    legacy.forEach(function (x) { add(x.l, x.h, x.g); });
    return out;
  }
  var all = null;
  function render() {
    var q = input.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    hits = all.filter(function (x) { var t = (x.l + ' ' + x.g).toLowerCase(); return q.every(function (w) { return t.indexOf(w) > -1; }); })
      .sort(function (a, b) { var s = q[0] || ''; return (b.l.toLowerCase().indexOf(s) === 0) - (a.l.toLowerCase().indexOf(s) === 0); })
      .slice(0, 12);
    sel = 0;
    list.innerHTML = hits.length ? hits.map(function (x, i) {
      return '<li' + (i === 0 ? ' class="on"' : '') + '><a href="' + x.h.replace(/"/g, '&quot;') + '"><span>' + x.l.replace(/</g, '&lt;') + '</span><small>' + x.g.replace(/</g, '&lt;') + '</small></a></li>';
    }).join('') : '<li class="gk-find-none">No page matches. Try another word.</li>';
  }
  function open() { all = index(); find.hidden = false; input.value = ''; render(); setTimeout(function () { input.focus(); }, 10); }
  function close() { find.hidden = true; }
  function move(d) { var li = list.querySelectorAll('li'); if (!hits.length) return; li[sel].classList.remove('on'); sel = (sel + d + hits.length) % hits.length; li[sel].classList.add('on'); li[sel].scrollIntoView({ block: 'nearest' }); }
  nav.querySelector('[data-gk-search]').addEventListener('click', open);
  input.addEventListener('input', render);
  input.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
    else if (e.key === 'Enter' && hits[sel]) { location.href = hits[sel].h; }
    else if (e.key === 'Escape') close();
  });
  find.addEventListener('click', function (e) { if (e.target === find) close(); });
  document.addEventListener('keydown', function (e) {
    var typing = /INPUT|TEXTAREA|SELECT/.test((e.target || {}).tagName || '') || (e.target && e.target.isContentEditable);
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); find.hidden ? open() : close(); }
    else if (e.key === '/' && !typing && find.hidden) { e.preventDefault(); open(); }
  });
})();

// Keep the page you are on visible in a long menu.
(function () {
  var nav = document.getElementById('gk-sidenav');
  var on = nav && (nav.querySelector('.gk-sn-kids a.on') || nav.querySelector('.gk-sn-link.on'));
  if (on && on.getBoundingClientRect().bottom > window.innerHeight - 120) nav.scrollTop = on.offsetTop - 160;
})();
