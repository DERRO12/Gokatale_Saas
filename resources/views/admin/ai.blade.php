@extends('admin.layout', ['title' => 'Gokatale AI'])

@section('content')
@php
  $eng = ['auto' => 'Automatic (all that have a key)', 'free' => 'Free services only', 'claude' => 'Claude only', 'basic' => 'Built-in answers only'];
  $yes = ['1' => 'On', '0' => 'Off'];
  $any = collect($services)->keys()->contains(fn ($id) => $saved['ai_key_'.$id]);
@endphp
<form method="post" action="{{ route('admin.ai.update') }}" autocomplete="off">@csrf @method('PUT')
<button hidden aria-hidden="true" tabindex="-1"></button>{{-- Enter in a field only saves --}}
<div class="gk-grid-3">
  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Get free AI answers in 4 steps</h3>
      <ol class="gk-help" style="padding-left:18px;margin:0">
        <li>Choose a service below. Start with Google Gemini.</li>
        <li>Press its button, sign in there, and make a key. A key is a long password that lets Gokatale use the service.</li>
        <li>Paste the key in the box of the same service on this page.</li>
        <li>Press <b>Save and test</b>. When it says the service works, the assistant uses it at once for every business and on the website.</li>
      </ol>
      <p class="gk-help" style="margin:10px 0 0">One key is enough. With two or three keys, the next service answers when one has no free questions left. A question about sales or other figures uses two or more requests, and sends those figures and staff names to the service. Never send a key to anyone.</p>
    </div>

    @foreach ($services as $id => $s)
      @php $g = $guides[$id] ?? null; $has = $saved['ai_key_'.$id]; $l = $last[$id]; @endphp
      <div class="gk-card" id="{{ $id }}" style="margin-bottom:16px;scroll-margin-top:16px">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:8px">
          <h3 style="font-size:16px;margin:0">{{ $s['name'] }}</h3>
          <span class="gk-badge {{ ! $has ? '' : (! $l ? 'active' : ($l['ok'] ? 'active' : 'expired')) }}">{{ ! $has ? 'No key yet' : (! $l ? 'Key saved' : ($l['ok'] ? 'Working' : 'Problem')) }}</span>
        </div>
        @if ($has && $l && ! $l['ok'])<div class="gk-alert gk-alert-error">{{ $l['text'] }} ({{ \Carbon\Carbon::parse($l['at'])->format('j M, H:i') }})</div>@endif
        @if ($g)
          <p class="gk-help" style="margin:0 0 8px">{{ $g['why'] }}</p>
          <ol class="gk-help" style="padding-left:18px;margin:0 0 12px">@foreach ($g['steps'] as $step)<li>{{ $step }}</li>@endforeach</ol>
          <p style="margin:0 0 14px"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ $g['link'] }}" target="_blank" rel="noopener">{{ $g['button'] }}</a></p>
        @else
          <p class="gk-help" style="margin:0 0 12px">For any other service with an OpenAI-style API. Fill in all three boxes.</p>
          <div class="gk-field"><label for="ai_free_base_url">API address, ending in /v1</label><input id="ai_free_base_url" type="text" name="ai_free_base_url" value="{{ old('ai_free_base_url', $values['ai_free_base_url']) }}" placeholder="https://"></div>
        @endif
        <div class="gk-field">
          <label for="ai_key_{{ $id }}">Paste the {{ $g ? $s['name'].' ' : '' }}key here</label>
          <input id="ai_key_{{ $id }}" type="password" name="ai_key_{{ $id }}" autocomplete="new-password" placeholder="{{ $has ? 'Saved. Paste a new one to replace it' : ($g ? 'Starts with '.$g['starts'] : '') }}">
        </div>
        <div class="gk-field">
          <label for="ai_model_{{ $id }}">Model{{ $g ? ' (leave empty for the usual free one: '.$s['model'].')' : '' }}</label>
          <input id="ai_model_{{ $id }}" type="text" name="ai_model_{{ $id }}" value="{{ old('ai_model_'.$id, $values['ai_model_'.$id]) }}">
        </div>
        @if ($g)<p class="gk-help" style="margin:0 0 12px"><b>Free limit:</b> {{ $g['limit'] }}<br><b>Privacy:</b> {{ $g['privacy'] }}</p>@endif
        <button class="gk-btn gk-btn-primary gk-btn-sm" name="test" value="{{ $id }}">Save and test</button>
        @if ($has)<button class="gk-btn gk-btn-ghost gk-btn-sm" name="remove" value="{{ $id }}" onclick="return confirm('Remove this key?')">Remove key</button>@endif
      </div>
    @endforeach
  </div>

  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Settings</h3>
      <div class="gk-field"><label for="ai_assistant">AI chat button in every back office</label>
        <select id="ai_assistant" name="ai_assistant">@foreach ($yes as $v => $t)<option value="{{ $v }}" @selected(old('ai_assistant', $values['ai_assistant']) == $v)>{{ $t }}</option>@endforeach</select></div>
      <div class="gk-field"><label for="ai_site">AI chat for visitors on the website</label>
        <select id="ai_site" name="ai_site">@foreach ($yes as $v => $t)<option value="{{ $v }}" @selected(old('ai_site', $values['ai_site']) == $v)>{{ $t }}</option>@endforeach</select></div>
      <div class="gk-field"><label for="ai_engine">Which AI answers</label>
        <select id="ai_engine" name="ai_engine">@foreach ($eng as $v => $t)<option value="{{ $v }}" @selected(old('ai_engine', $values['ai_engine']) === $v)>{{ $t }}</option>@endforeach</select></div>
      <div class="gk-field"><label for="ai_free_provider">Free service to ask first</label>
        <select id="ai_free_provider" name="ai_free_provider">@foreach ($services as $id => $s)<option value="{{ $id }}" @selected(old('ai_free_provider', $values['ai_free_provider']) === $id)>{{ $s['name'] }}</option>@endforeach</select></div>
      <div class="gk-field"><label for="ai_daily_limit">Questions a day for each business</label><input id="ai_daily_limit" type="number" name="ai_daily_limit" value="{{ old('ai_daily_limit', $values['ai_daily_limit']) }}"></div>
      <div class="gk-field"><label for="ai_site_visitor_limit">Questions a day for each website visitor</label><input id="ai_site_visitor_limit" type="number" name="ai_site_visitor_limit" value="{{ old('ai_site_visitor_limit', $values['ai_site_visitor_limit']) }}"></div>
      <div class="gk-field"><label for="ai_site_daily_limit">Questions a day for all visitors together</label><input id="ai_site_daily_limit" type="number" name="ai_site_daily_limit" value="{{ old('ai_site_daily_limit', $values['ai_site_daily_limit']) }}"></div>
      <button class="gk-btn gk-btn-primary">Save settings</button>
    </div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">What works now</h3>
      <p class="gk-help" style="margin:0">{{ \App\Services\Assistant::enabled() ? 'Full AI answers are on.' : 'Only the built-in answers are on (pages, how-tos, plans and quick figures). '.($any || $saved['anthropic_api_key'] ? 'Check the settings above.' : 'Add a key to get full AI answers.') }} When no service can answer, the built-in answers reply, so the chat never stops.</p>
    </div>
    <div class="gk-card">
      <h3 style="font-size:16px">Claude (paid, optional)</h3>
      <p class="gk-help">Gives the best answers, but each question costs about UGX 50 to 300. Make a key at <a href="https://platform.claude.com" target="_blank" rel="noopener">platform.claude.com</a> and add credit there.</p>
      <div class="gk-field"><label for="anthropic_api_key">Paste the Anthropic key here</label>
        <input id="anthropic_api_key" type="password" name="anthropic_api_key" autocomplete="new-password" placeholder="{{ $saved['anthropic_api_key'] ? 'Saved. Paste a new one to replace it' : 'Starts with sk-ant-' }}"></div>
      <button class="gk-btn gk-btn-ghost gk-btn-sm">Save</button>
      <p class="gk-help" style="margin:10px 0 0">Keys are stored encrypted and never shown again.</p>
    </div>
  </div>
</div>
</form>
@endsection
