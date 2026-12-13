{{-- Real screenshots of the system. Pass $shotsFor: food | retail | all | offline | whatsapp. --}}
@php
  $for = $shotsFor ?? 'all';
  $list = \App\Http\Controllers\Site\SeoController::shots($for);
@endphp
@if (count($list))
<section class="gk-section" id="screenshots">
  <div class="gk-wrap">
    <div class="gk-section-head">
      <h2>{{ $shotsTitle ?? 'See it in action' }}</h2>
      <p>Real screens from {{ $platform['name'] }}, with prices in Uganda shillings. Tap a picture to see it full size.</p>
    </div>
    <div class="gk-shots">
      @foreach ($list as $i => $s)
      <figure class="gk-shot{{ $s['w'] < $s['h'] ? ' tall' : '' }}">
        <a href="{{ $s['url'] }}" target="_blank" rel="noopener">
          <img src="{{ $s['small'] }}" srcset="{{ $s['small'] }} {{ $s['w'] < $s['h'] ? 300 : 700 }}w, {{ $s['url'] }} {{ $s['w'] }}w"
               sizes="(max-width: 700px) 100vw, 560px" width="{{ $s['w'] }}" height="{{ $s['h'] }}" alt="{{ $s['alt'] }}" loading="lazy" decoding="async">
        </a>
        <figcaption>{{ $s['caption'] }}</figcaption>
      </figure>
      @endforeach
    </div>
  </div>
</section>
@endif
