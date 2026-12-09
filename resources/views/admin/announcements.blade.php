@extends('admin.layout', ['title' => 'News and updates'])

@section('content')
<div class="gk-grid-3">
  <div class="gk-table-wrap">
    <table class="gk-table">
      <thead><tr><th>Title</th><th>Type</th><th>Shows</th><th>Status</th><th></th></tr></thead>
      <tbody>
      @forelse ($rows as $r)
        <tr>
          <td><b>{{ $r->title }}</b><br><small class="gk-help">{{ Str::limit((string) $r->body, 90) }}</small></td>
          <td>{{ $r->level }}</td>
          <td>{{ $r->starts_at?->toDateString() ?? 'now' }} to {{ $r->ends_at?->toDateString() ?? 'until hidden' }}</td>
          <td>@if ($r->is_active)<span class="gk-badge active">Active</span>@else<span class="gk-badge">Hidden</span>@endif</td>
          <td>@if ($r->is_active)<form method="post" action="{{ route('admin.announcements.hide', $r) }}">@csrf @method('DELETE')<button class="gk-btn gk-btn-ghost gk-btn-sm">Hide</button></form>@endif</td>
        </tr>
      @empty
        <tr><td colspan="5" class="gk-help">No news yet. Posts show inside every restaurant's back office and apps.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <form class="gk-card" method="post" action="{{ route('admin.announcements.store') }}">@csrf
    <h3 style="font-size:16px">Post news or an update</h3>
    <div class="gk-field"><label>Title</label><input type="text" name="title" value="{{ old('title') }}" required></div>
    <div class="gk-field"><label>Message</label><textarea name="body" rows="4">{{ old('body') }}</textarea></div>
    <div class="gk-field"><label>Type</label><select name="level"><option value="info">Information</option><option value="warning">Warning</option><option value="success">Good news</option></select></div>
    <div class="gk-row">
      <div class="gk-field"><label>From</label><input type="date" name="starts_at"></div>
      <div class="gk-field"><label>Until</label><input type="date" name="ends_at"></div>
    </div>
    <button class="gk-btn gk-btn-primary gk-btn-block">Publish</button>
  </form>
</div>
@endsection
