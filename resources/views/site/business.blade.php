@php
  $crumbs = [[$page['title'], url($slug)]];
  $shotsFor = $page['shots'] ?? (($page['type'] ?? null) === 'retail' ? 'retail' : 'food');
  $shot = \App\Http\Controllers\Site\SeoController::shots($shotsFor)[0] ?? null;
  $typeLabel = $page['type'] ? ($types[$page['type']]['label'] ?? 'restaurants') : null;
  $schema = [
    \App\Http\Controllers\Site\SeoController::softwareSchema($plans, $platform['name'] . ($typeLabel ? ' for ' . $typeLabel : ''), $platform['currency'], $page['description'], $shotsFor),
    \App\Http\Controllers\Site\SeoController::faqSchema($page['faq']),
  ];
@endphp
@extends('layouts.site', ['title' => $page['title'] . ' | ' . $platform['name'], 'description' => $page['description'], 'crumbs' => $crumbs, 'schema' => $schema, 'image' => $shot['url'] ?? null, 'imageAlt' => $shot['alt'] ?? null])

@section('content')
<header class="gk-hero">
  <div class="gk-wrap" style="grid-template-columns:1fr">
    <div style="max-width:820px">
      <div class="gk-crumbs"><a href="{{ route('home') }}">Home</a> &rsaquo; {{ $page['title'] }}</div>
      <span class="gk-eyebrow">{{ $page['title'] }}</span>
      <h1>{{ $page['h1'] }}</h1>
      <p class="lead">{{ $page['intro'] }}</p>
      <div class="gk-hero-cta">
        @php($gkFree = $plans->first(fn ($p) => $p->isFree()))
        <a class="gk-btn gk-btn-primary" href="{{ $gkFree ? route('signup', ['plan' => $gkFree->id]) : route('signup') }}">{{ $gkFree ? 'Start free' : 'Start your free trial' }}</a>
        <a class="gk-btn gk-btn-ghost" href="#pricing">See pricing</a>
      </div>
      <div class="gk-hero-note">{{ $gkFree ? 'Free plan with no end date. No card needed.' : 'No card needed. Your menu, tables and till are set up for you.' }}</div>
      <div class="gk-trust"><span>Works offline</span><span>Mobile money ready</span><span>Local WhatsApp support</span></div>
    </div>
  </div>
</header>

<section class="gk-section" id="features">
  <div class="gk-wrap">
    <div class="gk-section-head">
      <h2>What you get</h2>
      <p>Everything below is included and connected: the till, the kitchen, stock and reports share the same data.</p>
    </div>
    <div class="gk-features">
      @foreach ($page['features'] as [$h, $t])
      <div class="gk-feature"><div class="ico">&#10003;</div><h3>{{ $h }}</h3><p>{{ $t }}</p></div>
      @endforeach
    </div>
  </div>
</section>

@include('site._shots', ['shotsFor' => $shotsFor, 'shotsTitle' => 'What it looks like'])

<section class="gk-section alt">
  <div class="gk-wrap">
    <div class="gk-section-head">
      <h2>Use it anywhere</h2>
      <p>In the browser on any phone, tablet or laptop, on the Windows till app that keeps selling offline, or on Android.</p>
    </div>
    @include('site._download-buttons')
  </div>
</section>

@include('site._pricing')

<section class="gk-section alt" id="faq">
  <div class="gk-wrap">
    <div class="gk-section-head"><h2>Questions</h2></div>
    <div class="gk-faq">
      @foreach ($page['faq'] as [$q, $a])<details><summary>{{ $q }}</summary><p>{{ $a }}</p></details>
      @endforeach
    </div>
  </div>
</section>

<section class="gk-section">
  <div class="gk-wrap">
    <div class="gk-section-head"><h2>Also made for</h2></div>
    <nav class="gk-other-types" aria-label="Other kinds of business">
      @foreach ($others as $s => $o)<a href="{{ url($s) }}">{{ $o['title'] }}</a>@endforeach
    </nav>
  </div>
</section>

@include('site._cta')
@endsection
