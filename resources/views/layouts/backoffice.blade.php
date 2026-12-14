<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title ?? 'Back office' }} | {{ $platform['name'] }}</title>
<link rel="icon" href="{{ $platform['icons']['ico'] }}">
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
  <div class="gk-support-bar">Support mode: signed in as {{ $tenant->user->full_name }} of this {{ $tenant->isRetail() ? 'business' : 'restaurant' }}. Changes you make are real. <a href="{{ url('Authentication/logOut') }}">End support session</a></div>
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
      'blocked' => $tenant->blocked,
      'no_apps' => $tenant->noApps,
      'can' => function ($k) use ($tenant) { $i = strrpos($k, '-'); return $tenant->can(substr($k, 0, $i), substr($k, $i + 1)); },
      'url' => fn ($p) => url($p),
      'path' => request()->path(),
      'retail' => $tenant->isRetail(),
      'support_new' => \App\Models\SupportTicket::where('company_id', $tenant->company->id)->where('status', 'answered')->count(),
      'assistant' => \App\Services\Assistant::enabled() ? url('assistant') : '',
      'welcome_video' => \App\Models\PlatformSetting::read('howto_video') ? asset('storage/'.\App\Models\PlatformSetting::read('howto_video')) : '',
      'welcome' => ! (int) ($tenant->user->gk_welcome_seen ?? 1),
  ]) !!}
  <div class="gk-shell-main">
    {!! gk_topbar_render([
        'plan_chip' => ($gkChip = gk_plan_chip(optional(\App\Models\Plan::find($tenant->company->plan_id))->plan_name, app(\App\Services\SubscriptionService::class)->state($tenant->company)))[0],
        'plan_warn' => $gkChip[1],
        'title' => $title ?? '',
        'user' => $tenant->user->full_name,
        'role' => $tenant->user->isAdmin() ? 'Owner' : ($tenant->user->designation ?: $tenant->user->role),
        'admin' => $tenant->user->isAdmin(),
        'blocked' => $tenant->blocked,
        'no_apps' => $tenant->noApps,
        'can' => function ($k) use ($tenant) { $i = strrpos($k, '-'); return $tenant->can(substr($k, 0, $i), substr($k, $i + 1)); },
        'url' => fn ($p) => url($p),
        'languages' => array_map('basename', glob(base_path('legacy/application/language/*'), GLOB_ONLYDIR) ?: []),
        'language' => (string) ($tenant->user->language ?? ''),
    ]) !!}
    <main class="gk-bo-main">
      @if (session('ok'))<div class="gk-alert gk-alert-ok">{{ session('ok') }}</div>@endif
      @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif
      @yield('content')
    </main>
  </div>
</div>
<script src="{{ asset('assets/gokatale/gk-sidenav.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-sidenav.js')) }}"></script>
<script src="{{ asset('assets/gokatale/gk-welcome.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-welcome.js')) }}" defer></script>
<script src="{{ asset('assets/gokatale/gk-assistant.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-assistant.js')) }}" defer></script>
@stack('scripts')
@if ($tenant->isRetail())<script src="{{ asset('assets/gokatale/gk-retail.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-retail.js')) }}"></script>@endif
</body>
</html>
