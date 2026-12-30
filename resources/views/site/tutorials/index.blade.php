@php
  $schema = [['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Gokatale POS video lessons', 'itemListElement' => $lessons->values()->map(fn ($l, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => $l['url'], 'name' => $l['title']])->all()]];
@endphp
@extends('layouts.site', ['title' => 'POS video tutorials: learn '.$platform['name'].' step by step', 'description' => 'Short free video lessons on running a shop, restaurant or hotel with a POS: add products, sell, track stock and debts, close the till and read your profit.', 'crumbs' => [['Tutorials', route('tutorials.index')]], 'schema' => $schema])

@section('content')
@include('site.tutorials._style')
<header class="gk-hero">
  <div class="gk-wrap" style="grid-template-columns:1fr">
    <div style="max-width:820px">
      <div class="gk-crumbs"><a href="{{ route('home') }}">Home</a> &rsaquo; Tutorials</div>
      <span class="gk-eyebrow">Video tutorials</span>
      <h1>Learn {{ $platform['name'] }} step by step</h1>
      <p class="lead">Free lessons of about one minute each, from opening your account to reading your profit. Follow them in order, or open the one you need.</p>
    </div>
  </div>
</header>
@foreach (config('gokatale_tutorials.groups') as $key => $label)
@continue (! ($list = $lessons->where('group', $key))->count())
<section class="gk-section {{ $loop->even ? 'alt' : '' }}">
  <div class="gk-wrap" style="display:block">
    <div class="gk-section-head"><h2>{{ $label }}</h2></div>
    <div class="gk-blog-grid">@foreach ($list as $l)@include('site.tutorials._card')@endforeach</div>
  </div>
</section>
@endforeach
@include('site._cta')
@endsection
