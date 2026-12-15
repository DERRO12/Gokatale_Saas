@extends('admin.layout', ['title' => 'Logs'])

@php
  $tabs = ['overview' => 'Overview', 'visitors' => 'Visitors', 'visits' => 'Page visits', 'actions' => 'What people did', 'logins' => 'Logins and passwords', 'events' => 'Platform events'];
  $shownTab = $realTab ?? $tab;
  $qs = fn (array $over) => request()->fullUrlWithQuery($over + ['page' => null]);
  $areaLabel = ['site' => 'Website', 'office' => 'Back office', 'superadmin' => 'Super admin'];
  $device = function (?string $ua) {
      $ua = (string) $ua;
      $os = str_contains($ua, 'Android') ? 'Android' : (preg_match('/iPhone|iPad/', $ua) ? 'iPhone' : (str_contains($ua, 'Windows') ? 'Windows' : (str_contains($ua, 'Mac OS') ? 'Mac' : (str_contains($ua, 'Linux') ? 'Linux' : ''))));
      $app = str_contains($ua, 'GokatalePOS') || str_contains($ua, 'Electron') ? 'Gokatale app' : (str_contains($ua, 'wv)') ? 'Android app' : (preg_match('/Edg\//', $ua) ? 'Edge' : (str_contains($ua, 'Chrome') ? 'Chrome' : (str_contains($ua, 'Firefox') ? 'Firefox' : (str_contains($ua, 'Safari') ? 'Safari' : '')))));
      return trim($app.' · '.$os, ' ·') ?: \Illuminate\Support\Str::limit($ua, 40);
  };
@endphp

