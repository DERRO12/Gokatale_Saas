@extends('admin.layout', ['title' => 'Deleted businesses'])

@section('content')
@php $day = fn ($d) => \Carbon\Carbon::parse($d)->format('j M Y'); @endphp
<p><a href="{{ route('admin.restaurants.index') }}">Back to all businesses</a></p>

<h3 style="font-size:16px">Can be restored</h3>
<p class="gk-help">A deleted business is kept for {{ $days }} days, then erased by itself.</p>
<div class="gk-table-wrap" style="margin-bottom:24px">
  <table class="gk-table">
    <thead><tr><th>Business</th><th>Owner</th><th>Deleted</th><th>Erased on</th><th></th></tr></thead>
    <tbody>
    @forelse ($waiting as $r)
      @php $due = \Carbon\Carbon::parse($r->purge_at); @endphp
      <tr>
        <td><b>{{ $r->business_name }}</b><br><small class="gk-help">{{ $r->slug }}</small></td>
        <td>{{ $r->owner_name }}<br><small class="gk-help">{{ $r->owner_phone }}</small></td>
        <td>{{ $day($r->deleted_at) }}{{ $r->by ? ' by '.$r->by : '' }}@if ($r->reason)<br><small class="gk-help">{{ $r->reason }}</small>@endif</td>
        @if ($r->started_at || $due->isPast())
          <td colspan="2">
            @if (! $r->started_at && $due->lt(now()->subMinutes(10)))
              <span class="gk-badge expired">Not started</span><br><small class="gk-help">The server's scheduled jobs are not running. On the server, run: sudo gokatale-update</small>
            @else
              <span class="gk-badge pending">Being erased</span><br><small class="gk-help">{{ number_format($r->rows_erased) }} records so far. Reload to see progress.</small>
            @endif
            @if (! $r->started_at)<form method="post" action="{{ route('admin.restaurants.restore', $r->company_id) }}" style="margin-top:6px">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">Stop and restore</button></form>@endif
          </td>
        @else
          <td>{{ $day($r->purge_at) }}<br><small class="gk-help">in {{ max(1, (int) ceil(now()->floatDiffInDays($due))) }} days</small></td>
          <td>
            <form method="post" action="{{ route('admin.restaurants.restore', $r->company_id) }}" style="display:inline-block">@csrf<button class="gk-btn gk-btn-primary gk-btn-sm">Restore</button></form>
            <details style="margin-top:8px"><summary style="cursor:pointer;color:var(--gk-danger);font-size:13px">Erase now</summary>
              <form method="post" action="{{ route('admin.restaurants.erase', $r->company_id) }}" autocomplete="off" style="margin-top:8px;min-width:210px">@csrf
                <p class="gk-help" style="margin:0 0 8px">Everything is erased for good. It cannot be restored after this.</p>
                <div class="gk-field"><label>Type the code <b>{{ $r->slug }}</b></label><input type="text" name="code" required autocapitalize="none" spellcheck="false" autocomplete="off"></div>
                <div class="gk-field"><label>Your password</label><input type="password" name="password" required autocomplete="current-password"></div>
                <button class="gk-btn gk-btn-danger gk-btn-sm">Erase for good</button>
              </form></details>
          </td>
        @endif
      </tr>
    @empty
      <tr><td colspan="5" class="gk-help">No deleted businesses are waiting.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>

<div class="gk-card" style="max-width:760px;margin-bottom:24px">
  <h3 style="font-size:16px">Bring back an erased business from its backup</h3>
  <form method="post" action="{{ route('admin.restaurants.data.import-erased') }}" enctype="multipart/form-data" autocomplete="off" onsubmit="this.querySelector('button').disabled = true">@csrf
    <div class="gk-row">
      <div class="gk-field"><label>Backup file (up to 100 MB)</label><input type="file" name="file" accept=".gkbackup" required></div>
      <div class="gk-field"><label>Your password</label><input type="password" name="password" required autocomplete="current-password"></div>
    </div>
    <button class="gk-btn gk-btn-primary">Import backup</button></form>
</div>

@if ($erased->isNotEmpty())
<h3 style="font-size:16px">Erased</h3>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Business</th><th>Deleted</th><th>Erased</th><th>Space freed</th></tr></thead>
    <tbody>
    @foreach ($erased as $r)
      <tr><td>{{ $r->business_name }}<br><small class="gk-help">{{ $r->slug }}</small></td><td>{{ $day($r->deleted_at) }}{{ $r->by ? ' by '.$r->by : '' }}@if ($r->reason)<br><small class="gk-help">{{ $r->reason }}</small>@endif</td><td>{{ $day($r->erased_at) }}</td>
        <td>About {{ \Illuminate\Support\Number::fileSize($r->bytes_freed, 1) }}<br><small class="gk-help">{{ number_format($r->rows_erased) }} records, {{ number_format($r->files_erased) }} files</small></td></tr>
    @endforeach
    </tbody>
  </table>
</div>
@include('admin.partials.pager', ['paginator' => $erased])
@endif
@endsection
