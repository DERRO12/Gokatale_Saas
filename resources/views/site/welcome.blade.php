@extends('layouts.site', ['title' => 'Welcome | ' . $platform['name'], 'noindex' => true])

@section('content')
<section class="gk-section">
  <div class="gk-wrap" style="max-width:640px">
    <div class="gk-card" style="text-align:center;padding:40px">
      <div class="gk-logo-mark" style="width:56px;height:56px;margin:0 auto 18px;font-size:28px">&#10003;</div>
      <h1 style="font-size:30px">Welcome to {{ $platform['name'] }}!</h1>
      <p style="color:var(--gk-ink-2)"><b>{{ $welcome['business'] }}</b> is ready{{ ! empty($welcome['free']) ? '' : ', and your free trial has started' }}.</p>
      <dl class="gk-dl" style="text-align:left;max-width:380px;margin:24px auto">
        <dt>Login email</dt><dd>{{ $welcome['email'] }}</dd>
        <dt>Business code</dt><dd><b>{{ $welcome['slug'] }}</b></dd>
        <dt>Set up as</dt><dd>{{ $welcome['type'] ?? 'Restaurant' }}</dd>
        @if (! empty($welcome['items']))<dt>Ready to sell</dt><dd>{{ $welcome['items'] }} starter items{{ ! empty($welcome['tables']) ? ', '.$welcome['tables'].' tables' : '' }}{{ empty($welcome['retail']) ? ', a kitchen' : '' }} and a till</dd>@endif
      </dl>
      <p class="gk-help">Keep the business code (some screens call it the restaurant code). Staff use it with their PIN, and the Windows and mobile apps ask for it when you connect them.</p>
      @if (in_array($welcome['goal'] ?? null, ['online', 'both'], true))<p>Next: open your account, then <b>Getting started</b> and turn on your online order page.</p>@endif
      <form method="post" action="{{ route('welcome.open') }}" style="display:inline">@csrf<button class="gk-btn gk-btn-primary" style="margin-top:12px">Open my account</button></form>
      @if ($platform['whatsapp'])<a class="gk-btn gk-btn-ghost" style="margin-top:12px" target="_blank" rel="noopener" href="https://wa.me/{{ $platform['whatsapp'] }}?text={{ rawurlencode('Hello, I just signed up '.$welcome['business'].' ('.($welcome['type'] ?? 'business').'). Please help me set up.') }}">Help me set up on WhatsApp</a>@endif
      <h3 style="margin:30px 0 4px;font-size:17px">Install the apps</h3>
      <p class="gk-help" style="margin:0">Optional. Log in to them with your email, or staff with the restaurant code and their PIN.</p>
      @include('site._download-buttons')
    </div>
  </div>
</section>
@endsection
