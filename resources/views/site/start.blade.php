@extends('layouts.site', ['title' => 'What does your business need? | ' . $platform['name'],
  'description' => 'Answer three quick questions and get the right setup for your business: shop, pharmacy, hardware, restaurant, bar or online selling. Free to start, no card needed.',
  'crumbs' => [['Find the right setup', route('start')]], 'askCard' => false])

@section('content')
<section class="gk-section gk-start-wrap">
  <div class="gk-wrap" style="max-width:860px">
    <div class="gk-section-head">
      <h1>What does your business need?</h1>
      <p>Three quick questions. Then we show you how to fix your biggest problem and set everything up to fit you.</p>
    </div>
    @if ($errors->any())<div class="gk-alert gk-alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('start.store') }}" class="gk-start" id="gk-start">@csrf
      @if ($plan)<input type="hidden" name="plan" value="{{ $plan }}">@endif
      <p class="gk-start-count" id="gk-start-count" aria-live="polite" hidden></p>

      <fieldset data-step>
        <legend>1. What do you want to do?</legend>
        <div class="gk-choices three">
          @foreach ($goals as $k => $g)
          <label class="gk-choice"><input type="radio" name="need" value="{{ $k }}" required @checked(old('need', $need) === $k)><span><i aria-hidden="true">{{ $g['icon'] }}</i><b>{{ $g['label'] }}</b><small>{{ $g['text'] }}</small></span></label>
          @endforeach
        </div>
      </fieldset>

      <fieldset data-step>
        <legend>2. What business are you in?</legend>
        @foreach ($groups as $group => $types)
        <p class="gk-choices-title">{{ $group }}</p>
        <div class="gk-choices">
          @foreach ($types as $k => $label)
          <label class="gk-choice slim"><input type="radio" name="type" value="{{ $k }}" required @checked(old('type', $type) === $k)><span><b>{{ $label }}</b></span></label>
          @endforeach
          @if ($loop->last)<label class="gk-choice slim"><input type="radio" name="type" value="other" @checked(old('type') === 'other')><span><b>Something else</b></span></label>@endif
        </div>
        @endforeach
      </fieldset>

      <fieldset data-step>
        <legend>3. What is your biggest problem now?</legend>
        <div class="gk-choices">
          @foreach ($problems as $k => $p)
          <label class="gk-choice row" data-goals="{{ implode(' ', $p['goals']) }}"><input type="radio" name="problem" value="{{ $k }}" @checked(old('problem', $problem) === $k)><span><i aria-hidden="true">{{ $p['icon'] }}</i><b>{{ $p['label'] }}</b></span></label>
          @endforeach
        </div>
      </fieldset>

      <div class="gk-start-nav">
        <button type="button" class="gk-btn gk-btn-ghost" id="gk-start-back" hidden>Back</button>
        <button type="submit" class="gk-btn gk-btn-primary" id="gk-start-go">See how we fix it</button>
      </div>
    </form>
    <p class="gk-help" style="text-align:center;margin-top:18px">In a hurry? <a href="{{ route('signup', array_filter(['plan' => $plan])) }}">Go straight to sign-up</a>@if ($platform['whatsapp']) or <a href="https://wa.me/{{ $platform['whatsapp'] }}?text={{ rawurlencode('Hello, I need help choosing the right setup for my business.') }}" target="_blank" rel="noopener">ask us on WhatsApp</a>@endif.</p>
  </div>
</section>
@endsection

@push('scripts')
<script>
/* One question at a time; picking an answer moves on. Without JavaScript all three show with one button. */
(function () {
  var f = document.getElementById('gk-start'), steps = [].slice.call(f.querySelectorAll('[data-step]')), i = 0;
  var back = document.getElementById('gk-start-back'), go = document.getElementById('gk-start-go'), count = document.getElementById('gk-start-count');
  function val(n) { var e = f.querySelector('input[name="' + n + '"]:checked'); return e ? e.value : ''; }
  function show(n, focus) {
    i = Math.max(0, Math.min(steps.length - 1, n));
    steps.forEach(function (s, k) { s.hidden = k !== i; });
    count.hidden = false; count.textContent = 'Question ' + (i + 1) + ' of ' + steps.length;
    back.hidden = i === 0; go.textContent = i === steps.length - 1 ? 'See how we fix it' : 'Next';
    if (i === 2) steps[2].querySelectorAll('[data-goals]').forEach(function (l) {
      var on = l.dataset.goals.split(' ').indexOf(val('need')) !== -1; l.hidden = !on; if (!on) l.querySelector('input').checked = false;
    });
    if (focus) { var t = steps[i].querySelector('input:checked') || steps[i].querySelector('label:not([hidden]) input'); if (t) t.focus({ preventScroll: true }); f.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
  }
  // A click or tap answers and moves on; arrow keys only move between answers.
  f.addEventListener('click', function (e) {
    if (!e.target.name || !e.detail || i > 1) return;
    // They came from a problem on the home page: the kind of business is all that was missing.
    var p = f.querySelector('input[name="problem"]:checked');
    if (i === 1 && p && p.closest('[data-goals]').dataset.goals.split(' ').indexOf(val('need')) !== -1 && {{ $problem ? 'true' : 'false' }}) { f.submit(); return; }
    setTimeout(function () { show(i + 1, true); }, 180);
  });
  back.onclick = function () { show(i - 1, true); };
  f.addEventListener('submit', function (e) {
    if (i < 2) { e.preventDefault(); if (val(i === 0 ? 'need' : 'type')) show(i + 1, true); else steps[i].querySelector('input').reportValidity(); }
  });
  f.noValidate = true;
  show(val('need') ? (val('type') ? 2 : 1) : 0, false);
})();
</script>
@endpush
