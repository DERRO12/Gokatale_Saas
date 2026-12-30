{{-- Shared look of the Terms and Privacy pages. Sections come from the page itself. --}}
@include('site.blog._style')
<header class="gk-hero">
  <div class="gk-wrap" style="grid-template-columns:1fr">
    <div style="max-width:820px">
      <div class="gk-crumbs"><a href="{{ route('home') }}">Home</a> &rsaquo; {{ $h1 }}</div>
      <h1>{{ $h1 }}</h1>
      <p class="lead">{{ $lead }}</p>
      <div class="gk-hero-note">Last changed: {{ $changed }}</div>
    </div>
  </div>
</header>
