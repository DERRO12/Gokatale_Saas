@extends('layouts.site', ['title' => ($tag ? $tag.' | ' : '').'Blog: tips for restaurants, bars and shops | '.$platform['name'], 'description' => 'Practical tips for running a restaurant, bar, café, hotel or shop in Uganda: stock, staff, mobile money, kitchen tickets, reports and selling more. From the '.$platform['name'].' team.', 'crumbs' => [['Blog', route('blog.index')]], 'noindex' => $posts->currentPage() > 1])

@section('content')
@include('site.blog._style')
<header class="gk-hero">
  <div class="gk-wrap" style="grid-template-columns:1fr">
    <div style="max-width:820px">
      <div class="gk-crumbs"><a href="{{ route('home') }}">Home</a> &rsaquo; Blog</div>
      <span class="gk-eyebrow">Blog</span>
      <h1>Tips for running a busy restaurant, bar or shop</h1>
      <p class="lead">Short, practical guides on stock, staff, money and selling more, written for businesses in Uganda and East Africa.</p>
    </div>
  </div>
</header>
<section class="gk-section">
  <div class="gk-wrap">
    @if ($tags->count() > 1)
      <nav class="gk-tags" aria-label="Topics">
        <a class="gk-tagpill {{ $tag === '' ? 'on' : '' }}" href="{{ route('blog.index') }}">All</a>
        @foreach ($tags as $t)<a class="gk-tagpill {{ $tag === $t ? 'on' : '' }}" href="{{ route('blog.index', ['tag' => $t]) }}">{{ $t }}</a>@endforeach
      </nav>
    @endif
    <div class="gk-blog-grid">
      @forelse ($posts as $p)
        <a class="gk-post-card" href="{{ route('blog.show', $p->slug) }}">
          <div class="img">@if ($p->coverUrl())<img src="{{ $p->coverUrl() }}" alt="" loading="lazy">@else{{ $p->title }}@endif</div>
          <div class="txt">
            @if ($p->tag)<span><span class="gk-tagpill">{{ $p->tag }}</span></span>@endif
            <h2>{{ $p->title }}</h2>
            <p>{{ $p->excerpt }}</p>
            <span class="gk-post-meta">{{ $p->published_at?->format('j M Y') }} &middot; {{ $p->readingMinutes() }} min read</span>
          </div>
        </a>
      @empty
        <p>No articles yet. Come back soon.</p>
      @endforelse
    </div>
    <div style="margin-top:26px">{{ $posts->links() }}</div>
  </div>
</section>
@include('site._cta')
@endsection
