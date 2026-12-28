@extends('layouts.backoffice', ['title' => 'Import products'])

@section('content')
<p><a href="{{ route('setup.index') }}">&larr; Getting started</a></p>
<h1>Import products</h1>

@if (! $preview)
<div class="gk-grid-3">
  <form class="gk-card" method="post" enctype="multipart/form-data" action="{{ route('setup.import.preview') }}">@csrf
    <div class="gk-field">
      <label for="list">Paste your price list</label>
      <textarea id="list" name="list" rows="12" data-gk-keep placeholder="{!! $retail ? 'Sugar 1kg, 5000&#10;Bar soap - 4000&#10;Soda 500ml	2,000' : 'Chicken pilau, 12000&#10;Rolex - 5000&#10;Soda 500ml	2,500' !!}">{{ old('list') }}</textarea>
      <p class="gk-help">One item per line: name and price. Copy cells straight from Excel, or a list from WhatsApp. {{ $retail ? 'To bring buying prices, barcodes and what you have in stock too, use the sample sheet.' : 'Add a category column if you have one;' }} {{ $retail ? 'Lines' : 'lines' }} like "DRINKS" on their own start a new category.</p>
    </div>
    <div class="gk-field"><label for="file">Or upload a CSV file</label><input id="file" type="file" name="file" accept=".csv,.txt,.tsv"></div>
    <button class="gk-btn gk-btn-primary">Check my list</button>
  </form>
  <div class="gk-card">
    <h3 style="font-size:16px">Tips</h3>
    <ul class="gk-help" style="padding-left:18px">
      <li>Prices like "UGX 5,000", "5000/=" or "5k" are all fine.</li>
      @if ($retail)<li>With the buying price in the list, your profit is right from the first sale. With a "Stock" column, your stock count starts right too{{ app(\App\Support\Tenant::class)->can('view', 129) ? '' : ' (you see stock levels on a paid plan)' }}.</li>
      @else<li>We spot drinks and bar items from their names, so they go to the bar and not the kitchen.</li>@endif
      <li>Items {{ $retail ? 'you already have' : 'already on your menu' }} are skipped, so importing twice adds nothing twice.</li>
      <li>You see everything before it is saved.</li>
    </ul>
    <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('setup.import.template') }}">Download a sample sheet</a>
  </div>
</div>
@else
@php $new = collect($preview['rows'])->where('exists', false); @endphp
<div class="gk-card" style="margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
  <div><b>{{ $new->count() }} new items</b> ready to add{{ $new->count() < count($preview['rows']) ? ', '.(count($preview['rows']) - $new->count()).($retail ? ' already in your shop' : ' already on your menu') : '' }}.
    @foreach ($preview['errors'] as $e)<div class="gk-help">{{ $e }}</div>@endforeach</div>
  <div style="display:flex;gap:8px">
    <a class="gk-btn gk-btn-ghost" href="{{ route('setup.import') }}">Change list</a>
    <form method="post" action="{{ route('setup.import.store') }}">@csrf<button class="gk-btn gk-btn-primary" @disabled($new->isEmpty())>Add {{ $new->count() }} items to my {{ $retail ? 'shop' : 'menu' }}</button></form>
  </div>
</div>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Name</th><th>Category</th><th>{{ $retail ? 'Selling price' : 'Price' }}</th>@if ($retail)<th>Buying price</th><th>Barcode</th><th>In stock</th>@else<th>Take away</th><th>Goes to</th>@endif<th></th></tr></thead>
    <tbody>
    @foreach ($preview['rows'] as $r)
      <tr @class(['gk-muted-row' => $r['exists']])>
        <td>{{ $r['name'] }}</td><td>{{ $r['category'] }}</td><td>{{ number_format($r['price'], $r['price'] == floor($r['price']) ? 0 : 2) }}</td>
        @if ($retail)
        <td>{{ $r['cost'] ? number_format($r['cost'], $r['cost'] == floor($r['cost']) ? 0 : 2) : '-' }}</td><td>{{ $r['code'] ?: '-' }}</td><td>{{ $r['stock'] ? rtrim(rtrim(number_format($r['stock'], 2), '0'), '.') : '-' }}</td>
        @else
        <td>{{ number_format($r['take_away'], $r['take_away'] == floor($r['take_away']) ? 0 : 2) }}</td>
        <td>{{ ['food' => 'Kitchen', 'beverage' => 'Drinks', 'bar' => 'Bar'][$r['kind']] }}</td>
        @endif
        <td>@if ($r['exists'])<span class="gk-badge">{{ $retail ? 'Already there' : 'Already on menu' }}</span>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
@endif
@endsection
