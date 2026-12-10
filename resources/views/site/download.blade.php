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
    <p class="gk-help" style="margin-top:22px">Prefer not to install anything? <a href="{{ $platform['login_url'] }}">Use it in the browser</a>.</p>
  </div>
</section>
@endsection
