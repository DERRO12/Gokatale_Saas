{{-- Home page hero slides (Super admin, Website). The page's h1 says what the site is (for Google); slide titles are h2, since a slide can be an offer. --}}
<section class="gk-slider" aria-roledescription="carousel" aria-label="Highlights" data-count="{{ $slides->count() }}">
  @foreach ($slides as $n => $s)
  <div class="gk-slide {{ $n === 0 ? 'on' : '' }}" role="group" aria-roledescription="slide" aria-label="{{ $n + 1 }} of {{ $slides->count() }}" @if ($n) aria-hidden="true" @endif>
    @if ($s->imageUrl())
      <img class="gk-slide-bg" src="{{ $s->imageUrl() }}" alt="{{ $s->title }}{{ $s->subtitle ? ': '.$s->subtitle : '' }}" @if ($n === 0) fetchpriority="high" @else loading="lazy" @endif>
    @endif
    <div class="gk-wrap">
      <div class="gk-slide-text">
        @if ($n === 0)<h1 class="gk-slide-kicker">Free POS software for restaurants, bars and shops in Uganda</h1>@endif
        <h2>{{ $s->title }}</h2>
        @if ($s->subtitle)<p class="lead">{{ $s->subtitle }}</p>@endif
        @if ($s->btn1_label || $s->btn2_label)
        <div class="gk-hero-cta">
          @if ($s->btn1_label && ($u = \App\Models\SiteSlide::link($s->btn1_url)))<a class="gk-btn gk-btn-accent" href="{{ $u }}">{{ $s->btn1_label }}</a>@endif
          @if ($s->btn2_label && ($u = \App\Models\SiteSlide::link($s->btn2_url)))<a class="gk-btn gk-btn-ghost gk-slide-ghost" href="{{ $u }}">{{ $s->btn2_label }}</a>@endif
        </div>
        @endif
      </div>
    </div>
  </div>
  @endforeach
  @if ($slides->count() > 1)
  <button type="button" class="gk-slide-arrow prev" aria-label="Previous slide">&#8249;</button>
  <button type="button" class="gk-slide-arrow next" aria-label="Next slide">&#8250;</button>
  <div class="gk-slide-dots">
    @foreach ($slides as $n => $s)<button type="button" class="{{ $n === 0 ? 'on' : '' }}" aria-label="Show slide {{ $n + 1 }}"></button>@endforeach
  </div>
  @endif
</section>
@if ($slides->count() > 1)
@push('scripts')
<script>
(function () {
  var box = document.querySelector('.gk-slider'); if (!box) return;
  var slides = box.querySelectorAll('.gk-slide'), dots = box.querySelectorAll('.gk-slide-dots button'), i = 0, timer = null;
  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function go(n) {
    i = (n + slides.length) % slides.length;
    slides.forEach(function (s, k) { s.classList.toggle('on', k === i); s.setAttribute('aria-hidden', k === i ? 'false' : 'true'); });
    dots.forEach(function (d, k) { d.classList.toggle('on', k === i); });
  }
  function play() { stop(); if (!still) timer = setInterval(function () { go(i + 1); }, 6500); }
  function stop() { if (timer) clearInterval(timer); timer = null; }
  box.querySelector('.prev').onclick = function () { go(i - 1); play(); };
  box.querySelector('.next').onclick = function () { go(i + 1); play(); };
  dots.forEach(function (d, k) { d.onclick = function () { go(k); play(); }; });
  box.addEventListener('mouseenter', stop); box.addEventListener('mouseleave', play);
  box.addEventListener('focusin', stop);
  var x0 = null;
  box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
  box.addEventListener('touchend', function (e) { if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0; if (Math.abs(dx) > 40) { go(i + (dx < 0 ? 1 : -1)); play(); } x0 = null; });
  play();
})();
</script>
@endpush
@endif
