@extends('layouts.backoffice', ['title' => 'Dashboard'])

@section('content')
<div class="gk-dash-head">
  <div>
    <h1>{{ $greeting }}, {{ $name }}</h1>
    <p class="gk-help">Here is how your restaurant is doing. <span id="gk-updated">Updated {{ $updated }}</span>, refreshes every minute.</p>
    @php($gkT = app(\App\Support\Tenant::class))
    @if ($gkT->user->isAdmin())
    <p class="gk-help" style="margin-top:4px">
      <a href="https://wa.me/?text={{ rawurlencode(app(\App\Services\DailySummary::class)->text($gkT->company)) }}" target="_blank" rel="noopener">Send today's summary on WhatsApp</a> ·
      Daily summary by {{ \App\Models\PlatformSetting::read('daily_summary_channels', 'email') === 'off' ? 'message is off for everyone' : 'email at 9:30 pm:' }}
      @if (\App\Models\PlatformSetting::read('daily_summary_channels', 'email') !== 'off')
      <form method="post" action="{{ route('dashboard.summary') }}" style="display:inline">@csrf<button style="border:0;background:none;padding:0;color:var(--gk-accent,#0b7a4b);text-decoration:underline;cursor:pointer;font:inherit">{{ (int) $gkT->company->gk_daily_summary === 1 ? 'on (turn off)' : 'off (turn on)' }}</button></form>
      @endif
    </p>
    @endif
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
