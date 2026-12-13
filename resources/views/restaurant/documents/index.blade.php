@extends('layouts.backoffice', ['title' => $kind === 'quote' ? 'Quotations' : 'Invoices'])
@php($cur = $company->currency ?: 'UGX')
@section('content')
@include('restaurant.documents._style')
<div class="gkd">
  <div class="gkd-row">
    <form method="get" style="display:flex;gap:8px;min-width:280px"><input name="q" value="{{ $q }}" placeholder="Search number, customer or phone"><button class="gk-btn gk-btn-ghost gk-btn-sm">Search</button></form>
    <div class="gkd-acts">
      <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}">Download Excel</a>
      <a class="gk-btn gk-btn-primary gk-btn-sm" href="{{ route('docs.create', $plural) }}">New {{ $kind === 'quote' ? 'quotation' : 'invoice' }}</a>
    </div>
  </div>
  @if ($open !== null)<div class="gk-card" style="padding:14px 18px"><span class="gk-help">Customers still owe on invoices</span><div style="font-size:24px;font-weight:800">{{ $cur }} {{ number_format($open) }}</div></div>@endif
  <div class="gk-card" style="padding:0;overflow:auto">
    <table>
      <thead><tr><th>Number</th><th>Date</th><th>Customer</th><th class="n">Total</th>@if ($kind === 'invoice')<th class="n">Balance</th>@endif<th>Status</th></tr></thead>
      <tbody>
      @forelse ($rows as $d)
        @php($st = \App\Http\Controllers\Restaurant\DocumentsController::status($d))
        <tr onclick="location.href='{{ route('docs.show', $d->id) }}'" style="cursor:pointer">
          <td><a href="{{ route('docs.show', $d->id) }}"><b>{{ $d->number }}</b></a></td><td>{{ \Carbon\Carbon::parse($d->doc_date)->format('j M Y') }}</td>
          <td>{{ $d->customer_name }}<br><span class="gk-help">{{ $d->customer_phone }}</span></td>
          <td class="n">{{ number_format($d->total) }}</td>@if ($kind === 'invoice')<td class="n">{{ number_format($d->total - $d->paid) }}</td>@endif
          <td><span class="gkd-b {{ explode(' ', $st)[0] }}">{{ ucfirst($st) }}</span></td>
        </tr>
      @empty
        <tr><td colspan="6" style="padding:28px;text-align:center" class="gk-help">No {{ $kind === 'quote' ? 'quotations' : 'invoices' }} yet. {{ $kind === 'quote' ? 'Send a customer a price for catering, an event or a big order.' : 'Bill a customer who pays later, such as a company or an event.' }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
