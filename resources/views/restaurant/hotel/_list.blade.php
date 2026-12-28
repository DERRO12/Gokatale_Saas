{{-- A short list of bookings on the front desk. $action posts at once; without it the button opens the booking. --}}
@if ($list->isEmpty())<p class="gk-help" style="margin:0">{{ $none ?? '' }}</p>@else
<div style="overflow:auto"><table><tbody>
@foreach ($list as $b)
  <tr><td><a href="{{ route('hotel.show', $b->id) }}"><b>{{ $b->guest_name }}</b></a><br><span class="gk-help">{{ $b->ref }}{{ $b->guest_phone ? ' · '.$b->guest_phone : '' }}</span></td>
    <td>{{ $b->rooms }}<br><span class="gk-help">{{ \Carbon\Carbon::parse($b->arrival)->format('j M') }} to {{ \Carbon\Carbon::parse($b->departure)->format('j M') }}</span></td>
    <td class="n">@if ($can['update'])@if ($action)<form method="post" action="{{ route('hotel.act', [$b->id, $action]) }}">@csrf<button class="gk-btn gk-btn-primary gk-btn-sm">{{ $do }}</button></form>@else<a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('hotel.show', $b->id) }}">{{ $do }}</a>@endif @endif</td></tr>
@endforeach
</tbody></table></div>
@endif
