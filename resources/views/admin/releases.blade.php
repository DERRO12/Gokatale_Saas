@extends('admin.layout', ['title' => 'App releases'])

@section('content')
@php $size = function ($b) { if (! $b) return ''; $u = ['B', 'KB', 'MB', 'GB']; $i = 0; while ($b >= 1024 && $i < 3) { $b /= 1024; $i++; } return round($b, 1).' '.$u[$i]; }; @endphp
<div class="gk-card" style="margin-bottom:18px">
  <p class="gk-help" style="margin:0">The Windows till checks for updates every 10 minutes and the mobile apps check on start. A new version downloads in the background, is checked against its fingerprint (SHA-256), and installs when the till is idle, keeping all data. "Force" makes it install right away. Use rollout to send a version to a share of devices first.</p>
</div>
<div class="gk-grid-3">
  <div class="gk-table-wrap">
    <table class="gk-table">
      <thead><tr><th>App</th><th>Version</th><th>Source</th><th>Forced</th><th>Rollout</th><th>Status</th><th>Date</th><th></th></tr></thead>
      <tbody>
      @forelse ($rows as $r)
        <tr>
          <td>{{ ucfirst($r->platform) }}@if ($r->channel === 'beta') <span class="gk-badge">beta</span>@endif</td>
          <td><a href="{{ $r->download_url }}" target="_blank" rel="noopener"><b>{{ $r->version }}</b></a>
            <div class="gk-help">{{ $size($r->file_size) }}{{ $r->sha256 ? ' · checked' : '' }}</div></td>
          <td>{{ ucfirst((string) $r->source) }}</td>
          <td>{{ $r->is_mandatory ? 'Yes' : 'No' }}</td>
          <td>
            <form method="post" action="{{ route('admin.releases.rollout', $r) }}" style="display:flex;gap:6px;align-items:center">@csrf @method('PATCH')
              <input type="number" name="rollout_percent" min="1" max="100" value="{{ (int) $r->rollout_percent }}" style="width:64px">%
              <button class="gk-btn gk-btn-ghost gk-btn-sm">Set</button>
            </form>
          </td>
          <td>@if ($r->is_published)<span class="gk-badge active">Live</span>@else<span class="gk-badge">Hidden</span>@endif</td>
          <td>{{ substr((string) $r->created_at, 0, 16) }}</td>
          <td>@if ($r->is_published)<form method="post" action="{{ route('admin.releases.unpublish', $r) }}">@csrf @method('DELETE')<button class="gk-btn gk-btn-ghost gk-btn-sm">Unpublish</button></form>@endif</td>
        </tr>
      @empty
        <tr><td colspan="8" class="gk-help">No releases yet. Publish one to update every till and phone.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div>
    <form class="gk-card" method="post" action="{{ route('admin.releases.github') }}" style="margin-bottom:18px">@csrf
      <h3 style="font-size:16px">Windows till: import from GitHub</h3>
      <p class="gk-help">Takes the newest release's Setup .exe, its size and fingerprint.</p>
      <div class="gk-field"><label>GitHub repository</label><input type="text" name="github_repo" value="{{ old('github_repo', $githubRepo) }}" placeholder="owner/repo"></div>
      <div class="gk-row">
        <div class="gk-field"><label>Rollout %</label><input type="number" name="rollout_percent" min="1" max="100" value="100"></div>
        <div class="gk-field"><label>Channel</label><select name="channel"><option value="stable">Stable</option><option value="beta">Beta</option></select></div>
      </div>
      <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin-bottom:14px"><input type="checkbox" name="is_mandatory" value="1"> Force everyone to install it</label>
      <button class="gk-btn gk-btn-primary gk-btn-block">Import latest and publish</button>
    </form>

    <form class="gk-card" method="post" enctype="multipart/form-data" action="{{ route('admin.releases.store') }}">@csrf
      <h3 style="font-size:16px">Publish an update</h3>
      <div class="gk-row">
        <div class="gk-field"><label>App</label><select name="platform"><option value="windows">Windows till</option><option value="android">Android</option><option value="ios">iOS</option></select></div>
        <div class="gk-field"><label>Version</label><input type="text" name="version" value="{{ old('version') }}" placeholder="The number in the file name" required></div>
      </div>
      <div class="gk-field"><label>Upload the file (.exe, .msi, .apk), up to {{ $uploadLimit }}</label><input type="file" name="package" accept=".exe,.msi,.apk,.aab,.zip" onchange="var m=(this.value.split(/[\\/]/).pop().match(/\d+(\.\d+){1,3}/)||[])[0];if(m)this.form.version.value=m"></div>
      <div class="gk-field"><label>Or a download link (Play Store or App Store link for store apps)</label><input type="url" name="download_url" value="{{ old('download_url') }}" placeholder="https://..."></div>
      <div class="gk-field"><label>SHA-256 (only for links; uploads are measured for you)</label><input type="text" name="sha256" value="{{ old('sha256') }}"></div>
      <div class="gk-field"><label>What's new</label><textarea name="notes" rows="4">{{ old('notes') }}</textarea></div>
      <div class="gk-row">
        <div class="gk-field"><label>Oldest version still allowed</label><input type="text" name="min_supported_version" placeholder="2.7.0"></div>
        <div class="gk-field"><label>Rollout %</label><input type="number" name="rollout_percent" min="1" max="100" value="100"></div>
      </div>
      <div class="gk-field"><label>Channel</label><select name="channel"><option value="stable">Stable (everyone)</option><option value="beta">Beta (devices set to beta)</option></select></div>
      <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin-bottom:14px"><input type="checkbox" name="is_mandatory" value="1"> Force everyone to install it</label>
      <button class="gk-btn gk-btn-primary gk-btn-block">Publish</button>
    </form>
  </div>
</div>
@endsection
