@extends('layouts.backoffice', ['title' => 'Ticket #'.$t->id])

@section('content')
@php $lbl = ['open' => 'Waiting for support', 'pending' => 'Being worked on', 'answered' => 'Support replied', 'closed' => 'Closed'][$t->status] ?? $t->status; @endphp
<p style="margin:0 0 12px"><a href="{{ route('support.index') }}">&larr; All my tickets</a></p>
<div class="gk-sup">
  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h2 style="margin:0 0 4px;font-size:20px">{{ $t->subject }}</h2>
      <p class="gk-help" style="margin:0 0 16px">{{ $categories[$t->category] ?? ucfirst($t->category) }} &middot; {{ ucfirst($t->priority) }} priority &middot; opened {{ $t->created_at?->format('j M Y, H:i') }}</p>
      @foreach ($t->messages as $m)
        <div class="gk-msg {{ $m->is_staff ? 'staff' : '' }}">
          <div class="meta">{{ $m->is_staff ? 'Support team' : ($m->user?->full_name ?: 'You') }} &middot; {{ \Illuminate\Support\Carbon::parse($m->created_at)->format('j M, H:i') }}</div>
          {!! nl2br(e($m->body)) !!}
          @if ($m->attachment)<div style="margin-top:8px"><a href="{{ asset('storage/'.$m->attachment) }}" target="_blank" rel="noopener">&#128206; {{ basename($m->attachment) }}</a></div>@endif
        </div>
      @endforeach
    </div>
    <form class="gk-card" method="post" action="{{ route('support.reply', $t->id) }}" enctype="multipart/form-data">@csrf
      <div class="gk-field"><label>{{ $t->status === 'closed' ? 'Write to open this ticket again' : 'Reply' }}</label><textarea name="message" rows="4" maxlength="5000"></textarea></div>
      <div class="gk-field"><label>Screenshot or file (optional)</label><input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.csv,.xlsx,.docx"></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button class="gk-btn gk-btn-primary">Send reply</button>
        @if ($t->status !== 'closed')<button class="gk-btn gk-btn-ghost" name="close" value="1" formnovalidate onclick="return confirm('Close this ticket? You can reply later to open it again.')">My problem is solved, close it</button>@endif
      </div>
    </form>
  </div>
  <div><div class="gk-card"><span class="gk-sup-st {{ $t->status }}">{{ $lbl }}</span><p class="gk-help" style="margin:12px 0 0">You will see our replies here. The Help and support menu shows when a ticket has a new reply.</p></div></div>
</div>
@endsection
