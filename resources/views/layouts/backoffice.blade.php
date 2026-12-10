<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title ?? 'Back office' }} | {{ $platform['name'] }}</title>
<link rel="icon" href="{{ url('images/gokatale-icon.svg') }}">
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk.css') }}">
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk-dash.css') }}?v={{ @filemtime(public_path('assets/gokatale/gk-dash.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk-sidenav.css') }}?v={{ @filemtime(public_path('assets/gokatale/gk-sidenav.css')) }}">
<script>if (localStorage.getItem('gkSnMini') === '1' && innerWidth > 860) document.documentElement.classList.add('gk-sn-mini');</script>
@stack('head')
</head>
<body class="gk gk-bo">
@php
  $tenant = app(\App\Support\Tenant::class);
@endphp
@if ($tenant->supportSession)
  <div class="gk-support-bar">Support mode: signed in as {{ $tenant->user->full_name }} of this restaurant. Changes you make are real. <a href="{{ url('Authentication/logOut') }}">End support session</a></div>
@endif
<div class="gk-shell">
  @php
    require_once resource_path('gk/sidenav.php');
    $gkOutlet = $tenant->outletId ? \Illuminate\Support\Facades\DB::table('tbl_outlets')->where('id', $tenant->outletId)->value('outlet_name') : null;
  @endphp
  {!! gk_sidenav_render([
      'name' => $tenant->company->business_name,
      'outlet' => $gkOutlet,
      'user' => $tenant->user->full_name,
      'role' => $tenant->user->isAdmin() ? 'Owner' : ($tenant->user->designation ?: $tenant->user->role),
      'admin' => $tenant->user->isAdmin(),
      'can' => function ($k) use ($tenant) { $i = strrpos($k, '-'); return $tenant->can(substr($k, 0, $i), substr($k, $i + 1)); },
      'url' => fn ($p) => url($p),
      'path' => request()->path(),
      'welcome' => ! (int) ($tenant->user->gk_welcome_seen ?? 1),
  ]) !!}
  <div class="gk-shell-main">
    <header class="gk-bar">
      <button class="gk-burger" type="button" onclick="document.getElementById('gk-sidenav').classList.toggle('open')" aria-label="Menu">&#9776;</button>
      <div class="gk-bar-title">{{ $title ?? '' }}</div>
      <div class="gk-bar-right">
        @if ($tenant->can('pos_1', 73))<a href="{{ url('POSChecker/posAndWaiterMiddleman') }}" class="gk-btn gk-btn-primary gk-btn-sm">Open POS</a>@endif
        <span class="gk-avatar" title="{{ $tenant->user->full_name }}">{{ mb_strtoupper(mb_substr((string) $tenant->user->full_name, 0, 1)) }}</span>
      </div>
    </header>
    <main class="gk-bo-main">
      @if (session('ok'))<div class="gk-alert gk-alert-ok">{{ session('ok') }}</div>@endif
      @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif
      @yield('content')
    </main>
  </div>
</div>
<script src="{{ asset('assets/gokatale/gk-sidenav.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-sidenav.js')) }}"></script>
<script src="{{ asset('assets/gokatale/gk-welcome.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-welcome.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
