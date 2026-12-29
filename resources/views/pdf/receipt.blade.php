{{-- 80 mm e-receipt for the PDF maker. --}}
<!doctype html><html><head><meta charset="utf-8"><title>Receipt {{ $s['number'] }}</title>
<style>
@page{margin:6mm 5mm}
body{font-family:"DejaVu Sans",sans-serif;font-size:8.5px;color:#111}
table{border-collapse:collapse;width:100%}
.c{text-align:center}.n{text-align:right;white-space:nowrap}
.biz{font-size:12px;font-weight:bold}
.hr{border-top:1px dashed #555;margin:5px 0}
td{padding:1.5px 0;vertical-align:top}
.big td{font-size:11px;font-weight:bold}
img{max-height:46px;max-width:150px}
</style></head><body>
<div class="c">@if ($logo)<img src="{{ $logo }}" alt=""><br>@endif
<div class="biz">{{ $biz['name'] }}</div>@foreach (array_filter($biz['lines']) as $l){{ $l }}<br>@endforeach</div>
<div class="hr"></div>
<div class="c"><b>{{ $s['title'] }} {{ $s['number'] }}</b><br>{{ $s['date'] }}</div>
<table>@foreach (array_filter($s['meta']) as $k => $v)<tr><td>{{ $k }}</td><td class="n">{{ $v }}</td></tr>@endforeach</table>
<div class="hr"></div>
<table>@foreach ($s['items'] as $it)<tr><td colspan="2">{{ $it[0] }}</td></tr><tr><td>&nbsp;&nbsp;{{ $it[1] }} x {{ $it[2] }}</td><td class="n">{{ $it[3] }}</td></tr>@endforeach</table>
<div class="hr"></div>
<table>@foreach ($s['totals'] as $t)<tr class="{{ ! empty($t[2]) ? 'big' : '' }}"><td>{{ $t[0] }}</td><td class="n">{{ $t[1] }}</td></tr>@endforeach</table>
@if ($s['credit'])<div style="margin-top:26px;border-top:1px solid #111;padding-top:2px" class="c">Customer's name and signature</div>@endif
<div class="hr"></div>
<div class="c">{{ $s['footer'] }}<br><span style="color:#777">E-receipt · {{ $platform }}</span></div>
</body></html>
