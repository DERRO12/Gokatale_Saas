@extends('layouts.backoffice', ['title' => ['quote' => 'Quotations', 'invoice' => 'Invoices', 'lpo' => 'Purchase orders (LPO)'][$kind]])
@php($cur = $company->currency ?: 'UGX')
@section('content')
@include('restaurant.documents._style')
<div class="gkd">
  <div class="gkd-row">
    <form method="get" style="display:flex;gap:8px;min-width:280px"><input name="q" value="{{ $q }}" placeholder="Search number, customer or phone"><button class="gk-btn gk-btn-ghost gk-btn-sm">Search</button></form>
    <div class="gkd-acts">
      <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}">Download Excel</a>
      @if ($canAdd)<a class="gk-btn gk-btn-primary gk-btn-sm" href="{{ route('docs.create', $plural) }}">New {{ ['quote' => 'quotation', 'invoice' => 'invoice', 'lpo' => 'LPO'][$kind] }}</a>@endif
    </div>
  </div>
  @if ($open !== null)<div class="gk-card" style="padding:14px 18px"><span class="gk-help">{{ $kind === 'lpo' ? 'You still owe suppliers on these LPOs' : 'Customers still owe on invoices' }}</span><div style="font-size:24px;font-weight:800">{{ $cur }} {{ number_format($open) }}</div></div>@endif
  <div class="gk-card" style="padding:0;overflow:auto">
    <table>
      <thead><tr><th>Number</th><th>Date</th><th>{{ $kind === 'lpo' ? 'Supplier' : 'Customer' }}</th><th class="n">Total</th>@if ($kind === 'lpo')<th>Goods</th>@endif @if ($kind !== 'quote')<th class="n">Paid</th><th class="n">Still owed</th>@endif<th>{{ $kind === 'quote' ? 'Status' : 'Money' }}</th></tr></thead>
      <tbody>
      @forelse ($rows as $d)
        @php($st = \App\Http\Controllers\Restaurant\DocumentsController::status($d))
        <tr onclick="location.href='{{ route('docs.show', $d->id) }}'" style="cursor:pointer">
          <td><a href="{{ route('docs.show', $d->id) }}"><b>{{ $d->number }}</b></a></td><td>{{ \Carbon\Carbon::parse($d->doc_date)->format('j M Y') }}</td>
          <td>{{ $d->customer_name }}<br><span class="gk-help">{{ $d->customer_phone }}</span></td>
          <td class="n">{{ number_format($d->total) }}</td>@if ($kind === 'lpo')<td><span class="gkd-b {{ explode(' ', $st)[0] }}">{{ \App\Http\Controllers\Restaurant\DocumentsController::say($st, $kind) }}</span></td>@endif
          @if ($kind !== 'quote')<td class="n">{{ number_format($d->paid) }}</td><td class="n">{{ number_format($d->owed) }}</td>@endif
          @if ($kind === 'lpo')@php($st = $d->got <= 0 ? '' : ($d->owed <= 0.005 ? 'paid' : ($d->paid > 0.005 ? 'part paid' : 'unpaid')))@endif
          <td>@if ($st !== '')<span class="gkd-b {{ explode(' ', $st)[0] }}">{{ \App\Http\Controllers\Restaurant\DocumentsController::say($st, $kind) }}</span>@endif</td>
        </tr>
      @empty
        <tr><td colspan="8" style="padding:28px;text-align:center" class="gk-help">{{ ['quote' => 'No quotations yet. Send a customer a price for catering, an event or a big order.', 'invoice' => 'No invoices yet. Bill a customer who pays later, such as a company or an event.', 'lpo' => 'No purchase orders yet. Send a supplier an LPO for the goods you want delivered.'][$kind] }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
