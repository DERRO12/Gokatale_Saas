@php
  $max = max(1, ...array_map(fn ($r) => max($r['a'], $r['b'] ?? 0), $rows));
  $n = count($rows); $step = max(1, (int) ceil($n / ($n <= 18 ? 18 : 10))); $w = 640; $h = $height; $pad = 26; $bw = ($w - 40) / $n;
  $nice = function ($v) { $p = 10 ** floor(log10(max(1, $v))); foreach ([1, 2, 4, 5, 10] as $m) { if ($m * $p >= $v) return $m * $p; } return 10 * $p; };
  $top = $nice($max);
  $fmt = fn ($v) => $v >= 1e6 ? round($v / 1e6, 1).'M' : ($v >= 1e3 ? round($v / 1e3, 1).'k' : (string) $v);
@endphp
<svg class="gk-chart" viewBox="0 0 {{ $w }} {{ $h + $pad }}" preserveAspectRatio="none" role="img">
  @foreach ([0.25, 0.5, 0.75, 1] as $g)
    <line x1="0" x2="{{ $w }}" y1="{{ $h - $h * $g }}" y2="{{ $h - $h * $g }}" class="grid"/>
    <text x="2" y="{{ $h - $h * $g + 11 }}" class="ax">{{ $fmt($top * $g) }}</text>
  @endforeach
  @foreach ($rows as $i => $r)
    @php $x = 36 + $i * $bw; $ha = $r['a'] / $top * $h; $hb = ($r['b'] ?? 0) / $top * $h; @endphp
    @if ($compare)
      <rect x="{{ $x + $bw * .14 }}" y="{{ $h - $hb }}" width="{{ $bw * .34 }}" height="{{ $hb }}" rx="3" class="b"><title>{{ $r['label'] }}{{ $compareNames[1] ?? ':00 last week' }}: {{ number_format($r['b']) }}</title></rect>
      <rect x="{{ $x + $bw * .5 }}" y="{{ $h - $ha }}" width="{{ $bw * .34 }}" height="{{ $ha }}" rx="3" class="a"><title>{{ $r['label'] }}{{ $compareNames[0] ?? ':00 today' }}: {{ number_format($r['a']) }}</title></rect>
    @else
      <rect x="{{ $x + $bw * .18 }}" y="{{ $h - $ha }}" width="{{ $bw * .64 }}" height="{{ $ha }}" rx="4" @class(['a', 'today' => $loop->last])><title>{{ $r['day'] }} {{ $r['label'] }}: {{ number_format($r['a']) }}{{ isset($unit) ? '' : ' from '.$r['n'].' orders' }}</title></rect>
    @endif
    @if ($i % $step === 0)<text x="{{ $x + $bw / 2 }}" y="{{ $h + 17 }}" class="lbl" text-anchor="middle">{{ ($compare || $n > 16 || isset($unit)) ? $r['label'] : explode(' ', $r['label'])[0] }}</text>@endif
  @endforeach
</svg>
