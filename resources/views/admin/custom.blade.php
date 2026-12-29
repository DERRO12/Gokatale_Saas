@extends('admin.layout', ['title' => 'Custom software'])

@section('content')
<p class="gk-help">People who asked for software of their own on <a href="{{ route('custom') }}" target="_blank">{{ route('custom') }}</a>. The note is only for you.</p>
<div class="gk-tabs" style="margin-top:14px">
  @foreach (['' => 'All'] + \App\Models\CustomRequest::STATUSES as $k => $label)
    <a href="{{ route('admin.custom.index', array_filter(['status' => $k])) }}" @class(['on' => $status === $k])>{{ $label }} <em>{{ number_format($counts[$k] ?? 0) }}</em></a>
  @endforeach
</div>
@forelse ($rows as $r)
  @php $hi = "Hello {$r->name}, this is {$platform['name']}. You asked us about custom software (".mb_strtolower($r->kindLabel()).'). When is a good time to talk about it?'; @endphp
  <article class="gk-card gk-cr">
    <div>
      <header><b>{{ $r->name }}</b>@if ($r->business)<span>{{ $r->business }}</span>@endif <span class="gk-badge {{ ['new' => 'open', 'talking' => 'trial', 'quoted' => 'trial', 'won' => 'active'][$r->status] ?? '' }}">{{ \App\Models\CustomRequest::STATUSES[$r->status] ?? $r->status }}</span></header>
      <p class="gk-help">{{ $r->kindLabel() }} · {{ $r->created_at->format('j M Y, H:i') }}{{ $r->source ? ' · from '.$r->source : '' }}{{ $r->country ? ' ('.$r->country.')' : '' }}</p>
      <p class="gk-cr-text">{{ $r->details }}</p>
      <dl class="gk-dl">
        <dt>Phone</dt><dd>+{{ $r->phone }}</dd>
        @if ($r->email)<dt>Email</dt><dd>{{ $r->email }}</dd>@endif
        <dt>Needed</dt><dd>{{ \App\Models\CustomRequest::WHEN[$r->wanted] ?? 'Not said' }}</dd>
        <dt>Budget</dt><dd>{{ $r->budget ?: 'Not said' }}</dd>
      </dl>
    </div>
    <form method="post" action="{{ route('admin.custom.update', $r) }}">@csrf
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px">
        <a class="gk-btn gk-btn-primary gk-btn-sm" target="_blank" rel="noopener" href="https://wa.me/{{ $r->phone }}?text={{ rawurlencode($hi) }}">WhatsApp</a>
        @if ($r->email)<a class="gk-btn gk-btn-ghost gk-btn-sm" href="mailto:{{ $r->email }}?subject={{ rawurlencode('Your custom software request') }}&amp;body={{ rawurlencode($hi) }}">Email</a>@endif
      </div>
      <div class="gk-field"><label for="st{{ $r->id }}">Status</label><select id="st{{ $r->id }}" name="status">@foreach (\App\Models\CustomRequest::STATUSES as $k => $label)<option value="{{ $k }}" @selected($r->status === $k)>{{ $label }}</option>@endforeach</select></div>
      <div class="gk-field"><label for="nt{{ $r->id }}">Private note</label><textarea id="nt{{ $r->id }}" name="note" rows="3" maxlength="3000" placeholder="Price you gave, what you agreed">{{ $r->note }}</textarea></div>
      <button class="gk-btn gk-btn-ghost gk-btn-sm">Save</button>
    </form>
  </article>
@empty
  <div class="gk-card"><p class="gk-help" style="margin:0">{{ $status === '' ? 'No requests yet. They show here as soon as someone sends the form on the website.' : 'No requests with this status.' }}</p></div>
@endforelse
@include('admin.partials.pager', ['paginator' => $rows])
<style>.gk-cr{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(220px,1fr);gap:28px;margin-bottom:14px}.gk-cr header{display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-size:16px}.gk-cr-text{white-space:pre-line;overflow-wrap:anywhere;margin:12px 0 16px}@media(max-width:860px){.gk-cr{grid-template-columns:1fr;gap:16px}}</style>
@endsection
