@extends('layouts.backoffice', ['title' => 'Help and support'])

@section('content')
<div class="gk-sup">
  <div>
    <div class="gk-card">
      <h2 style="margin:0 0 4px;font-size:20px">Ask for help</h2>
      <p class="gk-help" style="margin:0 0 16px">Tell us what happened and what you expected. Our team replies on this page, and you can add a screenshot.</p>
      <form method="post" action="{{ route('support.store') }}" enctype="multipart/form-data">@csrf
        <div class="gk-field"><label>Subject</label><input type="text" name="subject" maxlength="190" required value="{{ old('subject', request('subject')) }}" placeholder="For example: receipt printer is not printing"></div>
        <div class="gk-sup-two">
          <div class="gk-field"><label>Topic</label><select name="category">@foreach ($categories as $k => $l)<option value="{{ $k }}" @selected(old('category', request('category')) === $k)>{{ $l }}</option>@endforeach</select></div>
          <div class="gk-field"><label>How urgent?</label><select name="priority">
            <option value="low" @selected(old('priority') === 'low')>Low: when you can</option>
            <option value="normal" @selected(old('priority', 'normal') === 'normal')>Normal</option>
            <option value="high" @selected(old('priority') === 'high')>High: it slows my work</option>
            <option value="urgent" @selected(old('priority') === 'urgent')>Urgent: I can't sell</option>
          </select></div>
        </div>
        <div class="gk-field"><label>Message</label><textarea name="message" rows="6" maxlength="5000" required>{{ old('message') }}</textarea></div>
        <div class="gk-field"><label>Screenshot or file (optional, up to 5 MB)</label><input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.csv,.xlsx,.docx"></div>
        <button class="gk-btn gk-btn-primary">Send ticket</button>
      </form>
    </div>
  </div>
  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="margin:0 0 12px;font-size:17px">My tickets</h3>
      @forelse ($rows as $r)
        <a class="gk-sup-row" href="{{ route('support.show', $r->id) }}">
          <span><b>#{{ $r->id }} {{ $r->subject }}</b><small>{{ $categories[$r->category] ?? ucfirst($r->category) }} &middot; {{ optional($r->last_reply_at ?? $r->created_at)->diffForHumans() }}</small></span>
          @php $lbl = ['open' => 'Waiting for support', 'pending' => 'Being worked on', 'answered' => 'Support replied', 'closed' => 'Closed'][$r->status] ?? $r->status; @endphp
          <span class="gk-sup-st {{ $r->status }}">{{ $lbl }}</span>
        </a>
      @empty
        <p class="gk-help" style="margin:0">No tickets yet.</p>
      @endforelse
    </div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="margin:0 0 8px;font-size:17px">Need something made for you?</h3>
      <p class="gk-help" style="margin:0 0 12px">A website, an app or extra parts in {{ \App\Models\PlatformSetting::read('platform_name') ?: 'Gokatale' }}. Tell us what it should do.</p>
      <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('custom', ['kind' => 'gokatale']) }}" target="_blank">Ask for custom software</a>
    </div>
    @if ($whatsapp || $email)
    <div class="gk-card">
      <h3 style="margin:0 0 8px;font-size:17px">Other ways to reach us</h3>
      @if ($whatsapp)<p style="margin:0 0 8px"><a class="gk-btn gk-btn-sm" style="background:#25d366;color:#fff!important" target="_blank" rel="noopener" href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Hello, I need help with '.$company) }}">Chat on WhatsApp</a></p>@endif
      @if ($email)<p class="gk-help" style="margin:0">Email: <a href="mailto:{{ $email }}">{{ $email }}</a></p>@endif
    </div>
    @endif
  </div>
</div>
@endsection
