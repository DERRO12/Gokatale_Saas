@extends('layouts.backoffice', ['title' => 'Dashboard'])

@section('content')
<div class="gk-dash-head">
  <div>
    <h1>{{ $greeting }}, {{ $name }}</h1>
    <p class="gk-help">Here is how your restaurant is doing. <span id="gk-updated">Updated {{ $updated }}</span>, refreshes every minute.</p>
  </div>
  <form class="gk-dash-filters" method="get" id="gk-dash-form">
    <div class="gk-seg">
      @foreach ($periods as $k => $label)
        <button type="submit" name="period" value="{{ $k }}" @class(['on' => $period === $k])>{{ $label }}</button>
      @endforeach
    </div>
    @if ($outlets->count() > 1)
      <select name="outlet" onchange="this.form.submit()">
        <option value="">All outlets</option>
        @foreach ($outlets as $o)<option value="{{ $o->id }}" @selected($outlet === $o->id)>{{ $o->outlet_name }}</option>@endforeach
      </select>
      <input type="hidden" name="period" value="{{ $period }}" disabled>
    @endif
  </form>
</div>
<div id="gk-dash-body">
  @include('restaurant.dashboard._body')
</div>
@endsection

@push('scripts')
<script>
// Live refresh: reload the figures every minute without reloading the page.
setInterval(function () {
  if (document.hidden) return;
  var url = new URL(location.href); url.searchParams.set('partial', '1');
  fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
    .then(function (r) { if (r.status === 401 || r.redirected) { location.reload(); return null; } return r.text(); })
    .then(function (html) { if (html) document.getElementById('gk-dash-body').innerHTML = html; })
    .catch(function () {});
}, 60000);
</script>
@endpush
