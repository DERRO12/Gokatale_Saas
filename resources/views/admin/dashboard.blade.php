@extends('admin.layout', ['title' => 'Overview'])

@push('head')<link rel="stylesheet" href="{{ asset('assets/gokatale/gk-dash.css') }}">@endpush

@section('content')
@php
  $cur = $platform['currency'];
  $money = fn ($v) => $cur.' '.number_format((float) $v);
  $short = function ($v) { $v = (float) $v; return $v >= 1e6 ? round($v / 1e6, 1).'M' : ($v >= 1e3 ? round($v / 1e3, 1).'k' : (string) round($v)); };
  $chg = function ($c) { if ($c === null) return '<span class="gk-chg flat">new</span>'; $cls = $c > 0 ? 'up' : ($c < 0 ? 'down' : 'flat'); return '<span class="gk-chg '.$cls.'">'.($c > 0 ? '▲ ' : ($c < 0 ? '▼ ' : '')).abs($c).'%</span>'; };
@endphp
<div class="gk-dash-head">
  <div>
    
    <p class="gk-help">{{ number_format($k['live']) }} restaurants live, {{ $k['paying'] }} paying. Figures {{ $compare }}.</p>
  </div>
  <form class="gk-dash-filters" method="get">
    <div class="gk-seg">
      @foreach ($periods as $key => $label)
        <button type="submit" name="period" value="{{ $key }}" @class(['on' => $period === $key])>{{ $label }}</button>
      @endforeach
    </div>
  </form>
</div>

<div class="gk-kpi-grid">
  <div class="gk-kpi2 hero"><span>Monthly recurring revenue</span><b>{{ $money($k['mrr']) }}</b>
    <small>{{ $short($k['arr']) }} a year · {{ $short($k['arpu']) }} per paying restaurant</small></div>
  <div class="gk-kpi2"><span>Collected</span><b>{{ $money($k['collected']['value']) }}</b><small>{!! $chg($k['collected']['change']) !!} {{ $compare }}</small></div>
  <div class="gk-kpi2"><span>New restaurants</span><b>{{ number_format($k['signups']['value']) }}</b><small>{!! $chg($k['signups']['change']) !!} {{ $compare }}</small></div>
  <div class="gk-kpi2"><span>Trial to paid</span><b>{{ $k['conversion'] === null ? '-' : $k['conversion'].'%' }}</b>
    <small>{{ $k['matured'] ? $k['converted'].' of '.$k['matured'].' finished trials paid' : 'No trials have finished yet' }}</small></div>
  <div class="gk-kpi2"><span>Lost</span><b @class(['neg' => $k['churned'] > 0])>{{ number_format($k['churned']) }}</b><small>expired or deactivated in this period</small></div>
</div>
<div class="gk-kpi-grid" style="grid-template-columns:repeat(4,1fr)">
  <div class="gk-kpi2"><span>Orders processed</span><b>{{ number_format($k['orders']['value']) }}</b><small>{!! $chg($k['orders']['change']) !!} {{ $compare }}</small></div>
  <div class="gk-kpi2"><span>Using the POS this week</span><b>{{ $k['engaged'] }} <small style="font-size:14px">/ {{ $k['live'] }}</small></b>
    <small><span class="gk-chg {{ $k['engagement'] >= 70 ? 'up' : ($k['engagement'] >= 40 ? 'flat' : 'down') }}">{{ $k['engagement'] }}%</span> made a sale in the last 7 days</small></div>
  <div class="gk-kpi2"><span>Renewals in 7 days</span><b>{{ $expiring->count() }}</b><small>see the list below</small></div>
  <div class="gk-kpi2 {{ $openTickets ? 'live' : '' }}"><span>@if ($openTickets)<i class="gk-pulse"></i>@endif Open support tickets</span><b>{{ $openTickets }}</b><small><a href="{{ route('admin.tickets.index') }}">Open the queue</a></small></div>
</div>

