@extends('layouts.backoffice', ['title' => 'Rooms and prices'])
@section('content')
<div class="gkd gkh">
  @include('restaurant.hotel._top')
  <h1 style="margin:0">Rooms and prices</h1>
  @php $edit = $can['delete']; @endphp
  <div class="gk-card"><h2>1. Room types</h2>
    <p class="gk-help" style="margin:0 0 10px">For example Single, Double, Twin or Suite. The price is for one night, with taxes in it.</p>
    @foreach ($types as $x)
    <details style="border-top:1px solid #eef2f0;padding:10px 0"><summary style="cursor:pointer"><b>{{ $x->name }}</b>, {{ $cur }} {{ number_format($x->price) }} a night, sleeps {{ $x->sleeps }} <span class="gk-help">({{ $rooms->where('type_id', $x->id)->count() }} rooms)</span></summary>
      @if ($edit)<div style="margin-top:10px">@include('restaurant.hotel._type', ['x' => $x])
        <form method="post" action="{{ route('hotel.types.delete', $x->id) }}" onsubmit="return confirm('Delete this room type?')" style="margin-top:8px">@csrf<button class="gkh-link" style="color:#b42318">Delete this type</button></form></div>@endif
    </details>
    @endforeach
    @if ($edit)<details @if ($types->isEmpty()) open @endif style="border-top:1px solid #eef2f0;padding-top:12px"><summary style="cursor:pointer;font-weight:700;color:#0b7a4b">Add a room type</summary><div style="margin-top:10px">@include('restaurant.hotel._type', ['x' => null])</div></details>@endif
  </div>
  @if ($types->isNotEmpty())
  <div class="gk-card"><h2>2. Room numbers</h2>
    @if ($edit)<form method="post" action="{{ route('hotel.rooms.add') }}" class="gkh-f" style="align-items:end">@csrf
      <div><label for="nu">Room numbers</label><input id="nu" name="numbers" value="{{ old('numbers') }}" placeholder="101-110 or 101, 102, VIP 1" required></div>
      <div><label for="nt">Type</label><select id="nt" name="type_id">@foreach ($types as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select></div>
      <div><label for="nf">Floor or block (optional)</label><input id="nf" name="floor" maxlength="30"></div><div><button class="gk-btn gk-btn-primary">Add rooms</button></div></form>@endif
    @if ($rooms->isNotEmpty())
    <div style="overflow:auto;margin-top:14px"><table><thead><tr><th>Room</th><th>Type</th><th>Floor</th><th>Own price ({{ $cur }})</th><th>State</th><th></th></tr></thead><tbody>
      @foreach ($rooms as $r)
      @if ($edit)
      <tr><td><form id="f{{ $r->id }}" method="post" action="{{ route('hotel.rooms.update', $r->id) }}">@csrf</form><input form="f{{ $r->id }}" name="number" value="{{ $r->number }}" required maxlength="20" style="min-width:80px" aria-label="Number"></td>
        <td><select form="f{{ $r->id }}" name="type_id" aria-label="Type" style="min-width:110px">@foreach ($types as $x)<option value="{{ $x->id }}" @selected($x->id === $r->type_id)>{{ $x->name }}</option>@endforeach</select></td><td><input form="f{{ $r->id }}" name="floor" value="{{ $r->floor }}" maxlength="30" aria-label="Floor" style="min-width:80px"></td>
        <td><input form="f{{ $r->id }}" name="price" type="number" min="0" step="any" value="{{ $r->price !== null ? 0 + $r->price : '' }}" placeholder="{{ number_format($r->rate) }}" aria-label="Own price" style="min-width:110px"></td>
        <td><select form="f{{ $r->id }}" name="state" aria-label="State" style="min-width:120px">@foreach (\App\Services\Hotel::STATES as $k => $l)<option value="{{ $k }}" @selected($k === $r->state)>{{ $l }}</option>@endforeach</select></td>
        <td class="n"><button form="f{{ $r->id }}" class="gk-btn gk-btn-ghost gk-btn-sm">Save</button> <form method="post" action="{{ route('hotel.rooms.delete', $r->id) }}" style="display:inline" onsubmit="return confirm('Delete this room?')">@csrf<button class="gkh-link" style="color:#b42318">Delete</button></form></td></tr>
      @else<tr><td><b>{{ $r->number }}</b></td><td>{{ $r->type }}</td><td>{{ $r->floor }}</td><td>{{ number_format($r->rate) }}</td><td>{{ \App\Services\Hotel::STATES[$r->state] }}</td><td></td></tr>@endif
      @endforeach
    </tbody></table></div>
    <p class="gk-help" style="margin:8px 0 0">Leave "Own price" empty to use the price of the room type.</p>
    @endif
  </div>
  @endif
  @if ($rooms->isNotEmpty() && $edit)
  <form class="gk-card" method="post" action="{{ route('hotel.settings') }}">@csrf<h2>3. Online booking and house rules</h2>
    <label style="display:flex;gap:8px;align-items:center;margin-bottom:12px"><input type="checkbox" name="online" value="1" @checked($company->gk_hotel_online)> <b>Let guests ask for a room online</b></label>
    @if ($company->gk_hotel_online)<p style="margin:0 0 12px">Your page: <a href="{{ $link }}" target="_blank">{{ $link }}</a>. Share it on WhatsApp, Facebook and Google Maps.</p>
    @else<p class="gk-help" style="margin:0 0 12px">You get a page with your free rooms and prices. You confirm each request before the room is held.</p>@endif
    <div class="gkh-f"><div><label for="ti">Check-in from</label><input id="ti" name="in" type="time" value="{{ $company->gk_hotel_in }}" required></div><div><label for="to">Check-out by</label><input id="to" name="out" type="time" value="{{ $company->gk_hotel_out }}" required></div></div>
    <div style="margin:12px 0"><label class="gkh-lab" for="no">Message to guests</label><textarea id="no" name="note" rows="2" maxlength="500" placeholder="For example: pay a 30% deposit on mobile money to keep the room. Breakfast is included.">{{ $company->gk_hotel_note }}</textarea></div>
    <button class="gk-btn gk-btn-primary">Save</button></form>
  @endif
</div>
@endsection
