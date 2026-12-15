@php
  $cur = $company->currency ?: 'UGX';
  $fmt = fn ($v) => number_format((float) $v, (int) ($company->precision ?? 0));
  $label = \App\Http\Controllers\Restaurant\DocumentsController::LABEL[$doc->kind];
@endphp
<div class="gkp">
  <style>
  .gkp{background:#fff;color:#1b2a24;font-family:"Segoe UI",Roboto,Arial,sans-serif;font-size:14px;padding:36px 40px;max-width:820px;margin:0 auto;border:1px solid #e3ebe6;border-radius:12px}
  .gkp-head{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;border-bottom:3px solid #0b7a4b;padding-bottom:16px}
  .gkp-head img{max-height:70px;max-width:200px;margin-bottom:6px}
  .gkp h1{margin:0;font-size:30px;letter-spacing:1px;color:#0b7a4b;text-transform:uppercase;text-align:right}
  .gkp-meta{text-align:right;line-height:1.6}
  .gkp-to{display:flex;justify-content:space-between;gap:20px;margin:18px 0}
  .gkp table{width:100%;border-collapse:collapse;margin-top:6px}
  .gkp th{background:#0b7a4b;color:#fff;text-align:left;padding:8px 10px;font-size:13px}
  .gkp td{padding:8px 10px;border-bottom:1px solid #e8eeea}
  .gkp .n{text-align:right;white-space:nowrap}
  .gkp-tot{margin-left:auto;width:300px;margin-top:10px}
  .gkp-tot td{border:0;padding:4px 10px}.gkp-tot tr.big td{font-size:17px;font-weight:800;border-top:2px solid #1b2a24}
  .gkp-notes{margin-top:22px;white-space:pre-line;color:#345}
  .gkp-foot{margin-top:28px;text-align:center;color:#789;font-size:12px}
  </style>
  <div class="gkp-head">
    <div>
      @if ($logo)<img src="{{ $logo }}" alt="">@endif
      <div style="font-size:18px;font-weight:800">{{ $company->business_name }}</div>
      <div style="line-height:1.5">{{ $outlet->address ?? $company->address }}<br>{{ $outlet->phone ?? $company->phone }}@if ($outlet && $outlet->email) · {{ $outlet->email }}@endif
        @if ($company->tax_registration_no)<br>{{ $company->tax_title ?: 'TIN' }}: {{ $company->tax_registration_no }}@endif</div>
    </div>
    <div><h1>{{ $doc->kind === 'lpo' ? 'Purchase order' : $label }}</h1>
      <div class="gkp-meta"><b>{{ $doc->number }}</b><br>Date: {{ \Carbon\Carbon::parse($doc->doc_date)->format('j M Y') }}
        @if ($doc->due_date)<br>{{ ['quote' => 'Valid until', 'invoice' => 'Due', 'lpo' => 'Deliver by'][$doc->kind] }}: {{ \Carbon\Carbon::parse($doc->due_date)->format('j M Y') }}@endif</div></div>
  </div>
  <div class="gkp-to">
    <div><div style="color:#789;font-size:12px;text-transform:uppercase">{{ ['quote' => 'Prepared for', 'invoice' => 'Bill to', 'lpo' => 'Supplier'][$doc->kind] }}</div>
      <b>{{ $doc->customer_name }}</b><br>{{ $doc->customer_phone }}@if ($doc->customer_email ?? '')<br>{{ $doc->customer_email }}@endif@if ($doc->customer_address)<br>{{ $doc->customer_address }}@endif</div>
  </div>
  <table>
    <thead><tr><th>#</th><th>Item</th><th class="n">Qty</th><th class="n">Price ({{ $cur }})</th><th class="n">Total ({{ $cur }})</th></tr></thead>
    <tbody>@foreach ($items as $i => $it)<tr><td>{{ $i + 1 }}</td><td>{{ $it->name }}</td><td class="n">{{ rtrim(rtrim(number_format((float) $it->qty, 3), '0'), '.') }}</td><td class="n">{{ $fmt($it->price) }}</td><td class="n">{{ $fmt($it->total) }}</td></tr>@endforeach</tbody>
  </table>
  <table class="gkp-tot">
    <tr><td>Subtotal</td><td class="n">{{ $fmt($doc->subtotal) }}</td></tr>
    @if ((float) $doc->discount)<tr><td>Discount</td><td class="n">-{{ $fmt($doc->discount) }}</td></tr>@endif
    @if ((float) $doc->tax)<tr><td>Tax ({{ rtrim(rtrim(number_format((float) $doc->tax_percent, 2), '0'), '.') }}%)</td><td class="n">{{ $fmt($doc->tax) }}</td></tr>@endif
    <tr class="big"><td>Total</td><td class="n">{{ $cur }} {{ $fmt($doc->total) }}</td></tr>
    @if ($doc->kind === 'invoice' && (float) $doc->paid)<tr><td>Paid</td><td class="n">{{ $fmt($doc->paid) }}</td></tr><tr><td><b>Balance</b></td><td class="n"><b>{{ $cur }} {{ $fmt($doc->total - $doc->paid) }}</b></td></tr>@endif
  </table>
  @if ($doc->notes)<div class="gkp-notes">{{ $doc->notes }}</div>@endif
  <div class="gkp-foot">Thank you for your business.</div>
</div>
