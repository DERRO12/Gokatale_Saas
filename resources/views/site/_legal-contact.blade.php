<ul>
  @if ($platform['whatsapp'])<li>WhatsApp: <a href="https://wa.me/{{ $platform['whatsapp'] }}" target="_blank" rel="noopener">+{{ $platform['whatsapp'] }}</a></li>@endif
  @if ($platform['support_phone'])<li>Phone: {{ $platform['support_phone'] }}</li>@endif
  @if ($platform['support_email'])<li>Email: <a href="mailto:{{ $platform['support_email'] }}">{{ $platform['support_email'] }}</a></li>@endif
  <li>Place: {{ $platform['address'] }}</li>
</ul>
