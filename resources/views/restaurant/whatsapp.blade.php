@extends('layouts.backoffice', ['title' => 'Online orders'])

@php
  $money = fn ($v) => \App\Services\WhatsAppOrders::money($company, (float) $v);
  $labels = ['new' => ['New', 'warn'], 'accepted' => ['Accepted', 'info'], 'ready' => ['Ready', 'ok'], 'done' => ['Done', 'mute'], 'cancelled' => ['Cancelled', 'bad']];
  $on = (int) $outlet->gk_wa_enabled === 1;
  $retail = app(\App\Support\Tenant::class)->isRetail();
  $shareText = 'Order from '.$outlet->outlet_name.' on WhatsApp: '.$link;
@endphp

@section('content')
<style>
.gkwa{display:grid;gap:16px;max-width:1100px}
.gkwa-top{display:grid;grid-template-columns:1.2fr 1fr;gap:16px}@media(max-width:900px){.gkwa-top{grid-template-columns:1fr}}
.gkwa h2{margin:0 0 6px;font-size:18px}
.gkwa-link{display:flex;gap:8px;align-items:center;flex-wrap:wrap;background:#f1f8f4;border-radius:12px;padding:10px 12px;font-weight:600;word-break:break-all}
.gkwa-qr{display:flex;gap:16px;align-items:center;flex-wrap:wrap}.gkwa-qr svg{border:1px solid #e3ebe6;border-radius:12px;padding:6px;background:#fff}
.gkwa-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.gkwa-tabs a{padding:7px 14px;border-radius:999px;border:1px solid #d6e4dc;text-decoration:none;color:#244;font-size:14px}.gkwa-tabs a.on{background:#0b7a4b;color:#fff;border-color:#0b7a4b}
.gkwa-o{border:1px solid #e3ebe6;border-radius:14px;padding:14px;margin-bottom:10px;background:#fff}
.gkwa-o.new{border-color:#f59e0b;box-shadow:0 0 0 3px #fef3c7}
.gkwa-o header{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center}
.gkwa-o ul{margin:8px 0;padding-left:18px;font-size:14px}
.gkwa-o .act{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}
.gkwa-b{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700}
.gkwa-b.warn{background:#fef3c7;color:#92400e}.gkwa-b.info{background:#e0f2fe;color:#075985}.gkwa-b.ok{background:#dcfce7;color:#166534}.gkwa-b.mute{background:#eef2f0;color:#567}.gkwa-b.bad{background:#fee2e2;color:#991b1b}
.gkwa-steps{margin:6px 0 0;padding-left:18px;font-size:14px;line-height:1.7}
.gkwa-look{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:700px){.gkwa-look{grid-template-columns:1fr}}.gkwa-pic{display:flex;gap:10px;align-items:center;margin-bottom:6px}.gkwa-pic img{object-fit:cover;border:1px solid #e3ebe6}
.gkwa label.chk{display:flex;gap:8px;align-items:center;font-weight:600;margin:6px 0}
</style>

<div class="gkwa">
  @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif

  @if ($outlets->count() > 1)
  <form method="get" style="display:flex;gap:8px;align-items:center"><span class="gk-help">Branch</span>
    <select name="outlet" onchange="this.form.submit()">@foreach ($outlets as $ot)<option value="{{ $ot->id }}" @selected($ot->id == $outlet->id)>{{ $ot->outlet_name }}</option>@endforeach</select>
  </form>
  @endif

  <div class="gkwa-top">
    @if ($canSetUp)
    <form class="gk-card" method="post" action="{{ route('wa.settings') }}">@csrf
      <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
      <h2>WhatsApp ordering {!! $on ? '<span class="gkwa-b ok">On</span>' : '<span class="gkwa-b mute">Off</span>' !!}</h2>
      <p class="gk-help" style="margin:0 0 10px">Customers open your link, pick items from your list, type their name and number, and the order comes to your WhatsApp and to this page.</p>
      <label class="chk"><input type="checkbox" name="enabled" value="1" @checked($on || ! $outlet->gk_wa_number)> Take orders on WhatsApp</label>
      <div class="gk-field"><label for="wan">WhatsApp number that receives orders</label>
        <input id="wan" name="number" type="tel" value="{{ old('number', $outlet->gk_wa_number ?: $outlet->phone) }}" placeholder="0772 123456"></div>
      <label class="chk"><input type="checkbox" name="delivery" value="1" @checked((int) $outlet->gk_wa_delivery === 1)> We deliver</label>
      <div class="gk-field"><label for="wad">Delivery fee ({{ \App\Services\WhatsAppOrders::currency($company) }}, 0 for free)</label>
        <input id="wad" name="delivery_fee" type="number" min="0" step="any" value="{{ old('delivery_fee', (float) $outlet->gk_wa_delivery_fee) }}"></div>
      <div class="gk-field"><label for="wanote">Message at the top of your page (optional)</label>
        <input id="wanote" type="text" name="note" maxlength="255" value="{{ old('note', $outlet->gk_wa_note) }}" placeholder="Open 8am to 10pm. Free delivery in Ntinda."></div>
      <button class="gk-btn gk-btn-primary">{{ $on ? 'Save' : 'Turn on WhatsApp ordering' }}</button>
      <p class="gk-help" style="margin:10px 0 0">{{ $items }} items are on your page. To change them, edit {{ $retail ? 'your items' : 'prices and items in the menu' }}; to hide an item online, untick it in "Items sold online".</p>
    </form>
    @endif

    <div class="gk-card" id="share">
      <h2>Your order link</h2>
      @if (! $on)<p class="gk-help">Turn WhatsApp ordering on to start taking orders with this link.</p>@endif
      <div class="gkwa-link"><span id="walink">{{ $link }}</span></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin:10px 0">
        <button type="button" class="gk-btn gk-btn-ghost gk-btn-sm" id="copy">Copy link</button>
        <a class="gk-btn gk-btn-primary gk-btn-sm" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode($shareText) }}">Share on WhatsApp</a>
        <a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" href="{{ $link }}">Open my page</a>
        <a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" href="{{ route('wa.poster', ['outlet' => $outlet->id]) }}">Print QR poster</a>
        <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('wa.qr', ['outlet' => $outlet->id]) }}">Download QR code</a>
        <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('wa.qr', ['outlet' => $outlet->id, 'as' => 'svg']) }}" title="Sharp at any size, for big banners">QR for printers (SVG)</a>
      </div>
      <div class="gkwa-qr">{!! $qr !!}
        <ol class="gkwa-steps"><li>Put the link on your WhatsApp status and business profile.</li><li>Print the QR poster for your counter{{ $retail ? '' : ' and tables' }}.</li><li>Orders show below, with a sound, and on your WhatsApp.</li></ol>
      </div>
    </div>
  </div>

  @if ($canSetUp)
  <form class="gk-card" id="look" method="post" action="{{ route('wa.page') }}" enctype="multipart/form-data">@csrf
    <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
    <h2>How your page looks</h2>
    <p class="gk-help" style="margin:0 0 12px">Your logo, a big cover picture and photos of your {{ $retail ? 'shop and products' : 'place and food' }} make customers trust you and order more. They show on {{ $link }} and when you share the link on WhatsApp.</p>
    <div class="gkwa-look">
      <div class="gk-field"><label>Logo (square works best)</label>
        @if ($look['logo'])<div class="gkwa-pic"><img src="{{ $look['logo'] }}" alt="" style="width:72px;height:72px;border-radius:14px"><label class="chk" style="font-weight:400"><input type="checkbox" name="remove[]" value="{{ $company->gk_shop_logo ?? \DB::table('tbl_companies')->where('id', $company->id)->value('gk_shop_logo') }}"> remove</label></div>@endif
        <input type="file" name="logo" accept="image/jpeg,image/png,image/webp"></div>
      <div class="gk-field"><label>Cover picture (wide, for example {{ $retail ? 'your shop front or your best products' : 'your front or your best dish' }})</label>
        @if ($look['cover'])<div class="gkwa-pic"><img src="{{ $look['cover'] }}" alt="" style="width:160px;height:72px;border-radius:10px"><label class="chk" style="font-weight:400"><input type="checkbox" name="remove[]" value="{{ \DB::table('tbl_companies')->where('id', $company->id)->value('gk_shop_cover') }}"> remove</label></div>@endif
        <input type="file" name="cover" accept="image/jpeg,image/png,image/webp"></div>
    </div>
    <div class="gk-field"><label>Photos of your {{ $retail ? 'shop and products' : 'place and food' }} (up to 6)</label>
      @php $gkPhotoPaths = json_decode((string) \DB::table('tbl_companies')->where('id', $company->id)->value('gk_shop_photos'), true) ?: []; @endphp
      @if ($gkPhotoPaths)<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:8px">@foreach ($gkPhotoPaths as $i => $p)<div class="gkwa-pic"><img src="{{ asset('storage/'.$p) }}" alt="" style="width:96px;height:72px;border-radius:10px"><label class="chk" style="font-weight:400"><input type="checkbox" name="remove[]" value="{{ $p }}"> remove</label></div>@endforeach</div>@endif
      @if (count($gkPhotoPaths) < 6)<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>@endif</div>
    <div class="gk-field"><label for="shab">A few words about you</label><textarea id="shab" name="about" rows="2" maxlength="500" placeholder="{{ $retail ? 'Quality products at fair prices in the heart of Ntinda since 2015.' : 'Fresh local food and cold drinks in the heart of Ntinda since 2015.' }}">{{ old('about', $look['about']) }}</textarea></div>
    <div class="gkwa-look">
      <div class="gk-field"><label for="shh">Opening hours</label><input id="shh" name="hours" maxlength="190" value="{{ old('hours', $look['hours']) }}" placeholder="Mon to Sat 7am to 11pm, Sun 10am to 9pm"></div>
      <div class="gk-field"><label for="shc">Page colour</label><input id="shc" type="color" name="color" value="{{ old('color', $look['color']) }}" style="height:42px;width:90px;padding:2px"></div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="gk-btn gk-btn-primary">Save my page</button><a class="gk-btn gk-btn-ghost" target="_blank" href="{{ $link }}">See my page</a></div>
  </form>
  @endif

  @if ($canSetUp)
  @php
    $greet = "Hello! Welcome to {$outlet->outlet_name}. 👋\nOrder here in 1 minute, see all our items and prices: {$link}\nPick what you want and tap Send. We reply right away.";
    $away = "Thanks for your message! We are away right now, but you can still order here: {$link}\nWe will confirm as soon as we are back.";
    $menuReply = ($retail ? 'Here are our items with prices' : 'Here is our menu with prices').". Tap to order: {$link}";
  @endphp
  <div class="gk-card">
    <h2>Reply automatically on WhatsApp (free, no sign-up)</h2>
    <p class="gk-help" style="margin:0 0 10px">The <b>WhatsApp Business</b> app (free on Play Store) can answer customers by itself. Paste these three messages once, and every customer who writes to you gets your order link automatically.</p>
    @foreach ([['Greeting message', 'Settings → Business tools → Greeting message → turn on, paste, Save. Sent to new customers and anyone who has not written for 14 days.', $greet],
               ['Away message', 'Settings → Business tools → Away message → turn on, "Outside of business hours", paste, Save.', $away],
               [$retail ? 'Quick reply /prices' : 'Quick reply /menu', 'Settings → Business tools → Quick replies → + → shortcut "'.($retail ? 'prices' : 'menu').'", paste, Save. In any chat, type /'.($retail ? 'prices' : 'menu').' to send it.', $menuReply]] as [$title, $how, $text])
    <div style="border:1px solid #e3ebe6;border-radius:12px;padding:12px;margin-bottom:10px">
      <b>{{ $title }}</b> <span class="gk-help">· {{ $how }}</span>
      <div style="white-space:pre-line;background:#f6faf7;border-radius:8px;padding:8px 10px;margin:8px 0;font-size:14px" data-copy>{{ $text }}</div>
      <button type="button" class="gk-btn gk-btn-ghost gk-btn-sm" onclick="var b=this;navigator.clipboard.writeText(b.previousElementSibling.innerText).then(function(){b.textContent='Copied, now paste it in WhatsApp Business'})">Copy message</button>
    </div>
    @endforeach
    <p class="gk-help" style="margin:0">Also put your link in WhatsApp Business → Settings → Business profile → Website, and on your status every morning.</p>
  </div>
  @endif

  @if ($canSell)
  <div class="gk-card" id="orders"@if ($on) style="order:-1"@endif>
    <h2>Orders</h2>
    <div class="gkwa-tabs">
      @foreach (['open' => 'To do ('.(($counts['new'] ?? 0) + ($counts['accepted'] ?? 0) + ($counts['ready'] ?? 0)).')', 'done' => 'Done', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $l)
        <a href="{{ route('wa.index', ['outlet' => $outlet->id, 'status' => $k]) }}" class="{{ $status === $k ? 'on' : '' }}">{{ $l }}</a>
      @endforeach
    </div>
    @forelse ($orders as $o)
      @php($items = json_decode($o->items, true) ?: [])
      <div class="gkwa-o {{ $o->status === 'new' ? 'new' : '' }}" data-id="{{ $o->id }}" data-where="{{ $o->type === 'table' ? 'Table: '.$o->address : ($o->type === 'delivery' ? 'Delivery' : 'Pickup') }}" data-items='@json(array_map(fn ($i) => ['id' => $i['id'], 'qty' => $i['qty']], $items))'>
        <header><b>#{{ $o->id }} · {{ $o->customer_name }} · <a href="tel:+{{ $o->customer_phone }}">+{{ $o->customer_phone }}</a></b>
          <span><span class="gkwa-b {{ $labels[$o->status][1] ?? 'mute' }}">{{ $labels[$o->status][0] ?? $o->status }}</span> <small class="gk-help">{{ \Carbon\Carbon::parse($o->created_at)->diffForHumans() }}</small></span></header>
        <ul>@foreach ($items as $i)<li>{{ $i['qty'] }} x {{ $i['name'] }} <span class="gk-help">{{ $money($i['qty'] * $i['price']) }}</span></li>@endforeach</ul>
        <div><b>{{ $money($o->total) }}</b> @if ((float) $o->delivery_fee > 0)<span class="gk-help">(delivery {{ $money($o->delivery_fee) }})</span>@endif ·
          {{ ['delivery' => 'Deliver to: ', 'table' => 'Table: '][$o->type] ?? 'Pickup' }}{{ $o->type !== 'pickup' ? $o->address : '' }}@if ($o->note) · <i>{{ $o->note }}</i>@endif</div>
        <div class="act">
          @if ($o->status === 'new')<button class="gk-btn gk-btn-primary gk-btn-sm" data-st="accepted">Accept and tell customer</button>@endif
          @if (in_array($o->status, ['new', 'accepted']))<button class="gk-btn gk-btn-ghost gk-btn-sm" data-st="ready">{{ ['delivery' => 'On the way', 'table' => 'Ready, coming to the table'][$o->type] ?? 'Ready for pickup' }}</button>@endif
          @if (in_array($o->status, ['new', 'accepted', 'ready']))
            <button class="gk-btn gk-btn-ghost gk-btn-sm" data-pos>Ring up on POS</button>
            <button class="gk-btn gk-btn-ghost gk-btn-sm" data-st="done">Done</button>
            <button class="gk-btn gk-btn-ghost gk-btn-sm" data-st="cancelled" style="color:#b42318">Cancel</button>
          @endif
          <a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" rel="noopener" href="https://wa.me/{{ $o->customer_phone }}">Chat</a>
        </div>
      </div>
    @empty
      <p class="gk-help">No orders here yet. Share your link to get your first WhatsApp order.</p>
    @endforelse
  </div>
  @endif
</div>

<script>
(function () {
  var csrf = @json(csrf_token()), pos = @json(url('POSChecker/posAndWaiterMiddleman'));
  var c = document.getElementById('copy');
  if (c) c.onclick = function () { navigator.clipboard.writeText(document.getElementById('walink').textContent.trim()).then(function () { c.textContent = 'Copied'; setTimeout(function () { c.textContent = 'Copy link'; }, 1500); }); };
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-st],[data-pos]'); if (!b) return;
    var card = b.closest('.gkwa-o'), id = card.dataset.id;
    if (b.hasAttribute('data-pos')) {
      localStorage.setItem('gk_wa_pos', JSON.stringify({ id: id, where: card.dataset.where, items: JSON.parse(card.dataset.items), at: Date.now() }));
      window.open(pos, 'gk_pos'); return;
    }
    if (b.dataset.st === 'cancelled' && !confirm('Cancel order #' + id + '?')) return;
    var auto = @json($auto);
    var w = auto ? null : window.open('', '_blank'); b.disabled = true;
    fetch(@json(url('whatsapp-orders')) + '/' + id + '/status', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ status: b.dataset.st, auto: auto }) })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (w) { if (b.dataset.st === 'done') w.close(); else w.location = j.whatsapp; }
        else if (j.sent === false && b.dataset.st !== 'done' && confirm('The automatic WhatsApp message could not be sent (the customer may need to write to us first). Open WhatsApp to send it yourself?')) window.open(j.whatsapp, '_blank');
        location.reload(); })
      .catch(function () { if (w) w.close(); b.disabled = false; alert('Could not update the order. Please try again.'); });
  });
  // New orders: refresh the list with a sound.
  var last = {{ (int) ($orders->where('status', 'new')->max('id') ?? 0) }};
  setInterval(function () {
    if (document.hidden) return;
    fetch(@json(route('wa.feed')), { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
      if (d.last > last) { try { var a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(); o.connect(a.destination); o.frequency.value = 880; o.start(); o.stop(a.currentTime + 0.35); } catch (x) {} setTimeout(function () { location.reload(); }, 600); }
    }).catch(function () {});
  }, 20000);
})();
</script>
@endsection
