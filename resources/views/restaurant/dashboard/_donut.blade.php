@php
  $total = array_sum(array_map(fn ($r) => (float) $r->v, $rows));
  $colors = ['#0b7a4b', '#f2a516', '#0d9488', '#075c38', '#84cc16', '#64748b'];
  $r = 52; $c = 2 * M_PI * $r; $off = 0;
@endphp
@if ($total <= 0)
  <p class="gk-empty">Payments show here after the first paid order.</p>
@else
<div class="gk-donut">
  <svg viewBox="0 0 140 140" width="150" height="150">
    <circle cx="70" cy="70" r="{{ $r }}" fill="none" stroke="#eef2f0" stroke-width="18"/>
    @foreach ($rows as $i => $row)
      @php $len = $row->v / $total * $c; @endphp
      <circle cx="70" cy="70" r="{{ $r }}" fill="none" stroke="{{ $colors[$i % 6] }}" stroke-width="18" stroke-dasharray="{{ $len }} {{ $c - $len }}" stroke-dashoffset="{{ -$off }}" transform="rotate(-90 70 70)"><title>{{ $row->name }}: {{ number_format($row->v) }}</title></circle>
      @php $off += $len; @endphp
    @endforeach
    <text x="70" y="66" text-anchor="middle" class="dn-v">{{ $total >= 1e6 ? round($total / 1e6, 1).'M' : ($total >= 1e3 ? round($total / 1e3, 1).'k' : number_format($total)) }}</text>
    <text x="70" y="84" text-anchor="middle" class="dn-l">{{ $centerLabel ?? 'received' }}</text>
  </svg>
  <ul>
    @foreach ($rows as $i => $row)
      <li><i style="background:{{ $colors[$i % 6] }}"></i><b>{{ $row->name }}</b><span>{{ round($row->v / $total * 100) }}%</span></li>
    @endforeach
  </ul>
</div>
@endif
