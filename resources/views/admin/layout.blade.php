<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? 'Admin' }} | {{ $platform['name'] }} Admin</title>
<link rel="icon" href="{{ $platform['icons']['ico'] }}">
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk.css') }}">
@stack('head')
</head>
<body class="gk">
<div class="gk-admin">
  <aside class="gk-side">
    <a class="gk-logo" href="{{ route('admin.dashboard') }}">{!! gk_brand_logo($platform['icons'], $platform['logo_white_url'], $platform['name'], 34, 'Admin') !!}</a>
    <div class="sep">Platform</div>
    @foreach ([
        'Overview' => ['admin.dashboard', 'admin.dashboard'],
        'Restaurants' => ['admin.restaurants.index', 'admin.restaurants.*'],
        'What visitors need' => ['admin.leads.index', 'admin.leads.*'],
        'Payments' => ['admin.payments', 'admin.payments'],
        'Plans' => ['admin.plans.index', 'admin.plans.*'],
        'Support tickets' => ['admin.tickets.index', 'admin.tickets.*'],
        'Messages' => ['admin.messages.index', 'admin.messages.*'],
        'News and updates' => ['admin.announcements.index', 'admin.announcements.*'],
        'Blog' => ['admin.blog.index', 'admin.blog.*'],
        'App releases' => ['admin.releases.index', 'admin.releases.*'],
        'Website (logo, banner, slides)' => ['admin.website.index', 'admin.website.*'],
        'Logs (visits and activity)' => ['admin.logs.index', 'admin.logs.*'],
        'Platform settings' => ['admin.settings.edit', 'admin.settings.*'],
    ] as $label => [$route, $pattern])
      <a class="{{ request()->routeIs($pattern) ? 'on' : '' }}" href="{{ route($route) }}">{{ $label }}</a>
    @endforeach
    <div class="sep">Shortcuts</div>
    <a href="{{ route('home') }}" target="_blank">Marketing site</a>
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="gk-side-link" type="submit">Log out</button></form>
  </aside>
  <main class="gk-main">
    <div class="gk-topbar">
      <h1>{{ $title ?? '' }}</h1>
      <div>@yield('actions')</div>
    </div>
    @if (session('ok'))<div class="gk-alert gk-alert-ok">{{ session('ok') }}</div>@endif
    @if (session('error'))<div class="gk-alert gk-alert-error">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif
    @if (request()->routeIs('admin.dashboard', 'admin.settings.*') && \App\Services\Assistant::visible() && \App\Services\Assistant::engine() !== 'basic' && ! \App\Services\Assistant::enabled())<div class="gk-alert gk-alert-ok">Gokatale AI is answering with its built-in answers (pages, how-tos, plans and quick figures). For full AI answers, add an Anthropic API key or a free AI key (Groq, OpenRouter or Gemini) in <a href="{{ route('admin.settings.edit') }}#ai">Platform settings</a>.</div>@endif
    @yield('content')
  </main>
</div>
</body>
</html>
