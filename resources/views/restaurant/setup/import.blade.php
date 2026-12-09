@extends('layouts.backoffice', ['title' => 'Import products'])

@section('content')
<p><a href="{{ route('setup.index') }}">&larr; Getting started</a></p>
<h1>Import products</h1>

@if (! $preview)
<div class="gk-grid-3">
  <form class="gk-card" method="post" enctype="multipart/form-data" action="{{ route('setup.import.preview') }}">@csrf
    <div class="gk-field">
      <label for="list">Paste your price list</label>
      <textarea id="list" name="list" rows="12" placeholder="Chicken pilau, 12000&#10;Rolex - 5000&#10;Soda 500ml	2,500">{{ old('list') }}</textarea>
      <p class="gk-help">One item per line: name and price. Copy cells straight from Excel, or a list from WhatsApp. Add a category column if you have one; lines like "DRINKS" on their own start a new category.</p>
    </div>
    <div class="gk-field"><label for="file">Or upload a CSV file</label><input id="file" type="file" name="file" accept=".csv,.txt,.tsv"></div>
    <button class="gk-btn gk-btn-primary">Check my list</button>
  </form>
  <div class="gk-card">
    <h3 style="font-size:16px">Tips</h3>
    <ul class="gk-help" style="padding-left:18px">
      <li>Prices like "UGX 5,000", "5000/=" or "5k" are all fine.</li>
      <li>We spot drinks and bar items from their names, so they go to the bar and not the kitchen.</li>
      <li>Items already on your menu are skipped, so importing twice adds nothing twice.</li>
      <li>You see everything before it is saved.</li>
    </ul>
    <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('setup.import.template') }}">Download a sample sheet</a>
  </div>
</div>
@else
@php $new = collect($preview['rows'])->where('exists', false); @endphp
<div class="gk-card" style="margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
  <div><b>{{ $new->count() }} new items</b> ready to add{{ $new->count() < count($preview['rows']) ? ', '.(count($preview['rows']) - $new->count()).' already on your menu' : '' }}.
    @foreach ($preview['errors'] as $e)<div class="gk-help">{{ $e }}</div>@endforeach</div>
  <div style="display:flex;gap:8px">
    <a class="gk-btn gk-btn-ghost" href="{{ route('setup.import') }}">Change list</a>
    <form method="post" action="{{ route('setup.import.store') }}">@csrf<button class="gk-btn gk-btn-primary" @disabled($new->isEmpty())>Add {{ $new->count() }} items to my menu</button></form>
  </div>
</div>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Name</th><th>Category</th><th>Price</th><th>Take away</th><th>Goes to</th><th></th></tr></thead>
    <tbody>
    @foreach ($preview['rows'] as $r)
      <tr @class(['gk-muted-row' => $r['exists']])>
        <td>{{ $r['name'] }}</td><td>{{ $r['category'] }}</td><td>{{ number_format($r['price'], $r['price'] == floor($r['price']) ? 0 : 2) }}</td>
        <td>{{ number_format($r['take_away'], $r['take_away'] == floor($r['take_away']) ? 0 : 2) }}</td>
        <td>{{ ['food' => 'Kitchen', 'beverage' => 'Drinks', 'bar' => 'Bar'][$r['kind']] }}</td>
        <td>@if ($r['exists'])<span class="gk-badge">Already on menu</span>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
@endif
@endsection
