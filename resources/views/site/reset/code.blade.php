@extends('layouts.site', ['title' => 'Enter your code | '.$platform['name'], 'description' => 'Choose a new password.', 'bare' => true])

@section('content')
<div class="gk-auth">
  @include('site.reset._side')
  <main class="gk-auth-main">
    <div class="gk-auth-box">
      <h1 style="font-size:28px">Enter your code</h1>
      <p class="gk-help" style="margin-bottom:22px">If <b>{{ $login }}</b> belongs to an account, we sent a 6-digit code to its email and phone. It works for {{ $minutes }} minutes.</p>
      @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif
      <form method="post" action="{{ route('password.update') }}" autocomplete="off">
        @csrf
        <div class="gk-field"><label for="code">Code</label><input id="code" type="text" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" required autocomplete="one-time-code" placeholder="123456" style="font-size:22px;letter-spacing:6px" autofocus></div>
        <div class="gk-field"><label for="password">New password</label><input id="password" type="password" name="password" required minlength="8" maxlength="25" autocomplete="new-password"><small class="gk-help">At least 8 characters, with letters and numbers.</small></div>
        <div class="gk-field"><label for="password_confirmation">New password again</label><input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" maxlength="25" autocomplete="new-password"></div>
        <button class="gk-btn gk-btn-primary gk-btn-block" type="submit">Save new password</button>
      </form>
      <p class="gk-help" style="margin-top:18px">No code after a few minutes? Check spam, then <a href="{{ route('password.request') }}">ask for a new code</a>.</p>
      @include('site.reset._help', ['main' => false])
    </div>
  </main>
</div>
@endsection
