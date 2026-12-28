@extends('layouts.backoffice', ['title' => 'Bookings and guests'])
@section('content')
<div class="gkd gkh">
  @include('restaurant.hotel._top')
  <div class="gkd-row"><h1 style="margin:0">Bookings and guests</h1>
    <div class="gkd-acts"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}">Download guest list (Excel)</a>@if ($can['add'])<a class="gk-btn gk-btn-primary gk-btn-sm" href="{{ route('hotel.create') }}">New booking</a>@endif</div></div>
  <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;max-width:620px"><input name="q" value="{{ $q }}" placeholder="Name, phone, booking or room number" style="flex:1;min-width:200px">
    <select name="status" style="width:auto" aria-label="Status"><option value="">All</option>@foreach (\App\Services\Hotel::STATUS as $k => $l)<option value="{{ $k }}" @selected($k === $status)>{{ $l }}</option>@endforeach</select><button class="gk-btn gk-btn-ghost gk-btn-sm">Search</button></form>
  <div class="gk-card" style="padding:0;overflow:auto"><table>
    <thead><tr><th>Booking</th><th>Guest</th><th>Rooms</th><th>Dates</th><th class="n">Total</th><th class="n">Balance</th><th>Status</th></tr></thead>
    <tbody>
    @forelse ($rows as $b)
      <tr><td><a href="{{ route('hotel.show', $b->id) }}"><b>{{ $b->ref }}</b></a></td><td>{{ $b->guest_name }}<br><span class="gk-help">{{ $b->guest_phone }}</span></td><td>{{ $b->rooms }}</td>
        <td>{{ \Carbon\Carbon::parse($b->arrival)->format('j M') }} to {{ \Carbon\Carbon::parse($b->departure)->format('j M Y') }}</td><td class="n">{{ number_format($bills[$b->id]['total']) }}</td><td class="n">{{ number_format($bills[$b->id]['balance']) }}</td>
        <td><span class="gkd-b {{ $b->status }}">{{ \App\Services\Hotel::STATUS[$b->status] }}</span></td></tr>
    @empty<tr><td colspan="7" class="gk-help" style="padding:28px;text-align:center">No bookings here yet.</td></tr>
    @endforelse
    </tbody></table></div>
  {{ $rows->links('pagination::simple-default') }}
</div>
@endsection
