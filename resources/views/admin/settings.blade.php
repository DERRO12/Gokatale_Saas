@extends('admin.layout', ['title' => 'Platform settings'])

@section('content')
<form class="gk-card" style="max-width:720px" method="post" action="{{ route('admin.settings.update') }}">@csrf @method('PUT')
  @foreach ($fields as $k => $label)
    <div class="gk-field">
      <label for="{{ $k }}">{{ $label }}</label>
      @if ($k === 'mobile_money_instructions')
        <textarea id="{{ $k }}" name="{{ $k }}" rows="3">{{ old($k, $values[$k]) }}</textarea>
      @else
        <input id="{{ $k }}" type="text" name="{{ $k }}" value="{{ old($k, $values[$k]) }}">
      @endif
    </div>
  @endforeach
  <p class="gk-help">The WhatsApp number powers the chat button on the website, the support page and the apps.</p>
  <button class="gk-btn gk-btn-primary">Save settings</button>
</form>
@endsection
