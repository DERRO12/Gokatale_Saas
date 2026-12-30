{{-- Help from a person: the only way when no code can be sent, a second way when it can. --}}
@php $ask = 'Hello, I forgot the password of my '.$platform['name'].' account. My business name is: '; @endphp
@if ($main)
  <p class="gk-help" style="margin-bottom:22px">We reset passwords by hand at the moment. Write to us from the <b>phone number or email on your account</b>, with your business name, and we'll give you a new password.</p>
  @if ($platform['whatsapp'])<a class="gk-btn gk-btn-primary gk-btn-block" href="https://wa.me/{{ $platform['whatsapp'] }}?text={{ rawurlencode($ask) }}" target="_blank" rel="noopener">Reset it on WhatsApp</a>@endif
  @if ($platform['support_phone'] || $platform['support_email'])<p class="gk-help" style="margin-top:14px">{{ $platform['whatsapp'] ? 'Or' : 'You can' }} @if ($platform['support_phone'])call {{ $platform['support_phone'] }}@endif{{ $platform['support_phone'] && $platform['support_email'] ? ' or ' : '' }}@if ($platform['support_email'])email <a href="mailto:{{ $platform['support_email'] }}">{{ $platform['support_email'] }}</a>@endif.</p>@endif
@elseif ($platform['whatsapp'])
  <p class="gk-help" style="margin-top:18px">No code? <a href="https://wa.me/{{ $platform['whatsapp'] }}?text={{ rawurlencode($ask) }}" target="_blank" rel="noopener">Ask us on WhatsApp</a> from the phone number on your account.</p>
@endif
