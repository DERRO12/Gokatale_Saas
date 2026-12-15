@extends('admin.layout', ['title' => 'Blog'])

@section('actions')<form method="post" action="{{ route('admin.blog.ping') }}" style="display:inline" title="Sends every public page (home, business pages, articles) to Bing and the other IndexNow search engines. Google reads the sitemap.">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">Tell search engines about all pages</button></form> <a class="gk-btn gk-btn-primary gk-btn-sm" href="{{ route('admin.blog.create') }}">Write an article</a>@endsection

@section('content')
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Article</th><th>Topic</th><th>Date</th><th>Views</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr>
        <td><b><a href="{{ route('admin.blog.edit', $r) }}">{{ $r->title }}</a></b><br><small class="gk-help">/blog/{{ $r->slug }}</small></td>
        <td>{{ $r->tag }}</td>
        <td>{{ $r->published_at?->format('j M Y') }}</td>
        <td>{{ number_format($r->views) }}</td>
        <td>@if ($r->is_published && $r->published_at && $r->published_at <= now())<span class="gk-badge active">Live</span>@elseif ($r->is_published)<span class="gk-badge">Scheduled</span>@else<span class="gk-badge">Hidden</span>@endif</td>
        <td style="white-space:nowrap"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('admin.blog.edit', $r) }}">Edit</a>
          @if ($r->is_published)<a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('blog.show', $r->slug) }}" target="_blank">View</a>@endif</td>
      </tr>
    @empty
      <tr><td colspan="6" class="gk-help">No articles yet.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
<p class="gk-help" style="margin-top:12px">Articles show on the website at <a href="{{ route('blog.index') }}" target="_blank">/blog</a> and are listed for Google in the sitemap.</p>
@endsection
