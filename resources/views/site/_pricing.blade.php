<section class="gk-section" id="pricing">
  <div class="gk-wrap">
    <div class="gk-section-head">
      <h2>Simple monthly pricing</h2>
      <p>Start on the free plan, or try any paid plan free first. Upgrade when you are ready.</p>
    </div>
    <div style="text-align:center">
      <div class="gk-toggle" role="tablist">
        <button type="button" class="on" data-int="monthly">Monthly</button>
        <button type="button" data-int="yearly">Yearly (save more)</button>
      </div>
    </div>
    <div class="gk-pricing">
      @foreach ($plans as $p)
      <div class="gk-plan {{ $p->is_recommended === 'Yes' ? 'featured' : '' }}">
        @if ($p->is_recommended === 'Yes')<span class="tag">Most popular</span>@endif
        <h3>{{ $p->plan_name }}</h3>
        @if ($p->isFree())
        <div class="gk-price">Free</div>
        <div class="gk-help">Free forever, no card needed</div>
        @else
        <div class="gk-price" data-monthly="{{ number_format((float) $p->monthly_cost) }}" data-yearly="{{ number_format((float) ($p->price_for_month2 ?: $p->monthly_cost)) }}">
          {{ $platform['currency'] }} <span>{{ number_format((float) $p->monthly_cost) }}</span><small> / month</small>
        </div>
        <div class="gk-help">{{ (int) $p->trail_days }}-day free trial</div>
        @endif
        <ul>
          <li>{{ (int) $p->number_of_maximum_outlets }} {{ Str::plural('outlet', (int) $p->number_of_maximum_outlets) }}</li>
          <li>Up to {{ (int) $p->number_of_maximum_users }} staff accounts</li>
          <li>{{ (int) $p->number_of_maximum_invoices ? number_format($p->number_of_maximum_invoices) . ' sales a month' : 'Unlimited sales' }}</li>
          @php(require_once resource_path('gk/plan_features.php'))
          @php($gkOn = gk_plan_feature_keys($p->gk_features))
          @if ($p->isFree())
          @elseif (count($gkOn) === count(gk_plan_features()))
          <li><b>Every feature</b>: kitchen screens, stock, purchases, accounts, invoices, Excel downloads, online orders, apps and more</li>
          @else
          @foreach (gk_plan_catalog() as $gkGroup => $gkEntries)
          @php($gkIn = array_intersect(array_keys($gkEntries), $gkOn))
          @if (count($gkIn) === count($gkEntries))<li>{{ $gkGroup }}</li>
          @elseif ($gkIn)<li>{{ $gkGroup }}: {{ implode(', ', array_map(fn ($k) => $gkEntries[$k][0], $gkIn)) }}</li>
          @endif
          @endforeach
          @endif
          @foreach (array_filter(array_map('trim', explode(',', (string) $p->description)), fn ($l) => ! ($p->isFree() && stripos($l, 'free forever') === 0)) as $line)
          <li>{{ ucfirst($line) }}</li>
          @endforeach
        </ul>
        <a class="gk-btn {{ $p->is_recommended === 'Yes' ? 'gk-btn-primary' : 'gk-btn-ghost' }} gk-btn-block" href="{{ route('signup', ['plan' => $p->id]) }}">{{ $p->isFree() ? 'Start free' : 'Start free trial' }}</a>
      </div>
      @endforeach
    </div>
  </div>
</section>

@once
@push('scripts')
<script>
document.querySelectorAll('.gk-toggle button').forEach(function (b) {
  b.addEventListener('click', function () {
    document.querySelectorAll('.gk-toggle button').forEach(function (x) { x.classList.toggle('on', x === b); });
    var k = b.getAttribute('data-int');
    document.querySelectorAll('.gk-price[data-monthly]').forEach(function (p) { p.querySelector('span').textContent = p.getAttribute('data-' + k); });
  });
});
</script>
@endpush
@endonce
