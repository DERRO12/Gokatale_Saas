@extends('layouts.site', ['title' => 'Custom software for your business | '.$platform['name'],
  'description' => 'Need a website, a mobile app or a system made for the way you work? Tell us what it should do and we write back to you about it.',
  'crumbs' => [['Custom software', route('custom')]], 'askCard' => false])

@section('content')
<section class="gk-section gk-start-wrap">
  <div class="gk-wrap" style="max-width:860px">
    @if (session('sent'))
    <div class="gk-section-head" role="status">
      <h1>Thank you, {{ session('sent') }}. We got your request.</h1>
      <p>We will read it and write to you on the number you gave, to ask what is not clear and talk about the price.</p>
      <div class="gk-hero-cta" style="justify-content:center;margin-top:22px">
        @if ($platform['whatsapp'])<a class="gk-btn gk-btn-primary" target="_blank" rel="noopener" href="https://wa.me/{{ $platform['whatsapp'] }}?text={{ rawurlencode('Hello, I just sent a custom software request on your website.') }}">Talk now on WhatsApp</a>@endif
        <a class="gk-btn gk-btn-ghost" href="{{ route('home') }}">Back to the home page</a>
      </div>
    </div>
    @else
    <div class="gk-section-head">
      <h1>Need software made for you?</h1>
      <p>Tell us what it should do, in your own words. It can be for any kind of business, school, office or organisation.</p>
    </div>
    @if ($errors->any())<div class="gk-alert gk-alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('custom.store') }}" class="gk-custom" id="gk-custom">@csrf
      <fieldset>
        <legend>What do you need?</legend>
        <div class="gk-choices">
          @foreach (\App\Models\CustomRequest::KINDS as $k => [$label, $icon])
          <label class="gk-choice row"><input type="radio" name="kind" value="{{ $k }}" required @checked(old('kind', $kind) === $k)><span><i aria-hidden="true">{{ $icon }}</i><b>{{ $label }}</b></span></label>
          @endforeach
        </div>
      </fieldset>
      <div class="gk-field"><label for="cs-details">What should it do?</label>
        <textarea id="cs-details" name="details" rows="6" required minlength="15" maxlength="5000" placeholder="For example: our school needs a system where parents see fees, results and messages on their phones.">{{ old('details') }}</textarea></div>
      <div class="gk-custom-two">
        <div class="gk-field"><label for="cs-when">When do you need it?</label><select id="cs-when" name="wanted">
          @foreach (\App\Models\CustomRequest::WHEN as $k => $label)<option value="{{ $k }}" @selected(old('wanted', 'unsure') === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="gk-field"><label for="cs-budget">Your budget (optional)</label><input id="cs-budget" type="text" name="budget" maxlength="100" value="{{ old('budget') }}" placeholder="For example UGX 2,000,000"></div>
        <div class="gk-field"><label for="cs-name">Your name</label><input id="cs-name" type="text" name="name" required maxlength="80" autocomplete="name" value="{{ old('name') }}"></div>
        <div class="gk-field"><label for="cs-business">Business or organisation (optional)</label><input id="cs-business" type="text" name="business" maxlength="120" autocomplete="organization" value="{{ old('business') }}"></div>
        <div class="gk-field"><label for="cs-phone">Phone, on WhatsApp if you have it</label><input id="cs-phone" type="tel" name="phone" required maxlength="25" autocomplete="tel" value="{{ old('phone') }}" placeholder="0772 123456"></div>
        <div class="gk-field"><label for="cs-email">Email (optional)</label><input id="cs-email" type="email" name="email" maxlength="120" autocomplete="email" value="{{ old('email') }}"></div>
      </div>
      <input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
      <button class="gk-btn gk-btn-primary" type="submit">Send my request</button>
      <p class="gk-help" style="margin:12px 0 0">Asking is free. Outside Uganda, start the phone number with your country code.</p>
    </form>
    @endif
  </div>
</section>
<style>.gk-custom{background:#fff;border:1px solid var(--gk-line);border-radius:var(--gk-radius);padding:28px}.gk-custom fieldset{border:0;padding:0;margin:0 0 20px}.gk-custom legend{font-weight:600;padding:0;margin:0 0 10px}.gk-custom-two{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}@media(max-width:640px){.gk-custom{padding:18px}.gk-custom-two{grid-template-columns:1fr}}</style>
@push('scripts')<script>(function(){var f=document.getElementById('gk-custom');if(f)f.addEventListener('submit',function(){var b=f.querySelector('button[type=submit]');setTimeout(function(){b.disabled=true;b.textContent='Sending…';},0);});})();</script>@endpush
@endsection
