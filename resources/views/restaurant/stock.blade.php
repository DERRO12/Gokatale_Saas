@extends('layouts.backoffice', ['title' => 'Stock and value'])
@php
  $cur = $company->currency ?: 'UGX';
  $cost = $rows->sum('cost_value'); $sale = $rows->sum('sale_value');
  $count = $rows->countBy('state');
@endphp
@section('content')
@include('restaurant.documents._style')
<style>
.gks-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}
.gks-cards .gk-card{padding:14px 18px;margin:0}.gks-cards b{display:block;font-size:21px;font-weight:800;font-variant-numeric:tabular-nums}
.gks-tabs button{border:1px solid #cfdcd5;background:#fff;border-radius:999px;padding:6px 14px;font-size:13px;font-weight:600;cursor:pointer}
.gks-tabs button.on{background:#0b7a4b;border-color:#0b7a4b;color:#fff}
.gks-left{font-weight:800;font-size:15px}.gks-left.low{color:#92400e}.gks-left.out{color:#b42318}
.gkd td input[type=checkbox]{width:auto}
@media (max-width:760px){.gks-opt{display:none}}
</style>
<div class="gkd" style="max-width:1240px">
  <div class="gks-cards">
    <div class="gk-card"><span class="gk-help">Items in stock</span><b>{{ number_format($rows->where('state', '!=', 'out')->count()) }} of {{ number_format($rows->count()) }}</b></div>
    <div class="gk-card"><span class="gk-help">Stock value at buying price</span><b>{{ $cur }} {{ number_format($cost) }}</b></div>
    <div class="gk-card"><span class="gk-help">Estimated value when sold</span><b>{{ $cur }} {{ number_format($sale) }}</b></div>
    <div class="gk-card"><span class="gk-help">Expected profit</span><b>{{ $cur }} {{ number_format($sale - $cost) }}</b></div>
  </div>

  @if ($admin)
  <form class="gk-card" method="post" action="{{ route('stock.rule') }}" id="gksrule">@csrf
    <h2>When an item is out of stock</h2>
    <label style="display:flex;gap:10px;align-items:flex-start;margin:6px 0"><input type="radio" name="sell_zero" value="1" style="width:auto;margin-top:3px" @checked((int) $company->gk_sell_zero === 1)><span><b>Allow selling it.</b> Its stock goes below zero, for example -2, until you receive more.</span></label>
    <label style="display:flex;gap:10px;align-items:flex-start;margin:6px 0"><input type="radio" name="sell_zero" value="0" style="width:auto;margin-top:3px" @checked((int) $company->gk_sell_zero !== 1)><span><b>Do not allow it.</b> The POS and invoices stop at the number you have left.</span></label>
    <noscript><button class="gk-btn gk-btn-primary gk-btn-sm">Save</button></noscript>
  </form>
  @endif

  <div class="gkd-row">
    <input type="search" id="gksq" placeholder="Scan a barcode or type a name" autocomplete="off" autofocus style="max-width:360px;font-size:16px;padding:10px 12px">
    <div class="gkd-acts gks-tabs">
      <button type="button" data-f="" class="on">All {{ $rows->count() }}</button><button type="button" data-f="low">Running low {{ $count['low'] ?? 0 }}</button><button type="button" data-f="out">Out of stock {{ $count['out'] ?? 0 }}</button>
    </div>
    <div class="gkd-acts">
      @if ($canCorrect)<a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ url('Inventory_adjustment/addEditInventoryAdjustment') }}">Correct stock</a>@endif
      @if ($canReceive)<a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ url('Purchase/addEditPurchase') }}">Receive stock</a>@endif
      <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('stock.index', ['export' => 'xlsx']) }}">Download Excel</a>
      @if ($canLpo)<button type="button" class="gk-btn gk-btn-primary gk-btn-sm" id="gkslpo">Order low items (LPO)</button>@endif
    </div>
  </div>

  <div class="gk-card" style="padding:0;overflow:auto">
    <table id="gkst">
      <thead><tr>@if ($canLpo)<th style="width:30px"></th>@endif<th>Item</th><th class="n">In stock</th><th class="n gks-opt">Warn below</th><th class="n gks-opt">Buying price</th><th class="n">Selling price</th><th class="n gks-opt">Value (buying)</th><th class="n gks-opt">Value (selling)</th></tr></thead>
      <tbody>
      @foreach ($rows as $s)
        <tr data-s="{{ $s->state }}" data-q="{{ mb_strtolower($s->name.' '.$s->category) }}" data-code="{{ mb_strtolower($s->code) }}" data-ing="{{ $s->ingredient_id }}">
          @if ($canLpo)<td><input type="checkbox" aria-label="Order {{ $s->name }}"></td>@endif
          <td><b>{{ $s->name }}</b><br><span class="gk-help">{{ $s->code }}{{ $s->category ? ' · '.$s->category : '' }}</span></td>
          <td class="n"><span class="gks-left {{ $s->state }}">{{ gk_stock_text($s->stock_left) }}</span></td>
          <td class="n gks-opt">{{ gk_stock_text($s->alert) }}</td><td class="n gks-opt">{{ number_format($s->cost) }}</td><td class="n">{{ number_format($s->price) }}</td>
          <td class="n gks-opt">{{ number_format($s->cost_value) }}</td><td class="n gks-opt">{{ number_format($s->sale_value) }}</td>
        </tr>
      @endforeach
        <tr id="gksnone" @if ($rows->isNotEmpty()) hidden @endif><td colspan="8" style="padding:28px;text-align:center" class="gk-help">{{ $rows->isEmpty() ? 'No stocked items yet. Add items under Items and prices.' : 'No item matches.' }}</td></tr>
      </tbody>
    </table>
  </div>
</div>
<script>
(function () {
  var q = document.getElementById('gksq'), rows = [].slice.call(document.querySelectorAll('#gkst tbody tr[data-s]')), f = '';
  function draw() {
    var v = q.value.trim().toLowerCase(), n = 0;
    var exact = v && rows.some(function (r) { return r.dataset.code === v; });   // a scanned barcode shows that item alone
    rows.forEach(function (r) {
      var on = (!f || r.dataset.s === f) && (!v || (exact ? r.dataset.code === v : r.dataset.q.indexOf(v) > -1 || r.dataset.code.indexOf(v) > -1));
      r.hidden = !on; if (on) n++;
    });
    document.getElementById('gksnone').hidden = n > 0;
  }
  q.addEventListener('input', draw);
  q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); q.select(); } });   // ready for the next scan
  document.querySelectorAll('.gks-tabs button').forEach(function (b) {
    b.onclick = function () { f = b.dataset.f; document.querySelectorAll('.gks-tabs button').forEach(function (x) { x.classList.toggle('on', x === b); }); draw(); };
  });
  var rule = document.getElementById('gksrule'); if (rule) rule.addEventListener('change', function () { rule.submit(); });
  var lpo = document.getElementById('gkslpo');
  if (lpo) {
    var ticked = function () { return rows.filter(function (r) { return r.querySelector('input').checked; }); };
    document.getElementById('gkst').addEventListener('change', function () { var n = ticked().length; lpo.textContent = n ? 'Order ' + n + ' ticked (LPO)' : 'Order low items (LPO)'; });
    lpo.onclick = function () {
      var list = ticked(); if (!list.length) list = rows.filter(function (r) { return r.dataset.s !== 'ok'; });
      location.href = @json(route('docs.create', 'lpos')) + '?items=' + list.slice(0, 200).map(function (r) { return r.dataset.ing; }).join(',');
    };
  }
})();
</script>
@endsection
