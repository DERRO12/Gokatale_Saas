/* Gokatale: asks once for the cash in the drawer when a till opens. It never blocks selling and never takes the cursor from the scanner. */
(function () {
    var o = window.GK_OPENING, key = 'gk_opening_' + (o && o.id);
    try { if (!o || window.GK_WELCOME || localStorage.getItem(key)) return; } catch (e) { if (!o) return; }
    var f = document.createElement('form');
    f.id = 'gk_opening';
    f.setAttribute('autocomplete', 'off');
    f.style.cssText = 'position:fixed;z-index:1040;left:50%;top:64px;transform:translateX(-50%);display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:center;max-width:94vw;box-sizing:border-box;'
        + 'padding:10px 14px;background:#fff;color:#1f2937;border:1px solid #d1d5db;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.18);font-size:15px';
    f.innerHTML = '<label for="gk_opening_amount" style="margin:0;font-weight:600">Cash in the drawer to start <span></span></label>'
        + '<input id="gk_opening_amount" inputmode="decimal" placeholder="0" style="width:130px;height:40px;padding:0 10px;border:1px solid #9ca3af;border-radius:8px;font-size:16px;background:#fff;color:#1f2937">'
        + '<button type="submit" style="height:40px;padding:0 16px;border:0;border-radius:8px;background:#0f766e;color:#fff;font-weight:600">Save</button>'
        + '<button type="button" style="height:40px;padding:0 12px;border:1px solid #d1d5db;border-radius:8px;background:#fff;color:#374151">No cash</button>'
        + '<small role="alert" style="flex-basis:100%;color:#b91c1c;text-align:center;display:none"></small>';
    f.querySelector('span').textContent = o.currency ? '(' + o.currency + ')' : '';
    var input = f.querySelector('input'), save = f.querySelector('[type=submit]'), note = f.querySelector('small');
    function done() { try { localStorage.setItem(key, '1'); } catch (e) {} f.remove(); }
    function fail(t) { note.textContent = t; note.style.display = 'block'; save.disabled = false; }
    f.querySelector('[type=button]').addEventListener('click', done);
    ['keydown', 'keyup', 'keypress'].forEach(function (n) { f.addEventListener(n, function (e) { e.stopPropagation(); }); });
    f.addEventListener('submit', function (e) {
        e.preventDefault();
        save.disabled = true;
        var b = new FormData();
        b.append('amount', input.value.trim());
        fetch(o.url, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
            if (!r.ok) return fail(r.message);
            done();
            if (window.toastr) toastr['success']('Opening cash saved.', '');
        }).catch(function () { fail('Not saved. Check the internet and try again.'); });
    });
    document.body.appendChild(f);
    /* Sits at the foot of the empty cart, so items, search and buttons stay free. */
    function place() {
        var c = document.querySelector('.order_holder'), r = c && c.getBoundingClientRect();
        if (!r || r.width < 200 || r.height < 60) { f.style.left = '50%'; f.style.top = '64px'; f.style.width = 'auto'; return; }
        f.style.left = (r.left + r.width / 2) + 'px';
        f.style.width = Math.min(r.width - 12, 420) + 'px';
        f.style.top = Math.max(r.top, r.bottom - f.offsetHeight - 6) + 'px';
    }
    place();
    window.addEventListener('resize', place);
    window.addEventListener('load', place);
    var n = 0, t = setInterval(function () { place(); if (++n > 20 || !f.isConnected) clearInterval(t); }, 500);
})();
