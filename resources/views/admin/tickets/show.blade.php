@extends('admin.layout', ['title' => 'Ticket #' . $t->id])

@section('content')
@php $wa = preg_replace('/\D/', '', (string) $t->company?->owner_phone); @endphp
<div class="gk-grid-3">
  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:18px">{{ $t->subject }}</h3>
      <p class="gk-help">{{ $t->company?->business_name }} ({{ $t->company?->slug }}) &middot; {{ $t->category }} &middot; {{ $t->priority }} priority &middot; opened {{ $t->created_at }}</p>
      @foreach ($t->messages as $m)
        <div class="gk-msg {{ $m->is_staff ? 'staff' : '' }}">
          <div class="meta">{{ $m->is_staff ? 'Support' : $m->user?->full_name }} &middot; {{ $m->created_at }}</div>
          {!! nl2br(e($m->body)) !!}
          @if ($m->attachment)<div style="margin-top:8px"><a href="{{ asset('storage/'.$m->attachment) }}" target="_blank" rel="noopener">&#128206; {{ basename($m->attachment) }}</a></div>@endif
        </div>
      @endforeach
    </div>
    <form class="gk-card" method="post" action="{{ route('admin.tickets.reply', $t) }}">@csrf
      <div class="gk-field"><label>Reply</label><textarea name="body" rows="5"></textarea></div>
      <div style="display:flex;gap:8px;align-items:center">
        <select name="status" style="width:auto"><option value="answered">Mark answered</option><option value="pending">Mark pending</option><option value="closed">Close ticket</option><option value="open">Keep open</option></select>
        <button class="gk-btn gk-btn-primary">Send</button>
      </div>
    </form>
  </div>
  <div class="gk-card">
    <span class="gk-badge {{ $t->status }}">{{ ucfirst($t->status) }}</span>
    <p style="margin-top:14px"><a href="{{ route('admin.restaurants.show', $t->company_id) }}">Open restaurant</a></p>
    @if ($wa)<a class="gk-btn gk-btn-sm" style="background:#25d366;color:#fff!important" target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hello from ' . $platform['name'] . ' support about ticket #' . $t->id . ': ' . $t->subject) }}">Continue on WhatsApp</a>@endif
  </div>
</div>
@endsection
