<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title ?? 'Back office' }} | {{ $platform['name'] }}</title>
<link rel="icon" href="{{ url('images/gokatale-icon.svg') }}">
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk.css') }}">
</head>
<body class="gk gk-bo">
@php $tenant = app(\App\Support\Tenant::class); @endphp
@if ($tenant->supportSession)
  <div class="gk-support-bar">Support mode: signed in as {{ $tenant->user->full_name }} of this restaurant. Changes you make are real. <a href="{{ url('Authentication/logOut') }}">End support session</a></div>
@endif
<header class="gk-bo-top">
  <a class="gk-logo" href="{{ url('Dashboard/dashboard') }}"><span class="gk-logo-mark">G</span> <span class="gk-bo-name">{{ $tenant->company->business_name }}</span></a>
  <nav>
    <a href="{{ url('POSChecker/posAndWaiterMiddleman') }}" class="gk-btn gk-btn-primary gk-btn-sm">Open POS</a>
    <a href="{{ url('Dashboard/dashboard') }}" class="gk-btn gk-btn-ghost gk-btn-sm">Back office</a>
  </nav>
</header>
<main class="gk-bo-main">
  <div class="gk-wrap">
    @if (session('ok'))<div class="gk-alert gk-alert-ok">{{ session('ok') }}</div>@endif
    @if ($errors->any())<div class="gk-alert gk-alert-error">{{ $errors->first() }}</div>@endif
    @yield('content')
  </div>
</main>
</body>
</html>
