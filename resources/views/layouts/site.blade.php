<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title ?? $platform['name'] . ' | Restaurant POS and management' }}</title>
<meta name="description" content="{{ $platform['name'] }} runs your restaurant: point of sale, kitchen display, tables, inventory, reports and an offline Windows till. Mobile money ready. Start a free trial.">
<meta name="theme-color" content="#065f46">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $platform['name'] }}: restaurant POS and management">
<meta property="og:description" content="POS, kitchen display, inventory and reports for restaurants, cafes and bars. Works offline. Free trial.">
<meta property="og:url" content="{{ url('/') }}">
<link rel="canonical" href="{{ url()->current() }}">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => $platform['name'], 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web, Windows, Android', 'description' => 'Restaurant point of sale, kitchen display, inventory and reports.', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => $platform['currency'], 'description' => 'Free trial']], JSON_UNESCAPED_SLASHES) !!}</script>
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk.css') }}">
</head>
<body class="gk">
@unless ($bare ?? false)
<nav class="gk-nav">
  <div class="gk-wrap">
    <a class="gk-logo" href="{{ route('home') }}"><span class="gk-logo-mark">G</span> {{ $platform['name'] }}</a>
    <div class="gk-nav-links">
      <a href="{{ route('home') }}#features">Features</a>
      <a href="{{ route('download') }}">Download</a>
      <a href="{{ route('home') }}#pricing">Pricing</a>
      <a href="{{ route('home') }}#faq">FAQ</a>
      <a href="{{ $platform['login_url'] }}">Log in</a>
      <a class="gk-btn gk-btn-primary gk-btn-sm" href="{{ route('signup') }}">Start free trial</a>
    </div>
  </div>
</nav>
@endunless

@yield('content')

@unless ($bare ?? false)
<footer class="gk-footer">
  <div class="gk-wrap">
    <div>&copy; {{ date('Y') }} {{ $platform['name'] }}. Restaurant software made for busy kitchens.</div>
    <div>
      @if ($platform['support_email'])<a href="mailto:{{ $platform['support_email'] }}">{{ $platform['support_email'] }}</a> &middot; @endif
      @if ($platform['support_phone']){{ $platform['support_phone'] }} &middot; @endif
      <a href="{{ $platform['login_url'] }}">Log in</a>
    </div>
  </div>
</footer>
@endunless
@if ($platform['whatsapp'])
<a class="gk-wa" href="https://wa.me/{{ $platform['whatsapp'] }}?text={{ rawurlencode('Hello, I would like to know more about ' . $platform['name']) }}" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp">&#9990;</a>
@endif
@stack('scripts')
</body>
</html>
