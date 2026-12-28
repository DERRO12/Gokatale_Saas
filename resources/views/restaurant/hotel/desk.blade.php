@extends('layouts.backoffice', ['title' => 'Front desk'])
@php
  $S = \App\Services\Hotel::class;
  $in = collect($now)->where('status', 'in');
  $ready = $rooms->filter(fn ($r) => ! isset($now[$r->id]) && $r->state === 'ready');
  $day = fn ($d) => \Carbon\Carbon::parse($d)->format('D j M');
@endphp
@section('content')
<div class="gkd gkh">
  @include('restaurant.hotel._top')
  <div class="gkd-row"><h1 style="margin:0">Front desk</h1>
    @if ($can['add'])<a class="gk-btn gk-btn-primary" href="{{ route('hotel.create') }}">New booking or walk-in guest</a>@endif</div>
  <div class="gkh-stats">
    <div><b>{{ $ready->count() }}</b><span>rooms ready now</span></div>
    <div><b>{{ $in->count() }} of {{ $rooms->count() }}</b><span>rooms with guests</span></div>
    <div><b>{{ $arrivals->count() }}</b><span>to arrive today</span></div>
    <div><b>{{ $departures->count() }}</b><span>to leave today</span></div>
    <div><b>{{ $cur }} {{ number_format($taken) }}</b><span>taken for rooms today</span></div>
  </div>

  @if ($requests->isNotEmpty())
  <div class="gk-card" style="border:2px solid #f5b940"><h2>New room requests ({{ $requests->count() }})</h2>
    <p class="gk-help" style="margin:0 0 8px">Guests asked for these on your page. A room is only held after you confirm.</p>
    @include('restaurant.hotel._list', ['list' => $requests, 'action' => 'confirm', 'do' => 'Confirm'])</div>
  @endif

  <div class="gk-card"><div class="gkd-row" style="margin-bottom:12px"><h2 style="margin:0">Rooms today</h2>
    <div class="gkh-key"><span><i style="background:#22a06b"></i>Free</span><span><i style="background:#2563eb"></i>Guest inside</span><span><i style="background:#d97706"></i>Booked for today</span><span><i style="background:#a16207"></i>Needs cleaning</span><span><i style="background:#94a3b8"></i>Out of order</span></div></div>
    <div class="gkh-rooms">
    @foreach ($rooms as $r)
      @php $b = $now[$r->id] ?? null; @endphp
      <div class="gkh-room {{ $b ? ($b->status === 'in' ? 'in' : 'due') : ($r->state === 'ready' ? '' : $r->state) }}">
        <div style="display:flex;justify-content:space-between;align-items:baseline"><b>{{ $r->number }}</b><span>{{ $r->type }}</span></div>
        @if ($b)
          <a class="who" href="{{ route('hotel.show', $b->id) }}">{{ $b->guest_name }}</a>
          <span>{{ $b->status === 'in' ? ($b->departure < $today ? 'Should have left '.$day($b->departure) : ($b->departure === $today ? 'Leaves today' : 'Leaves '.$day($b->departure))) : 'Arrives today' }}</span>
          <a class="go" href="{{ route('hotel.show', $b->id) }}">{{ $b->status === 'in' ? 'Open bill' : 'Open booking' }}</a>
        @else
          <span>{{ $cur }} {{ number_format($r->rate) }} a night</span>
          @if ($r->state === 'ready')
            @if ($can['add'])<a class="go" href="{{ route('hotel.create', ['room' => $r->id]) }}">Give to a guest</a>@endif
          @else
            <span>{{ $S::STATES[$r->state] }}</span>
            @if ($can['update'])<form method="post" action="{{ route('hotel.state', $r->id) }}">@csrf<input type="hidden" name="state" value="ready"><button class="gkh-link">{{ $r->state === 'dirty' ? 'Mark as clean' : 'Back in use' }}</button></form>@endif
          @endif
        @endif
      </div>
    @endforeach
    </div>
  </div>

  <div class="gkh-f" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr))">
    <div class="gk-card"><h2>Arriving today</h2>@include('restaurant.hotel._list', ['list' => $arrivals, 'action' => 'in', 'do' => 'Check in', 'none' => 'Nobody is booked to arrive today.'])</div>
    <div class="gk-card"><h2>Leaving today</h2>@include('restaurant.hotel._list', ['list' => $departures, 'action' => null, 'do' => 'Check out', 'none' => 'Nobody is due to leave today.'])</div>
    <div class="gk-card"><h2>Coming next</h2>@include('restaurant.hotel._list', ['list' => $next, 'action' => null, 'do' => 'Open', 'none' => 'No bookings after today yet.'])</div>
  </div>
</div>
@endsection
