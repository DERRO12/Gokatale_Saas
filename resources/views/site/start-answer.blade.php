{{-- The answer to /start: their problem, what Gokatale does about it, what they will see, then sign up or leave a number. --}}
@php
  $label = \App\Support\BusinessKind::label($type);
  $title = $problem['title'] ?? ($need === 'online' ? 'Get your own page customers can order from' : 'Run your whole business from one place');
  $points = $problem['points'] ?? config('gokatale.problems.'.($need === 'online' ? 'found' : 'away').'.points');
  $sees = $need === 'online' ? ['Your order page and link', 'Online orders list', 'Items, prices and photos', 'Customers']
    : ($retail ? ['Till (POS)', 'Items and prices', 'Stock and deliveries', 'Customers and credit', 'Staff', 'Reports']
      : array_values(array_filter(['Till (POS)', 'Menu and prices', $dineIn ? 'Tables' : null, 'Kitchen tickets', 'Stock and recipes', 'Staff', 'Reports'])));
  if ($type === 'hotel') array_unshift($sees, 'Rooms and bookings', 'Check-in and check-out');
  if ($need === 'both') $sees[] = 'Your online order page';
  $trial = ! empty($problem['paid']) && $paid && ! $paid->isFree();
  $shot = \App\Http\Controllers\Site\SeoController::shots($need === 'online' ? 'whatsapp' : ($retail ? 'retail' : 'food'));
  $shot = collect($shot)->first(fn ($s) => $need === 'online' ? $s['file'] === 'whatsapp-ordering-page-phone' : (! $retail || $s['file'] === 'supermarket-shop-pos-uganda'));
@endphp
@extends('layouts.site', ['title' => $title.' | '.$platform['name'], 'noindex' => true])

@section('content')
<section class="gk-section gk-start-wrap">
  <div class="gk-wrap gk-answer">
    <div>
      <span class="gk-eyebrow">{{ $label }}</span>
      @if ($problem && $problemKey !== 'starting')<p class="gk-answer-said">You said: &ldquo;{{ $problem['label'] }}&rdquo;</p>@endif
      <h1>{{ $title }}</h1>
      <ul class="gk-answer-points">@foreach ($points as $p)<li>{{ $p }}</li>@endforeach</ul>
      <p style="margin:0 0 8px"><b>When you log in, you will see:</b></p>
      <div class="gk-pains left">@foreach ($sees as $s)<span>{{ $s }}</span>@endforeach</div>
      @if ($retail && $need !== 'online')<p class="gk-help">No tables, kitchens or waiters. Those are only for restaurants.</p>@endif
      <div class="gk-hero-cta" style="margin-top:22px"><a class="gk-btn gk-btn-primary" href="{{ route('signup', $query) }}">{{ $trial ? 'Start my free trial' : 'Create my free account' }}</a></div>
      <p class="gk-help">@if ($trial)Stock and profit reports are on the paid plans. {{ $paid->plan_name }} is free for {{ (int) ($paid->trail_days ?: \App\Models\PlatformSetting::read('default_trial_days')) }} days, then {{ $platform['currency'] }} {{ number_format((float) $paid->monthly_cost) }} a month.@if ($free) If you do not pay, you move to the free plan.@endif
        @elseif ($free)Free plan with no end date.@else Starts with a free trial.@endif No card needed.</p>
    </div>
    @if ($shot)<img class="gk-answer-shot {{ $shot['h'] > $shot['w'] ? 'tall' : '' }}" src="{{ $shot['small'] }}" width="{{ $shot['w'] }}" height="{{ $shot['h'] }}" alt="{{ $shot['alt'] }}">@endif
  </div>
  <div class="gk-wrap" style="max-width:720px;margin-top:44px" id="contact">
    <div class="gk-card">
      @if (session('contact_ok'))
      <h2 style="font-size:20px;margin:0 0 6px">Thank you, we have your number.</h2>
      <p style="margin:0">We will write to you on WhatsApp. You can also <a href="{{ route('signup', $query) }}">create your account now</a> and look around.</p>
      @else
      <h2 style="font-size:20px;margin:0 0 4px">Not ready to sign up?</h2>
      <p class="gk-help" style="margin:0 0 14px">Leave your WhatsApp number and we will show you how it works for your business.</p>
      @if ($errors->any())<div class="gk-alert gk-alert-error" role="alert">{{ $errors->first() }}</div>@endif
      <form method="post" action="{{ route('start.contact') }}">@csrf
        @foreach (['need', 'type', 'problem'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $query[$k] ?? '' }}">@endforeach
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
        <div class="gk-row">
          <div class="gk-field"><label for="name">Your name</label><input id="name" name="name" type="text" maxlength="60" required autocomplete="name" value="{{ old('name') }}"></div>
          <div class="gk-field"><label for="phone">WhatsApp number</label><input id="phone" name="phone" type="tel" maxlength="20" required autocomplete="tel" value="{{ old('phone') }}" placeholder="0772 123456"></div>
        </div>
        <button class="gk-btn gk-btn-ghost">Write to me on WhatsApp</button>
        <p class="gk-help">We use your number only to contact you about {{ $platform['name'] }}.</p>
      </form>
      @endif
    </div>
  </div>
</section>
@endsection
