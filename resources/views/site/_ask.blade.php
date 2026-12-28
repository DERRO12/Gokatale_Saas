{{-- "What do you need?" near the top of the home page: the first question of /start. --}}
<section class="gk-ask" aria-labelledby="gk-ask-h">
  <div class="gk-wrap">
    <h2 id="gk-ask-h">What do you need today?</h2>
    <div class="gk-choices three">
      @foreach (config('gokatale.goals') as $k => $g)
      <a class="gk-choice" href="{{ route('start', ['need' => $k]) }}"><span><i aria-hidden="true">{{ $g['icon'] }}</i><b>{{ $g['label'] }}</b><small>{{ $g['text'] }}</small></span></a>
      @endforeach
    </div>
    <h3>Or tell us what is hurting your business</h3>
    <div class="gk-pains">
      @foreach (config('gokatale.problems') as $k => $p)
      @continue($k === 'starting')
      <a href="{{ route('start', ['need' => $p['goals'][0], 'problem' => $k]) }}"><i aria-hidden="true">{{ $p['icon'] }}</i> {{ $p['label'] }}</a>
      @endforeach
    </div>
    <p class="gk-ask-kinds">See it for your business:
      @foreach (['retail-shop-pos' => 'Shop', 'supermarket-pos' => 'Supermarket', 'pharmacy-pos' => 'Pharmacy', 'hardware-shop-pos' => 'Hardware', 'boutique-pos' => 'Boutique', 'restaurant-pos' => 'Restaurant', 'bar-pos' => 'Bar', 'cafe-pos' => 'Café'] as $slug => $label)<a href="{{ url($slug) }}">{{ $label }}</a>@endforeach
    </p>
  </div>
</section>
