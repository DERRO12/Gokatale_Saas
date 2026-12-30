<a class="gk-post-card" href="{{ $l['url'] }}">
  <div class="img gk-lesson-img"><img src="{{ $l['image'] }}" alt="{{ $l['title'] }}" width="1280" height="720" loading="lazy"><span>{{ \App\Services\Tutorials::clock($l['seconds']) }}</span></div>
  <div class="txt"><h3>{{ $l['title'] }}</h3><p>{{ $l['about'] }}</p><span class="gk-post-meta">Lesson {{ $l['n'] }}</span></div>
</a>
