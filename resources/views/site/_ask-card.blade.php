{{-- A small card on inner pages, once: asks what the visitor needs. It never covers the page, and closing it keeps it away for 30 days. --}}
<aside class="gk-askcard" id="gk-askcard" aria-label="What do you need?" hidden>
  <button type="button" class="x" aria-label="Close">&times;</button>
  <b>What do you need?</b>
  @foreach (config('gokatale.goals') as $k => $g)
  <a href="{{ route('start', array_filter(['need' => $k, 'type' => $askType ?? null])) }}"><i aria-hidden="true">{{ $g['icon'] }}</i> {{ $g['label'] }}</a>
  @endforeach
</aside>
<script>
(function () {
  var c = document.getElementById('gk-askcard'), k = 'gk_ask_closed';
  function closed() { try { return Date.now() - (+localStorage.getItem(k) || 0) < 30 * 864e5; } catch (e) { return false; } }
  function hide() { c.hidden = true; try { localStorage.setItem(k, Date.now()); } catch (e) {} }
  if (closed()) return;
  setTimeout(function () { c.hidden = false; }, 8000);
  c.querySelector('.x').onclick = hide;
  c.addEventListener('click', function (e) { if (e.target.closest('a')) hide(); });
})();
</script>
