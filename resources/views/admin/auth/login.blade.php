@extends('layouts.site', ['title' => 'Admin login | ' . $platform['name'], 'bare' => true])

@section('content')
<div class="gk-auth">
  <aside class="gk-auth-side">
    <a class="gk-logo" href="{{ route('home') }}">{!! gk_brand_logo($platform['icons'], $platform['logo_white_url'], $platform['name'], 40) !!}</a>
    <div><h2>Platform administration</h2><p>Restaurants, subscriptions, support and updates.</p></div>
    <p style="font-size:13px">Restaurant staff log in <a style="color:#fde68a" href="{{ $platform['login_url'] }}">here</a>.</p>
  </aside>
  <main class="gk-auth-main">
    <div class="gk-auth-box">
      <h1 style="font-size:28px">Admin log in</h1>
      @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif
      <form method="post" action="{{ route('admin.login.store') }}">
        @csrf
        <div class="gk-field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus></div>
        <div class="gk-field"><label for="password">Password</label><input id="password" type="password" name="password" required></div>
        <button class="gk-btn gk-btn-primary gk-btn-block" type="submit">Log in</button>
      </form>
    </div>
  </main>
</div>
@endsection
