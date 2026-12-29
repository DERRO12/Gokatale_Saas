@extends('layouts.backoffice', ['title' => ($doc ? 'Edit ' : 'New ').($kind === 'lpo' ? 'LPO' : strtolower(\App\Http\Controllers\Restaurant\DocumentsController::LABEL[$kind]))])
@php
  $plural = \App\Http\Controllers\Restaurant\DocumentsController::PLURAL[$kind];
  $rows = old('item') ?: ($items->isNotEmpty() ? $items->map(fn ($i) => ['menu' => $i->food_menu_id, 'name' => $i->name, 'qty' => (float) $i->qty, 'price' => (float) $i->price])->values()->all() : []);
  $rows = array_values($rows);
  while (count($rows) < 4) $rows[] = ['menu' => '', 'name' => '', 'qty' => '', 'price' => ''];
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
        <input type="hidden" name="customer_id" value="{{ old('customer_id', $kind === 'lpo' ? ($doc->supplier_id ?? '') : ($doc->customer_id ?? '')) }}">
        @if ($kind !== 'quote')<p class="gk-help" id="gkdnew" hidden style="margin:4px 0 0;color:#0b7a4b">New {{ $kind === 'lpo' ? 'supplier' : 'customer' }}: saved to your {{ $kind === 'lpo' ? 'suppliers' : 'customers' }} when you press Save.</p>@endif</div>
      <div class="gk-field"><label>Phone</label><input name="customer_phone" value="{{ old('customer_phone', $doc->customer_phone ?? '') }}"></div>
      <div class="gk-field"><label>Email (to send the PDF)</label><input type="email" name="customer_email" value="{{ old('customer_email', $doc->customer_email ?? '') }}"></div>
      <div class="gk-field"><label>Address (optional)</label><input name="customer_address" value="{{ old('customer_address', $doc->customer_address ?? '') }}"></div>
      <div class="gk-field"><label>Date</label><input type="date" name="doc_date" value="{{ old('doc_date', $doc->doc_date ?? now()->toDateString()) }}" required></div>
      <div class="gk-field"><label>{{ ['quote' => 'Valid until', 'invoice' => 'Due date', 'lpo' => 'Deliver by'][$kind] }}</label><input type="date" name="due_date" value="{{ old('due_date', $doc->due_date ?? now()->addDays(['quote' => 30, 'invoice' => 14, 'lpo' => 7][$kind])->toDateString()) }}"></div>
    </div>
  </div>
  <div class="gk-card">
    <div style="position:relative;max-width:520px;margin-bottom:12px">
      <input type="search" id="gkdscan" autocomplete="off" placeholder="Scan a barcode or type an item name" style="font-size:16px;padding:10px 12px">
      <div id="gkdhits" hidden></div>
    </div>
    <div style="overflow:auto">
    <table id="gkdi">
      <thead><tr><th style="width:40%">Item</th>@if ($retail)<th class="n">In stock</th>@endif<th class="n">Qty</th><th class="n">{{ $kind === 'lpo' ? 'Buying price' : 'Price' }}</th><th class="n">Total</th><th></th></tr></thead>
      <tbody>
      @foreach ($rows as $i => $it)
        <tr><td><input name="item[{{ $i }}][name]" list="gkdmenu" value="{{ $it['name'] ?? '' }}" placeholder="Pick an item or type anything"><input type="hidden" name="item[{{ $i }}][menu]" value="{{ $it['menu'] ?? '' }}"></td>
          @if ($retail)<td class="n" data-left></td>@endif
          <td class="n"><input name="item[{{ $i }}][qty]" type="number" step="any" min="0" value="{{ $it['qty'] ?? '' }}" style="width:90px;text-align:right"></td>
          <td class="n"><input name="item[{{ $i }}][price]" type="number" step="any" min="0" value="{{ $it['price'] ?? '' }}" style="width:130px;text-align:right"></td>
          <td class="n" data-t>0</td><td><button type="button" class="gkd-x" title="Remove this line" aria-label="Remove this line">&times;</button></td></tr>
      @endforeach
      </tbody>
    </table>
    </div>
    <datalist id="gkdmenu">@foreach ($menu as $m)<option value="{{ $m['name'] }}">{{ $m['left'] !== null && $retail ? gk_stock_text($m['left']).' in stock' : '' }}</option>@endforeach</datalist>
    <button type="button" class="gk-btn gk-btn-ghost gk-btn-sm" id="gkdadd" style="margin-top:10px">Add a line</button>
    <div style="display:grid;grid-template-columns:1fr 260px;gap:16px;margin-top:16px">
      <div class="gk-field"><label>Notes for the {{ $kind === 'lpo' ? 'supplier' : 'customer' }} (optional)</label><textarea name="notes" rows="4" placeholder="Payment details, delivery, terms">{{ old('notes', $doc->notes ?? '') }}</textarea></div>
      <table>
        <tr><td>Subtotal</td><td class="n" id="gkdsub">0</td></tr>
        <tr><td>Discount</td><td class="n"><input name="discount" type="number" step="any" min="0" value="{{ old('discount', (float) ($doc->discount ?? 0)) }}" @readonly(! $mayDiscount) title="{{ $mayDiscount ? '' : 'Your role does not allow discounts' }}" style="width:120px;text-align:right"></td></tr>
        <tr><td>Tax %</td><td class="n"><input name="tax_percent" type="number" step="any" min="0" max="100" value="{{ old('tax_percent', (float) ($doc->tax_percent ?? 0)) }}" style="width:120px;text-align:right"></td></tr>
        <tr><td><b>Total</b></td><td class="n"><b id="gkdtot">0</b></td></tr>
      </table>
    </div>
  </div>
  @if ($kind === 'invoice' && $retail)
  <label class="gk-card" style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="takes_stock" value="1" style="width:auto;margin-top:3px" @checked($errors->any() ? old('takes_stock') : (! $doc || $doc->takes_stock))>
    <span><b>Take these items out of stock</b><br><span class="gk-help">Untick it if the goods were already sold on the POS or taken out of stock another way.</span></span></label>
  @endif
  @if ($kind === 'invoice' && $methods->isNotEmpty())
  <div class="gk-card" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
    <label style="display:grid;gap:3px;font-size:13px">Paid now<input type="number" name="paid_now" step="any" min="0" value="{{ old('paid_now', 0) }}" style="width:170px"></label>
    <label style="display:grid;gap:3px;font-size:13px">Paid by<select name="payment_method_id" style="width:170px">@foreach ($methods as $m)<option value="{{ $m->id }}" @selected(old('payment_method_id') == $m->id)>{{ $m->name }}</option>@endforeach</select></label>
    <span class="gk-help">Leave 0 if the customer takes it on credit. What is not paid is added to what they owe.</span>
  </div>
  @endif
  <div class="gkd-acts"><button class="gk-btn gk-btn-primary">Save</button><a class="gk-btn gk-btn-ghost" href="{{ $doc ? route('docs.show', $doc->id) : route('docs.index', $plural) }}">Cancel</a></div>
