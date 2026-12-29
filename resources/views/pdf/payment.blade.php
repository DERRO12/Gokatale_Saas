{{-- 80 mm receipt for money a customer paid towards what they owe. --}}
<!doctype html><html><head><meta charset="utf-8"><title>Payment receipt {{ $s['number'] }}</title>
<style>
@page{margin:6mm 5mm}
body{font-family:"DejaVu Sans",sans-serif;font-size:9px;color:#111}
table{border-collapse:collapse;width:100%}
.c{text-align:center}.n{text-align:right;white-space:nowrap}
.biz{font-size:12px;font-weight:bold}
.hr{border-top:1px dashed #555;margin:5px 0}
td{padding:2px 0;vertical-align:top}
.big td{font-size:11px;font-weight:bold}
img{max-height:46px;max-width:150px}
</style></head><body>
<div class="c">@if ($logo)<img src="{{ $logo }}" alt=""><br>@endif
<div class="biz">{{ $biz['name'] }}</div>@foreach (array_filter($biz['lines']) as $l){{ $l }}<br>@endforeach</div>
<div class="hr"></div>
<div class="c"><b>PAYMENT RECEIPT {{ $s['number'] }}</b><br>{{ $s['date'] }}</div>
<table>@foreach (array_filter($s['meta']) as $k => $v)<tr><td>{{ $k }}</td><td class="n">{{ $v }}</td></tr>@endforeach</table>
<div class="hr"></div>
<table>@foreach ($s['totals'] as $t)<tr class="{{ ! empty($t[2]) ? 'big' : '' }}"><td>{{ $t[0] }}</td><td class="n">{{ $t[1] }}</td></tr>@endforeach</table>
<div class="hr"></div>
<div class="c">Received with thanks.<br><span style="color:#777">E-receipt · {{ $platform }}</span></div>
</body></html>
