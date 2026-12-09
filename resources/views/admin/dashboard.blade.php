@extends('admin.layout', ['title' => 'Overview'])

@section('content')
@php $c = fn ($k) => $counts[$k] ?? 0; $max = max(1, max($signups)); @endphp
<div class="gk-kpis">
  <div class="gk-kpi"><span>Restaurants</span><b>{{ number_format($total) }}</b><small>{{ $c('active') }} paying &middot; {{ $c('trial') }} on trial</small></div>
  <div class="gk-kpi"><span>Monthly recurring revenue</span><b>{{ $platform['currency'] }} {{ number_format($mrr) }}</b><small>from active subscriptions</small></div>
  <div class="gk-kpi"><span>Collected this month</span><b>{{ $platform['currency'] }} {{ number_format($revenueMonth) }}</b><small>since {{ now()->startOfMonth()->format('j M') }}</small></div>
  <div class="gk-kpi"><span>Needs attention</span><b>{{ $c('expired') + $c('suspended') }}</b><small>{{ $c('expired') }} expired &middot; <a href="{{ route('admin.tickets.index') }}">{{ $openTickets }} open tickets</a></small></div>
</div>

<div class="gk-grid-3">
  <div class="gk-card">
    <h3 style="font-size:16px">New restaurants, last 30 days</h3>
    <div class="gk-bars" style="margin-bottom:26px">
      @foreach ($signups as $d => $n)
        <div style="height:{{ max(2, round($n / $max * 100)) }}%" title="{{ \Carbon\Carbon::parse($d)->format('j M') }}: {{ $n }}">@if ($loop->index % 5 === 0)<span>{{ \Carbon\Carbon::parse($d)->format('j M') }}</span>@endif</div>
      @endforeach
    </div>
  </div>
  <div class="gk-card">
    <h3 style="font-size:16px">Renewals due in 7 days</h3>
    @forelse ($expiring as $e)
      <div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--gk-line)">
        <a href="{{ route('admin.restaurants.show', $e) }}">{{ $e->business_name }}</a>
        <span class="gk-badge {{ $e->subscription_status }}">{{ $e->subscription_ends_at?->format('j M') }}</span>
      </div>
    @empty
      <p class="gk-help">Nothing due this week.</p>
    @endforelse
  </div>
</div>

<h3 style="font-size:16px;margin:28px 0 12px">Busiest restaurants today</h3>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Restaurant</th><th>Orders</th><th>Sales</th></tr></thead>
    <tbody>
      @forelse ($top as $t)
      <tr><td><a href="{{ route('admin.restaurants.show', $t->id) }}">{{ $t->business_name }}</a></td><td>{{ number_format($t->orders) }}</td><td>{{ number_format($t->amount) }}</td></tr>
      @empty
      <tr><td colspan="3" class="gk-help">No sales recorded today yet.</td></tr>
      @endforelse
    </tbody>
  </table>
</div>
@endsection
