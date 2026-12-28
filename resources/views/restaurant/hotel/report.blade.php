@extends('layouts.backoffice', ['title' => 'Hotel report'])
@section('content')
<div class="gkd gkh">
  @include('restaurant.hotel._top')
  <div class="gkd-row"><h1 style="margin:0">Hotel report</h1>
    <form method="get" class="gkd-acts" style="align-items:end"><input type="date" name="from" value="{{ $from }}" aria-label="From" style="width:auto"><input type="date" name="to" value="{{ $to }}" aria-label="To" style="width:auto"><button class="gk-btn gk-btn-ghost gk-btn-sm">Show</button><button class="gk-btn gk-btn-ghost gk-btn-sm" name="export" value="xlsx">Excel</button></form></div>
  <div class="gkh-stats">
    <div><b>{{ number_format($f['full'], $f['full'] < 10 ? 1 : 0) }}%</b><span>of room nights sold ({{ $f['nights'] }} of {{ $f['available'] }})</span></div>
    <div><b>{{ $cur }} {{ number_format($f['income']) }}</b><span>room income, before discounts</span></div>
    <div><b>{{ $cur }} {{ number_format($f['average']) }}</b><span>average price a night</span></div>
    <div><b>{{ $cur }} {{ number_format($f['per_room']) }}</b><span>income per room, per night</span></div>
    <div><b>{{ $cur }} {{ number_format($f['extras']) }}</b><span>extras (laundry and others)</span></div>
    <div><b>{{ $f['ended'] }}</b><span>cancelled or did not come</span></div>
  </div>
  <div class="gkh-f" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,380px),1fr))">
    <div class="gk-card"><h2>By room type</h2><table><thead><tr><th>Type</th><th class="n">Nights</th><th class="n">Income</th></tr></thead><tbody>@forelse ($f['types'] as $n => $v)<tr><td>{{ $n }}</td><td class="n">{{ $v['nights'] }}</td><td class="n">{{ number_format($v['income']) }}</td></tr>@empty<tr><td colspan="3" class="gk-help">No nights sold in this period.</td></tr>@endforelse</tbody></table></div>
    <div class="gk-card"><h2>Money taken at the front desk</h2><table><thead><tr><th>Paid by</th><th class="n">Rooms</th><th class="n">Restaurant bills</th><th class="n">Total</th></tr></thead><tbody>@forelse ($f['money'] as $n => $v)<tr><td>{{ $n }}</td><td class="n">{{ number_format($v[0] ?? 0) }}</td><td class="n">{{ number_format($v[1] ?? 0) }}</td><td class="n"><b>{{ number_format(($v[0] ?? 0) + ($v[1] ?? 0)) }}</b></td></tr>@empty<tr><td colspan="4" class="gk-help">No payments in this period.</td></tr>@endforelse</tbody></table>
      <p class="gk-help" style="margin:8px 0 0">Rooms money is not in the till's Z report. Count it with this table.</p></div>
    <div class="gk-card"><h2>By room</h2><table><thead><tr><th>Room</th><th>Type</th><th class="n">Nights</th></tr></thead><tbody>@foreach ($f['room_list'] as $r)<tr><td><b>{{ $r->number }}</b></td><td>{{ $r->type }}</td><td class="n">{{ $f['room_nights'][$r->id] ?? 0 }}</td></tr>@endforeach</tbody></table></div>
  </div>
</div>
@endsection
