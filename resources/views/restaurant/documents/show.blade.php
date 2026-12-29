@extends('layouts.backoffice', ['title' => $doc->number])
@php
  $cur = $company->currency ?: 'UGX';
  $balance = (float) $doc->owed;
  $lpo = $doc->kind === 'lpo';
  $label = \App\Http\Controllers\Restaurant\DocumentsController::LABEL[$doc->kind];
  $phone = preg_replace('/\D/', '', (string) $doc->customer_phone);
  if (str_starts_with($phone, '0')) $phone = '256'.substr($phone, 1);
  $wa = "Hello {$doc->customer_name},\n\n{$label} {$doc->number} from {$company->business_name}\n"
      .$items->map(fn ($i) => '- '.rtrim(rtrim(number_format((float) $i->qty, 3), '0'), '.').' x '.$i->name.': '.number_format((float) $i->total))->implode("\n")
      ."\nTotal: {$cur} ".number_format((float) $doc->total)
      .($doc->kind === 'invoice' && (float) $doc->paid ? "\nPaid: ".number_format((float) $doc->paid)."\nBalance: {$cur} ".number_format($balance) : '')
      .($doc->due_date ? "\n".['quote' => 'Valid until', 'invoice' => 'Due', 'lpo' => 'Deliver by'][$doc->kind].': '.\Carbon\Carbon::parse($doc->due_date)->format('j M Y') : '')
      .($doc->notes ? "\n\n".$doc->notes : '')
      ."\n\nPDF: ".$pdfLink;
  $plural = \App\Http\Controllers\Restaurant\DocumentsController::PLURAL[$doc->kind];
  $long = $doc->kind === 'lpo' ? 'purchase order' : strtolower($label);
  $changeable = $doc->status !== 'converted' && ! $received && ! ($doc->kind === 'invoice' && $doc->paid_here > 0);
  $editable = $changeable && $may('update');
