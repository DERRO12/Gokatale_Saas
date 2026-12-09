@extends('admin.layout', ['title' => 'Support tickets'])

@section('content')
<form class="gk-filters" method="get" action="{{ route('admin.tickets.index') }}">
  <select name="status" onchange="this.form.submit()">
    <option value="">Not closed</option>
    @foreach (['open', 'pending', 'answered', 'closed'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach
  </select>
</form>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>#</th><th>Subject</th><th>Restaurant</th><th>Category</th><th>Priority</th><th>Status</th><th>Last reply</th></tr></thead>
    <tbody>
    @forelse ($rows as $t)
      <tr>
        <td>{{ $t->id }}</td>
        <td><a href="{{ route('admin.tickets.show', $t) }}"><b>{{ $t->subject }}</b></a></td>
        <td>{{ $t->company?->business_name }}</td>
        <td>{{ $t->category }}</td>
        <td>{{ $t->priority }}</td>
        <td><span class="gk-badge {{ $t->status }}">{{ ucfirst($t->status) }}</span></td>
        <td>{{ $t->last_reply_at }} <small class="gk-help">{{ $t->last_reply_by }}</small></td>
      </tr>
    @empty
      <tr><td colspan="7" class="gk-help">No tickets here.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
@endsection
