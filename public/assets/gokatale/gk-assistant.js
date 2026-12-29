/* Gokatale AI: chat button on every back-office page. The sidebar carries data-assistant="<base url>/assistant"
   when the super admin has switched it on. The conversation stays in this browser tab only (sessionStorage). */
(function () {
  // Settings come from the sidebar (back office) or from this script tag (POS, kitchen, waiter screens, public website).
  var me = document.currentScript, nav = document.getElementById('gk-sidenav');
  var base = (me && me.getAttribute('data-assistant')) || (nav && nav.getAttribute('data-assistant'));
  var place = (me && me.getAttribute('data-place')) || '', site = place === 'site';
  if (!base || document.getElementById('gk-ai-btn') || window.top !== window.self) return;
  var help = null; try { help = JSON.parse((nav && nav.getAttribute('data-help')) || 'null'); } catch (e) {}
  var KEY = site ? 'gk-ai-site' : 'gk-ai-chat', root = base.replace(/\/assistant\/?$/, '');
  var ASK = base + (site ? '/site' : '/chat'), STATUS = base + (site ? '/site' : '/status');

  var css = '#gk-ai-btn{position:fixed;right:18px;bottom:18px;z-index:9990;display:flex;align-items:center;gap:8px;border:0;border-radius:999px;'
    + 'background:#0b7a4b;color:#fff;font:600 14px/1 "Segoe UI",Arial,sans-serif;padding:12px 16px;box-shadow:0 6px 18px rgba(0,0,0,.22);cursor:pointer}'
    + '#gk-ai-btn svg{width:18px;height:18px}#gk-ai-btn:hover{background:#09663f}'
    + '#gk-ai{text-align:left;position:fixed;right:18px;bottom:76px;z-index:9991;width:380px;max-width:calc(100vw - 24px);height:560px;max-height:calc(100dvh - 100px);'
    + 'display:flex;flex-direction:column;background:#fff;border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.25);overflow:hidden;font:14px/1.45 "Segoe UI",Arial,sans-serif;color:#1f2a24}'
    + '#gk-ai[hidden]{display:none}#gk-ai header{background:#0b7a4b;color:#fff;padding:12px 14px;display:flex;align-items:center;gap:8px}'
    + '#gk-ai header b{flex:1;font-size:15px}#gk-ai header small{opacity:.8;font-size:12px}#gk-ai header button{background:none;border:0;color:#fff;font-size:20px;cursor:pointer;padding:0 4px;line-height:1}'
    + '#gk-ai .log{flex:1;overflow-y:auto;padding:12px;background:#f5f8f6;display:flex;flex-direction:column;gap:8px}'
    + '#gk-ai .m{max-width:88%;padding:8px 11px;border-radius:12px;white-space:normal;word-wrap:break-word}#gk-ai .m p{margin:0 0 6px}#gk-ai .m p:last-child{margin:0}'
    + '#gk-ai .m ul,#gk-ai .m ol{margin:4px 0 6px;padding-left:20px}#gk-ai .m a{color:#0b6b42;font-weight:600}'
    + '#gk-ai .u{align-self:flex-end;background:#0b7a4b;color:#fff;border-bottom-right-radius:4px}#gk-ai .u a{color:#fff}'
    + '#gk-ai .a{align-self:flex-start;background:#fff;border:1px solid #e1ebe5;border-bottom-left-radius:4px}#gk-ai .err{align-self:center;color:#b42318;font-size:13px;text-align:center}'
    + '#gk-ai .typing{align-self:flex-start;color:#6b7a72;font-size:13px}#gk-ai .chips{display:flex;flex-wrap:wrap;gap:6px}'
    + '#gk-ai .chips button{border:1px solid #cfe2d7;background:#fff;color:#0b5a38;border-radius:999px;padding:6px 10px;font-size:13px;cursor:pointer}'
    + '#gk-ai form{display:flex;gap:6px;padding:10px;border-top:1px solid #e6ece8;background:#fff}#gk-ai textarea{flex:1;resize:none;border:1px solid #cfdcd5;border-radius:10px;padding:9px 10px;font:inherit;height:42px;max-height:120px}'
    + '#gk-ai form button{border:0;border-radius:10px;background:#0b7a4b;color:#fff;font-weight:600;padding:0 14px;cursor:pointer}#gk-ai form button:disabled{opacity:.5}'
    + '#gk-ai .foot{font-size:11px;color:#8a978f;text-align:center;padding:0 10px 8px;background:#fff}'
    + '@media (max-width:600px){#gk-ai{right:0;left:0;bottom:0;width:auto;max-width:none;height:100dvh;max-height:none;border-radius:0}#gk-ai-btn{right:12px;bottom:12px;padding:12px}#gk-ai-btn span{display:none}}'
    + '.gk-how{margin:0 0 14px;font:14px/1.5 "Segoe UI",Arial,sans-serif;color:#33433b}.gk-how summary{cursor:pointer;display:inline-block;color:#0b7a4b;font-weight:600;padding:4px 0;list-style:none}.gk-how summary::-webkit-details-marker{display:none}'
    + '.gk-how summary:before{content:"?";display:inline-grid;place-items:center;width:20px;height:20px;margin-right:8px;border-radius:50%;background:#0b7a4b;color:#fff;font-size:12px}.gk-how summary:focus-visible{outline:2px solid #0b7a4b;outline-offset:2px;border-radius:6px}'
    + '.gk-how[open]{background:#fff;border:1px solid #dfe8e3;border-radius:12px;padding:10px 16px 14px}.gk-how ol{margin:8px 0 10px;padding-left:28px;list-style:decimal;max-width:75ch}.gk-how li{margin:4px 0;list-style:decimal}'
    + '.gk-how button{border:1px solid #0b7a4b;background:#fff;color:#0b7a4b;border-radius:8px;padding:7px 12px;font:600 13px "Segoe UI",Arial,sans-serif;cursor:pointer}'
    + '@media print{#gk-ai,#gk-ai-btn,.gk-how{display:none!important}}'
    // POS, kitchen and waiter screens: a small tab on the right edge, clear of the order buttons.
    + '#gk-ai-btn.edge{right:0;bottom:auto;top:46%;border-radius:12px 0 0 12px;padding:10px 7px;flex-direction:column;gap:4px;font-size:11px;box-shadow:-2px 2px 10px rgba(0,0,0,.25)}#gk-ai-btn.edge span{display:block!important;writing-mode:vertical-rl;transform:rotate(180deg)}'
    + '#gk-ai.edge{bottom:auto;top:50%;transform:translateY(-50%);right:44px}@media (max-width:600px){#gk-ai.edge{top:0;transform:none;right:0}}'
    // Public website: left of the WhatsApp bubble.
    + '#gk-ai-btn.site{right:92px;bottom:28px}#gk-ai.site{bottom:96px}@media (max-width:600px){#gk-ai-btn.site{right:88px;bottom:28px}}';
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  var btn = document.createElement('button');
  btn.id = 'gk-ai-btn'; btn.type = 'button'; btn.title = 'Ask Gokatale AI';
  btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg><span>Ask AI</span>';
  var box = document.createElement('div');
  box.id = 'gk-ai'; box.hidden = true; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', 'Gokatale AI');
  box.innerHTML = '<header><b>Gokatale AI</b><small class="left"></small><button type="button" class="new" title="New chat">&#8635;</button><button type="button" class="x" title="Close">&times;</button></header>'
    + '<div class="log" aria-live="polite"></div>'
    + '<form><textarea rows="1" placeholder="' + (site ? 'Ask Gokatale AI…' : 'Ask, or type a name or number') + '" maxlength="2000"></textarea><button type="submit">Send</button></form>'
    + '<div class="foot">' + (site ? 'AI can make mistakes. For exact prices see the Pricing page.' : 'AI can make mistakes. Check important figures in Reports.') + '</div>';
  if (place) { btn.classList.add(place); box.classList.add(place); }
  document.body.appendChild(btn); document.body.appendChild(box);
  var log = box.querySelector('.log'), ta = box.querySelector('textarea'), send = box.querySelector('form button');

  var chat = [];
  try { chat = JSON.parse(sessionStorage.getItem(KEY) || '[]') || []; } catch (e) { chat = []; }
  function save() { try { sessionStorage.setItem(KEY, JSON.stringify(chat.slice(-30))); } catch (e) {} }

  function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  // A small, safe markdown: **bold**, [links](/path or https), lists and paragraphs. Everything else is escaped text.
  function inline(s) {
    return esc(s).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (m, t, u) {
      u = u.replace(/&amp;/g, '&');
      if (/^\//.test(u)) u = root + u; else if (!/^https:\/\//i.test(u)) return t;
      return '<a href="' + esc(u) + '"' + (u.indexOf(root) === 0 ? '' : ' target="_blank" rel="noopener"') + '>' + t + '</a>';
    });
  }
  function md(text) {
    var out = '', list = null;
    String(text).split(/\n/).forEach(function (line) {
      var b = line.match(/^\s*[-*•]\s+(.*)/), n = line.match(/^\s*\d+[.)]\s+(.*)/), kind = b ? 'ul' : n ? 'ol' : null;
      if (list && kind !== list) { out += '</' + list + '>'; list = null; }
      if (kind) { if (!list) { out += '<' + kind + '>'; list = kind; } out += '<li>' + inline((b || n)[1]) + '</li>'; }
      else if (line.trim()) out += '<p>' + inline(line.replace(/^#+\s*/, '')) + '</p>';
    });
    return out + (list ? '</' + list + '>' : '');
  }
  function add(role, text) {
    var d = document.createElement('div');
    d.className = role === 'user' ? 'm u' : role === 'assistant' ? 'm a' : role;
    if (role === 'user') d.textContent = text; else d.innerHTML = role === 'assistant' ? md(text) : esc(text);
    log.appendChild(d); log.scrollTop = log.scrollHeight;
    return d;
  }
  function render() {
    log.innerHTML = '';
    if (!chat.length) {
      var hi = add('m a', ''); hi.innerHTML = md(site ? 'Hello! I am **Gokatale AI**. Ask me anything about Gokatale POS: features, prices, apps or how to start.' : 'Hello! I am **Gokatale AI**. Ask me how to do anything, or type a customer, supplier, item or invoice number and I will show its details.');
      var c = document.createElement('div'); c.className = 'chips';
      (site ? ['How much does it cost?', 'Does it work without internet?', 'Can it print to the kitchen?', 'How do I start?']
        : place === 'edge' ? ['How do I split a bill?', 'How do I send an order to the kitchen?', 'How do I reprint a ticket?', 'How much did we sell today?']
        : (tries || ['How much did we sell today?', 'What sold best this week?', 'How do I add an item?'])).forEach(function (q) {
        var b = document.createElement('button'); b.type = 'button'; b.textContent = q; b.onclick = function () { ask(q); }; c.appendChild(b);
      });
      log.appendChild(c);
    }
    chat.forEach(function (m) { add(m.role, m.content); });
  }
  function setLeft(n) { box.querySelector('.left').textContent = typeof n === 'number' ? n + ' questions left today' : ''; }

  var busy = false, tries = null;
  function ask(q) {
    q = String(q || '').trim();
    if (!q || busy) return;
    busy = true; send.disabled = true;
    var history = chat.slice(-16);
    if (!chat.length) log.innerHTML = '';
    add('user', q); ta.value = '';
    var wait = add('typing', 'Thinking…');
    fetch(ASK, { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ question: q, history: history }) })
      .then(function (r) {
        if (r.status === 401) return { ok: false, error: 'Please log in again.' };
        if (r.status === 503) return r.json().catch(function () { return { ok: false, error: 'The assistant is not available right now.' }; });
        if (r.status === 429) return { ok: false, error: 'Too many questions at once. Wait a minute and try again.' };
        return r.json().catch(function () { return { ok: false, error: 'The assistant could not answer just now. Please try again.' }; });
      })
      .then(function (j) {
        wait.remove();
        if (j && j.ok) {
          chat.push({ role: 'user', content: q, private: !!j.private }, { role: 'assistant', content: j.reply, private: !!j.private }); save();
          add('assistant', j.reply);
        } else {
          add('err', (j && (j.error || j.message)) || 'Something went wrong.');
        }
        if (j && typeof j.left === 'number') setLeft(j.left);
      })
      .catch(function () { wait.remove(); add('err', 'No internet connection. Please try again.'); })
      .finally(function () { busy = false; send.disabled = false; ta.focus(); });
  }

  function open() {
    box.hidden = false; render(); ta.focus();
    fetch(STATUS, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); }).then(function (j) { if (j && j.ok) setLeft(j.left); if (j && j.tries && j.tries.length && place !== 'edge') { tries = j.tries; if (!chat.length && !busy) render(); } }).catch(function () {});
  }
  // "How this page works": a line above the page that opens a few plain steps.
  var main = help && document.querySelector('.gk-bo-main, .main-content-wrapper');
  if (main) {
    var h = document.createElement('details'); h.className = 'gk-how';
    h.innerHTML = '<summary>How this page works</summary><ol>' + help[1].map(function (s) { return '<li>' + inline(s).replace(/\*([^*]+)\*/g, '<i>$1</i>') + '</li>'; }).join('') + '</ol><button type="button">Ask Gokatale AI</button>';
    h.querySelector('button').onclick = function () { if (box.hidden) open(); };
    main.insertBefore(h, main.firstChild);
  }
  btn.onclick = function () { if (box.hidden) open(); else box.hidden = true; };
  box.querySelector('.x').onclick = function () { box.hidden = true; };
  box.querySelector('.new').onclick = function () { chat = []; save(); render(); ta.focus(); };
  box.querySelector('form').onsubmit = function (e) { e.preventDefault(); ask(ta.value); };
  ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(ta.value); } });
  ta.addEventListener('input', function () { ta.style.height = '42px'; ta.style.height = Math.min(120, ta.scrollHeight) + 'px'; });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) box.hidden = true; });
})();
