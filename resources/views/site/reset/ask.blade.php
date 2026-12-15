@extends('layouts.site', ['title' => 'Reset your password | '.$platform['name'], 'description' => 'Reset the password of your back-office account.', 'bare' => true])

@section('content')
<div class="gk-auth">
  @include('site.reset._side')
  <main class="gk-auth-main">
    <div class="gk-auth-box">
      <h1 style="font-size:28px">Reset your password</h1>
      <p class="gk-help" style="margin-bottom:22px">Type the email or phone number of your account. We'll send you a code.</p>
      @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif
      @if (! $canSend)
        <div class="gk-alert gk-alert-error">Reset codes can't be sent right now. Please contact support and we'll reset it for you.</div>
      @endif
      <form method="post" action="{{ route('password.email') }}">
        @csrf
        <div class="gk-field"><label for="login">Email or phone number</label><input id="login" type="text" name="login" value="{{ old('login') }}" required maxlength="120" autocomplete="username" placeholder="e.g. you@gmail.com or 0772 123456" autofocus></div>
        <button class="gk-btn gk-btn-primary gk-btn-block" type="submit">Send me a code</button>
      </form>
      <p class="gk-help" style="margin-top:18px">Staff without an email or phone on their account: ask your business owner to change your password in Users.</p>
    </div>
  </main>
</div>
@endsection