@endphp
@section('content')
@include('restaurant.documents._style')
<div class="gkd">
  <div class="gkd-row">
    <div><a href="{{ route('docs.index', $plural) }}">&larr; All {{ ['quote' => 'quotations', 'invoice' => 'invoices', 'lpo' => 'purchase orders'][$doc->kind] }}</a>
      <b style="margin-left:8px">{{ $doc->number }}</b> <span class="gk-help">{{ $doc->customer_name }}</span></div>
    <div class="gkd-acts">
      <a class="gk-btn gk-btn-primary gk-btn-sm" target="_blank" href="{{ route('docs.pdf', $doc->id) }}">PDF</a>
      <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('docs.pdf', ['id' => $doc->id, 'download' => 1]) }}">Download PDF</a>
      <a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" href="{{ route('docs.show', ['id' => $doc->id, 'print' => 1]) }}">Print</a>
      <a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" rel="noopener" href="https://wa.me/{{ $phone }}?text={{ rawurlencode($wa) }}">Send on WhatsApp</a>
      @if ($editable)<a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('docs.edit', $doc->id) }}">Edit</a>@endif
      @if ($doc->kind === 'quote' && $doc->status !== 'converted' && $may('add'))
        <form method="post" action="{{ route('docs.convert', $doc->id) }}">@csrf<button class="gk-btn gk-btn-primary gk-btn-sm">Turn into invoice</button></form>
      @endif
      @if ($doc->kind === 'quote' && $doc->status !== 'converted' && $may('update'))
        @foreach (['accepted' => 'Accepted', 'declined' => 'Declined'] as $s => $l)@if ($doc->status !== $s)<form method="post" action="{{ route('docs.status', $doc->id) }}">@csrf<input type="hidden" name="status" value="{{ $s }}"><button class="gk-btn gk-btn-ghost gk-btn-sm">Mark {{ strtolower($l) }}</button></form>@endif @endforeach
      @endif
      @if ($doc->kind === 'lpo' && $purchases->isEmpty() && $may('update'))
        @foreach (['cancelled' => 'Cancel LPO', 'open' => 'Reopen'] as $st => $l)@if ($doc->status !== $st && ! ($st === 'open' && $doc->status === 'open'))<form method="post" action="{{ route('docs.status', $doc->id) }}">@csrf<input type="hidden" name="status" value="{{ $st }}"><button class="gk-btn gk-btn-ghost gk-btn-sm">{{ $l }}</button></form>@endif @endforeach
      @endif
      @if ($doc->kind === 'invoice' && $doc->status !== 'cancelled' && $doc->paid_here == 0 && $may('update'))
        <form method="post" action="{{ route('docs.status', $doc->id) }}" onsubmit="return confirm('Cancel this invoice? It will be taken out of the accounts{{ $doc->takes_stock ? ' and its items go back into stock' : '' }}.')">@csrf<input type="hidden" name="status" value="cancelled"><button class="gk-btn gk-btn-ghost gk-btn-sm">Cancel invoice</button></form>
      @endif
    </div>
  </div>

  <ol class="gkd-steps">
    @foreach ($steps as $i => $s)
      <li class="{{ $s[2] }}"><i>{{ ['done' => '✓', 'off' => '–'][$s[2]] ?? $i + 1 }}</i><span><b>{{ $s[0] }}</b>@if (isset($s[3]) && $s[3] != $doc->id)<a href="{{ route('docs.show', $s[3]) }}">{{ $s[1] }}</a>@else<small>{{ $s[1] }}</small>@endif</span></li>
    @endforeach
  </ol>
  @if ($doc->kind !== 'quote' && $doc->status !== 'cancelled' && $theirBalance !== null && $theirBalance > 0.005)
    <p class="gkd-owe">{{ $lpo ? 'You owe '.$doc->customer_name : $doc->customer_name.' owes you' }} <b>{{ $cur }} {{ number_format($theirBalance) }}</b> in total{{ $lpo ? '' : ', credit sales included' }}.</p>
  @endif

  @if ($doc->kind === 'lpo' && in_array($doc->status, ['open', 'part received'], true) && $may('receive'))
  <form class="gk-card" method="post" action="{{ route('docs.receive', $doc->id) }}">@csrf
    <h2>Goods arrived? Receive them into stock</h2>
    <p class="gk-help" style="margin-top:0">Change a number if less arrived. The rest stays open on this LPO.</p>
    <div style="overflow:auto"><table><thead><tr><th>Item</th><th class="n">Ordered</th><th class="n">Received before</th><th class="n">Arrived now</th><th class="n">Buying price</th></tr></thead><tbody>
      @foreach ($items as $i)@php($rest = max(0, (float) $i->qty - (float) $i->received_qty))
      <tr><td>{{ $i->name }}@unless ($i->food_menu_id)<br><span class="gk-help">Not in your items, so not counted in stock</span>@endunless</td><td class="n">{{ (float) $i->qty }}</td><td class="n">{{ (float) $i->received_qty }}</td>
        <td class="n"><input type="number" step="any" min="0" name="got[{{ $i->id }}][qty]" value="{{ old("got.{$i->id}.qty", $rest) }}" style="width:100px;text-align:right"></td>
        <td class="n"><input type="number" step="any" min="0" name="got[{{ $i->id }}][price]" value="{{ old("got.{$i->id}.price", (float) $i->price) }}" style="width:130px;text-align:right"></td></tr>
      @endforeach
    </tbody></table></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-top:12px">
      <label style="display:grid;gap:3px;font-size:12px">Paid to the supplier now<input type="number" name="paid" step="any" min="0" value="{{ old('paid', 0) }}" style="width:160px"></label>
      <label style="display:grid;gap:3px;font-size:12px">Paid by<select name="payment_method_id" required style="width:170px">@foreach ($methods as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select></label>
      <label style="display:grid;gap:3px;font-size:12px">Supplier's invoice number<input name="supplier_invoice" maxlength="60" value="{{ old('supplier_invoice') }}" placeholder="Optional" style="width:170px"></label>
      <button class="gk-btn gk-btn-primary gk-btn-sm">Receive into stock</button>
      <span class="gk-help">Leave 0 to take the goods on credit. What you do not pay is added to what you owe {{ $doc->customer_name }}.@if (abs($doc->total - $doc->subtotal) > 0.005) The discount and tax of this LPO are counted too.@endif</span>
    </div>
  </form>
  @endif
  @if ($purchases->isNotEmpty())
  <div class="gk-card"><h2>Received into stock</h2>
    <table><thead><tr><th>Date</th><th>Purchase</th><th class="n">Total</th><th class="n">Paid on the day</th></tr></thead><tbody>
      @foreach ($purchases as $p)<tr><td>{{ \Carbon\Carbon::parse($p->date)->format('j M Y') }}</td><td>{{ $p->reference_no }}</td><td class="n">{{ number_format($p->grand_total) }}</td><td class="n">{{ number_format($p->paid) }}</td></tr>@endforeach
    </tbody></table></div>
  @endif

  @if (($doc->kind === 'invoice' && $doc->status !== 'cancelled') || ($lpo && $purchases->isNotEmpty()))
  <div class="gk-card">
    <h2>{{ $lpo ? 'Pay the supplier' : 'Payments' }}</h2>
    <p style="margin:0 0 10px">{{ $lpo ? 'Goods received' : 'Invoice' }} <b>{{ number_format($lpo ? $doc->got : $doc->total) }}</b> &middot; Paid <b>{{ number_format($doc->paid) }}</b> &middot; Still owed <b style="color:{{ $balance > 0.005 ? '#b42318' : '#166534' }}">{{ $cur }} {{ number_format($balance) }}</b></p>
    @if ($doc->paid - $doc->paid_here > 0.005)<p class="gk-help" style="margin:0 0 10px">{{ number_format($doc->paid - $doc->paid_here) }} of this came from {{ $lpo ? 'other payments to this supplier' : 'other payments by this customer' }}. Those clear the oldest debt first.</p>@endif
    @if ($payments->isNotEmpty())
    <table><thead><tr><th>Date</th><th>Paid by</th><th>Note</th><th class="n">Amount</th><th></th></tr></thead><tbody>
      @foreach ($payments as $p)<tr><td>{{ \Carbon\Carbon::parse($p->pay_date)->format('j M Y') }}</td><td>{{ $p->method }}</td><td>{{ $p->note }}</td><td class="n">{{ number_format($p->amount) }}</td>
        <td class="n"><div class="gkd-acts" style="justify-content:flex-end">@unless ($lpo)<a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" href="{{ route('receipts.payments.pdf', $p->id) }}">Receipt</a>@endunless
          @if (auth()->user()->isAdmin())<form method="post" action="{{ route('docs.unpay', [$doc->id, $p->id]) }}" onsubmit="return confirm('Remove this payment?')">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">Remove</button></form>@endif</div></td></tr>@endforeach
    </tbody></table>
    @endif
    @if ($balance > 0.005 && $mayPay)
    <form method="post" action="{{ route('docs.pay', $doc->id) }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-top:12px">@csrf
      <label style="display:grid;gap:3px;font-size:12px">Amount<input type="number" name="amount" step="any" min="0" value="{{ $balance }}" required style="width:150px"></label>
      <label style="display:grid;gap:3px;font-size:12px">Date<input type="date" name="pay_date" value="{{ now()->toDateString() }}" required style="width:160px"></label>
      <label style="display:grid;gap:3px;font-size:12px">Paid by<select name="payment_method_id" required style="width:170px">@foreach ($methods as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select></label>
      <label style="display:grid;gap:3px;font-size:12px">Note<input name="note" maxlength="190" style="width:200px" placeholder="Receipt or transaction id"></label>
      <button class="gk-btn gk-btn-primary gk-btn-sm">Record payment</button>
    </form>
    @endif
  </div>
  @endif

  <div class="gk-card">
    <h2>Email the PDF</h2>
    <form method="post" action="{{ route('docs.email', $doc->id) }}" style="display:grid;grid-template-columns:1fr 2fr auto;gap:10px;align-items:end">@csrf
      <div class="gk-field" style="margin:0"><label>To</label><input type="email" name="to" value="{{ old('to', $emailTo) }}" required placeholder="{{ $doc->kind === 'lpo' ? 'supplier' : 'customer' }}@email.com"></div>
      <div class="gk-field" style="margin:0"><label>Message (optional)</label><input name="message" value="{{ old('message') }}" placeholder="Hello {{ $doc->customer_name }}, please find attached {{ $long }} {{ $doc->number }}."></div>
      <button class="gk-btn gk-btn-primary gk-btn-sm">Send email with PDF</button>
    </form>
    @if ($doc->sent_at)<p class="gk-help" style="margin:8px 0 0">Last emailed {{ \Carbon\Carbon::parse($doc->sent_at)->format('j M Y H:i') }}.</p>@endif
  </div>

  @include('restaurant.documents._paper')

  @if ($may('delete') && ($changeable || ($doc->kind === 'invoice' && auth()->user()->isAdmin())))
  <form id="delete" method="post" action="{{ route('docs.destroy', $doc->id) }}" onsubmit="return confirm('Delete {{ $doc->number }}?{{ $doc->kind === 'invoice' ? ' It comes off your sales and '.'what the customer owes'.($doc->takes_stock ? ', its items go back into stock' : '').($doc->paid_here > 0 ? ', and its payments of '.number_format($doc->paid_here).' are removed' : '').'.' : '' }}')">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm" style="color:#b42318">Delete {{ strtolower($label) }}</button></form>
  @endif
</div>
@endsection
