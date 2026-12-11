<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Order from {{ $outlet->outlet_name ?? $company->business_name }}</title>
<meta name="description" content="Pick what you want and send your order on WhatsApp.">
<meta property="og:title" content="Order from {{ $outlet->outlet_name ?? $company->business_name }} on WhatsApp">
<meta property="og:description" content="Pick your items, send the order on WhatsApp. No app needed.">
<meta name="theme-color" content="#0b7a4b">
<style>
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f4f7f5;color:#13201a}
.top{background:#0b7a4b;color:#fff;padding:18px 16px 14px;position:sticky;top:0;z-index:5;box-shadow:0 2px 10px rgba(0,0,0,.12)}
.top h1{margin:0;font-size:20px}.top p{margin:4px 0 0;font-size:13px;opacity:.9}
.search{margin-top:10px;width:100%;padding:11px 14px;border-radius:12px;border:0;font-size:15px}
.cats{display:flex;gap:8px;overflow-x:auto;padding:10px 16px;background:#fff;border-bottom:1px solid #e3ebe6;position:sticky;top:var(--th,118px);z-index:4}
.cats button{flex:none;border:1px solid #cfe0d6;background:#fff;border-radius:999px;padding:7px 14px;font-size:14px;cursor:pointer}
.cats button.on{background:#0b7a4b;color:#fff;border-color:#0b7a4b}
main{max-width:760px;margin:0 auto;padding:12px 12px 140px}
h2{font-size:15px;margin:18px 4px 8px;color:#456}
.item{display:flex;gap:12px;align-items:center;background:#fff;border-radius:14px;padding:10px;margin-bottom:8px;box-shadow:0 1px 3px rgba(0,0,0,.05)}
.item img,.item .ph{width:64px;height:64px;border-radius:10px;object-fit:cover;flex:none;background:#e8f2ec;display:flex;align-items:center;justify-content:center;font-weight:800;color:#0b7a4b;font-size:22px}
.item .t{flex:1;min-width:0}.item b{display:block;font-size:15px}.item small{color:#678;display:block;font-size:12px;margin-top:2px}
.item .pr{font-weight:700;color:#0b7a4b;margin-top:3px}
.qty{display:flex;align-items:center;gap:6px}
.qty button{width:34px;height:34px;border-radius:10px;border:0;background:#0b7a4b;color:#fff;font-size:20px;cursor:pointer}
.qty button.m{background:#e3efe8;color:#0b7a4b}.qty span{min-width:20px;text-align:center;font-weight:700}
.bar{position:fixed;left:0;right:0;bottom:0;background:#fff;box-shadow:0 -4px 16px rgba(0,0,0,.1);padding:12px 16px calc(12px + env(safe-area-inset-bottom));z-index:6}
.bar button{width:100%;max-width:728px;display:block;margin:0 auto;padding:15px;border:0;border-radius:14px;background:#25d366;color:#fff;font-size:17px;font-weight:700;cursor:pointer}
.bar button:disabled{background:#b9c7bf}
.sheet{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;z-index:9;align-items:flex-end;justify-content:center}
.sheet.on{display:flex}
.sheet form{background:#fff;width:100%;max-width:560px;border-radius:20px 20px 0 0;padding:18px 16px calc(18px + env(safe-area-inset-bottom));max-height:92vh;overflow:auto}
.sheet h3{margin:0 0 10px}
.sheet label{display:block;font-size:13px;font-weight:600;margin:12px 0 5px}
.sheet input,.sheet textarea{width:100%;padding:12px;border:1px solid #cfdcd4;border-radius:10px;font-size:16px;font-family:inherit}
.seg{display:flex;gap:8px}.seg label{flex:1;margin:0;border:1.5px solid #cfdcd4;border-radius:10px;padding:11px;text-align:center;cursor:pointer;font-size:14px}
.seg input{display:none}.seg label:has(input:checked){border-color:#0b7a4b;background:#e8f7ef;color:#0b5d3a}
.sum{background:#f4f7f5;border-radius:12px;padding:10px 12px;font-size:14px;margin-top:12px}
.sum div{display:flex;justify-content:space-between;padding:2px 0}
.err{color:#b42318;font-size:14px;margin-top:10px}
.done{text-align:center;padding:40px 20px}.done .big{font-size:56px}
.wa{display:inline-block;margin-top:14px;padding:14px 22px;border-radius:14px;background:#25d366;color:#fff;font-weight:700;text-decoration:none;font-size:16px}
.note{background:#fff7e6;border:1px solid #fde3a7;border-radius:12px;padding:10px 12px;font-size:14px;margin:4px 4px 10px}
.foot{text-align:center;font-size:12px;color:#89a;margin:28px 0}.foot a{color:#0b7a4b}
.outlets a{display:block;background:#fff;border-radius:14px;padding:16px;margin-bottom:10px;text-decoration:none;color:inherit;font-weight:700;box-shadow:0 1px 3px rgba(0,0,0,.05)}
.outlets small{display:block;font-weight:400;color:#678;margin-top:3px}
</style>
</head>
<body>
<div class="top" id="top">
  <h1>{{ $outlet->outlet_name ?? $company->business_name }}</h1>
  <p>@if ($outlet) Pick what you want, then send your order on WhatsApp. @else Choose a branch to order from. @endif</p>
  @if ($outlet && !empty($catalog))<input class="search" id="q" type="search" placeholder="Search…" autocomplete="off">@endif
</div>

@if (! $outlet && ! $open)
  <main><div class="done"><div class="big">🙏</div><p>Orders on WhatsApp are closed right now. Please try again later.</p></div></main>
@elseif (! $outlet)
  <main class="outlets">
    @foreach ($outlets as $ot)
      <a href="{{ url('order/'.$company->slug.'/'.$ot->id) }}">{{ $ot->outlet_name }}<small>{{ $ot->address }}</small></a>
    @endforeach
  </main>
@elseif (! $open)
  <main><div class="done"><div class="big">🙏</div><p>Online orders are closed right now. Please try again later.</p></div></main>
@elseif (empty($catalog))
  <main><div class="done"><div class="big">🛒</div><p>Nothing is on sale online yet. Please check back soon.</p></div></main>
@else
  <div class="cats" id="cats"><button class="on" data-c="">All</button>@foreach (array_keys($catalog) as $c)<button data-c="{{ $c }}">{{ $c }}</button>@endforeach</div>
  <main id="list">
    @if ($outlet->gk_wa_note)<div class="note">{{ $outlet->gk_wa_note }}</div>@endif
    @foreach ($catalog as $cat => $rows)
      <section data-cat="{{ $cat }}"><h2>{{ $cat }}</h2>
      @foreach ($rows as $r)
        <div class="item" data-id="{{ $r['id'] }}" data-name="{{ $r['name'] }}" data-price="{{ $r['price'] }}" data-dprice="{{ $r['dprice'] }}" data-s="{{ mb_strtolower($r['name'].' '.$cat) }}">
          @if ($r['photo'])<img src="{{ $r['photo'] }}" alt="" loading="lazy">@else<div class="ph">{{ mb_strtoupper(mb_substr($r['name'], 0, 1)) }}</div>@endif
          <div class="t"><b>{{ $r['name'] }}</b>@if ($r['desc'])<small>{{ $r['desc'] }}</small>@endif<div class="pr">{{ $currency }} {{ number_format($r['price']) }}</div></div>
          <div class="qty"><button type="button" class="m" data-d="-1" hidden>−</button><span hidden>0</span><button type="button" data-d="1">+</button></div>
        </div>
      @endforeach
      </section>
    @endforeach
    <div class="foot">Orders by <a href="{{ url('/') }}" target="_blank" rel="noopener">Gokatale POS</a></div>
  </main>

  <div class="bar"><button id="go" disabled>Pick your items</button></div>

  <div class="sheet" id="sheet">
    <form id="f" novalidate>
      <h3>Your details</h3>
      <label for="n">Your name</label><input id="n" name="name" autocomplete="name" required maxlength="120">
      <label for="p">Your phone number</label><input id="p" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="07XX XXX XXX" required maxlength="30">
      @if ($outlet->gk_wa_delivery)
      <label>How do you want it?</label>
      <div class="seg"><label><input type="radio" name="type" value="pickup" checked> I'll pick it up</label><label><input type="radio" name="type" value="delivery"> Deliver to me</label></div>
      <div id="addrBox" hidden><label for="a">Delivery address</label><input id="a" name="address" maxlength="255" placeholder="Area, street, landmark"></div>
      @else <input type="hidden" name="type" value="pickup"> @endif
      <label for="no">Note (optional)</label><textarea id="no" name="note" rows="2" maxlength="500" placeholder="Anything we should know"></textarea>
      <div class="sum" id="sum"></div>
      <div class="err" id="err" hidden></div>
      <div class="bar" style="position:static;box-shadow:none;padding:14px 0 0"><button id="send" type="submit">Send order on WhatsApp</button></div>
      <p style="text-align:center;margin:10px 0 0"><a href="#" id="back" style="color:#456">Back to items</a></p>
    </form>
  </div>

  <div class="sheet" id="ok"><form onsubmit="return false"><div class="done" style="padding:20px 0"><div class="big">✅</div><h3 id="okT"></h3><p>If WhatsApp did not open, tap the button below to send your order.</p><a class="wa" id="okA" href="#">Open WhatsApp</a></div></form></div>

<script>
(function () {
  var cur = @json($currency), fee = {{ (float) $outlet->gk_wa_delivery_fee }}, cart = {}, KEY = 'gk_wa_cart_{{ $outlet->id }}';
  var top = document.getElementById('top'); document.documentElement.style.setProperty('--th', top.offsetHeight + 'px');
  var fmt = function (v) { return cur + ' ' + Math.round(v).toLocaleString('en-US'); };
  try { cart = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) {}
  try { var me = JSON.parse(localStorage.getItem('gk_wa_me') || '{}'); ['n', 'p', 'a'].forEach(function (k) { if (me[k]) document.getElementById(k).value = me[k]; }); } catch (e) {}
  var items = document.querySelectorAll('.item'), go = document.getElementById('go');
  function type() { var r = document.querySelector('input[name=type]:checked'); return r ? r.value : 'pickup'; }
  function draw() {
    var n = 0, t = 0, d = type() === 'delivery';
    items.forEach(function (el) {
      var q = cart[el.dataset.id] || 0, s = el.querySelector('.qty span'), m = el.querySelector('.qty .m');
      s.textContent = q; s.hidden = m.hidden = !q; n += q; t += q * parseFloat(d ? el.dataset.dprice : el.dataset.price);
    });
    go.disabled = !n; go.textContent = n ? 'Order ' + n + (n === 1 ? ' item' : ' items') + ' · ' + fmt(t) : 'Pick your items';
    var h = ''; items.forEach(function (el) { var q = cart[el.dataset.id]; if (q) h += '<div><span>' + q + ' x ' + el.dataset.name.replace(/</g, '&lt;') + '</span><span>' + fmt(q * parseFloat(d ? el.dataset.dprice : el.dataset.price)) + '</span></div>'; });
    if (d && fee > 0) { h += '<div><span>Delivery</span><span>' + fmt(fee) + '</span></div>'; t += fee; }
    document.getElementById('sum').innerHTML = h + '<div style="font-weight:800;border-top:1px solid #dde7e1;margin-top:6px;padding-top:6px"><span>Total</span><span>' + fmt(t) + '</span></div>';
    localStorage.setItem(KEY, JSON.stringify(cart));
  }
  document.getElementById('list').addEventListener('click', function (e) {
    var b = e.target.closest('.qty button'); if (!b) return;
    var id = b.closest('.item').dataset.id; cart[id] = Math.max(0, (cart[id] || 0) + parseInt(b.dataset.d, 10)); if (!cart[id]) delete cart[id]; draw();
  });
  document.getElementById('cats').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    document.querySelectorAll('#cats button').forEach(function (x) { x.classList.toggle('on', x === b); });
    document.querySelectorAll('section[data-cat]').forEach(function (s) { s.hidden = b.dataset.c && s.dataset.cat !== b.dataset.c; });
  });
  document.getElementById('q').addEventListener('input', function () {
    var v = this.value.trim().toLowerCase();
    items.forEach(function (el) { el.hidden = v && el.dataset.s.indexOf(v) === -1; });
    document.querySelectorAll('section[data-cat]').forEach(function (s) { s.hidden = !s.querySelector('.item:not([hidden])'); });
  });
  var sheet = document.getElementById('sheet');
  go.onclick = function () { draw(); sheet.classList.add('on'); };
  document.getElementById('back').onclick = function (e) { e.preventDefault(); sheet.classList.remove('on'); };
  document.querySelectorAll('input[name=type]').forEach(function (r) { r.onchange = function () { var ab = document.getElementById('addrBox'); if (ab) ab.hidden = type() !== 'delivery'; draw(); }; });
  document.getElementById('f').onsubmit = function (e) {
    e.preventDefault(); var err = document.getElementById('err'), send = document.getElementById('send'); err.hidden = true;
    var body = { name: document.getElementById('n').value.trim(), phone: document.getElementById('p').value.trim(), type: type(),
      address: (document.getElementById('a') || {}).value || '', note: document.getElementById('no').value.trim(), outlet_id: {{ $outlet->id }},
      items: Object.keys(cart).map(function (id) { return { id: +id, qty: cart[id] }; }) };
    if (!body.name || body.phone.replace(/\D/g, '').length < 9) { err.textContent = 'Please type your name and phone number.'; err.hidden = false; return; }
    if (body.type === 'delivery' && !body.address.trim()) { err.textContent = 'Please type where to deliver.'; err.hidden = false; return; }
    send.disabled = true; send.textContent = 'Sending…';
    fetch(@json(request()->url()), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { return [r.ok, j]; }); })
      .then(function (x) {
        if (!x[0]) { throw new Error(x[1].message || 'Could not send. Please try again.'); }
        localStorage.setItem('gk_wa_me', JSON.stringify({ n: body.name, p: body.phone, a: body.address })); cart = {}; localStorage.removeItem(KEY);
        sheet.classList.remove('on'); document.getElementById('okT').textContent = 'Order #' + x[1].id + ' · ' + x[1].total;
        document.getElementById('okA').href = x[1].whatsapp; document.getElementById('ok').classList.add('on'); draw();
        window.location.href = x[1].whatsapp;
      })
      .catch(function (ex) { err.textContent = ex.message; err.hidden = false; })
      .finally(function () { send.disabled = false; send.textContent = 'Send order on WhatsApp'; });
  };
  draw();
})();
</script>
@endif
</body>
</html>
