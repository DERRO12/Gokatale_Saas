<!DOCTYPE html>
<html lang="en">
<head>
@php
  // Search and share details. Pages pass title, description, noindex, schema (extra JSON-LD) and crumbs.
  $siteName = $platform['name'];
  $metaTitle = $title ?? ($platform['seo_title'] ?: 'POS & Business Management Software in Uganda | ' . $siteName);
  $metaDesc = $description ?? ($platform['seo_description'] ?: $siteName . ' is POS and business software for shops, restaurants and bars in Uganda: sales, stock, mobile money, online orders and daily profit. Works offline. Start free.');
  $canonical = url()->current();
  $ogImage = $image ?? asset('assets/gokatale/og-image.png');
  $ld = [
    ['@context' => 'https://schema.org', '@type' => 'Organization', '@id' => url('/') . '#org', 'name' => $siteName, 'url' => url('/'),
     'logo' => $platform['logo_url'] ?: $platform['icons']['512'], 'sameAs' => $platform['social'],
     'address' => ['@type' => 'PostalAddress', 'addressLocality' => $platform['address'], 'addressCountry' => 'UG']]
     + array_filter(['email' => $platform['support_email'], 'telephone' => $platform['support_phone']]),
    ['@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => url('/') . '#site', 'name' => $siteName, 'url' => url('/'), 'publisher' => ['@id' => url('/') . '#org'], 'inLanguage' => 'en'],
  ];
  if (! empty($crumbs)) {
    $items = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('/')]];
    foreach ($crumbs as $n => [$label, $href]) { $items[] = ['@type' => 'ListItem', 'position' => $n + 2, 'name' => $label, 'item' => $href]; }
    $ld[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
  }
  foreach ($schema ?? [] as $s) { $ld[] = $s; }
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $metaTitle }}</title>
<meta name="description" content="{{ $metaDesc }}">
<meta name="robots" content="{{ ($noindex ?? false) ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1' }}">
<link rel="canonical" href="{{ $canonical }}">
<meta name="theme-color" content="#065f46">
<meta name="application-name" content="{{ $siteName }}">
<meta name="geo.region" content="UG">
<meta name="geo.placename" content="{{ $platform['address'] }}">
@if ($platform['google_verify'])<meta name="google-site-verification" content="{{ $platform['google_verify'] }}">@endif
@if ($platform['bing_verify'])<meta name="msvalidate.01" content="{{ $platform['bing_verify'] }}">@endif
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
@foreach ($ogExtra ?? [] as $k => $v)<meta property="{{ $k }}" content="{{ $v }}">
@endforeach
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:locale" content="en_UG">
<meta property="og:title" content="{{ $metaTitle }}">
<meta property="og:description" content="{{ $metaDesc }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ $ogImage }}">
@if (empty($image))<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">@endif
<meta property="og:image:alt" content="{{ $imageAlt ?? $siteName.' POS software for restaurants, bars and shops in Uganda' }}">
<meta name="twitter:image:alt" content="{{ $imageAlt ?? $siteName.' POS software for restaurants, bars and shops in Uganda' }}">
<link rel="image_src" href="{{ $ogImage }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $metaTitle }}">
<meta name="twitter:description" content="{{ $metaDesc }}">
<meta name="twitter:image" content="{{ $ogImage }}">
<link rel="icon" href="{{ $platform['icons']['ico'] }}" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="{{ $platform['icons']['192'] }}">
<link rel="apple-touch-icon" href="{{ $platform['icons']['180'] }}">
<link rel="manifest" href="{{ asset('site.webmanifest') }}">
<link rel="sitemap" type="application/xml" href="{{ url('sitemap.xml') }}">
@foreach ($ld as $block)
<script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endforeach
@if ($platform['ga_id'] ?? null)
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $platform['ga_id'] }}"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','{{ $platform['ga_id'] }}',{anonymize_ip:true});</script>
@endif
<link rel="preload" as="style" href="{{ asset('assets/gokatale/gk.css') }}?v={{ @filemtime(public_path('assets/gokatale/gk.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk.css') }}?v={{ @filemtime(public_path('assets/gokatale/gk.css')) }}">
</head>
<body class="gk">
@unless ($bare ?? false)
@if ($platform['banner'])
<div class="gk-topbanner {{ $platform['banner']['style'] }}">
  <span>{{ $platform['banner']['text'] }}</span>
  @if ($platform['banner']['label'] && $platform['banner']['url'])<a href="{{ $platform['banner']['url'] }}">{{ $platform['banner']['label'] }} &rarr;</a>@endif
