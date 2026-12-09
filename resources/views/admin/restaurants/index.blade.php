@extends('admin.layout', ['title' => 'Restaurants'])

@section('content')
<form class="gk-filters" method="get" action="{{ route('admin.restaurants.index') }}">
  <input type="text" name="q" value="{{ $q }}" placeholder="Name, code, email or phone">
  <select name="status">
    <option value="">All statuses</option>
    @foreach (['trial', 'active', 'expired', 'suspended'] as $s)
      <option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>
    @endforeach
  </select>
  <button class="gk-btn gk-btn-ghost gk-btn-sm" type="submit">Filter</button>
  <span class="gk-help" style="align-self:center">{{ number_format($rows->total()) }} restaurants</span>
</form>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Restaurant</th><th>Code</th><th>Owner</th><th>Plan</th><th>Status</th><th>Paid until</th><th>Joined</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr>
        <td><a href="{{ route('admin.restaurants.show', $r) }}"><b>{{ $r->business_name }}</b></a></td>
        <td>{{ $r->slug }}</td>
        <td>{{ $r->owner_name }}<br><small class="gk-help">{{ $r->owner_phone }}</small></td>
        <td>{{ $r->plan?->plan_name ?? '-' }}</td>
        <td><span class="gk-badge {{ $r->subscription_status }}">{{ ucfirst($r->subscription_status) }}</span></td>
        <td>{{ $r->subscription_ends_at?->format('j M Y') ?? '-' }}</td>
        <td>{{ $r->created_date ? \Carbon\Carbon::parse($r->created_date)->format('j M Y') : '-' }}</td>
      </tr>
    @empty
      <tr><td colspan="7" class="gk-help">No restaurants match.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>
@include('admin.partials.pager', ['paginator' => $rows])
@endsection