</form>
<style>
#gkdhits{position:absolute;z-index:20;left:0;right:0;top:100%;background:#fff;border:1px solid #cfdcd5;border-radius:0 0 10px 10px;box-shadow:0 12px 28px rgba(6,78,59,.16);max-height:320px;overflow:auto}
#gkdhits button{display:flex;justify-content:space-between;gap:12px;width:100%;padding:9px 12px;border:0;border-bottom:1px solid #eef2f0;background:#fff;text-align:left;cursor:pointer;font:inherit}
#gkdhits button:hover,#gkdhits button.on{background:#eef8f2}
.gkd-x{border:0;background:none;color:#b42318;font-size:20px;line-height:1;cursor:pointer}
[data-left].low{color:#b42318;font-weight:700}
</style>
<script>
(function () {
  var f = document.getElementById('gkdf'), body = document.querySelector('#gkdi tbody'), M = @json($menu->values()), RETAIL = @json($retail), TAKES = @json($kind !== 'lpo');
  var byId = {}, byName = {}; M.forEach(function (m) { byId[m.id] = m; if (!byName[m.name]) byName[m.name] = m; });
  var clean = function (v) { return String(v || '').toLowerCase().replace(/[^a-z0-9]/g, ''); };
  function el(tr, n) { return tr.querySelector('[name$="[' + n + ']"]'); }
  function opt(v) { var o = null; document.querySelectorAll('#gkdcust option').forEach(function (x) { if (x.value === v) o = x; }); return o; }
  function calc() {
    var sub = 0;
    body.querySelectorAll('tr').forEach(function (tr) {
      var q = parseFloat(el(tr, 'qty').value) || 0, p = parseFloat(el(tr, 'price').value) || 0, m = byId[el(tr, 'menu').value], c = tr.querySelector('[data-left]');
      tr.querySelector('[data-t]').textContent = (q * p).toLocaleString(); sub += q * p;
      if (c) { c.textContent = m && m.left !== null ? m.left.toLocaleString() : ''; c.className = 'n' + (m && m.left !== null && (TAKES ? q > m.left : m.left <= m.alert) ? ' low' : ''); }
    });
    var d = Math.min(sub, parseFloat(f.discount.value) || 0), t = (sub - d) * (parseFloat(f.tax_percent.value) || 0) / 100;
    document.getElementById('gkdsub').textContent = sub.toLocaleString(); document.getElementById('gkdtot').textContent = (sub - d + t).toLocaleString();
  }
  function put(tr, m) { el(tr, 'name').value = m.name; el(tr, 'menu').value = m.id; el(tr, 'price').value = m.price; if (!el(tr, 'qty').value) el(tr, 'qty').value = 1; }
  function newRow() {
    var i = body.children.length, tr = body.children[0].cloneNode(true);
    while (f.querySelector('[name="item[' + i + '][name]"]')) i++;
    tr.querySelectorAll('input').forEach(function (x) { x.name = x.name.replace(/\[\d+\]/, '[' + i + ']'); x.value = ''; });
    body.appendChild(tr); return tr;
  }
  // A scan or a picked result: one more of an item already on the list, or the next empty line.
  function addItem(m) {
    var rows = [].slice.call(body.children), same = rows.filter(function (tr) { return el(tr, 'menu').value == m.id; })[0];
    if (same) el(same, 'qty').value = (parseFloat(el(same, 'qty').value) || 0) + 1;
    else put(rows.filter(function (tr) { return !el(tr, 'name').value; })[0] || newRow(), m);
    calc();
  }
  f.addEventListener('input', function (e) {
    var n = e.target.name || '';
    if (/\[name\]$/.test(n)) {
      var m = byName[e.target.value], tr = e.target.closest('tr');
      if (m) put(tr, m); else el(tr, 'menu').value = '';
    }
    if (n === 'customer_name') {
      var c = opt(e.target.value);
      f.customer_id.value = c ? c.dataset.id : '';
      if (c) { if (!f.customer_phone.value) f.customer_phone.value = c.dataset.phone || ''; if (!f.customer_address.value) f.customer_address.value = c.dataset.address || ''; if (!f.customer_email.value) f.customer_email.value = c.dataset.email || ''; }
    }
    if (n === 'customer_name') fresh();
    calc();
  });
  function fresh() { var h = document.getElementById('gkdnew'); if (h) h.hidden = !f.customer_name.value.trim() || !!f.customer_id.value; }
  body.addEventListener('click', function (e) {
    if (!e.target.classList.contains('gkd-x')) return;
    var tr = e.target.closest('tr');
    if (body.children.length > 1) tr.remove(); else tr.querySelectorAll('input').forEach(function (x) { x.value = ''; });
    calc();
  });
  document.getElementById('gkdadd').onclick = function () { newRow(); calc(); };

  var scan = document.getElementById('gkdscan'), hits = document.getElementById('gkdhits'), found = [], at = 0;
  function show() {
    var v = scan.value.trim().toLowerCase(), code = clean(v);
    found = v ? M.filter(function (m) { return m.name.toLowerCase().indexOf(v) > -1 || (code && clean(m.code).indexOf(code) === 0); }).slice(0, 12) : [];
    at = 0; hits.textContent = '';
    found.forEach(function (m, i) {
      var b = document.createElement('button'), l = document.createElement('span'), r = document.createElement('span');
      b.type = 'button'; b.className = i ? '' : 'on'; l.textContent = m.name; r.className = 'gk-help';
      r.textContent = (RETAIL && m.left !== null ? m.left.toLocaleString() + ' in stock · ' : '') + m.price.toLocaleString();
      b.append(l, r); b.onclick = function () { pick(m); }; hits.appendChild(b);
    });
    hits.hidden = !found.length;
  }
  function pick(m) { addItem(m); scan.value = ''; show(); scan.focus(); }
  scan.addEventListener('input', show);
  scan.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault(); if (!found.length) return; at = (at + (e.key === 'ArrowDown' ? 1 : found.length - 1)) % found.length;
      [].forEach.call(hits.children, function (b, i) { b.className = i === at ? 'on' : ''; if (i === at) b.scrollIntoView({ block: 'nearest' }); });
    }
    if (e.key === 'Escape') { scan.value = ''; show(); }
    if (e.key !== 'Enter') return;
    e.preventDefault();   // a scanner ends with Enter; it must not save the form
    var code = clean(scan.value); if (!code) return;
    var m = M.filter(function (x) { return x.code && clean(x.code) === code; })[0] || found[at];
    if (m) pick(m); else { scan.select(); hits.hidden = false; hits.innerHTML = '<p class="gk-help" style="margin:0;padding:10px 12px">No item with this name or barcode.</p>'; }
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('#gkdhits, #gkdscan')) hits.hidden = true; });
  calc();
})();
</script>
@endsection
