/*
 * Gokatale welcome tour. On a user's first login it starts by itself and walks through every part of
 * the back office that this user's rights allow (it reads the sidebar, which already hides what they
 * cannot use). "Show me around" at the bottom of the menu plays it again. Finishing or skipping it
 * marks the user as welcomed (Authentication/welcomeSeen).
 */
(function () {
  var nav = document.getElementById('gk-sidenav');
  if (!nav) return;

  var ABOUT = {
    'Dashboard': 'Today at a glance: takings, open orders, best sellers and what needs attention.',
    'POS': 'The till. Tap items, send orders to the kitchen, take cash, mobile money or card, and print receipts.',
    'Kitchen screens': 'Orders appear here for the kitchen and bar to prepare, and waiters see when food is ready.',
    'Sales': 'Every sale, receipts to reprint, customer payments on account, and promotions.',
    'Customers': 'Your customers, their balances, birthdays and discounts.',
    'Menu': 'Your items, prices, categories, photos, recipes and extras (modifiers).',
    'Stock': 'Ingredients and stock levels. It warns you when something is running low.',
    'Purchases': 'What you buy from suppliers, and what you owe them.',
    'Expenses': 'Rent, wages, gas and other running costs, so profit is right.',
    'Quick edit': 'Every list on one page: add, rename or delete tables, items, staff and more in place.',
    'Reports': 'Daily summary, end-of-day Z report, profit and loss, stock and staff reports.',
    'Staff': 'Give each person a login or PIN and choose exactly what they may see and do.',
    'Settings': 'Business details, outlets, kitchens, tills, tables, payment methods and tax.',
    'Online and messages': 'Online and QR self-ordering, your own website, SMS, email and WhatsApp.',
    'My account': 'Your profile, password and PIN, and the Windows and Android apps to download.',
    'Online orders': 'Your own order page. Customers pick items from your link and the order lands here and on WhatsApp.',
    'Items': 'What you sell: prices, categories, photos and barcodes.',
    'Stock in': 'Goods you receive from suppliers, and what you owe them.',
    'Accounts': 'Cash book, profit and loss and the other books. They fill themselves as you sell.',
    'Help and support': 'Write to us here when something is not clear.',
    'Getting started': 'Your setup checklist. Each step shows you exactly where to click.'
  };

  // Shops (they have "Items" instead of "Menu") get shop words.
  if (nav.querySelector('[data-label="Items"]')) {
    ABOUT['POS'] = 'The till. Tap, search or scan items, take cash, mobile money or card, and print receipts.';
    ABOUT['Stock'] = 'What you have left of each item. It warns you when something is running low.';
    ABOUT['Quick edit'] = 'Every list on one page: add, rename or delete items, categories, customers and more in place.';
    ABOUT['Settings'] = 'Business details, outlets, tills, payment methods and tax.';
    ABOUT['Online and messages'] = 'Choose which items show online, and set up SMS, email and WhatsApp.';
  }

  var css = document.createElement('style');
  css.textContent =
    '.gkw-scrim{position:fixed;inset:0;z-index:99990;background:rgba(6,40,30,.55);backdrop-filter:blur(2px)}' +
    '.gkw-ring{position:fixed;z-index:99992;border:3px solid #f2a516;border-radius:12px;box-shadow:0 0 0 9999px rgba(6,40,30,.55);pointer-events:none;transition:all .3s ease}' +
    '.gkw-card{position:fixed;z-index:99993;width:min(380px,calc(100vw - 24px));background:#fff;color:#13201c;border-radius:16px;box-shadow:0 18px 50px rgba(0,0,0,.3);padding:18px 20px;font:15px/1.55 "Segoe UI",system-ui,sans-serif;transition:top .3s ease,left .3s ease}' +
    '.gkw-card.center{left:50%!important;top:50%!important;transform:translate(-50%,-50%);width:min(460px,calc(100vw - 24px));text-align:center;padding:28px 26px}' +
    '.gkw-card h3{margin:0 0 6px;font-size:19px;font-weight:700;color:#0b3d2a}' +
    '.gkw-card.center h3{font-size:24px}' +
    '.gkw-card p{margin:0;color:#3d4a45}' +
    '.gkw-card ul{margin:10px 0 0;padding:0;list-style:none;display:flex;flex-wrap:wrap;gap:6px}' +
    '.gkw-card li{background:#eef6f1;color:#0b7a4b;border-radius:999px;padding:3px 10px;font-size:12.5px}' +
    '.gkw-big{font-size:44px;line-height:1;margin-bottom:10px}' +
    '.gkw-bar{height:4px;background:#e7ece9;border-radius:4px;margin:14px 0 0;overflow:hidden}.gkw-bar i{display:block;height:100%;background:linear-gradient(90deg,#0b7a4b,#f2a516);transition:width .3s}' +
    '.gkw-row{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:14px}' +
    '.gkw-card.center .gkw-row{justify-content:center}' +
    '.gkw-card button{border:0!important;border-radius:10px!important;padding:9px 16px!important;font:600 14px "Segoe UI",system-ui,sans-serif!important;cursor:pointer;width:auto!important;height:auto!important;margin:0!important;line-height:1.3!important}' +
    '.gkw-go{background:#0b7a4b!important;color:#fff!important}.gkw-go:hover{background:#086240!important}' +
    '.gkw-back{background:#eef2ef!important;color:#3d4a45!important}' +
    '.gkw-skip{background:transparent!important;color:#7a8a80!important}' +
    '.gkw-count{font-size:12px;color:#7a8a80;text-transform:uppercase;letter-spacing:.05em;font-weight:600}';
  document.head.appendChild(css);

  function steps() {
    var out = [];
    var name = (nav.getAttribute('data-welcome-user') || '').split(' ')[0];
    out.push({ center: true, icon: '&#128075;', title: 'Welcome' + (name ? ', ' + name : '') + '!',
      text: 'Let me show you everything you can use here. It takes about a minute, and you can replay it any time from "Show me around" in the menu.' });
    nav.querySelectorAll('nav .gk-sn-item').forEach(function (item) {
      var a = item.querySelector('.gk-sn-link');
      if (!a) return;
      var label = a.getAttribute('data-label');
      var kids = [];
      item.querySelectorAll('.gk-sn-kids a').forEach(function (k) { kids.push(k.textContent.trim()); });
      out.push({ el: a, title: label, text: ABOUT[label] || 'Open it from here.', kids: kids });
    });
    var find = nav.querySelector('[data-gk-search]');
    if (find) out.push({ el: find, title: 'Find any page', text: 'Type what you need, for example ' + (nav.hasAttribute('data-retail') ? '"invoices", "stock"' : '"tables", "tax"') + ' or "z report", and jump straight there. Shortcut: Ctrl K.' });
    var setupUrl = nav.getAttribute('data-welcome-setup');
    var setup = nav.querySelector('.gk-sidenav-foot a[data-label="Getting started"]');
    if (setup) out.push({ el: setup, title: 'Getting started', text: ABOUT['Getting started'] });
    out.push({ center: true, icon: '&#127881;', title: "You're all set!",
      text: setupUrl ? 'Next, the getting-started checklist takes you through setting up your ' + (nav.hasAttribute('data-retail') ? 'items' : 'menu') + ', receipts, staff and first sale.' : 'Everything you can use is in the menu on the left. Have a great shift!',
      go: setupUrl ? 'Open my checklist' : 'Start working', url: setupUrl });
    return out;
  }

  var scrim, ring, card, list, i, wasOpen;

  function start() {
    if (card) return;
    list = steps(); i = 0;
    // Show the full menu while touring: open it on phones, un-shrink it on big screens.
    wasOpen = nav.classList.contains('open');
    if (window.innerWidth <= 860) { nav.classList.add('open'); document.body.classList.add('gk-nav-open'); }
    scrim = document.createElement('div'); scrim.className = 'gkw-scrim';
    ring = document.createElement('div'); ring.className = 'gkw-ring';
    card = document.createElement('div'); card.className = 'gkw-card'; card.setAttribute('role', 'dialog');
    document.body.appendChild(scrim); document.body.appendChild(ring); document.body.appendChild(card);
    document.addEventListener('keydown', keys, true);
    show();
  }

  function keys(e) {
    if (!card) return;
    if (e.key === 'Escape') { e.preventDefault(); finish(false); }
    else if (e.key === 'ArrowRight' || e.key === 'Enter') { e.preventDefault(); next(); }
    else if (e.key === 'ArrowLeft') { e.preventDefault(); if (i > 0) { i--; show(); } }
  }

  function next() { if (i < list.length - 1) { i++; show(); } else finish(true); }

  function place() {
    if (!card || !list) return;
    var s = list[i];
    if (!card || !s || !s.el) return;
    var r = s.el.getBoundingClientRect();
    ring.style.left = (r.left - 5) + 'px'; ring.style.top = (r.top - 5) + 'px';
    ring.style.width = (r.width + 10) + 'px'; ring.style.height = (r.height + 10) + 'px';
    var cw = card.offsetWidth, ch = card.offsetHeight;
    var left = r.right + 18, top = r.top + r.height / 2 - ch / 2;
    if (left + cw > window.innerWidth - 12) { left = Math.max(12, (window.innerWidth - cw) / 2); top = r.bottom + 14; }
    if (top + ch > window.innerHeight - 12 && r.top - ch - 14 >= 12) top = r.top - ch - 14; // no room below: go above
    top = Math.max(12, Math.min(top, window.innerHeight - ch - 12));
    card.style.left = left + 'px'; card.style.top = top + 'px';
  }

  function show() {
    var s = list[i], last = i === list.length - 1, first = i === 0;
    card.className = 'gkw-card' + (s.center ? ' center' : '');
    scrim.style.display = s.center ? 'block' : 'none';
    ring.style.display = s.center ? 'none' : 'block';
    card.style.left = card.style.top = '';
    var e = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    var h = '';
    if (s.center) h += '<div class="gkw-big">' + s.icon + '</div>';
    else h += '<div class="gkw-count">' + i + ' of ' + (list.length - 2) + '</div>';
    h += '<h3>' + e(s.title) + '</h3><p>' + e(s.text) + '</p>';
    if (s.kids && s.kids.length > 1) h += '<ul>' + s.kids.map(function (k) { return '<li>' + e(k) + '</li>'; }).join('') + '</ul>';
    if (!s.center) h += '<div class="gkw-bar"><i style="width:' + Math.round(i / (list.length - 2) * 100) + '%"></i></div>';
    h += '<div class="gkw-row">';
    if (first) h += '<button type="button" class="gkw-skip">Skip for now</button><button type="button" class="gkw-go">Show me around</button>';
    else if (last) h += (s.url ? '<button type="button" class="gkw-skip">Later</button>' : '') + '<button type="button" class="gkw-go">' + e(s.go) + '</button>';
    else h += '<button type="button" class="gkw-skip">Skip</button><span><button type="button" class="gkw-back">Back</button> <button type="button" class="gkw-go">Next</button></span>';
    h += '</div>';
    card.innerHTML = h;
    var go = card.querySelector('.gkw-go'), back = card.querySelector('.gkw-back'), skip = card.querySelector('.gkw-skip');
    go.onclick = function () { if (last) { finish(true); if (s.url) location.href = s.url; } else next(); };
    if (back) back.onclick = function () { i--; show(); };
    if (skip) skip.onclick = function () { finish(false); };
    go.focus();
    if (s.el) {
      // Scroll only the menu (never the page) so the item is in view; its pages are listed on the card.
      var box = s.el.parentNode;
      while (box && box !== document.body && !(box.scrollHeight > box.clientHeight + 4 && /(auto|scroll)/.test(getComputedStyle(box).overflowY))) box = box.parentNode;
      if (box && box !== document.body) {
        var br = box.getBoundingClientRect(), er = s.el.getBoundingClientRect();
        var narrow = window.innerWidth <= 860; // the card sits under the item there, so keep the item high
        if (narrow || er.top < br.top + 40 || er.bottom > br.bottom - 40) box.scrollTop += er.top - br.top - box.clientHeight / (narrow ? 6 : 3);
      }
      setTimeout(place, 60); setTimeout(place, 320);
    }
  }

  function finish() {
    [scrim, ring, card].forEach(function (n) { if (n) n.remove(); });
    scrim = ring = card = null;
    document.removeEventListener('keydown', keys, true);
    if (window.innerWidth <= 860 && !wasOpen) { nav.classList.remove('open'); document.body.classList.remove('gk-nav-open'); }
    if (nav.getAttribute('data-welcome') === '1') {
      nav.removeAttribute('data-welcome');
      var url = nav.getAttribute('data-welcome-mark');
      if (url) { try { fetch(url, { method: 'POST', credentials: 'same-origin' }); } catch (e) {} }
    }
  }

  window.addEventListener('resize', place);
  nav.addEventListener('scroll', place, true);
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-gk-welcome-replay]')) { e.preventDefault(); start(); }
  });
  window.gkWelcomeStart = start;

  /* First login: the "How it works" video comes first (Super admin sets it). It can be skipped; the tour follows. */
  function startVideo() {
    var src = nav.getAttribute('data-welcome-video');
    if (!src) return start();
    var box = document.createElement('div'); box.className = 'gkw-scrim gkw-vid-scrim'; box.style.display = 'block';
    var c = document.createElement('div'); c.className = 'gkw-card center gkw-vid'; c.setAttribute('role', 'dialog');
    c.innerHTML = '<h3>See how Gokatale works</h3><p>A two-minute video of everything you can do. You can skip it at any time.</p>' +
      '<video controls playsinline preload="auto"></video>' +
      '<div class="gkw-row"><button type="button" class="gkw-skip">Skip video</button><button type="button" class="gkw-go">Continue</button></div>';
    document.body.appendChild(box); document.body.appendChild(c);
    var v = c.querySelector('video'); v.src = src;
    var p = v.play(); if (p && p.catch) p.catch(function () { v.muted = true; v.play().catch(function () {}); });
    var done = function () { try { v.pause(); } catch (e) {} box.remove(); c.remove(); document.removeEventListener('keydown', esc, true); start(); };
    var esc = function (e) { if (e.key === 'Escape') { e.preventDefault(); done(); } };
    document.addEventListener('keydown', esc, true);
    v.addEventListener('ended', done);
    c.querySelector('.gkw-skip').onclick = done; c.querySelector('.gkw-go').onclick = done;
  }
  var vcss = document.createElement('style');
  vcss.textContent = '.gkw-card.gkw-vid{width:min(880px,94vw)!important;max-width:none!important;left:50%!important;top:50%!important;transform:translate(-50%,-50%);position:fixed;z-index:99992}' +
    '.gkw-vid video{width:100%;aspect-ratio:16/9;background:#000;border-radius:12px;margin:6px 0 12px;display:block}';
  document.head.appendChild(vcss);
  window.gkWelcomeVideo = startVideo;

  if (nav.getAttribute('data-welcome') === '1') {
    if (document.readyState === 'complete') setTimeout(startVideo, 500);
    else window.addEventListener('load', function () { setTimeout(startVideo, 500); });
  }
})();
