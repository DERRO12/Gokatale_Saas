{{-- Shared look and the page links of the hotel pages. --}}
@include('restaurant.documents._style')
<style>
.gkh{max-width:1240px}
.gkh .gk-card{margin:0}
.gkh-nav{display:flex;gap:6px;flex-wrap:wrap}
.gkh-nav a{padding:7px 13px;border-radius:999px;border:1px solid #d7e4dc;background:#fff;color:#24332b;text-decoration:none;font-size:14px;font-weight:600}
.gkh-nav a.on{background:#0b7a4b;border-color:#0b7a4b;color:#fff}
.gkh-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
.gkh-stats div{background:#fff;border:1px solid #e3ebe6;border-radius:14px;padding:12px 14px}.gkh-stats b{display:block;font-size:22px}.gkh-stats span{font-size:13px;color:#567}
.gkh-rooms{display:grid;grid-template-columns:repeat(auto-fill,minmax(172px,1fr));gap:10px}
.gkh-room{border:1px solid #dbe7e0;border-left:6px solid #22a06b;border-radius:14px;background:#fff;padding:11px 12px;display:flex;flex-direction:column;gap:3px;min-height:112px;font-size:13px}
.gkh-room b{font-size:19px}.gkh-room a{color:inherit;text-decoration:none}.gkh-room .who{font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.gkh-room.in{border-left-color:#2563eb;background:#f3f7ff}.gkh-room.due{border-left-color:#d97706;background:#fffaf0}.gkh-room.dirty{border-left-color:#a16207;background:#fdfaf0}.gkh-room.repair{border-left-color:#94a3b8;background:#f4f6f8;color:#64748b}
.gkh-room form{margin-top:auto}.gkh-room .go{margin-top:auto;font-weight:700;color:#0b7a4b}
.gkh-link{background:none;border:0;padding:0;color:#0b7a4b;font-weight:700;cursor:pointer;font-size:13px;text-align:left;font-family:inherit}
.gkh-key{display:flex;gap:14px;flex-wrap:wrap;font-size:13px;color:#456}.gkh-key i{display:inline-block;width:12px;height:12px;border-radius:4px;margin-right:5px;vertical-align:-1px}
.gkh-two{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(280px,1fr);gap:16px;align-items:start}
.gkh-f{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px}.gkh-f label,.gkh-lab{display:block;font-size:13px;font-weight:600;margin-bottom:4px}
.gkh input:not([type=checkbox]):not([type=hidden]),.gkh select{box-sizing:border-box;height:42px;padding:8px 12px;border:1px solid #d7e4dc;border-radius:10px;font:inherit;font-size:15px;background:#fff;width:100%}.gkh input[type=checkbox]{width:18px;height:18px}
.gkd-b.booked{background:#e0f2fe;color:#075985}.gkd-b.in{background:#dbeafe;color:#1e40af}.gkd-b.out{background:#dcfce7;color:#166534}.gkd-b.request{background:#fef3c7;color:#92400e}.gkd-b.no_show{background:#fee2e2;color:#991b1b}
@media(max-width:900px){.gkh-two{grid-template-columns:minmax(0,1fr)}}
</style>
@php $gkhOn = request()->route()->getName(); @endphp
<nav class="gkh-nav">
  @foreach (['hotel.desk' => 'Front desk', 'hotel.calendar' => 'Room calendar', 'hotel.bookings' => 'Bookings and guests', 'hotel.rooms' => 'Rooms and prices', 'hotel.report' => 'Hotel report'] as $n => $l)<a href="{{ route($n) }}" @class(['on' => $n === $gkhOn])>{{ $l }}</a>@endforeach
</nav>
