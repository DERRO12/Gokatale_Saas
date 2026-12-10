@extends('admin.layout', ['title' => 'Plans'])

@section('content')
<style>.gk-plan-feats{display:grid;grid-template-columns:1fr 1fr;gap:6px 14px;margin:4px 0}.gk-plan-feats label{display:flex;gap:7px;align-items:flex-start;font-weight:500;font-size:13px;line-height:1.3}.gk-plan-feats input{margin-top:2px}@media(max-width:700px){.gk-plan-feats{grid-template-columns:1fr}}</style>
<p class="gk-help" style="margin-top:-10px">Prices show on the marketing site. "Yearly price per month" is what a restaurant pays per month when billed yearly. Separate selling points with commas. Set max sales to 0 for unlimited.</p>
<div class="gk-grid-2">
@foreach ($plans->concat([new \App\Models\Plan(['plan_name' => '', 'number_of_maximum_users' => 5, 'number_of_maximum_outlets' => 1, 'number_of_maximum_invoices' => 0, 'trail_days' => 14, 'is_recommended' => 'No'])]) as $p)
  <form class="gk-card" method="post" action="{{ route('admin.plans.save') }}">@csrf
    <input type="hidden" name="id" value="{{ $p->id }}">
    <h3 style="font-size:16px">@if ($p->id){{ $p->plan_name }} <span class="gk-help">&middot; {{ $p->restaurants }} restaurants</span>@else New plan @endif</h3>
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
    <div class="gk-field"><label>Features in this plan</label>
      <div class="gk-plan-feats">
        @foreach ($features as $key => $f)
        <label title="{{ $f[1] }}"><input type="checkbox" name="features[]" value="{{ $key }}" @checked(in_array($key, $on, true))> {{ $f[0] }}</label>
        @endforeach
      </div>
      <div class="gk-help">The POS, sales, menu, customers, staff, settings and daily reports are in every plan. Restaurants on this plan do not see unticked features.</div>
    </div>
    <div class="gk-field"><label>Selling points</label><textarea name="description" rows="2">{{ $p->description }}</textarea></div>
    <label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" name="is_recommended" value="1" @checked($p->is_recommended === 'Yes')> Highlight as most popular</label>
    <div style="display:flex;gap:8px;margin-top:14px">
      <button class="gk-btn gk-btn-primary gk-btn-sm" type="submit">Save</button>
      @if ($p->id)<button class="gk-btn gk-btn-ghost gk-btn-sm" type="submit" name="archive" value="1" onclick="return confirm('Hide this plan from new signups?')">Archive</button>@endif
    </div>
  </form>
@endforeach
</div>
@endsection
