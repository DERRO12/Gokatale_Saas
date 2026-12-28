@extends('layouts.backoffice', ['title' => 'Room calendar'])
@push('head')
<style>
.gkc{overflow:auto;border:1px solid #e3ebe6;border-radius:14px;background:#fff}
.gkc .g{display:grid;min-width:980px;grid-template-columns:120px repeat({{ $days * 2 }},minmax(28px,1fr))}
.gkc .h{font-size:12px;text-align:center;padding:8px 2px;border-bottom:1px solid #e3ebe6;border-left:1px solid #eef2f0;color:#567}.gkc .h.t{background:#e7f6ee;color:#0b5d3a;font-weight:700}.gkc .h.w{background:#fafbfa}
.gkc .r{padding:9px 10px;border-bottom:1px solid #eef2f0;font-size:13px;position:sticky;left:0;background:#fff;z-index:2}.gkc .r b{font-size:15px}
.gkc .c{border-left:1px solid #eef2f0;border-bottom:1px solid #eef2f0;min-height:46px;display:block;text-decoration:none}.gkc a.c:hover{background:#e7f6ee}.gkc .c.w{background:#fafbfa}
.gkc .b{z-index:1;margin:7px 2px;border-radius:9px;padding:6px 8px;font-size:12px;font-weight:700;color:#fff;background:#d97706;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;align-self:center}
.gkc .b.in{background:#2563eb}.gkc .b.out{background:#8aa396}
</style>
@endpush
@section('content')
<div class="gkd gkh">
  @include('restaurant.hotel._top')
  <div class="gkd-row"><h1 style="margin:0">Room calendar</h1>
    <div class="gkd-acts"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('hotel.calendar', ['from' => $from->subDays(7)->toDateString()]) }}">&larr; Earlier</a><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('hotel.calendar') }}">Today</a><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('hotel.calendar', ['from' => $from->addDays(7)->toDateString()]) }}">Later &rarr;</a>
      <form method="get"><input type="date" name="from" value="{{ $from->toDateString() }}" onchange="this.form.submit()" aria-label="Start from"></form></div></div>
  <div class="gkh-key"><span><i style="background:#d97706"></i>Booked</span><span><i style="background:#2563eb"></i>Guest inside</span><span><i style="background:#8aa396"></i>Checked out</span>@if ($can['add'])<span>Click an empty day to book it.</span>@endif</div>
  <div class="gkc"><div class="g">
    <div class="r" style="grid-row:1;grid-column:1"><b>{{ $from->format('M Y') }}</b></div>
    @for ($i = 0; $i < $days; $i++)@php $d = $from->addDays($i); @endphp<div class="h {{ $d->isToday() ? 't' : ($d->isWeekend() ? 'w' : '') }}" style="grid-row:1;grid-column:{{ 2 + $i * 2 }}/span 2">{{ $d->format('D') }}<br><b>{{ $d->format('j') }}</b></div>@endfor
    @foreach ($rooms->values() as $n => $r)
      <div class="r" style="grid-row:{{ $n + 2 }};grid-column:1"><b>{{ $r->number }}</b><br>{{ $r->type }}{{ $r->state === 'repair' ? ' (out of order)' : '' }}</div>
      @for ($i = 0; $i < $days; $i++)@php $d = $from->addDays($i); $ok = $can['add'] && $d->toDateString() >= $today && $r->state !== 'repair'; @endphp
        <{{ $ok ? 'a' : 'span' }} class="c {{ $d->isWeekend() ? 'w' : '' }}" style="grid-row:{{ $n + 2 }};grid-column:{{ 2 + $i * 2 }}/span 2" @if ($ok) href="{{ route('hotel.create', ['room' => $r->id, 'arrival' => $d->toDateString()]) }}" title="Book room {{ $r->number }} on {{ $d->format('j M') }}" @endif></{{ $ok ? 'a' : 'span' }}>
      @endfor
      @foreach ($bars[$r->id] ?? [] as $b)
        {{-- A stay starts and ends in the middle of a day, so one guest leaving and the next arriving share the day. --}}
        @php
          $a = $b->arrival < $from->toDateString() ? 0 : \App\Services\Hotel::nights($from, $b->arrival) * 2 + 1;
          $z = min($days * 2, \App\Services\Hotel::nights($from, $b->departure) * 2 + 1);
        @endphp
        <a class="b {{ $b->status }}" style="grid-row:{{ $n + 2 }};grid-column:{{ 2 + $a }}/{{ 2 + max($z, $a + 1) }}" href="{{ route('hotel.show', $b->id) }}" title="{{ $b->guest_name }}, {{ $b->ref }}, {{ $b->arrival }} to {{ $b->departure }}">{{ $b->guest_name }}</a>
      @endforeach
    @endforeach
  </div></div>
</div>
@endsection
