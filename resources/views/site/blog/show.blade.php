@php
  $schema = [[
    '@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post->title, 'description' => $post->excerpt,
    'datePublished' => $post->published_at?->toAtomString(), 'dateModified' => $post->updated_at?->toAtomString(),
    'author' => ['@type' => 'Organization', 'name' => $post->author ?: $platform['name']],
    'publisher' => ['@id' => url('/').'#org'], 'mainEntityOfPage' => route('blog.show', $post->slug),
  ] + array_filter(['image' => $post->coverUrl()])];
@endphp
@extends('layouts.site', ['title' => $post->title.' | '.$platform['name'], 'description' => $post->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($post->html()), 155), 'crumbs' => [['Blog', route('blog.index')], [$post->title, route('blog.show', $post->slug)]], 'schema' => $schema, 'image' => $post->coverUrl(), 'ogType' => 'article', 'ogExtra' => array_filter(['article:published_time' => $post->published_at?->toAtomString(), 'article:modified_time' => $post->updated_at?->toAtomString()])])

@section('content')
@include('site.blog._style')
<header class="gk-hero">
  <div class="gk-wrap" style="grid-template-columns:1fr">
    <div style="max-width:820px">
      <div class="gk-crumbs"><a href="{{ route('home') }}">Home</a> &rsaquo; <a href="{{ route('blog.index') }}">Blog</a></div>
      @if ($post->tag)<a class="gk-eyebrow" href="{{ route('blog.index', ['tag' => $post->tag]) }}">{{ $post->tag }}</a>@endif
      <h1>{{ $post->title }}</h1>
      <p class="lead">{{ $post->excerpt }}</p>
      <div class="gk-hero-note">{{ $post->author ?: $platform['name'] }} &middot; {{ $post->published_at?->format('j F Y') }} &middot; {{ $post->readingMinutes() }} min read</div>
    </div>
  </div>
</header>
<section class="gk-section">
  <div class="gk-wrap" style="display:block">
    @if ($post->coverUrl())<div class="gk-article-cover"><img src="{{ $post->coverUrl() }}" alt="{{ $post->title }}"></div>@endif
    <article class="gk-article">{!! $post->html() !!}</article>
  </div>
</section>
@if ($more->count())
<section class="gk-section alt">
  <div class="gk-wrap" style="display:block">
    <div class="gk-section-head"><h2>Read next</h2></div>
    <div class="gk-blog-grid">
      @foreach ($more as $p)
        <a class="gk-post-card" href="{{ route('blog.show', $p->slug) }}">
          <div class="img">@if ($p->coverUrl())<img src="{{ $p->coverUrl() }}" alt="" loading="lazy">@else{{ $p->title }}@endif</div>
          <div class="txt"><h3>{{ $p->title }}</h3><p>{{ $p->excerpt }}</p></div>
        </a>
      @endforeach
    </div>
  </div>
</section>
@endif
@include('site._cta')
@endsection
