<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
@php
  $desc = $look['about'] ? \Illuminate\Support\Str::limit($look['about'], 150) : 'See the rooms and prices at '.$company->business_name.' and ask for a room online.';
  $self = route('rooms.public', $company->slug);
  $asked = session('asked');
@endphp
<title>{{ $company->business_name }}: rooms and prices</title>
<meta name="description" content="{{ $desc }}">
<link rel="canonical" href="{{ $self }}">
<meta property="og:type" content="website"><meta property="og:url" content="{{ $self }}"><meta property="og:title" content="{{ $company->business_name }}: book a room"><meta property="og:description" content="{{ $desc }}">
@if ($look['cover'] ?: $look['logo'])<meta property="og:image" content="{{ $look['cover'] ?: $look['logo'] }}">@endif
@if ($look['logo'])<link rel="icon" href="{{ $look['logo'] }}">@endif
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'Hotel', 'name' => $company->business_name, 'url' => $self, 'telephone' => $company->phone, 'address' => $company->address, 'image' => $look['cover'] ?: $look['logo'], 'checkinTime' => $company->gk_hotel_in, 'checkoutTime' => $company->gk_hotel_out]), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<style>
:root{--c:{{ $look['color'] }}}*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f4f7f5;color:#13201a;line-height:1.45}
header{background:var(--c) center/cover;color:#fff}header .in{padding:34px 16px 22px;background:linear-gradient(180deg,rgba(0,0,0,.1),rgba(0,0,0,.6))}header .w{display:flex;gap:14px;align-items:center}header img{width:64px;height:64px;border-radius:16px;object-fit:cover;background:#fff}h1{margin:0;font-size:25px}header p{margin:4px 0 0}
.w{max-width:820px;margin:0 auto}main{padding:16px}
form.d,.r,.box{background:#fff;border-radius:16px;padding:16px;margin-bottom:14px;box-shadow:0 1px 4px rgba(0,0,0,.06)}
.g{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;align-items:end}
label{display:block;font-size:13px;font-weight:600}input,textarea,select{width:100%;padding:11px;border:1px solid #cfdcd4;border-radius:10px;font-size:16px;font-family:inherit;margin-top:4px;background:#fff}
button,.btn{display:inline-block;border:0;border-radius:12px;background:var(--c);color:#fff;font-weight:700;font-size:16px;padding:13px 18px;cursor:pointer;text-decoration:none;text-align:center}
.r{display:grid;grid-template-columns:180px 1fr auto;gap:16px;align-items:center}.r .p{width:180px;height:125px;border-radius:12px;object-fit:cover;background:#e8f2ec}.r.np{grid-template-columns:1fr auto}.r h2{margin:0 0 4px;font-size:18px}.r .pr{text-align:right}.r .pr b{display:block;font-size:18px}.m{color:#5b6f64;font-size:14px}
.full{opacity:.65}.err{background:#fee2e2;color:#991b1b;border-radius:12px;padding:11px 14px;margin-bottom:14px}.wa{background:#1da851}
.hp{position:absolute;left:-9999px}footer{text-align:center;font-size:12px;color:#5b6f64;padding:8px 0 30px}footer a,.m a{color:inherit}
@media(max-width:620px){.r,.r.np{grid-template-columns:1fr}.r .p{width:100%;height:170px}.r .pr{text-align:left}.r button{width:100%}}
</style>
</head>
<body>
<header @if ($look['cover']) style="background-image:url('{{ $look['cover'] }}')" @endif><div class="in"><div class="w">@if ($look['logo'])<img src="{{ $look['logo'] }}" alt="{{ $company->business_name }} logo">@endif<div><h1>{{ $company->business_name }}</h1><p>{{ $company->address }}{{ $company->address && $company->phone ? ' · ' : '' }}@if ($company->phone)<a style="color:#fff" href="tel:{{ preg_replace('/[^+\d]/', '', $company->phone) }}">{{ $company->phone }}</a>@endif</p></div></div></div></header>
<main><div class="w">
@if ($asked)
  <div class="box" style="text-align:center;padding:34px 18px"><h2 style="margin:0 0 8px">We have your request, {{ $asked['ref'] }}</h2><p>The hotel will confirm your room. To hear back faster, send it on WhatsApp too.</p>@if ($asked['wa'])<a class="btn wa" target="_blank" rel="noopener" href="{{ $asked['wa'] }}">Send on WhatsApp</a>@endif<p class="m"><a href="{{ $self }}">Back to the rooms</a></p></div>
@else
  @if ($look['about'])<p>{{ $look['about'] }}</p>@endif
  <form class="d" method="get"><div class="g"><label>Arrival<input type="date" name="arrival" value="{{ $arrival }}" min="{{ today()->toDateString() }}" required></label><label>Departure<input type="date" name="departure" value="{{ $departure }}" required></label><button>Show rooms</button></div></form>
  @if ($dateError || $errors->any())<div class="err">{{ $dateError ?: $errors->first() }}</div>@endif
  <p class="m">{{ $nights }} {{ $nights === 1 ? 'night' : 'nights' }}. Check-in from {{ $company->gk_hotel_in }}, check-out by {{ $company->gk_hotel_out }}.@if ($orders) <a href="{{ $orders }}">See our food menu</a>@endif</p>
  @foreach ($list as $x)
    @php $ty = $x['type']; $open = (int) old('type_id') === (int) $ty->id; @endphp
    <section class="r {{ $x['free'] ? '' : 'full' }} {{ $ty->photo ? '' : 'np' }}">
      @if ($ty->photo)<img class="p" src="{{ asset('storage/'.$ty->photo) }}" alt="{{ $ty->name }} at {{ $company->business_name }}" loading="lazy">@endif
      <div><h2>{{ $ty->name }}</h2><div class="m">Sleeps {{ $ty->sleeps }}{{ $ty->about ? '. '.$ty->about : '' }}@if ($many)<br>{{ $x['outlet']->outlet_name }}@endif</div><div class="m">{{ $x['free'] ? ($x['free'] <= 3 ? 'Only '.$x['free'].' left' : 'Rooms free') : 'Full for these nights' }}</div></div>
      <div class="pr"><b>{{ $cur }} {{ number_format($ty->price) }}</b><span class="m">a night</span>@if ($x['free'])<br><button type="button" data-ask="{{ $ty->id }}" style="margin-top:8px">Ask for this room</button>@endif</div>
      @if ($x['free'])
      <form method="post" action="{{ route('rooms.request', $company->slug) }}" id="ask{{ $ty->id }}" style="grid-column:1/-1;border-top:1px solid #e3ebe6;padding-top:14px" @if (! $open) hidden @endif>@csrf
        <input type="hidden" name="type_id" value="{{ $ty->id }}"><input type="hidden" name="arrival" value="{{ $arrival }}"><input type="hidden" name="departure" value="{{ $departure }}"><input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="g"><label>Your name<input name="guest_name" autocomplete="name" value="{{ $open ? old('guest_name') : '' }}" required maxlength="80"></label><label>Phone (WhatsApp)<input name="guest_phone" type="tel" autocomplete="tel" value="{{ $open ? old('guest_phone') : '' }}" required maxlength="30"></label>
          <label>Rooms<select name="rooms">@for ($i = 1; $i <= min(10, $x['free']); $i++)<option>{{ $i }}</option>@endfor</select></label><label>Adults<input name="adults" type="number" min="1" max="40" value="{{ $open ? old('adults', 1) : 1 }}" required></label><label>Children<input name="children" type="number" min="0" max="40" value="{{ $open ? old('children', 0) : 0 }}"></label></div>
        <label style="margin:12px 0">Anything we should know?<textarea name="notes" rows="2" maxlength="300">{{ $open ? old('notes') : '' }}</textarea></label>
        @if ($company->gk_hotel_note)<p class="m">{{ $company->gk_hotel_note }}</p>@endif
        <button>Send request</button> <span class="m">You pay nothing now. The hotel confirms first.</span></form>
      @endif
    </section>
  @endforeach
@endif
<footer>Rooms by <a href="{{ url('/') }}">Gokatale POS</a> · <a href="{{ route('privacy') }}">Privacy</a></footer>
</div></main>
<script>document.querySelectorAll('[data-ask]').forEach(function(b){b.onclick=function(){var f=document.getElementById('ask'+b.dataset.ask);f.hidden=!f.hidden;if(!f.hidden)f.elements.guest_name.focus()}})</script>
</body>
</html>
