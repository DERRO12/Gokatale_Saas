@extends('admin.layout', ['title' => 'What visitors need'])

@section('content')
<p class="gk-help">Answers from the questions on <a href="{{ route('start') }}" target="_blank">{{ route('start') }}</a>, and every sign-up.
  To see which posts and ads bring people, end the links you share with a name, for example <b>{{ route('start') }}?utm_source=tiktok</b> or <b>?utm_source=facebook&amp;utm_campaign=shops</b>.</p>
<form method="get" style="display:flex;gap:8px;margin:14px 0">
  @foreach ($periods as $d => $label)<button class="gk-btn gk-btn-sm {{ $d === $days ? 'gk-btn-primary' : 'gk-btn-ghost' }}" name="days" value="{{ $d }}">{{ $label }}</button>@endforeach
</form>
<p><b>{{ number_format($total) }}</b> {{ Str::plural('visitor', $total) }} answered or signed up, and <b>{{ number_format($signed) }}</b> became a business.</p>
@if ($follow->isNotEmpty())
<h2 style="font-size:18px">Asked us to write to them ({{ $follow->count() }})</h2>
<div class="gk-table-wrap" style="margin-bottom:20px"><table class="gk-table">
  <thead><tr><th>When</th><th>Name</th><th>Business</th><th>Problem</th><th>From</th><th></th></tr></thead>
  <tbody>@foreach ($follow as $r)
    @php
      $for = in_array($r->business_kind, [null, 'other'], true) ? 'your business' : 'your business ('.mb_strtolower($kind($r->business_kind)).')';
      $pt = config("gokatale.problems.{$r->problem}.title");
      $hi = "Hello {$r->contact_name}, this is {$platform['name']}. You asked us to write to you about {$for}. ".($pt ? 'We can help you '.lcfirst($pt).'. ' : '').'When is a good time to show you?';
    @endphp
    <tr><td>{{ $r->updated_at->format('j M, H:i') }}</td><td><b>{{ $r->contact_name }}</b><br>+{{ $r->contact_phone }}</td><td>{{ $kind($r->business_kind) }}</td><td>{{ config("gokatale.problems.{$r->problem}.label") ?? '-' }}</td><td>{{ $r->source ?: '-' }}</td>
      <td style="display:flex;gap:6px"><a class="gk-btn gk-btn-primary gk-btn-sm" target="_blank" rel="noopener" href="https://wa.me/{{ $r->contact_phone }}?text={{ rawurlencode($hi) }}">WhatsApp</a>
        <form method="post" action="{{ route('admin.leads.contacted', $r) }}">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">Done</button></form></td></tr>
  @endforeach</tbody>
</table></div>
@endif
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-bottom:20px">
  @foreach ($tables as $title => $counts)
  <div class="gk-table-wrap"><table class="gk-table">
    <thead><tr><th>{{ $title }}</th><th>Visitors</th><th>Signed up</th></tr></thead>
    <tbody>@forelse ($counts as $r)<tr><td>{{ $r['label'] }}</td><td>{{ number_format($r['n']) }}</td><td>{{ number_format($r['s']) }}</td></tr>@empty<tr><td colspan="3">Nothing yet.</td></tr>@endforelse</tbody>
  </table></div>
  @endforeach
</div>
<div class="gk-table-wrap"><table class="gk-table">
  <thead><tr><th>When</th><th>Needs</th><th>Business</th><th>Problem</th><th>From</th><th>Signed up as</th></tr></thead>
  <tbody>
  @forelse ($rows as $r)
    <tr><td>{{ $r->created_at->format('j M, H:i') }}</td><td>{{ config("gokatale.goals.{$r->goal}.label") ?? '-' }}</td><td>{{ $r->business_kind ? $kind($r->business_kind) : '-' }}</td>
      <td>{{ config("gokatale.problems.{$r->problem}.label") ?? '-' }}</td><td>{{ $r->source ?: '-' }}{{ $r->country ? ' ('.$r->country.')' : '' }}</td>
      <td>@if ($r->company_id)<a href="{{ route('admin.restaurants.show', $r->company_id) }}">{{ $names[$r->company_id] ?? '#'.$r->company_id }}</a>@else-@endif</td></tr>
  @empty<tr><td colspan="6">Nobody has answered yet.</td></tr>
  @endforelse
  </tbody>
</table></div>
@endsection
