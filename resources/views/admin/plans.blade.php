@extends('admin.layout', ['title' => 'Plans'])

@section('content')
<style>.gk-plan-box summary{cursor:pointer;padding:8px 0}.gk-plan-groups{display:grid;grid-template-columns:1fr 1fr;gap:10px}.gk-plan-groups fieldset{border:1px solid #dfe7e3;border-radius:10px;padding:6px 10px 8px;margin:0}.gk-plan-groups legend{padding:0 4px;font-weight:700;font-size:13px}.gk-plan-groups label{display:flex;gap:7px;align-items:flex-start;font-weight:500;font-size:13px;line-height:1.3;margin:3px 0}.gk-plan-groups input{margin-top:2px}@media(max-width:700px){.gk-plan-groups{grid-template-columns:1fr}}</style>
<p class="gk-help" style="margin-top:-10px">Prices show on the marketing site. "Yearly price per month" is what a business pays per month when billed yearly. Separate selling points with commas. Set max sales to 0 for unlimited.</p>
<div class="gk-grid-2">
@foreach ($plans->concat([new \App\Models\Plan(['plan_name' => '', 'number_of_maximum_users' => 5, 'number_of_maximum_outlets' => 1, 'number_of_maximum_invoices' => 0, 'trail_days' => 14, 'is_recommended' => 'No'])]) as $p)
  <form class="gk-card" method="post" action="{{ route('admin.plans.save') }}">@csrf
    <input type="hidden" name="id" value="{{ $p->id }}">
    <h3 style="font-size:16px">@if ($p->id){{ $p->plan_name }} <span class="gk-help">&middot; {{ $p->restaurants }} businesses</span>@else New plan @endif</h3>
    <div class="gk-field"><label>Name</label><input type="text" name="plan_name" value="{{ $p->plan_name }}" required></div>
    <div class="gk-row">
      <div class="gk-field"><label>Monthly price</label><input type="number" step="any" name="monthly_cost" value="{{ $p->monthly_cost }}" required></div>
      <div class="gk-field"><label>Yearly price per month</label><input type="number" step="any" name="price_for_month2" value="{{ $p->price_for_month2 }}"></div>
    </div>
    <div class="gk-row">
      <div class="gk-field"><label>Max outlets</label><input type="number" name="number_of_maximum_outlets" value="{{ (int) $p->number_of_maximum_outlets }}"></div>
      <div class="gk-field"><label>Max staff</label><input type="number" name="number_of_maximum_users" value="{{ (int) $p->number_of_maximum_users }}"></div>
    </div>
    <div class="gk-row">
      <div class="gk-field"><label>Max sales a month</label><input type="number" name="number_of_maximum_invoices" value="{{ (int) $p->number_of_maximum_invoices }}"></div>
      <div class="gk-field"><label>Trial days</label><input type="number" name="trail_days" value="{{ (int) $p->trail_days }}"></div>
    </div>
    @php($on = gk_plan_feature_keys($p->id ? $p->gk_features : null))
    <details class="gk-field gk-plan-box">
      <summary><b>Modules in this plan</b> <span class="gk-help" data-gk-count>({{ count($on) }} of {{ $total }} ticked)</span></summary>
      <div class="gk-help" style="margin:6px 0 8px">Tick every module this plan gives access to. Businesses on it only see ticked modules, the owner too. The POS screen and each user's own profile are always included.
        <a href="#" data-gk-all="1">Tick all</a> &middot; <a href="#" data-gk-all="0">Untick all</a></div>
      <div class="gk-plan-groups">
        @foreach ($catalog as $group => $entries)
        <fieldset>
          <legend><label><input type="checkbox" data-gk-group> {{ $group === 'Menu' ? 'Items and menu' : $group }}</label></legend>
          @foreach ($entries as $key => $e)
          <label><input type="checkbox" name="features[]" value="{{ $key }}" @checked(in_array($key, $on, true))> <span>{{ $e[0] }}@if (in_array($key, gk_plan_restaurant_only(), true)) <span class="gk-help">(food places only)</span>@elseif ($key === 'm900') <span class="gk-help">(hotels only)</span>@endif</span></label>
          @endforeach
        </fieldset>
        @endforeach
      </div>
    </details>
    <div class="gk-field"><label>Selling points</label><textarea name="description" rows="2">{{ $p->description }}</textarea></div>
    <label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" name="is_recommended" value="1" @checked($p->is_recommended === 'Yes')> Highlight as most popular</label>
    <div style="display:flex;gap:8px;margin-top:14px">
      <button class="gk-btn gk-btn-primary gk-btn-sm" type="submit">Save</button>
      @if ($p->id)<button class="gk-btn gk-btn-ghost gk-btn-sm" type="submit" name="archive" value="1" onclick="return confirm('Hide this plan from new signups?')">Archive</button>@endif
    </div>
  </form>
@endforeach
</div>
<script>
document.querySelectorAll('.gk-plan-box').forEach(function (box) {
  var items = function (root) { return [].slice.call(root.querySelectorAll('input[name="features[]"]')); };
  function sync() {
    box.querySelectorAll('fieldset').forEach(function (fs) {
      var all = items(fs), on = all.filter(function (i) { return i.checked; }).length, g = fs.querySelector('[data-gk-group]');
      g.checked = on === all.length; g.indeterminate = on > 0 && on < all.length;
    });
    var on = items(box).filter(function (i) { return i.checked; }).length;
    box.querySelector('[data-gk-count]').textContent = '(' + on + ' of ' + items(box).length + ' ticked)';
  }
  box.addEventListener('change', function (e) {
    if (e.target.hasAttribute('data-gk-group')) items(e.target.closest('fieldset')).forEach(function (i) { i.checked = e.target.checked; });
    sync();
  });
  box.querySelectorAll('[data-gk-all]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); items(box).forEach(function (i) { i.checked = a.getAttribute('data-gk-all') === '1'; }); sync(); }); });
  sync();
});
</script>
@endsection
