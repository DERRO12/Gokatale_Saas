@extends('admin.layout', ['title' => 'Payments'])

@section('content')
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Recorded</th><th>Business</th><th>Plan</th><th>Period</th><th>Amount</th><th>Method</th><th>Reference</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr>
        <td>{{ $r->created_at ?? $r->payment_date }}</td>
        <td>@if ($r->company)<a href="{{ route('admin.restaurants.show', $r->company_id) }}">{{ $r->company->business_name }}</a>@else{{ $deleted[$r->company_id] ?? '' }} <small class="gk-help">(deleted)</small>@endif</td>
        <td>{{ $r->plan?->plan_name }}</td>
        <td>{{ $r->period_start ? $r->period_start->toDateString() . ' to ' . $r->period_end?->toDateString() : '' }}</td>
        <td><b>{{ number_format($r->amount) }}</b> {{ $r->currency }}</td>
        <td>{{ $r->method ?: $r->payment_type }}</td>
        <td>{{ $r->trans_id }}</td>
      </tr>
    @empty
      <tr><td colspan="7" class="gk-help">No payments yet. Record one from a business's page.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
@include('admin.partials.pager', ['paginator' => $rows])
@endsection
