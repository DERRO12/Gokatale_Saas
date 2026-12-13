@extends('layouts.site', ['title' => 'Download the POS apps for Windows and Android | ' . $platform['name'], 'description' => 'Download the ' . $platform['name'] . ' Windows till app (works offline) and the Android app. Same menu, sales and reports as the browser.', 'crumbs' => [['Download', route('download')]]])

@section('content')
<section class="gk-section">
  <div class="gk-wrap" style="max-width:760px;text-align:center">
    <h1 style="font-size:34px;margin-bottom:8px">Get the {{ $platform['name'] }} apps</h1>
    <p style="color:var(--gk-ink-2)">Same menu, sales and reports as the browser. The Windows till keeps selling when the internet drops.</p>
    @include('site._download-buttons')
    <div class="gk-features" style="margin-top:34px;text-align:left">
      <div class="gk-feature"><div class="ico">1</div><h3>Download and install</h3><p>On Windows, open the downloaded file and follow the steps. On Android, open the .apk and allow installing from this source if asked.</p></div>
      <div class="gk-feature"><div class="ico">2</div><h3>Log in</h3><p>Owners and managers use their email and password. Staff use the restaurant code and their PIN.</p></div>
      <div class="gk-feature"><div class="ico">3</div><h3>Start selling</h3><p>Your menu, tables and printers come down from the cloud. Sales sync back on their own.</p></div>
    </div>
    @if ($versions->flatten()->count())
    <div style="margin-top:40px;text-align:left">
      <h2 style="font-size:24px;text-align:center;margin-bottom:6px">All versions</h2>
      <p class="gk-help" style="text-align:center;margin-bottom:16px">Pick the version you need. The newest stable one is best for most people; installed apps update themselves.</p>
      @foreach (['windows' => 'Windows till app', 'android' => 'Android app'] as $pf => $label)
        @continue(empty($versions[$pf]))
        <h3 style="margin:18px 0 8px">{{ $label }}</h3>
        <div class="gk-card" style="padding:0;overflow:auto">
          <table class="gk-table">
            <thead><tr><th>Version</th><th>Released</th><th>Size</th><th>What's new</th><th></th></tr></thead>
            <tbody>
            @foreach ($versions[$pf] as $i => $v)
              <tr>
                <td><b>v{{ $v->version }}</b>@if ($i === 0 && $v->channel === 'stable') <span style="background:#dcfce7;color:#166534;border-radius:999px;padding:2px 8px;font-size:11px;font-weight:700">Latest</span>@endif
                  @if ($v->channel === 'beta') <span style="background:#fef3c7;color:#92400e;border-radius:999px;padding:2px 8px;font-size:11px;font-weight:700">Beta</span>@endif</td>
                <td style="white-space:nowrap">{{ $v->created_at?->format('j M Y') }}</td>
                <td style="white-space:nowrap">{{ $v->file_size ? number_format($v->file_size / 1048576, 1).' MB' : '' }}</td>
                <td style="font-size:13px;white-space:pre-line">{{ \Illuminate\Support\Str::limit((string) $v->notes, 300) }}</td>
                <td><a class="gk-btn gk-btn-ghost gk-btn-sm" rel="nofollow" href="{{ route('download.version', [$pf, $v->id]) }}">Download</a></td>
              </tr>
            @endforeach
            </tbody>
          </table>
        </div>
      @endforeach
    </div>
    @endif
    <p class="gk-help" style="margin-top:22px">Prefer not to install anything? <a href="{{ $platform['login_url'] }}">Use it in the browser</a>.</p>
  </div>
</section>
@endsection
