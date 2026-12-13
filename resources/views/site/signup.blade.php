@extends('layouts.site', ['title' => 'Create your free account | ' . $platform['name'], 'description' => 'Create your restaurant account in 2 minutes. Free plan, no card needed. Menu, tables and till set up for your kind of business.', 'bare' => true])

@section('content')
<div class="gk-auth">
  <aside class="gk-auth-side">
    <a class="gk-logo" href="{{ route('home') }}">{!! gk_brand_logo($platform['icons'], $platform['logo_white_url'], $platform['name'], 40) !!}</a>
    <div>
      <h2>Your restaurant, running smoothly by tonight.</h2>
      <ul style="padding-left:18px;line-height:2">
        <li>Free plan for restaurants, no card needed</li>
        <li>POS, kitchen display, tables and stock</li>
        <li>Windows till app that works offline</li>
        <li>Help on WhatsApp when you need it</li>
      </ul>
    </div>
    <p style="font-size:13px">Already have an account? <a style="color:#fde68a" href="{{ $platform['login_url'] }}">Log in</a></p>
  </aside>
  <main class="gk-auth-main">
    <div class="gk-auth-box">
      <h1 style="font-size:28px">Create your restaurant account</h1>
      <p class="gk-help" style="margin-bottom:22px">It takes about a minute.</p>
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
          <div class="gk-help">The free plan has no end date. Paid plans start with a free trial. You can change plans later.</div>
        </div>
        <div class="gk-field"><label for="business_name">Business name</label><input id="business_name" type="text" name="business_name" value="{{ old('business_name') }}" required maxlength="50" placeholder="e.g. Mama's Kitchen"></div>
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
            @foreach ($businessTypes as $k => $label)
            <option value="{{ $k }}" @selected(old('business_type') === $k)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <input type="hidden" name="starter_menu" value="0">
        <label style="display:flex;gap:10px;align-items:flex-start;font-weight:500;margin:-4px 0 18px">
          <input type="checkbox" name="starter_menu" value="1" @checked(old('starter_menu', '1') === '1') style="margin-top:3px">
          <span>Set me up with a starter menu, kitchen and tables I can edit, so I can sell straight away</span>
        </label>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
        <button class="gk-btn gk-btn-primary gk-btn-block" type="submit">Create my account</button>
        <p class="gk-help" style="text-align:center;margin-top:14px">By signing up you agree to our terms of service.</p>
      </form>
    </div>
  </main>
</div>
@endsection
