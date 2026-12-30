@extends('admin.layout', ['title' => 'Platform settings'])

@section('content')
<div class="gk-grid-3">
  <form class="gk-card" method="post" action="{{ route('admin.settings.update') }}">@csrf @method('PUT')
    @foreach ($sections as $section => $fields)
      <h3 style="font-size:16px;margin-top:{{ $loop->first ? 0 : 26 }}px">{{ $section }}</h3>
      @foreach ($fields as $k => [$label, $rules, $type])
        <div class="gk-field">
          <label for="{{ $k }}">{{ $label }}</label>
          @if ($type === 'textarea')
            <textarea id="{{ $k }}" name="{{ $k }}" rows="3">{{ old($k, $values[$k]) }}</textarea>
          @elseif ($type === 'select')
            @php $opts = explode(',', substr(collect($rules)->first(fn ($x) => is_string($x) && str_starts_with($x, 'in:')), 3)); @endphp
            <select id="{{ $k }}" name="{{ $k }}">@foreach ($opts as $o)<option value="{{ $o }}" @selected(old($k, $values[$k]) === $o)>{{ $o }}</option>@endforeach</select>
          @elseif ($type === 'secret')
            <input id="{{ $k }}" type="password" name="{{ $k }}" autocomplete="new-password" placeholder="{{ $saved[$k] ? 'Saved. Type a new one to replace it' : 'Not set yet' }}">
          @else
            <input id="{{ $k }}" type="{{ $type }}" name="{{ $k }}" value="{{ old($k, $values[$k]) }}">
          @endif
        </div>
      @endforeach
    @endforeach
    <p class="gk-help">Passwords and API keys are stored encrypted and never shown again.</p>
    <button class="gk-btn gk-btn-primary">Save settings</button>
  </form>

  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Gmail set-up</h3>
      <ol class="gk-help" style="padding-left:18px;margin:0 0 10px">
        <li>Turn on 2-Step Verification on the Gmail account.</li>
        <li>Open <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">myaccount.google.com/apppasswords</a>, create one named "Gokatale", and copy the 16 letters.</li>
        <li>Paste them as the app password here and save. Gmail sends up to about 500 emails a day.</li>
      </ol>
      <span class="gk-badge {{ $emailReady && ! $emailBlocked ? 'active' : 'pending' }}">{{ $emailBlocked ? 'Email is set up, but this server cannot reach the mail server' : ($emailReady ? 'Email is set up' : 'Email not set up') }}</span>
      <form method="post" action="{{ route('admin.settings.test-email') }}" style="display:flex;gap:8px;margin-top:12px">@csrf
        <input type="email" name="to" placeholder="Send a test to..." required value="{{ old('to', $values['support_email']) }}"><button class="gk-btn gk-btn-ghost gk-btn-sm">Test</button>
      </form>
    </div>
    <div class="gk-card">
      <h3 style="font-size:16px">EgoSMS set-up</h3>
      <p class="gk-help">Use the username and password (API key) from EgoSMS, under Settings, API Settings. Messages show your approved sender ID, or "EgoSMS" if none is set.</p>
      <span class="gk-badge {{ $smsReady ? 'active' : 'pending' }}">{{ $smsReady ? 'SMS is set up' : 'SMS not set up' }}</span>
      <form method="post" action="{{ route('admin.settings.sms-balance') }}" style="margin-top:12px">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">Check connection and balance</button></form>
    </div>
    <div class="gk-card">
      <h3 style="font-size:16px">WhatsApp (Twilio) set-up</h3>
      <ol class="gk-help" style="padding-left:18px;margin:0 0 10px">
        <li>In the Twilio Console, copy the <b>Account SID</b> and <b>Auth Token</b> into the WhatsApp (Twilio) fields and save.</li>
        <li>Sender: your approved WhatsApp number, or the Sandbox number +14155238886 for testing.</li>
        <li>Sandbox only: each phone that should receive messages first sends the join code (Twilio Console, Messaging, Try WhatsApp) to +14155238886.</li>
      </ol>
      <span class="gk-badge {{ $waReady ? 'active' : 'pending' }}">{{ $waReady ? 'WhatsApp is set up' : 'WhatsApp not set up' }}</span>
      <form method="post" action="{{ route('admin.settings.test-whatsapp') }}" style="display:flex;gap:8px;margin-top:12px">@csrf
        <input type="tel" name="wa_to" placeholder="Send a test to +256…" required value="{{ old('wa_to') }}"><button class="gk-btn gk-btn-ghost gk-btn-sm">Test</button>
      </form>
      <p class="gk-help" style="margin-top:10px">Used for: new WhatsApp order alerts to the business, order updates to customers, and, if you choose whatsapp below, reminders and daily summaries. WhatsApp only delivers free-form messages to people who wrote to your sender in the last 24 hours; for the rest Twilio needs approved templates.</p>
    </div>
  </div>
</div>
@endsection
