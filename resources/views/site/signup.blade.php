@extends('layouts.site', ['title' => 'Create your free account | ' . $platform['name'], 'description' => 'Create your business account in 2 minutes. Free plan, no card needed. Your till, items and settings are set up for your kind of business.', 'bare' => true])

@php
  $kind = old('business_type', $kind);
  $goal = old('goal', $goal);
  $label = $kind ? \App\Support\BusinessKind::label($kind) : null;
  $retail = \App\Support\BusinessKind::isRetail($kind);
@endphp

@section('content')
<div class="gk-auth">
  <aside class="gk-auth-side">
    <a class="gk-logo" href="{{ route('home') }}">{!! gk_brand_logo($platform['icons'], $platform['logo_white_url'], $platform['name'], 40) !!}</a>
    <div>
      <h2>{{ $problem['title'] ?? 'Your business, running smoothly by tonight.' }}</h2>
      <ul style="padding-left:18px;line-height:2">
        @foreach ($problem['points'] ?? [] as $point)<li>{{ $point }}</li>@endforeach
        @if ($goal === 'online')<li>Your own order page with a link to share</li>
        @elseif ($retail)<li>Till, items and stock, with no restaurant extras</li>
        @elseif ($kind)<li>Till, menu and kitchen tickets</li>
        @else<li>Till, stock, staff and daily reports</li>@endif
        <li>Free plan, no card needed</li>
        <li>Help on WhatsApp when you need it</li>
      </ul>
    </div>
    <p style="font-size:13px">Already have an account? <a style="color:#fde68a" href="{{ $platform['login_url'] }}">Log in</a></p>
  </aside>
  <main class="gk-auth-main">
    <div class="gk-auth-box">
      <h1 style="font-size:28px">Create your account</h1>
      <p class="gk-help" style="margin-bottom:22px">It takes about a minute.</p>
      @if ($label)<div class="gk-forme"><span>Set up for: <b id="gk-forme">{{ $label }}</b></span><a href="{{ route('start', array_filter(['need' => $goal])) }}">Change</a></div>@endif
      @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif
      <form method="post" action="{{ route('signup.store') }}" autocomplete="on">
        @csrf
        <div class="gk-field">
          <label>Choose a plan</label>
          <div class="gk-plan-pick">
            @foreach ($plans as $p)
            <label><input type="radio" name="plan_id" value="{{ $p->id }}" @checked((int) old('plan_id', $selectedPlan) === (int) $p->id)><span>{{ $p->plan_name }}</span><small>{{ $p->isFree() ? 'Free forever' : $platform['currency'].' '.number_format((float) $p->monthly_cost).'/mo' }}</small></label>
            @endforeach
          </div>
          <div class="gk-help">{{ ! empty($problem['paid']) ? 'Stock, purchases and profit reports are on the paid plans, so we picked one with a free trial. ' : '' }}The free plan has no end date. Paid plans start with a free trial. You can change plans later.</div>
        </div>
        <div class="gk-field"><label for="business_name">Business name</label><input id="business_name" type="text" name="business_name" value="{{ old('business_name') }}" required maxlength="50" placeholder="{{ $retail ? 'e.g. Nakato General Store' : ($kind ? "e.g. Mama's Kitchen" : 'The name your customers know') }}"></div>
        <div class="gk-row">
          <div class="gk-field"><label for="owner_name">Your name</label><input id="owner_name" type="text" name="owner_name" value="{{ old('owner_name') }}" required maxlength="25"></div>
          <div class="gk-field"><label for="phone">Phone (WhatsApp)</label><input id="phone" type="tel" name="phone" value="{{ old('phone') }}" required maxlength="20" placeholder="+256 7XX XXX XXX"></div>
        </div>
        <div class="gk-field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required maxlength="50"></div>
        <div class="gk-row">
          <div class="gk-field"><label for="password">Password</label><input id="password" type="password" name="password" required minlength="8" maxlength="25"></div>
          <div class="gk-field"><label for="country">Country</label>
            <select id="country" name="country">
              @foreach ($countries as $c)
              <option @selected(old('country', 'Uganda') === $c)>{{ $c }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div class="gk-field"><label for="business_type">What do you run?</label>
          <select id="business_type" name="business_type">
            <option value="">Let us guess from the name</option>
            @foreach ($groups as $group => $types)<optgroup label="{{ $group }}">
              @foreach ($types as $k => $name)<option value="{{ $k }}" @selected($kind === $k)>{{ $name }}</option>@endforeach
            </optgroup>@endforeach
          </select>
        </div>
        <div class="gk-field"><label for="goal">What do you want to do?</label>
          <select id="goal" name="goal">
            @foreach (config('gokatale.goals') as $k => $g)<option value="{{ $k }}" @selected(($goal ?? 'manage') === $k)>{{ $g['label'] }}: {{ lcfirst($g['text']) }}</option>@endforeach
          </select>
        </div>
        <input type="hidden" name="starter_menu" value="0">
        <label style="display:flex;gap:10px;align-items:flex-start;font-weight:500;margin:-4px 0 18px">
          <input type="checkbox" name="starter_menu" value="1" @checked(old('starter_menu', '1') === '1') style="margin-top:3px">
          <span id="gk-starter">{{ $retail ? 'Add starter products with usual prices that I can edit, so I can sell straight away' : 'Set me up with a starter menu I can edit, so I can sell straight away' }}</span>
        </label>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
        <button class="gk-btn gk-btn-primary gk-btn-block" type="submit">Create my account</button>
        <p class="gk-help" style="text-align:center;margin-top:14px">By signing up you agree to our <a href="{{ route('terms') }}" target="_blank">terms of service</a> and <a href="{{ route('privacy') }}" target="_blank">privacy policy</a>.</p>
      </form>
    </div>
  </main>
</div>
@endsection

@push('scripts')
<script>
(function () {
  var t = document.getElementById('business_type'), shops = @json(array_keys($groups['Shops']));
  t.addEventListener('change', function () {
    var shop = shops.indexOf(t.value) !== -1, f = document.getElementById('gk-forme');
    document.getElementById('gk-starter').textContent = shop ? 'Add starter products with usual prices that I can edit, so I can sell straight away' : 'Set me up with a starter menu I can edit, so I can sell straight away';
    document.getElementById('business_name').placeholder = shop ? 'e.g. Nakato General Store' : "e.g. Mama's Kitchen";
    if (f && t.value) f.textContent = t.options[t.selectedIndex].text;
  });
})();
</script>
@endpush