@section('content')
<style>
.lg-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px}.lg-tabs a{padding:8px 14px;border-radius:999px;border:1px solid #d6e4dc;text-decoration:none;color:#244;font-size:14px;background:#fff}.lg-tabs a.on{background:#0b7a4b;color:#fff;border-color:#0b7a4b}
.lg-f{display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-bottom:14px}.lg-f label{font-size:12px;color:#567;display:block;margin-bottom:3px}.lg-f input,.lg-f select{padding:7px 9px;border:1px solid #d6e4dc;border-radius:8px}
.lg-kpis{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px;margin-bottom:16px}.lg-kpi{background:#fff;border:1px solid #e3ebe6;border-radius:14px;padding:14px}.lg-kpi b{display:block;font-size:26px}.lg-kpi span{font-size:13px;color:#567}
.lg-two{display:grid;grid-template-columns:1fr 1fr;gap:16px}@media(max-width:1000px){.lg-two{grid-template-columns:1fr}}
.lg-bars{display:flex;gap:6px;align-items:flex-end;height:150px;padding-top:10px}.lg-bars div{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;font-size:11px;color:#567}.lg-bars i{display:block;width:100%;background:#0b7a4b;border-radius:6px 6px 0 0;min-height:2px}
.lg-path{font-family:Consolas,monospace;font-size:13px;word-break:break-all}.lg-mute{color:#789;font-size:12px}
.lg-b{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#eef2f0;color:#456}.lg-b.site{background:#e0f2fe;color:#075985}.lg-b.office{background:#dcfce7;color:#166534}.lg-b.superadmin{background:#fef3c7;color:#92400e}.lg-b.bad{background:#fee2e2;color:#991b1b}
</style>

<nav class="lg-tabs">@foreach ($tabs as $k => $l)<a class="{{ $shownTab === $k ? 'on' : '' }}" href="{{ $qs(['tab' => $k]) }}">{{ $l }}</a>@endforeach</nav>

<form class="lg-f" method="get">
  <input type="hidden" name="tab" value="{{ $shownTab }}">
  <div><label>From</label><input type="date" name="from" value="{{ $from }}"></div>
  <div><label>To</label><input type="date" name="to" value="{{ $to }}"></div>
  @if ($tab !== 'events')
  <div><label>Where</label><select name="area"><option value="">Everywhere</option>@foreach ($areaLabel as $k => $l)<option value="{{ $k }}" @selected($area === $k)>{{ $l }}</option>@endforeach</select></div>
  <div><label>Business</label><select name="company"><option value="">All</option>@foreach ($companies as $c)<option value="{{ $c->id }}" @selected($company === $c->id)>{{ $c->business_name }}</option>@endforeach</select></div>
  <div><label>Search (page, person, IP)</label><input type="search" name="q" value="{{ $q }}" placeholder="for example sale, deleted, Jo or 41.210"></div>
  <div><label>&nbsp;</label><label style="display:flex;gap:6px;align-items:center;margin:7px 0 0;font-size:13px;color:#244"><input type="checkbox" name="bots" value="1" @checked($bots)> Include robots</label></div>
  @endif
  <div><label>&nbsp;</label><button class="gk-btn gk-btn-primary gk-btn-sm">Show</button></div>
</form>

@if ($tab === 'overview')
  <div class="lg-kpis">@foreach ($stats as $l => $v)<div class="lg-kpi"><b>{{ number_format($v) }}</b><span>{{ $l }}</span></div>@endforeach</div>
  <div class="gk-card" style="margin-bottom:16px">
    <h3 style="font-size:16px;margin:0">Visitors per day</h3>
    @php $max = max(1, (int) $days->max('people')); @endphp
    <div class="lg-bars">@forelse ($days as $d)<div title="{{ $d->people }} visitors, {{ $d->views }} page views"><span>{{ $d->people }}</span><i style="height:{{ max(2, round($d->people / $max * 110)) }}px"></i><span>{{ \Illuminate\Support\Carbon::parse($d->d)->format('j M') }}</span></div>@empty<p class="gk-help">No visits in these dates yet.</p>@endforelse</div>
    <p class="gk-help" style="margin:8px 0 0">Robots (Google, scanners and the like) are left out{{ $botViews ? ': '.number_format($botViews).' robot page views in these dates' : '' }}.</p>
  </div>
  <div class="lg-two">
    <div class="gk-table-wrap"><table class="gk-table"><thead><tr><th>Website pages most visited</th><th>Views</th></tr></thead><tbody>
      @forelse ($topPages as $r)<tr><td class="lg-path"><a href="{{ url($r->path) }}" target="_blank">{{ $r->path }}</a></td><td>{{ number_format($r->n) }}</td></tr>@empty<tr><td colspan="2" class="gk-help">None yet.</td></tr>@endforelse
    </tbody></table></div>
    <div class="gk-table-wrap"><table class="gk-table"><thead><tr><th>Most active businesses</th><th>Pages</th><th>People</th><th>Last seen</th></tr></thead><tbody>
      @forelse ($busy as $r)<tr><td><a href="{{ route('admin.restaurants.show', $r->company_id) }}">{{ $names[$r->company_id] ?? '#'.$r->company_id }}</a></td><td>{{ number_format($r->n) }}</td><td>{{ $r->users }}</td><td class="lg-mute">{{ \Illuminate\Support\Carbon::parse($r->last)->diffForHumans() }}</td></tr>@empty<tr><td colspan="4" class="gk-help">None yet.</td></tr>@endforelse
    </tbody></table></div>
    <div class="gk-table-wrap"><table class="gk-table"><thead><tr><th>Where visitors came from</th><th>Views</th></tr></thead><tbody>
      @forelse ($referrers as $r)<tr><td class="lg-path">{{ $r->referrer }}</td><td>{{ number_format($r->n) }}</td></tr>@empty<tr><td colspan="2" class="gk-help">No outside links yet (people typed the address or used the apps).</td></tr>@endforelse
    </tbody></table></div>
    <div class="gk-table-wrap"><table class="gk-table"><thead><tr><th>Countries</th><th>Visitors</th></tr></thead><tbody>
      @forelse ($countries as $r)<tr><td>{{ $r->country }}</td><td>{{ number_format($r->n) }}</td></tr>@empty<tr><td colspan="2" class="gk-help">Countries show when the site runs behind Cloudflare.</td></tr>@endforelse
    </tbody></table></div>
    <div class="gk-table-wrap"><table class="gk-table"><thead><tr><th>Back-office pages most used</th><th>Views</th></tr></thead><tbody>
      @forelse ($topOffice as $r)<tr><td class="lg-path">{{ $r->path }}</td><td>{{ number_format($r->n) }}</td></tr>@empty<tr><td colspan="2" class="gk-help">None yet.</td></tr>@endforelse
    </tbody></table></div>
  </div>
@elseif ($tab === 'visitors')
  <div class="gk-table-wrap"><table class="gk-table">
    <thead><tr><th>Day</th><th>Visitor</th><th>Time on site</th><th>Pages they opened</th><th>Came from</th><th>Device</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      @php
        $mins = max(0, (int) round((strtotime($r->last_at) - strtotime($r->first_at)) / 60));
        $trail = array_values(array_filter(explode("\n", (string) $r->trail)));
        $steps = []; foreach ($trail as $p) { if (end($steps) !== $p) $steps[] = $p; }
      @endphp
      <tr>
        <td style="white-space:nowrap">{{ \Illuminate\Support\Carbon::parse($r->first_at)->format('j M') }}<br><span class="lg-mute">{{ \Illuminate\Support\Carbon::parse($r->first_at)->format('H:i') }}–{{ \Illuminate\Support\Carbon::parse($r->last_at)->format('H:i') }}</span></td>
        <td>@if ($r->user_name)<b>{{ $r->user_name }}</b>@else<span class="lg-mute">Visitor</span>@endif
          @if ($r->company_id && $r->company_id > 1)<br><a class="lg-mute" href="{{ route('admin.restaurants.show', $r->company_id) }}">{{ $names[$r->company_id] ?? '#'.$r->company_id }}</a>@endif
          <br><span class="lg-b {{ $r->area }}">{{ $areaLabel[$r->area] ?? $r->area }}</span>@if ($r->is_bot) <span class="lg-b">robot</span>@endif</td>
        <td style="white-space:nowrap">{{ $mins < 1 ? 'under 1 min' : ($mins < 60 ? $mins.' min' : floor($mins / 60).' h '.($mins % 60).' min') }}<br><span class="lg-mute">{{ $r->pages }} {{ $r->pages == 1 ? 'page' : 'pages' }}</span></td>
        <td class="lg-path" style="max-width:420px">
          @foreach (array_slice($steps, 0, 6) as $i => $p){{ $i ? ' → ' : '' }}{{ $p }}@endforeach
          @if (count($steps) > 6)<details><summary class="lg-mute" style="cursor:pointer">{{ count($steps) - 6 }} more</summary>@foreach (array_slice($steps, 6) as $p) → {{ $p }}@endforeach</details>@endif
        </td>
        <td class="lg-mute">{{ $r->referrer ? \Illuminate\Support\Str::limit(preg_replace('#^https?://(www\.)?#', '', $r->referrer), 40) : 'Typed the address / app' }}</td>
        <td class="lg-mute" title="{{ $r->agent }}">{{ $device($r->agent) }}</td>
        <td class="lg-mute">{{ $r->ip }}{{ $r->country ? ' · '.$r->country : '' }}</td>
      </tr>
    @empty
      <tr><td colspan="7" class="gk-help">No visitors in these dates.</td></tr>
    @endforelse
    </tbody>
  </table></div>
  <div style="margin-top:12px">{{ $rows->links() }}</div>
  <p class="gk-help">One row per visitor per day (same IP and browser). Reloads within a minute and redirects are not counted twice.</p>
@elseif ($tab === 'visits' || $tab === 'actions')
  <div class="gk-table-wrap"><table class="gk-table">
    <thead><tr><th>When</th><th>Who</th><th>Where</th><th>{{ ($realTab ?? '') === 'logins' ? 'Login or password' : ($tab === 'actions' ? 'What they did' : 'Page') }}</th><th>Device</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr>
        <td style="white-space:nowrap">{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('j M H:i:s') }}</td>
        <td>@if ($r->user_name)<b>{{ $r->user_name }}</b>@else<span class="lg-mute">Visitor</span>@endif
          @if ($r->company_id && $r->company_id > 1)<br><a class="lg-mute" href="{{ route('admin.restaurants.show', $r->company_id) }}">{{ $names[$r->company_id] ?? '#'.$r->company_id }}</a>@endif</td>
        <td><span class="lg-b {{ $r->area }}">{{ $areaLabel[$r->area] ?? $r->area }}</span>@if ($r->is_bot) <span class="lg-b">robot</span>@endif</td>
        <td class="{{ $r->what ? '' : 'lg-path' }}">@if ($r->what)<b @if (str_starts_with($r->what, 'Failed')) style="color:#b91c1c" @endif>{{ $r->what }}</b>@if ($r->detail)<br><span style="color:#345;font-size:13px">{{ $r->detail }}</span>@endif<br><span class="lg-mute lg-path">{{ $r->path }}</span>@else{{ $r->path }}@endif@if ($r->status >= 400) <span class="lg-b bad">{{ $r->status }}</span>@endif
          @if ($r->referrer)<br><span class="lg-mute">from {{ \Illuminate\Support\Str::limit($r->referrer, 60) }}</span>@endif</td>
        <td class="lg-mute" title="{{ $r->agent }}">{{ $device($r->agent) }}</td>
        <td class="lg-mute">{{ $r->ip }}{{ $r->country ? ' · '.$r->country : '' }}</td>
      </tr>
    @empty
      <tr><td colspan="6" class="gk-help">Nothing in these dates.</td></tr>
    @endforelse
    </tbody>
  </table></div>
  <div style="margin-top:12px">{{ $rows->links() }}</div>
  @if (($realTab ?? '') === 'logins')<p class="gk-help">Every login to the back office and Super admin, failed logins (wrong password) and password resets. Many failed logins from one IP can mean someone is guessing passwords.</p>@elseif ($tab === 'actions')<p class="gk-help">Every sale, cancelled order, kitchen update, register opened or closed, and every form saved (items, prices, staff, purchases, expenses, settings), with who did it and the main values they typed. Passwords and card numbers are never recorded.</p>@endif
@else
  <div class="gk-table-wrap"><table class="gk-table">
    <thead><tr><th>When</th><th>What happened</th><th>Business</th><th>By</th><th>Details</th></tr></thead>
    <tbody>
    @forelse ($events as $e)
      <tr><td style="white-space:nowrap">{{ \Illuminate\Support\Carbon::parse($e['at'])->format('j M Y H:i') }}</td><td><b>{{ $e['what'] }}</b></td>
        <td>@if ($e['company'])<a href="{{ route('admin.restaurants.show', $e['company']) }}">{{ $names[$e['company']] ?? '#'.$e['company'] }}</a>@endif</td><td>{{ $e['by'] }}</td><td class="lg-mute">{{ $e['note'] }}</td></tr>
    @empty
      <tr><td colspan="5" class="gk-help">Nothing in these dates.</td></tr>
    @endforelse
    </tbody>
  </table></div>
  <p class="gk-help">Sign-ups, suspensions, plan changes, extensions and support logins.</p>
@endif
<p class="gk-help" style="margin-top:14px">Logs are kept for 90 days.</p>
@endsection
