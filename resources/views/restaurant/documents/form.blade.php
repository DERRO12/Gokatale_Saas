@extends('layouts.backoffice', ['title' => ($doc ? 'Edit ' : 'New ').($kind === 'lpo' ? 'LPO' : strtolower(\App\Http\Controllers\Restaurant\DocumentsController::LABEL[$kind]))])
@php
  $plural = \App\Http\Controllers\Restaurant\DocumentsController::PLURAL[$kind];
  $rows = old('item') ?: ($items->isNotEmpty() ? $items->map(fn ($i) => ['menu' => $i->food_menu_id, 'name' => $i->name, 'qty' => (float) $i->qty, 'price' => (float) $i->price])->values()->all() : []);
  while (count($rows) < 5) $rows[] = ['menu' => '', 'name' => '', 'qty' => '', 'price' => ''];
@endphp
@section('content')
@include('restaurant.documents._style')
<form class="gkd" method="post" action="{{ $doc ? route('docs.update', $doc->id) : route('docs.store', $plural) }}" id="gkdf">@csrf
  <div class="gk-card">
    <h2>{{ $doc ? $doc->number : 'New '.($kind === 'lpo' ? 'LPO' : strtolower(\App\Http\Controllers\Restaurant\DocumentsController::LABEL[$kind])) }}</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0 14px">
      <div class="gk-field"><label>{{ $kind === 'lpo' ? 'Supplier' : 'Customer' }}</label>
        <input name="customer_name" list="gkdcust" value="{{ old('customer_name', $doc->customer_name ?? '') }}" required placeholder="Type or pick a {{ $kind === 'lpo' ? 'supplier' : 'customer' }}" autocomplete="off">
        <datalist id="gkdcust">@foreach ($customers as $c)<option value="{{ $c->name }}" data-id="{{ $c->id }}" data-phone="{{ $c->phone }}" data-address="{{ $c->address }}" data-email="{{ $c->email }}">{{ $c->phone }}</option>@endforeach</datalist>
        <input type="hidden" name="customer_id" value="{{ old('customer_id', $kind === 'lpo' ? ($doc->supplier_id ?? '') : ($doc->customer_id ?? '')) }}"></div>
      <div class="gk-field"><label>Phone</label><input name="customer_phone" value="{{ old('customer_phone', $doc->customer_phone ?? '') }}"></div>
      <div class="gk-field"><label>Email (to send the PDF)</label><input type="email" name="customer_email" value="{{ old('customer_email', $doc->customer_email ?? '') }}"></div>
      <div class="gk-field"><label>Address (optional)</label><input name="customer_address" value="{{ old('customer_address', $doc->customer_address ?? '') }}"></div>
      <div class="gk-field"><label>Date</label><input type="date" name="doc_date" value="{{ old('doc_date', $doc->doc_date ?? now()->toDateString()) }}" required></div>
      <div class="gk-field"><label>{{ ['quote' => 'Valid until', 'invoice' => 'Due date', 'lpo' => 'Deliver by'][$kind] }}</label><input type="date" name="due_date" value="{{ old('due_date', $doc->due_date ?? now()->addDays(['quote' => 30, 'invoice' => 14, 'lpo' => 7][$kind])->toDateString()) }}"></div>
    </div>
  </div>
  <div class="gk-card" style="overflow:auto">
    <table id="gkdi">
      <thead><tr><th style="width:45%">Item</th><th class="n">Qty</th><th class="n">Price</th><th class="n">Total</th></tr></thead>
      <tbody>
      @foreach ($rows as $i => $it)
        <tr><td><input name="item[{{ $i }}][name]" list="gkdmenu" value="{{ $it['name'] }}" placeholder="{{ $kind === 'lpo' ? 'Pick an ingredient or type anything' : 'Pick from the menu or type anything' }}"><input type="hidden" name="item[{{ $i }}][menu]" value="{{ $it['menu'] }}"></td>
          <td><input name="item[{{ $i }}][qty]" type="number" step="any" min="0" value="{{ $it['qty'] }}" style="width:90px;text-align:right"></td>
          <td><input name="item[{{ $i }}][price]" type="number" step="any" min="0" value="{{ $it['price'] }}" style="width:130px;text-align:right"></td>
          <td class="n" data-t>0</td></tr>
      @endforeach
      </tbody>
    </table>
    <datalist id="gkdmenu">@foreach ($menu as $m)<option value="{{ $m->name }}" data-id="{{ $m->id }}" data-price="{{ (float) $m->sale_price }}"></option>@endforeach</datalist>
    <button type="button" class="gk-btn gk-btn-ghost gk-btn-sm" id="gkdadd" style="margin-top:10px">Add a line</button>
    <div style="display:grid;grid-template-columns:1fr 260px;gap:16px;margin-top:16px">
      <div class="gk-field"><label>Notes for the customer (optional)</label><textarea name="notes" rows="4" placeholder="Payment details, delivery, terms">{{ old('notes', $doc->notes ?? '') }}</textarea></div>
      <table>
        <tr><td>Subtotal</td><td class="n" id="gkdsub">0</td></tr>
        <tr><td>Discount</td><td class="n"><input name="discount" type="number" step="any" min="0" value="{{ old('discount', (float) ($doc->discount ?? 0)) }}" style="width:120px;text-align:right"></td></tr>
        <tr><td>Tax %</td><td class="n"><input name="tax_percent" type="number" step="any" min="0" max="100" value="{{ old('tax_percent', (float) ($doc->tax_percent ?? 0)) }}" style="width:120px;text-align:right"></td></tr>
        <tr><td><b>Total</b></td><td class="n"><b id="gkdtot">0</b></td></tr>
      </table>
    </div>
  </div>
  <div class="gkd-acts"><button class="gk-btn gk-btn-primary">Save</button><a class="gk-btn gk-btn-ghost" href="{{ $doc ? route('docs.show', $doc->id) : route('docs.index', $plural) }}">Cancel</a></div>
