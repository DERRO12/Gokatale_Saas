@extends('admin.layout', ['title' => 'Businesses'])

@section('content')
<div class="gk-tabs">
  @foreach (['' => 'All', 'trial' => 'Trial', 'free' => 'Free plan', 'active' => 'Active', 'expired' => 'Expired', 'suspended' => 'Deactivated'] as $k => $label)
    <a href="{{ route('admin.restaurants.index', array_filter(['status' => $k, 'q' => $q, 'kind' => $kind])) }}" @class(['on' => $status === $k])>{{ $label }} <em>{{ number_format($counts[$k] ?? 0) }}</em></a>
  @endforeach
  <a href="{{ route('admin.restaurants.deleted') }}">Deleted <em>{{ number_format($counts['deleted']) }}</em></a>
</div>
<form class="gk-filters" method="get" action="{{ route('admin.restaurants.index') }}">
  <input type="hidden" name="status" value="{{ $status }}">
  <input type="text" name="q" value="{{ $q }}" placeholder="Search name, code, email or phone" style="flex:1;width:auto;min-width:200px">
  <select name="kind" style="width:auto" onchange="this.form.submit()" aria-label="Kind of business"><option value="">Every kind of business</option>
    @foreach (\App\Support\BusinessKind::groups() as $group => $types)<optgroup label="{{ $group }}">@foreach ($types as $k => $label)<option value="{{ $k }}" @selected($kind === $k)>{{ $label }}</option>@endforeach</optgroup>@endforeach</select>
  <button class="gk-btn gk-btn-ghost gk-btn-sm" type="submit">Search</button>
</form>

<form method="post" action="{{ route('admin.restaurants.bulk') }}" id="gk-bulk" onsubmit="return gkBulkConfirm(event)">
  @csrf
  <div class="gk-bulkbar" id="gk-bulkbar" hidden>
    <b><span id="gk-bulk-n">0</span> selected</b>
    <input type="text" name="reason" maxlength="255" placeholder="Reason for deactivating (optional)">
    <label class="gk-check"><input type="checkbox" name="notify[]" value="sms"> SMS owners</label>
    <label class="gk-check"><input type="checkbox" name="notify[]" value="email"> Email owners</label>
    <button class="gk-btn gk-btn-primary gk-btn-sm" name="action" value="activate">Activate</button>
    <button class="gk-btn gk-btn-danger gk-btn-sm" name="action" value="deactivate">Deactivate</button>
  </div>
  <div class="gk-table-wrap">
    <table class="gk-table">
      <thead><tr><th style="width:34px"><input type="checkbox" onclick="document.querySelectorAll('.gk-pick').forEach(c => c.checked = this.checked); gkBulk()" aria-label="Select all"></th>
        <th>Business</th><th>Kind</th><th>Owner</th><th>Plan</th><th>Status</th><th>Paid until</th><th>Joined</th><th style="text-align:right">Account</th></tr></thead>
      <tbody>
      @forelse ($rows as $r)
        @php $off = $r->subscription_status === 'suspended'; @endphp
        <tr @class(['gk-row-off' => $off])>
          <td><input type="checkbox" class="gk-pick" name="ids[]" value="{{ $r->id }}" form="gk-bulk" onchange="gkBulk()"></td>
          <td><a href="{{ route('admin.restaurants.show', $r) }}"><b>{{ $r->business_name }}</b></a><br><small class="gk-help">{{ $r->slug }}</small></td>
          <td>{{ \App\Support\BusinessKind::label(\App\Support\BusinessKind::of($r)) }}</td>
          <td>{{ $r->owner_name }}<br><small class="gk-help">{{ $r->owner_phone }}</small></td>
          <td>{{ $r->plan?->plan_name ?? '-' }}</td>
          <td><span class="gk-badge {{ $r->subscription_status }}">{{ $off ? 'Deactivated' : ucfirst($r->subscription_status) }}</span>
            @if ($off && $r->gk_suspend_reason)<br><small class="gk-help">{{ $r->gk_suspend_reason }}</small>@endif</td>
          <td>{{ $r->subscription_ends_at?->format('j M Y') ?? '-' }}</td>
          <td>{{ $r->created_date ? \Carbon\Carbon::parse($r->created_date)->format('j M Y') : '-' }}</td>
          <td style="text-align:right">
            <button type="submit" form="gk-one-{{ $r->id }}" class="gk-switch {{ $off ? '' : 'on' }}" title="{{ $off ? 'Activate' : 'Deactivate' }} {{ $r->business_name }}"><i></i><span>{{ $off ? 'Off' : 'On' }}</span></button>
          </td>
        </tr>
      @empty
        <tr><td colspan="9" class="gk-help">No businesses match.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</form>
@foreach ($rows as $r)
  @php $off = $r->subscription_status === 'suspended'; @endphp
  <form id="gk-one-{{ $r->id }}" method="post" action="{{ route($off ? 'admin.restaurants.reactivate' : 'admin.restaurants.suspend', $r) }}" hidden
    onsubmit="return confirm('{{ $off ? 'Activate' : 'Deactivate' }} {{ addslashes($r->business_name) }}?{{ $off ? '' : ' Its staff and devices will be logged out.' }}')">@csrf</form>
@endforeach
@include('admin.partials.pager', ['paginator' => $rows])

<style>.gk-bulkbar[hidden]{display:none}</style>
<script>
function gkBulk() {
  var n = document.querySelectorAll('.gk-pick:checked').length;
  document.getElementById('gk-bulk-n').textContent = n;
  document.getElementById('gk-bulkbar').hidden = n === 0;
}
function gkBulkConfirm(e) {
  var act = e.submitter && e.submitter.value, n = document.querySelectorAll('.gk-pick:checked').length;
  return confirm((act === 'deactivate' ? 'Deactivate ' : 'Activate ') + n + (n === 1 ? ' business?' : ' businesses?') + (act === 'deactivate' ? ' Their staff and devices will be logged out.' : ''));
}
</script>
@endsection
