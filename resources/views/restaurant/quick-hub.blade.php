@extends('layouts.backoffice', ['title' => $title])

@push('head')
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk-quick.css') }}?v={{ @filemtime(public_path('assets/gokatale/gk-quick.css')) }}">
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
<div class="gk-hub">
  <nav class="gk-hub-tabs" aria-label="Lists">
    @foreach ($tabs as $group => $items)
      <div class="gk-hub-group"><p>{{ $group }}</p>
        @foreach ($items as $k => $label)<button type="button" data-tab="{{ $k }}">{{ $label }}</button>@endforeach
      </div>
    @endforeach
  </nav>
  <div class="gk-hub-panel" id="gk-hub-panel" aria-live="polite"><p class="gk-q-empty">Loading…</p></div>
</div>
<div class="gk-q-toast" id="gk-q-toast" hidden></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/gokatale/gk-quick.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-quick.js')) }}"></script>
<script>
(function () {
  var panel = document.getElementById('gk-hub-panel'), btns = document.querySelectorAll('[data-tab]'), cache = {};
  function show(key) {
    if (!document.querySelector('[data-tab="' + key + '"]')) key = btns[0].dataset.tab;
    btns.forEach(function (b) { b.classList.toggle('on', b.dataset.tab === key); });
    history.replaceState(null, '', '#' + key);
    if (cache[key]) { panel.innerHTML = ''; panel.appendChild(cache[key]); return; }
    panel.innerHTML = '<p class="gk-q-empty">Loading…</p>';
    fetch('{{ url('manage') }}/' + key + '?partial=1', { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.text() : Promise.reject(r.status); })
      .then(function (html) {
        var box = document.createElement('div'); box.innerHTML = html;
        cache[key] = box; panel.innerHTML = ''; panel.appendChild(box); window.gkQuickInit(box);
        var first = box.querySelector('.gk-q-add input, .gk-q-add select'); if (first && window.innerWidth > 860) first.focus();
      })
      .catch(function () { panel.innerHTML = '<p class="gk-q-empty">Could not load this list. Please try again.</p>'; });
  }
  btns.forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.tab); }); });
  show(location.hash.slice(1));
})();
</script>
@endpush