</form>
<script>
(function () {
  var f = document.getElementById('gkdf'), body = document.querySelector('#gkdi tbody');
  function opt(list, v) { var o = null; document.querySelectorAll('#' + list + ' option').forEach(function (x) { if (x.value === v) o = x; }); return o; }
  function calc() {
    var sub = 0;
    body.querySelectorAll('tr').forEach(function (tr) {
      var q = parseFloat(tr.querySelector('[name$="[qty]"]').value) || 0, p = parseFloat(tr.querySelector('[name$="[price]"]').value) || 0;
      tr.querySelector('[data-t]').textContent = (q * p).toLocaleString(); sub += q * p;
    });
    var d = Math.min(sub, parseFloat(f.discount.value) || 0), t = (sub - d) * (parseFloat(f.tax_percent.value) || 0) / 100;
    document.getElementById('gkdsub').textContent = sub.toLocaleString(); document.getElementById('gkdtot').textContent = (sub - d + t).toLocaleString();
  }
  f.addEventListener('input', function (e) {
    var n = e.target.name || '';
    if (/\[name\]$/.test(n)) {
      var o = opt('gkdmenu', e.target.value), tr = e.target.closest('tr');
      tr.querySelector('[name$="[menu]"]').value = o ? o.dataset.id : '';
      if (o) { tr.querySelector('[name$="[price]"]').value = o.dataset.price; var q = tr.querySelector('[name$="[qty]"]'); if (!q.value) q.value = 1; }
    }
    if (n === 'customer_name') {
      var c = opt('gkdcust', e.target.value);
      f.customer_id.value = c ? c.dataset.id : '';
      if (c) { if (!f.customer_phone.value) f.customer_phone.value = c.dataset.phone || ''; if (!f.customer_address.value) f.customer_address.value = c.dataset.address || ''; if (!f.customer_email.value) f.customer_email.value = c.dataset.email || ''; }
    }
    calc();
  });
  document.getElementById('gkdadd').onclick = function () {
    var i = body.children.length, tr = body.children[0].cloneNode(true);
    tr.querySelectorAll('input').forEach(function (x) { x.name = x.name.replace(/\[\d+\]/, '[' + i + ']'); x.value = ''; });
    body.appendChild(tr); calc();
  };
  calc();
})();
</script>
@endsection
