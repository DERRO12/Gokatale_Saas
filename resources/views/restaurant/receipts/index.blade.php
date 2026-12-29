@extends('layouts.backoffice', ['title' => 'E-receipts'])
@section('content')
@include('restaurant.documents._style')
<div class="gkd">
  <div class="gk-card">
    <h2 style="margin-top:0">E-receipts</h2>
    <p class="gk-help" style="margin-top:-6px">Send any sale's receipt as a PDF: download it, email it, or send the customer a WhatsApp message with a link to the PDF.</p>
    @include('restaurant.receipts._tabs')
    <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
      <div class="gk-field" style="margin:0"><label>Receipt number, customer or phone</label><input name="q" value="{{ $q }}" placeholder="Search"></div>
      <div class="gk-field" style="margin:0"><label>Day</label><input type="date" name="date" value="{{ $day }}"></div>
      @if ($tab === 'credit')<input type="hidden" name="credit" value="1">@endif
      <button class="gk-btn gk-btn-ghost gk-btn-sm">Find</button>
    </form>
  </div>
  <div class="gk-card" style="overflow:auto">
    <table>
      <thead><tr><th>Receipt</th><th>Date</th><th>Customer</th><th class="n">Total</th><th>Send</th></tr></thead>
      <tbody>
      @forelse ($rows as $s)
        @php
          $phone = preg_replace('/\D/', '', (string) $s->phone);
          if (str_starts_with($phone, '0')) $phone = '256'.substr($phone, 1);
          $wa = 'Hello'.($s->customer && $s->customer !== 'Walk-in Customer' ? ' '.$s->customer : '').', here is your receipt '.$s->sale_no.' from '.$company->business_name
            .' ('.($company->currency ?: 'UGX').' '.number_format((float) $s->total_payable).'): '.$s->link;
        @endphp
        <tr>
          <td><b>{{ $s->sale_no }}</b></td>
          <td>{{ \Carbon\Carbon::parse($s->date_time ?: $s->sale_date)->format('j M Y H:i') }}</td>
          <td>{{ $s->customer }}@if ($s->phone)<div class="gk-help">{{ $s->phone }}</div>@endif</td>
          <td class="n">{{ number_format((float) $s->total_payable) }}@if ((float) $s->due_amount)<div class="gk-help" style="color:#b42318">owes {{ number_format((float) $s->due_amount) }}</div>@endif</td>
          <td style="white-space:nowrap">
            <a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" href="{{ route('receipts.pdf', $s->id) }}">PDF</a>
            <a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" rel="noopener" href="https://wa.me/{{ $phone }}?text={{ rawurlencode($wa) }}">WhatsApp</a>
            <form method="post" action="{{ route('receipts.email', $s->id) }}" style="display:inline-flex;gap:4px">@csrf
              <input type="email" name="to" value="{{ $s->email }}" placeholder="customer@email.com" required style="width:170px;padding:5px 8px">
              <button class="gk-btn gk-btn-ghost gk-btn-sm">Email</button></form>
          </td>
        </tr>
      @empty
        <tr><td colspan="5" style="padding:28px;text-align:center" class="gk-help">No sales found.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
