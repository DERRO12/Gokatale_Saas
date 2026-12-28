@extends('layouts.backoffice', ['title' => 'Booking '.$b->ref])
@php
  $day = fn ($d) => \Carbon\Carbon::parse($d)->format('D j M Y');
  $m = fn ($x) => number_format((float) $x);
  $act = fn ($a) => route('hotel.act', [$b->id, $a]);
  $live = in_array($b->status, ['booked', 'in'], true);
@endphp
@section('content')
<div class="gkd gkh">
  @include('restaurant.hotel._top')
  <div class="gkd-row"><h1 style="margin:0">{{ $b->guest_name }} <span class="gkd-b {{ $b->status }}" style="vertical-align:middle">{{ \App\Services\Hotel::STATUS[$b->status] }}</span></h1>
    <div class="gkd-acts">
      @if ($can['update'])
        @if ($b->status === 'request')<form method="post" action="{{ $act('confirm') }}">@csrf<button class="gk-btn gk-btn-primary">Confirm booking</button></form>@endif
        @if ($b->status === 'booked')<form method="post" action="{{ $act('in') }}">@csrf<button class="gk-btn gk-btn-primary">Check in</button></form>@endif
        @if (in_array($b->status, ['request', 'booked', 'in'], true))<a class="gk-btn gk-btn-ghost" href="{{ route('hotel.edit', $b->id) }}">{{ $b->status === 'in' ? 'Change room or dates' : 'Change' }}</a>@endif
      @endif
      <a class="gk-btn gk-btn-ghost" target="_blank" href="{{ route('hotel.pdf', $b->id) }}">Print bill</a>
      @if ($wa['confirm'])
        @if ($b->status === 'request')<a class="gk-btn gk-btn-ghost" target="_blank" rel="noopener" href="{{ $wa['decline'] }}">Say sorry, we are full</a>
        @elseif ($b->status === 'booked')<a class="gk-btn gk-btn-ghost" target="_blank" rel="noopener" href="{{ $wa['confirm'] }}">Send confirmation on WhatsApp</a>
        @elseif (in_array($b->status, ['in', 'out'], true))<a class="gk-btn gk-btn-ghost" target="_blank" rel="noopener" href="{{ $wa['bill'] }}">Send bill on WhatsApp</a>@endif
      @endif
    </div></div>
  <div class="gkh-two">
    <div class="gkd">
      <div class="gk-card"><h2>Bill {{ $b->ref }}</h2>
        <div style="overflow:auto"><table><thead><tr><th>Item</th><th class="n">Qty</th><th class="n">Price</th><th class="n">Total</th></tr></thead><tbody>
          @if (! in_array($b->status, ['cancelled', 'no_show'], true))
          @foreach ($bill['rooms'] as $r)<tr><td>{{ $r->number ? 'Room '.$r->number.', '.$r->type : $r->type.' (no room given yet)' }}</td><td class="n">{{ $bill['nights'] }} {{ $bill['nights'] === 1 ? 'night' : 'nights' }}</td><td class="n">{{ $m($r->rate) }}</td><td class="n">{{ $m($r->rate * $bill['nights']) }}</td></tr>@endforeach
          @foreach ($bill['extras'] as $e)<tr><td>{{ $e->name }} <span class="gk-help">{{ \Carbon\Carbon::parse($e->on_date)->format('j M') }}</span>@if ($live && $can['delete'])<form method="post" action="{{ route('hotel.extra.delete', [$b->id, $e->id]) }}" style="display:inline">@csrf <button class="gkh-link" style="color:#b42318">Remove</button></form>@endif</td><td class="n">{{ 0 + $e->qty }}</td><td class="n">{{ $m($e->price) }}</td><td class="n">{{ $m($e->qty * $e->price) }}</td></tr>@endforeach
          @endif
          @foreach ($bill['sales'] as $s)<tr><td>Restaurant and bar, bill {{ $s->sale_no }} <span class="gk-help">{{ \Carbon\Carbon::parse($s->sale_date)->format('j M') }}</span></td><td class="n"></td><td class="n"></td><td class="n">{{ $m($s->due_amount) }}</td></tr>@endforeach
          @if ($bill['discount'])<tr><td>Discount</td><td></td><td></td><td class="n">-{{ $m($bill['discount']) }}</td></tr>@endif
          <tr><td><b>Total</b></td><td></td><td></td><td class="n"><b>{{ $cur }} {{ $m($bill['total']) }}</b></td></tr>
          @foreach ($bill['payments'] as $p)<tr><td>{{ $p->amount < 0 ? 'Given back' : 'Paid' }} {{ \Carbon\Carbon::parse($p->pay_date)->format('j M') }}{{ $p->method ? ', '.$p->method : '' }} @if ($p->note)<span class="gk-help">{{ $p->note }}</span>@endif</td><td></td><td></td><td class="n">{{ $p->amount < 0 ? '' : '-' }}{{ $m(abs($p->amount)) }}</td></tr>@endforeach
          <tr><td><b>{{ $bill['balance'] < 0 ? 'To give back' : 'Still to pay' }}</b></td><td></td><td></td><td class="n"><b style="font-size:18px">{{ $cur }} {{ $m(abs($bill['balance'])) }}</b></td></tr>
        </tbody></table></div>
        @if ($b->status === 'in')<p class="gk-help" style="margin:12px 0 0"><b>Food and drinks:</b> on the POS, pick {{ $b->guest_name }} (the room number is beside the name) as the customer, and press "Put on room" instead of taking payment. The bill then shows here.</p>@endif
      </div>
      @if ($live && $can['update'])
      <form class="gk-card" method="post" action="{{ route('hotel.extra', $b->id) }}">@csrf<h2>Add to the bill</h2>
        <div class="gkh-f" style="align-items:end"><div><label for="xn">What</label><input id="xn" name="name" list="xl" required maxlength="120" placeholder="Laundry, extra bed, airport pickup"><datalist id="xl"><option>Laundry</option><option>Extra bed</option><option>Airport pickup</option><option>Conference room</option><option>Late check-out</option><option>Damage</option></datalist></div>
          <div><label for="xq">How many</label><input id="xq" name="qty" type="number" min="0.01" step="any" value="1" required></div><div><label for="xp">Price each ({{ $cur }})</label><input id="xp" name="price" type="number" min="0" step="any" required></div><div><button class="gk-btn gk-btn-ghost">Add</button></div></div></form>
      @endif
    </div>
    <div class="gkd">
      @if ($can['update'] && in_array($b->status, ['booked', 'in', 'out'], true) && $bill['balance'] > 0)
      <form class="gk-card" method="post" action="{{ route('hotel.pay', $b->id) }}">@csrf<h2>Take payment</h2>
        <div style="display:grid;gap:10px"><div><label class="gkh-lab" for="pa">Amount ({{ $cur }})</label><input id="pa" name="amount" type="number" min="1" step="any" max="{{ $bill['balance'] }}" value="{{ $bill['balance'] }}" required></div>
          <div><label class="gkh-lab" for="pm">Paid by</label><select id="pm" name="payment_method_id">@foreach ($methods as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select></div>
          <div><label class="gkh-lab" for="pd">Date</label><input id="pd" name="pay_date" type="date" value="{{ $today }}" max="{{ $today }}" required></div>
          <div><label class="gkh-lab" for="pn">Note</label><input id="pn" name="note" maxlength="150" placeholder="Mobile money number or receipt"></div>
          <button class="gk-btn gk-btn-primary">Record payment</button></div></form>
      @endif
      @if ($can['update'] && $b->status === 'in')
      <form class="gk-card" method="post" action="{{ $act('out') }}">@csrf<h2>Check out</h2>
        <div style="display:grid;gap:10px"><div><label class="gkh-lab" for="on">Nights to charge</label><input id="on" name="nights" type="number" min="1" value="{{ $stayed }}" required>
          <p class="gk-help" style="margin:4px 0 0">Stayed {{ $stayed }} so far, booked {{ $bill['nights'] }}.@if ($stayed !== $bill['nights']) The bill changes to the number you leave here.@endif</p></div>
          <label style="display:flex;gap:8px;align-items:center;font-size:14px"><input type="checkbox" name="owing" value="1"> The guest will pay what is left later</label>
          @if ($open)<div class="gk-alert gk-alert-error" style="margin:0">{{ $open }} {{ $open === 1 ? 'order is' : 'orders are' }} still open on the POS and not on this bill.</div>
          <label style="display:flex;gap:8px;align-items:center;font-size:14px"><input type="checkbox" name="leave_orders" value="1"> Check out without {{ $open === 1 ? 'it' : 'them' }}</label>@endif
          <button class="gk-btn gk-btn-primary">Check out</button></div></form>
      @endif
      <div class="gk-card"><h2>Stay</h2>
        <dl class="gk-dl"><dt>Rooms</dt><dd>{{ $bill['rooms']->map(fn ($r) => $r->number ?: $r->type)->implode(', ') }}</dd><dt>Arrival</dt><dd>{{ $day($b->arrival) }}</dd><dt>Departure</dt><dd>{{ $day($b->departure) }}</dd><dt>Guests</dt><dd>{{ $b->adults }} {{ $b->adults == 1 ? 'adult' : 'adults' }}{{ $b->children ? ', '.$b->children.' children' : '' }}</dd>
          @foreach (['guest_phone' => 'Phone', 'guest_email' => 'Email', 'id_number' => 'ID or passport', 'nationality' => 'Nationality', 'address' => 'Coming from', 'car' => 'Car', 'notes' => 'Notes'] as $k => $l)@if ($b->$k)<dt>{{ $l }}</dt><dd>{{ $b->$k }}</dd>@endif @endforeach
          <dt>Booked</dt><dd>{{ $b->source === 'online' ? 'On your page' : 'At the desk' }}, {{ \Carbon\Carbon::parse($b->created_at)->format('j M, H:i') }}</dd></dl></div>
      @if ($can['update'])
      <details class="gk-card"><summary style="cursor:pointer;font-weight:700">Discount, refund and cancelling</summary><div style="display:grid;gap:14px;margin-top:12px">
        @if ($live)<form method="post" action="{{ route('hotel.discount', $b->id) }}">@csrf<label class="gkh-lab" for="di">Discount on rooms and extras ({{ $cur }})</label><div style="display:flex;gap:8px"><input id="di" name="discount" type="number" min="0" step="any" value="{{ 0 + $b->discount }}"><button class="gk-btn gk-btn-ghost gk-btn-sm">Save</button></div></form>@endif
        @if ($can['delete'] && $bill['room_paid'] > 0)<form method="post" action="{{ route('hotel.refund', $b->id) }}">@csrf<label class="gkh-lab" for="ra">Give money back ({{ $cur }})</label><input type="hidden" name="pay_date" value="{{ $today }}"><div style="display:flex;gap:8px"><input id="ra" name="amount" type="number" min="1" step="any" max="{{ $bill['room_paid'] }}" required><select name="payment_method_id" aria-label="Given back by">@foreach ($methods as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select><button class="gk-btn gk-btn-ghost gk-btn-sm">Save</button></div></form>@endif
        <div class="gkd-acts">
          @if (in_array($b->status, ['request', 'booked'], true))<form method="post" action="{{ $act('cancelled') }}" onsubmit="return confirm('Cancel this booking?')">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">{{ $b->status === 'request' ? 'Decline request' : 'Cancel booking' }}</button></form>@endif
          @if ($b->status === 'booked' && $b->arrival <= $today)<form method="post" action="{{ $act('no_show') }}">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">Guest did not come</button></form>@endif
          @if ($can['delete'] && in_array($b->status, ['in', 'out', 'cancelled', 'no_show'], true))<form method="post" action="{{ $act('undo') }}">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">{{ ['in' => 'Take back check-in', 'out' => 'Take back check-out'][$b->status] ?? 'Bring booking back' }}</button></form>@endif
        </div></div></details>
      @endif
    </div>
  </div>
</div>
@endsection
