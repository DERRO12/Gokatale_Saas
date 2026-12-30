@extends('layouts.site', ['title' => $lesson['title'].' (video) | '.$platform['name'], 'description' => $lesson['about'], 'crumbs' => [['Tutorials', route('tutorials.index')], [$lesson['title'], $lesson['url']]], 'schema' => [\App\Services\Tutorials::schema($lesson)], 'image' => $lesson['image'], 'imageAlt' => $lesson['title'], 'askCard' => false, 'ogType' => 'video.other', 'ogExtra' => ['og:video' => $lesson['embed'], 'og:video:type' => 'text/html', 'og:video:width' => '1280', 'og:video:height' => '720']])

@section('content')
@include('site.tutorials._style')
<section class="gk-watch">
  <div class="gk-wrap">
    <div class="gk-crumbs"><a href="{{ route('home') }}">Home</a> &rsaquo; <a href="{{ route('tutorials.index') }}">Tutorials</a> &rsaquo; Lesson {{ $lesson['n'] }}</div>
    <h1>{{ $lesson['title'] }}</h1>
    <div class="gk-video"><iframe id="gk-player" data-src="{{ $lesson['embed'] }}?rel=0" src="{{ $lesson['embed'] }}?rel=0{{ $start ? '&start='.$start : '' }}" title="{{ $lesson['title'] }}" allow="accelerometer; autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe></div>
  </div>
</section>
<section class="gk-section" style="padding-top:18px">
  <div class="gk-wrap" style="display:block">
    <article class="gk-article">
      <p>{{ $lesson['about'] }}</p>
      <h2>In this video</h2>
      <ol class="gk-chapters">
        @foreach ($lesson['chapters'] as [$at, $name])<li><a href="{{ $lesson['url'] }}?t={{ $at }}" data-at="{{ $at }}" rel="nofollow"><b>{{ \App\Services\Tutorials::clock($at) }}</b><span>{{ $name }}</span></a></li>
        @endforeach
      </ol>
      <h2>What the video says</h2>
      @foreach (array_chunk(preg_split('/(?<=[.?!])\s+(?=[A-Z])/', $lesson['transcript']), 4) as $part)<p>{{ implode(' ', $part) }}</p>
      @endforeach
      @if ($next)<p>Next lesson: <a href="{{ $next['url'] }}">{{ $next['title'] }}</a></p>@endif
      <p class="gk-post-meta">You can also <a href="https://www.youtube.com/watch?v={{ $lesson['youtube'] }}" target="_blank" rel="noopener">watch it on YouTube</a>. The voice is made with AI.</p>
    </article>
  </div>
</section>
@if ($more->count())
<section class="gk-section alt">
  <div class="gk-wrap" style="display:block">
    <div class="gk-section-head"><h2>More lessons</h2></div>
    <div class="gk-blog-grid">@foreach ($more as $l)@include('site.tutorials._card')@endforeach</div>
  </div>
</section>
@endif
@include('site._cta')
@endsection
@push('scripts')
<script>
document.querySelectorAll('.gk-chapters a').forEach(function (a) {
  a.addEventListener('click', function (e) {
    e.preventDefault();
    var p = document.getElementById('gk-player');
    p.src = p.dataset.src + '&autoplay=1&start=' + a.dataset.at;
    p.scrollIntoView({behavior: 'smooth', block: 'center'});
  });
});
</script>
@endpush
