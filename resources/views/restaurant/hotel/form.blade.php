@extends('layouts.backoffice', ['title' => $b ? 'Change booking' : 'New booking'])
@php
  $v = fn ($k, $d = '') => old($k, $b->$k ?? $d);
  $picked = old('room') ? array_map('intval', (array) old('room')) : array_keys($rates);
@endphp
@section('content')
<div class="gkd gkh">
  @include('restaurant.hotel._top')
  <h1 style="margin:0">{{ $b ? 'Change booking '.$b->ref : 'New booking' }}</h1>
  <form class="gk-card" method="get" id="dates">
    <h2>1. Dates</h2>
    <div class="gkh-f" style="align-items:end"><div><label for="arrival">Arrival</label><input type="date" id="arrival" name="arrival" value="{{ $arrival }}" @if (! $b) min="{{ $today }}" @endif required></div>
      <div><label for="departure">Departure</label><input type="date" id="departure" name="departure" value="{{ $departure }}" required></div>
      <div><b id="nights">{{ $nights }} {{ $nights === 1 ? 'night' : 'nights' }}</b></div></div>
    @if (request('room'))<input type="hidden" name="room" value="{{ (int) request('room') }}">@endif
    <noscript><button class="gk-btn gk-btn-ghost gk-btn-sm">Show free rooms</button></noscript>
  </form>
  <form method="post" action="{{ $b ? route('hotel.update', $b->id) : route('hotel.store') }}" class="gkd" style="max-width:none" id="bk">@csrf
    <input type="hidden" name="arrival" value="{{ $arrival }}"><input type="hidden" name="departure" value="{{ $departure }}">
    <div class="gk-card"><h2>2. Rooms free for these nights</h2>
      @if ($lost->isNotEmpty())<div class="gk-alert gk-alert-error">Room {{ $lost->pluck('number')->implode(', ') }} is not free for these dates. Pick another room.</div>@endif
      @if ($free->isEmpty())<p style="margin:0">All rooms are taken for these nights. Try other dates.</p>
      @else
      <div style="overflow:auto"><table><thead><tr><th></th><th>Room</th><th>Type</th><th>Sleeps</th><th class="n">Price a night ({{ $cur }})</th></tr></thead><tbody>
        @foreach ($free as $r)
        <tr><td><input type="checkbox" name="room[]" value="{{ $r->id }}" id="r{{ $r->id }}" @checked(in_array((int) $r->id, $picked, true))></td><td><label for="r{{ $r->id }}"><b>{{ $r->number }}</b>{{ $r->state === 'dirty' ? ' (needs cleaning)' : '' }}</label></td><td>{{ $r->type }}</td><td>{{ $r->sleeps }}</td>
          <td class="n"><input type="number" name="rate[{{ $r->id }}]" value="{{ old('rate.'.$r->id, 0 + ($rates[$r->id] ?? $r->rate)) }}" min="0" step="any" style="width:130px;text-align:right" aria-label="Price of room {{ $r->number }}"></td></tr>
        @endforeach
      </tbody></table></div>
      <p style="margin:12px 0 0;text-align:right">Total for the rooms: <b id="sum"></b></p>
      @endif
    </div>
    <div class="gk-card"><h2>3. Guest</h2>
      <div class="gkh-f">
        <div><label for="guest_name">Name</label><input id="guest_name" name="guest_name" value="{{ $v('guest_name') }}" required maxlength="80"></div>
        <div><label for="guest_phone">Phone (WhatsApp)</label><input id="guest_phone" name="guest_phone" type="tel" value="{{ $v('guest_phone') }}" maxlength="30"></div>
        <div><label for="adults">Adults</label><input id="adults" name="adults" type="number" min="1" value="{{ $v('adults', 1) }}" required></div>
        <div><label for="children">Children</label><input id="children" name="children" type="number" min="0" value="{{ $v('children', 0) }}"></div>
        <div><label for="id_number">ID or passport number</label><input id="id_number" name="id_number" value="{{ $v('id_number') }}" maxlength="60"></div>
        <div><label for="nationality">Nationality</label><input id="nationality" name="nationality" value="{{ $v('nationality') }}" maxlength="60"></div>
        <div><label for="guest_email">Email</label><input id="guest_email" name="guest_email" type="email" value="{{ $v('guest_email') }}" maxlength="120"></div>
        <div><label for="address">Coming from</label><input id="address" name="address" value="{{ $v('address') }}" maxlength="190"></div>
        <div><label for="car">Car number</label><input id="car" name="car" value="{{ $v('car') }}" maxlength="30"></div>
      </div>
      <div style="margin-top:12px"><label class="gkh-lab" for="notes">Notes</label><textarea id="notes" name="notes" rows="2" maxlength="500" placeholder="For example: arrives late, extra bed">{{ $v('notes') }}</textarea></div>
    </div>
    @if (! $b)
    <div class="gk-card"><h2>4. Deposit (if they paid)</h2>
      <div class="gkh-f"><div><label for="deposit">Amount paid now ({{ $cur }})</label><input id="deposit" name="deposit" type="number" min="0" step="any" value="{{ old('deposit') }}"></div>
        <div><label for="payment_method_id">Paid by</label><select id="payment_method_id" name="payment_method_id">@foreach ($methods as $m)<option value="{{ $m->id }}" @selected((int) old('payment_method_id') === (int) $m->id)>{{ $m->name }}</option>@endforeach</select></div></div>
    </div>
    @endif
    <div class="gkd-acts"><button class="gk-btn gk-btn-primary">{{ $b && $b->status === 'request' ? 'Save and confirm' : 'Save booking' }}</button>
      @if (! $b && $arrival === $today && $can['update'])<button class="gk-btn gk-btn-ghost" name="check_in" value="1">Save and check in now</button>@endif
      <a class="gk-btn gk-btn-ghost" href="{{ $b ? route('hotel.show', $b->id) : route('hotel.desk') }}">Back</a></div>
  </form>
</div>
@push('scripts')
<script>
(function () {
  var a = document.getElementById('arrival'), d = document.getElementById('departure'), f = document.getElementById('dates'), bk = document.getElementById('bk'), KEEP = 'gkBooking';
  // What was typed about the guest survives a change of dates, which loads the free rooms again.
  try { var k = JSON.parse(sessionStorage.getItem(KEEP) || 'null'); sessionStorage.removeItem(KEEP); if (k) Object.keys(k).forEach(function (n) { var e = bk.elements[n]; if (e && e.type !== 'hidden') e.value = k[n]; }); } catch (e) {}
  function go() {
    if (!a.value) return;
    if (!d.value || d.value <= a.value) { var n = new Date(a.value + 'T12:00:00'); n.setDate(n.getDate() + 1); d.value = n.toISOString().slice(0, 10); }
    var keep = {}; ['guest_name', 'guest_phone', 'adults', 'children', 'id_number', 'nationality', 'guest_email', 'address', 'car', 'notes', 'deposit', 'payment_method_id'].forEach(function (n) { if (bk.elements[n]) keep[n] = bk.elements[n].value; });
    sessionStorage.setItem(KEEP, JSON.stringify(keep)); f.submit();
  }
  a.onchange = go; d.onchange = go;
  function sum() {
    var t = 0; bk.querySelectorAll('input[name="room[]"]:checked').forEach(function (c) { t += Number(bk.elements['rate[' + c.value + ']'].value || 0); });
    var s = document.getElementById('sum'); if (s) s.textContent = @json($cur) + ' ' + (t * {{ $nights }}).toLocaleString('en-US');
  }
  bk.addEventListener('input', sum); sum();
})();
</script>
@endpush
@endsection
