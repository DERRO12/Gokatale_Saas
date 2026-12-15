@extends('layouts.site', ['title' => 'Password changed | '.$platform['name'], 'description' => 'Your password was changed.', 'bare' => true])

@section('content')
<div class="gk-auth">
  @include('site.reset._side')
  <main class="gk-auth-main">
    <div class="gk-auth-box">
      <h1 style="font-size:28px">Password changed</h1>
      <p class="gk-help" style="margin-bottom:22px">You can now log in with your new password. For safety, your account was signed out on other devices.</p>
      <a class="gk-btn gk-btn-primary gk-btn-block" href="{{ $platform['login_url'] }}">Log in</a>
    </div>
  </main>
</div>
@endsection
