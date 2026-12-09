@extends('admin.layout', ['title' => 'Messages to clients'])

@section('content')
@if (! $emailReady || ! $smsReady)
  <div class="gk-alert gk-alert-error">
    {{ ! $emailReady ? 'Email' : '' }}{{ ! $emailReady && ! $smsReady ? ' and ' : '' }}{{ ! $smsReady ? 'SMS' : '' }} not set up yet.
    Add the Gmail app password and EgoSMS details in <a href="{{ route('admin.settings.edit') }}">Platform settings</a>.
  </div>
@endif
<div class="gk-grid-3">
  <div>
    <h3 style="font-size:16px">Recently sent</h3>
    <div class="gk-table-wrap">
      <table class="gk-table">
        <thead><tr><th>When</th><th>Restaurant</th><th>By</th><th>Message</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($history as $m)
          <tr>
            <td>{{ \Carbon\Carbon::parse($m->created_at)->format('j M H:i') }}</td>
            <td>@if ($m->company_id)<a href="{{ route('admin.restaurants.show', $m->company_id) }}">{{ $m->business_name }}</a>@endif<br><small class="gk-help">{{ $m->recipient }}</small></td>
            <td>{{ strtoupper($m->channel) }}<br><small class="gk-help">{{ $m->kind }}</small></td>
            <td>@if ($m->subject)<b>{{ $m->subject }}</b><br>@endif<small>{{ Str::limit($m->body, 90) }}</small></td>
            <td><span class="gk-badge {{ $m->status === 'sent' ? 'active' : 'expired' }}" title="{{ $m->error }}">{{ ucfirst($m->status) }}</span></td>
          </tr>
        @empty
          <tr><td colspan="5" class="gk-help">Nothing sent yet.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <form class="gk-card" method="post" action="{{ route('admin.messages.send') }}" onsubmit="return confirm('Send this message now?')">@csrf
    <h3 style="font-size:16px">New message</h3>
    <div class="gk-field"><label for="audience">Send to</label>
      <select id="audience" name="audience" onchange="document.getElementById('one').style.display = this.value === 'one' ? 'block' : 'none'">
        @foreach ($audiences as $k => $label)<option value="{{ $k }}" @selected(old('audience', $selected ? 'one' : 'all') === $k)>{{ $label }}</option>@endforeach
      </select>
    </div>
    <div class="gk-field" id="one" style="display:{{ old('audience', $selected ? 'one' : 'all') === 'one' ? 'block' : 'none' }}"><label for="company_id">Restaurant</label>
      <select id="company_id" name="company_id">
        @foreach ($restaurants as $r)<option value="{{ $r->id }}" @selected((int) old('company_id', $selected) === $r->id)>{{ $r->business_name }} ({{ $r->slug }})</option>@endforeach
      </select>
    </div>
    <div class="gk-field"><label>Send by</label>
      <label style="display:inline-flex;gap:6px;align-items:center;font-weight:500;margin-right:16px"><input type="checkbox" name="channels[]" value="email" @checked(in_array('email', old('channels', ['email'])))> Email</label>
      <label style="display:inline-flex;gap:6px;align-items:center;font-weight:500"><input type="checkbox" name="channels[]" value="sms" @checked(in_array('sms', old('channels', [])))> SMS</label>
    </div>
    <div class="gk-field"><label for="subject">Email subject</label><input id="subject" type="text" name="subject" value="{{ old('subject') }}" maxlength="150"></div>
    <div class="gk-field"><label for="body">Message</label>
      <textarea id="body" name="body" rows="6" maxlength="2000" required oninput="document.getElementById('smslen').textContent = this.value.length + ' characters, about ' + Math.max(1, Math.ceil(this.value.length / 160)) + ' SMS each'">{{ old('body', "Hello {owner},\n\n") }}</textarea>
      <p class="gk-help" id="smslen">SMS are 160 characters each.</p>
      <p class="gk-help">Each restaurant's details fill in: {{ implode(' ', $placeholders) }}</p>
    </div>
    <button class="gk-btn gk-btn-primary gk-btn-block">Send</button>
  </form>
</div>
@endsection