<div class="gk-dash-grid">
  <section class="gk-panel wide">
    <header><h3>Subscription money, last 12 months</h3><span class="gk-help">{{ $money(array_sum(array_column($revenue, 'a'))) }} in total</span></header>
    @include('restaurant.dashboard._bars', ['rows' => $revenue, 'compare' => false, 'height' => 180, 'unit' => 'money'])
  </section>
  <section class="gk-panel">
    <header><h3>Restaurants by status</h3></header>
    @include('restaurant.dashboard._donut', ['rows' => $status, 'centerLabel' => 'restaurants'])
  </section>

  <section class="gk-panel wide">
    <header><h3>Orders on the platform</h3><div class="gk-legend"><i class="a"></i> This period <i class="b"></i> Period before</div></header>
    @include('restaurant.dashboard._bars', ['rows' => $orders, 'compare' => true, 'height' => 170, 'compareNames' => [' this period', ' period before']])
  </section>
  <section class="gk-panel">
    <header><h3>Plans</h3></header>
    @include('restaurant.dashboard._donut', ['rows' => $plans, 'centerLabel' => 'restaurants'])
  </section>

  <section class="gk-panel wide">
    <header><h3>New restaurants</h3><span class="gk-help">{{ array_sum(array_column($signups, 'n')) }} in this period</span></header>
    @include('restaurant.dashboard._bars', ['rows' => $signups, 'compare' => false, 'height' => 140, 'unit' => 'signups'])
  </section>
  <section class="gk-panel">
    <header><h3>Countries</h3></header>
    @php $cm = max(1, ...array_map(fn ($c) => $c->n, $countries ?: [(object) ['n' => 1]])); @endphp
    @forelse ($countries as $c)
      <div class="gk-meter"><div><b>{{ $c->name }}</b><span>{{ $c->n }} restaurants · {{ $c->paying }} paying</span></div><i style="--w:{{ round($c->n / $cm * 100) }}%"></i></div>
    @empty
      <p class="gk-empty">No restaurants yet.</p>
    @endforelse
  </section>

  <section class="gk-panel wide">
    <header><h3>Need a call</h3><span class="gk-help">No sales for a week, trials about to end, recently expired</span></header>
    @forelse ($risk as $r)
      <div class="gk-row-line"><span class="gk-badge {{ $r->subscription_status }}">{{ $r->subscription_status === 'suspended' ? 'Deactivated' : ucfirst($r->subscription_status) }}</span>
        <a href="{{ route('admin.restaurants.show', $r->id) }}"><b>{{ $r->business_name }}</b></a>
        <span class="gk-help">{{ $r->why }}</span>
        <span>@if ($r->owner_phone)<a href="https://wa.me/{{ preg_replace('/\D/', '', $r->owner_phone) }}" target="_blank" rel="noopener">WhatsApp</a> · @endif<a href="{{ route('admin.messages.index', ['restaurant' => $r->id]) }}">Message</a></span></div>
    @empty
      <p class="gk-empty">Everyone is active. Nice.</p>
    @endforelse
  </section>
  <section class="gk-panel">
    <header><h3>Renewals due in 7 days</h3></header>
    @forelse ($expiring as $e)
      <div class="gk-row-line"><a href="{{ route('admin.restaurants.show', $e) }}"><b>{{ $e->business_name }}</b></a><span><span class="gk-badge {{ $e->subscription_status }}">{{ $e->subscription_ends_at?->format('j M') }}</span></span></div>
    @empty
      <p class="gk-empty">Nothing due this week.</p>
    @endforelse
  </section>

  <section class="gk-panel wide">
    <header><h3>Busiest restaurants</h3><span class="gk-help">by orders in this period</span></header>
    @php $tm = max(1, ...array_map(fn ($t) => (int) $t->n, $top ?: [(object) ['n' => 1]])); @endphp
    @forelse ($top as $i => $t)
      <div class="gk-rank"><em>{{ $i + 1 }}</em><div><b><a href="{{ route('admin.restaurants.show', $t->id) }}">{{ $t->business_name }}</a></b><i style="--w:{{ round($t->n / $tm * 100) }}%"></i></div>
        <span>{{ number_format($t->n) }} orders<br><small>{{ $t->currency }} {{ number_format($t->v) }} · last {{ \Carbon\Carbon::parse($t->last)->format('j M') }}</small></span></div>
    @empty
      <p class="gk-empty">No sales in this period.</p>
    @endforelse
  </section>
  <section class="gk-panel">
    <header><h3>Sales through the POS</h3></header>
    @forelse ($gmv as $g)
      <div class="gk-row-line"><b>{{ $g->cur }}</b><span class="gk-help">{{ $g->r }} restaurants · {{ number_format($g->n) }} orders</span><span>{{ $short($g->v) }}</span></div>
    @empty
      <p class="gk-empty">No sales in this period.</p>
    @endforelse
    <p class="gk-help" style="margin-top:10px">Shown per currency, since restaurants sell in their own money.</p>
  </section>
</div>
@endsection
