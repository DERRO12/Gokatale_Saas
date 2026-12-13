@extends('layouts.backoffice', ['title' => $title])
@section('content')
<div class="gkac">
  @include('restaurant.accounts._top')
  <div class="gk-card">
    <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
      <div><h2>{{ $title }}</h2>@if ($note)<p class="gk-help" style="margin:0">{{ $note }}</p>@endif</div>
      <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}">Download Excel</a>
    </div>
    @if (count($rows) > 1500)<p class="gk-help">Showing the first 1,500 lines. The Excel file has all {{ number_format(count($rows)) }}.</p>@endif
    <div class="gkac-scroll"><table>
      <thead><tr>@foreach ($head as $i => $h)<th class="{{ str_contains($h, 'Debit') || str_contains($h, 'Credit') || in_array($h, ['Amount', 'Balance', 'Money in', 'Money out'], true) || str_starts_with($h, 'Balance') ? 'n' : '' }}">{{ $h }}</th>@endforeach @if ($page === 'report' && request()->route()->getActionMethod() === 'journal' && $tenant->user->isAdmin())<th></th>@endif</tr></thead>
      <tbody>
      @foreach (array_slice($rows, 0, 1500) as $row)
        @php($cells = array_values(array_filter($row, 'is_int', ARRAY_FILTER_USE_KEY)))
        <tr class="{{ isset($row['_bold']) ? 'b' : '' }}">
          @foreach ($cells as $v)
            @if (is_int($v) || is_float($v))<td class="n {{ $v < 0 ? 'neg' : '' }}">{{ $fmt($v) }}</td>
            @elseif ($v === null)<td class="n"></td>
            @else<td>{{ $v }}</td>@endif
          @endforeach
          @if (request()->route()->getActionMethod() === 'journal' && $tenant->user->isAdmin())
          <td>@if (isset($row['del']))<form method="post" action="{{ route('accounts.destroy', $row['del']) }}" onsubmit="return confirm('Delete this entry?')">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">Delete</button></form>@endif</td>
          @endif
        </tr>
      @endforeach
      </tbody>
    </table></div>
  </div>
</div>
@endsection
