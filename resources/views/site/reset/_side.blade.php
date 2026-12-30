<aside class="gk-auth-side">
  <a class="gk-logo" href="{{ route('home') }}">{!! gk_brand_logo($platform['icons'], $platform['logo_white_url'], $platform['name'], 40) !!}</a>
  <div>
    <h2>Forgot your password?</h2>
    <p style="line-height:1.7">{{ ($canSend ?? true) ? 'We send a 6-digit code to the email and phone number of your account. Type it here and choose a new password.' : 'Your sales and stock are safe. You only need a new password to get back in.' }}</p>
  </div>
  <p style="font-size:13px">Remembered it? <a style="color:#fde68a" href="{{ $platform['login_url'] }}">Log in</a></p>
</aside>
