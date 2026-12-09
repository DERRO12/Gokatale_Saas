<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title ?? 'Back office' }} | {{ $platform['name'] }}</title>
<link rel="icon" href="{{ url('images/gokatale-icon.svg') }}">
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk.css') }}">
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk-dash.css') }}">
@stack('head')
</head>
<body class="gk gk-bo">
@php
  $tenant = app(\App\Support\Tenant::class);
  $nav = [
      ['Dashboard', 'overview', 'view', 1, 'M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z'],
      ['POS', 'POSChecker/posAndWaiterMiddleman', 'pos_1', 73, 'M4 4h16v12H4zM8 20h8M12 16v4'],
      ['Sales', 'Sale/sales', 'view', 123, 'M3 3v18h18M7 15l4-4 3 3 5-6'],
      ['Menu', 'foodMenu/foodMenus', 'view', 234, 'M4 6h16M4 12h16M4 18h10'],
      ['Purchases', 'Purchase/purchases', 'view', 106, 'M6 6h15l-2 9H8zM6 6L5 3H2m6 18a1 1 0 100-2 1 1 0 000 2zm10 0a1 1 0 100-2 1 1 0 000 2z'],
      ['Expenses', 'Expense/expenses', 'view', 142, 'M12 1v22M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6'],
      ['Stock', 'Inventory/index', 'view', 129, 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8'],
      ['Customers', 'customer/customers', 'view', 249, 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8z'],
      ['Reports', 'Report/dailySummaryReport', 'view', 161, 'M9 17v-6m4 6V7m4 10v-3M4 4h16v16H4z'],
      ['Staff', 'User/users', 'view', 291, 'M17 21v-2a4 4 0 00-3-3.87M9 11a4 4 0 100-8 4 4 0 000 8zm14 10v-2a4 4 0 00-3-3.87'],
      ['Settings', 'setting/index', 'view', 31, 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z'],
  ];
@endphp
@if ($tenant->supportSession)
  <div class="gk-support-bar">Support mode: signed in as {{ $tenant->user->full_name }} of this restaurant. Changes you make are real. <a href="{{ url('Authentication/logOut') }}">End support session</a></div>
@endif
<div class="gk-shell">
  <aside class="gk-sidenav" id="gk-sidenav">
    <a class="gk-sidenav-brand" href="{{ url('overview') }}"><span class="gk-logo-mark">{{ mb_strtoupper(mb_substr($tenant->company->business_name ?: "G", 0, 1)) }}</span><span>{{ $tenant->company->business_name }}</span></a>
    <nav>
      @foreach ($nav as [$label, $path, $fn, $module, $icon])
        @if ($tenant->can($fn, $module))
          <a href="{{ url($path) }}" @class(['on' => request()->is(strtok($path, '/').'*')])>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}"/></svg>
            <span>{{ $label }}</span>
          </a>
        @endif
      @endforeach
    </nav>
    <div class="gk-sidenav-foot">
      @if ($tenant->user->isAdmin())<a href="{{ route('setup.index') }}" @class(['on' => request()->is('setup*')])><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg><span>Getting started</span></a>@endif
      <a href="{{ url('Dashboard/dashboard?classic=1#all') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg><span>All features</span></a>
      <a href="{{ url('Authentication/logOut') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg><span>Log out</span></a>
    </div>
  </aside>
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
@stack('scripts')
</body>
</html>
