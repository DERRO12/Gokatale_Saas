/* Gokatale sign-in helpers: greeting, show password, caps lock, remember email, PIN keypad, busy button. */
(function () {
  var $ = window.jQuery;
  var h = new Date().getHours();
  var greet = document.getElementById('gkl-greet');
  if (greet) greet.textContent = h < 12 ? 'Good morning' : (h < 17 ? 'Good afternoon' : 'Good evening');

  var email = document.getElementById('email_address');
  var pass = document.getElementById('password');
  var remember = document.getElementById('gkl-remember');
  var form = document.getElementById('gkl-form');
  try {
    var saved = localStorage.getItem('gk_login_email');
    if (email && !email.value && saved) { email.value = saved; if (pass && window.innerWidth > 980) pass.focus(); }
    else if (email && !email.value && window.innerWidth > 980) email.focus();
    var code = document.getElementById('restaurant_code');
    if (code && !code.value) code.value = localStorage.getItem('gk_restaurant_code') || '';
    // This device signed in with a PIN last time: open that side again, with the code filled in.
    var pin = document.querySelector('.btn_pin_trigger'), how = document.getElementById('active_login_button_hidden');
    if (code && code.value && pin && how && how.value !== '2' && localStorage.getItem('gk_login_tab') === '2')
      $(function () { pin.click();   // after the page's own script is ready
        setTimeout(function () { var f = document.querySelector('#loginpin input'); if (f) f.focus(); }, 300); });
  } catch (e) {}

  var eye = document.getElementById('gkl-eye');
  if (eye && pass) eye.addEventListener('click', function () {
    var show = pass.type === 'password';
    pass.type = show ? 'text' : 'password';
    eye.textContent = show ? 'Hide' : 'Show';
    eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    pass.focus();
  });

  var caps = document.getElementById('gkl-caps');
  if (pass && caps) ['keydown', 'keyup'].forEach(function (ev) {
    pass.addEventListener(ev, function (e) { if (e.getModifierState) caps.hidden = !e.getModifierState('CapsLock'); });
  });

  if (form) form.addEventListener('submit', function () {
    try {
      if (remember && remember.checked && email && email.value) localStorage.setItem('gk_login_email', email.value.trim());
      else if (remember && !remember.checked) localStorage.removeItem('gk_login_email');
      var code = document.getElementById('restaurant_code');
      if (code && code.value) localStorage.setItem('gk_restaurant_code', code.value.trim());
      var how = document.getElementById('active_login_button_hidden');
      if (how) localStorage.setItem('gk_login_tab', how.value);
    } catch (e) {}
    var b = form.querySelector('.gkl-submit'); if (b) b.classList.add('busy');
  });

  // PIN keypad: types into the PIN boxes made by the pinlogin plugin.
  document.querySelectorAll('.gkl-keypad button').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!$) return;
      var fields = $('#loginpin input');
      var k = btn.getAttribute('data-key');
      if (k === 'clear') { fields.val(''); fields.first().focus(); return; }
      if (k === 'back') {
        var filled = fields.filter(function () { return this.value !== ''; });
        filled.last().val('').focus(); return;
      }
      var empty = fields.filter(function () { return this.value === ''; }).first();
      if (!empty.length) return;
      empty.focus().val(k).trigger('input');
    });
  });
})();
// brand board: count the sample sales figure up once
(function () {
  var el = document.querySelector('[data-gkl-count]'); if (!el) return;
  var to = +el.getAttribute('data-gkl-count'), t0 = null;
  function step(t) { if (!t0) t0 = t; var p = Math.min(1, (t - t0) / 1400); el.textContent = Math.round(to * (1 - Math.pow(1 - p, 3))).toLocaleString('en-US'); if (p < 1) requestAnimationFrame(step); }
  requestAnimationFrame(step);
})();
