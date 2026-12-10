{{-- Download buttons for the Windows till and the Android app. A button turns on once Super admin uploads that app. --}}
@php
  $apps = $apps ?? \App\Http\Controllers\Site\SiteController::apps();
  $meta = [
    'windows' => ['label' => 'Windows till app', 'file' => '.exe', 'ico' => '&#128187;'],
    'android' => ['label' => 'Android app', 'file' => '.apk', 'ico' => '&#128241;'],
  ];
@endphp
<div class="gk-dl-row">
  @foreach ($meta as $key => $m)
    @php $r = $apps[$key] ?? null; @endphp
    @if ($r)
      <a class="gk-dl-btn" href="{{ route('download.file', $key) }}" rel="nofollow">
        <span class="ico">{!! $m['ico'] !!}</span>
        <span><b>Download for {{ $key === 'windows' ? 'Windows' : 'Android' }}</b>
          <small>{{ $m['label'] }} &middot; v{{ $r->version }}@if ($r->file_size) &middot; {{ number_format($r->file_size / 1048576, 1) }} MB @endif</small></span>
      </a>
    @else
      <span class="gk-dl-btn is-soon" title="Not uploaded yet">
        <span class="ico">{!! $m['ico'] !!}</span>
        <span><b>{{ $m['label'] }}</b><small>Coming soon</small></span>
      </span>
    @endif
  @endforeach
</div>
@once
<style>
.gk-dl-row{display:flex;flex-wrap:wrap;gap:12px;justify-content:center;margin:22px 0 4px}
.gk-dl-btn{display:inline-flex;align-items:center;gap:12px;min-width:250px;padding:12px 18px;border-radius:14px;background:var(--gk-ink,#10231a);color:#fff!important;text-decoration:none!important;text-align:left;transition:transform .08s,box-shadow .15s}
.gk-dl-btn:hover{box-shadow:0 8px 22px rgba(0,0,0,.18);transform:translateY(-1px)}
.gk-dl-btn .ico{font-size:26px;line-height:1}
.gk-dl-btn b{display:block;font-size:15px}
.gk-dl-btn small{display:block;font-size:12px;opacity:.75;margin-top:2px}
.gk-dl-btn.is-soon{background:#eef2ef;color:#7a8a80!important;cursor:default;box-shadow:none;transform:none}
</style>
@endonce
