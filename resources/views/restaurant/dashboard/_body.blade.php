@php
  $money = fn ($v) => $currency.' '.number_format((float) $v, $v != floor($v) && $v < 100 ? 2 : 0);
  $short = function ($v) { $v = (float) $v; return $v >= 1e6 ? round($v / 1e6, 1).'M' : ($v >= 1e3 ? round($v / 1e3, 1).'k' : (string) round($v)); };
  $chg = function ($c) { if ($c === null) return '<span class="gk-chg flat">new</span>'; $cls = $c > 0 ? 'up' : ($c < 0 ? 'down' : 'flat'); return '<span class="gk-chg '.$cls.'">'.($c > 0 ? '▲ ' : ($c < 0 ? '▼ ' : '')).abs($c).'%</span>'; };
  $k = $kpis;
@endphp
<div class="gk-kpi-grid">
  <div class="gk-kpi2 hero">
    <span>Sales</span><b>{{ $money($k['revenue']['value']) }}</b>
    <small>{!! $chg($k['revenue']['change']) !!} {{ $k['compare_label'] }}</small>
  </div>
  <div class="gk-kpi2"><span>Orders</span><b>{{ number_format($k['orders']['value']) }}</b><small>{!! $chg($k['orders']['change']) !!} {{ $k['compare_label'] }}</small></div>
  <div class="gk-kpi2"><span>{{ app(\App\Support\Tenant::class)->isRetail() ? 'Average sale' : 'Average bill' }}</span><b>{{ $money($k['avg']['value']) }}</b><small>{!! $chg($k['avg']['change']) !!} {{ $k['compare_label'] }}</small></div>
  <div class="gk-kpi2"><span>Estimated profit</span><b @class(['neg' => $k['profit']['value'] < 0])>{{ $money($k['profit']['value']) }}</b>
    @if ($k['profit']['cost'] > 0)<small title="Sales minus tax, the cost price of items sold and expenses">after {{ $short($k['profit']['cost']) }} cost and {{ $short($k['profit']['expenses']) }} expenses</small>@else<small><a href="{{ url('foodMenu/foodMenus') }}">Add cost prices</a> to your menu for real profit</small>@endif</div>
  <div class="gk-kpi2 live"><span><i class="gk-pulse"></i> Open orders now</span><b>{{ number_format($k['running']->n) }}</b><small>worth {{ $money($k['running']->v) }}</small></div>
</div>

<div class="gk-dash-grid">
  <section class="gk-panel wide">
    <header><h3>Today by hour</h3><div class="gk-legend"><i class="a"></i> Today <i class="b"></i> Same day last week</div></header>
    @include('restaurant.dashboard._bars', ['rows' => $hourly, 'compare' => true, 'height' => 190])
  </section>
  <section class="gk-panel">
    <header><h3>How customers paid</h3></header>
    @include('restaurant.dashboard._donut', ['rows' => $payments, 'money' => $money])
  </section>

  <section class="gk-panel wide">
    <header><h3>Last 14 days</h3><span class="gk-help">{{ $money(array_sum(array_column($daily, 'a'))) }} from {{ number_format(array_sum(array_column($daily, 'n'))) }} orders</span></header>
    @include('restaurant.dashboard._bars', ['rows' => $daily, 'compare' => false, 'height' => 170])
  </section>
  <section class="gk-panel">
    <header><h3>{{ app(\App\Support\Tenant::class)->isRetail() ? 'Sales by type' : 'Dine in, take away, delivery' }}</h3></header>
    @php $tt = max(1, array_sum(array_map(fn ($t) => $t->v, $types))); @endphp
    @forelse ($types as $t)
      <div class="gk-meter"><div><b>{{ $t->name }}</b><span>{{ $money($t->v) }} · {{ $t->n }} orders</span></div><i style="--w:{{ round($t->v / $tt * 100) }}%"></i></div>
    @empty
      <p class="gk-empty">No completed sales in this period.</p>
    @endforelse
  </section>

  <section class="gk-panel">
    <header><h3>Best sellers</h3></header>
    @php $tm = max(1, ...array_map(fn ($t) => (float) $t->revenue, $top ?: [(object) ['revenue' => 1]])); @endphp
    @forelse ($top as $i => $t)
      <div class="gk-rank"><em>{{ $i + 1 }}</em><div><b>{{ $t->name }}</b><i style="--w:{{ round($t->revenue / $tm * 100) }}%"></i></div><span>{{ rtrim(rtrim(number_format($t->qty, 2), '0'), '.') }} sold<br><small>{{ $money($t->revenue) }}</small></span></div>
    @empty
      <p class="gk-empty">Sales will show your best sellers here.</p>
    @endforelse
  </section>
  <section class="gk-panel">
    <header><h3>Staff sales</h3></header>
    @forelse ($staff as $s)
      <div class="gk-row-line"><span class="gk-avatar sm">{{ mb_strtoupper(mb_substr($s->name, 0, 1)) }}</span><b>{{ $s->name }}</b><span>{{ $money($s->v) }}<small> · {{ $s->n }}</small></span></div>
    @empty
      <p class="gk-empty">No staff sales yet.</p>
    @endforelse
  </section>
  <section class="gk-panel">
    <header><h3>Latest orders</h3></header>
    @php $st = [1 => ['New', 'pending'], 2 => ['Cooking', 'pending'], 3 => ['Paid', 'active'], 0 => ['Invoice', 'pending'], 'credit' => ['On credit', 'pending']]; $ot = app(\App\Support\Tenant::class)->isRetail() ? [1 => 'Counter sale', 2 => 'Counter sale', 3 => 'Delivery'] : [1 => 'Dine in', 2 => 'Take away', 3 => 'Delivery', 'invoice' => '']; if (app(\App\Support\Tenant::class)->isRetail()) $st[2][0] = 'Open'; @endphp
    @forelse ($recent as $r)
      @php $rs = (int) $r->order_status === 3 && (float) $r->due_amount > 0.005 ? 'credit' : $r->order_status; @endphp
      <div class="gk-row-line"><b>#{{ $r->sale_no }}</b><span class="gk-help">{{ $r->table_name ?: ($ot[$r->order_type] ?? '') }}{{ $r->customer && $r->customer !== 'Walk-in Customer' ? ' · '.$r->customer : '' }}</span>
        <span>{{ $money($r->total_payable) }} <span class="gk-badge {{ $st[$rs][1] ?? '' }}">{{ $st[$rs][0] ?? '' }}</span></span></div>
    @empty
      <p class="gk-empty">No orders yet today. <a href="{{ url('POSChecker/posAndWaiterMiddleman') }}">Open the POS</a> to make the first sale.</p>
    @endforelse
  </section>
</div>