</div>
@endif
<nav class="gk-nav">
  <div class="gk-wrap">
    <a class="gk-logo" href="{{ route('home') }}" aria-label="{{ $platform['name'] }} home">{!! gk_brand_logo($platform['icons'], $platform['logo_url'], $platform['name'], 46) !!}</a>
    <div class="gk-nav-links">
      <a href="{{ route('home') }}#features">Features</a>
      <a href="{{ route('download') }}">Download</a>
      <a href="{{ route('home') }}#pricing">Pricing</a>
      <a href="{{ route('custom') }}">Custom software</a>
      <a href="{{ route('tutorials.index') }}">Tutorials</a>
      <a href="{{ route('blog.index') }}">Blog</a>
      <a href="{{ route('home') }}#faq">FAQ</a>
      <a href="{{ $platform['login_url'] }}">Log in</a>
      <a class="gk-btn gk-btn-primary gk-btn-sm" href="{{ route('start') }}">{{ \App\Models\Plan::free() ? 'Start free' : 'Start free trial' }}</a>
    </div>
  </div>
</nav>
@endunless

@yield('content')

@unless ($bare ?? false)
<footer class="gk-footer">
  <div class="gk-wrap gk-foot-links">
    <nav aria-label="POS for your business"><b>POS for your business</b>
      @foreach (config('gokatale_seo.pages') as $s => $p)<a href="{{ url($s) }}">{{ $p['title'] }}</a>@endforeach
    </nav>
    <nav aria-label="{{ $platform['name'] }}"><b>{{ $platform['name'] }}</b>
      <a href="{{ route('home') }}#features">Features</a><a href="{{ route('home') }}#pricing">Pricing</a><a href="{{ route('download') }}">Download the apps</a><a href="{{ route('tutorials.index') }}">Video tutorials</a><a href="{{ route('blog.index') }}">Blog</a><a href="{{ route('start') }}">Find the right setup</a><a href="{{ route('custom') }}">Custom software</a><a href="{{ route('signup') }}">Start a free trial</a><a href="{{ $platform['login_url'] }}">Log in</a>
      @foreach ($platform['social'] as $link)<a href="{{ $link }}" rel="noopener me" target="_blank">{{ ucfirst(preg_replace('/^(www\.)?([^.]+).*/', '$2', parse_url($link, PHP_URL_HOST) ?: $link)) }}</a>@endforeach
    </nav>
  </div>
  <div class="gk-wrap">
    <div>&copy; {{ date('Y') }} {{ $platform['name'] }}. Software for shops, restaurants and online sellers in Uganda.</div>
    <div>
      @if ($platform['support_email'])<a href="mailto:{{ $platform['support_email'] }}">{{ $platform['support_email'] }}</a> &middot; @endif
      @if ($platform['support_phone']){{ $platform['support_phone'] }} &middot; @endif
      <a href="{{ route('terms') }}">Terms</a> &middot; <a href="{{ route('privacy') }}">Privacy</a> &middot;
      <a href="{{ $platform['login_url'] }}">Log in</a>
    </div>
  </div>
</footer>
@endunless
@if ($platform['whatsapp'])
<a class="gk-wa" href="https://wa.me/{{ $platform['whatsapp'] }}?text={{ rawurlencode('Hello, I would like to know more about ' . $platform['name']) }}" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp">&#9990;</a>
@endif
@if (! ($bare ?? false) && ! ($noindex ?? false) && ($askCard ?? ! request()->routeIs('home')))@include('site._ask-card')@endif
@if (\App\Services\Assistant::siteVisible())<script src="{{ asset('assets/gokatale/gk-assistant.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-assistant.js')) }}" data-assistant="{{ url('assistant') }}" data-place="site" defer></script>@endif
@stack('scripts')
</body>
</html>
