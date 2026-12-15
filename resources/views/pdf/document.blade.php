{{-- A4 document for the PDF maker (quotations, invoices, LPOs, A4 receipts). Tables only: the PDF maker does not do flexbox. --}}
<!doctype html><html><head><meta charset="utf-8"><title>{{ $p['title'] }} {{ $p['number'] }}</title>
<style>
@page{margin:16mm 14mm}
body{font-family:"DejaVu Sans",sans-serif;font-size:10.5px;color:#1b2a24}
table{border-collapse:collapse;width:100%}
.head td{vertical-align:top}
.head img{max-height:64px;max-width:190px;margin-bottom:4px}
.biz{font-size:15px;font-weight:bold}
h1{margin:0;font-size:22px;letter-spacing:1px;color:{{ $color }};text-transform:uppercase;text-align:right}
.meta{text-align:right;line-height:1.6}
.rule{border-bottom:3px solid {{ $color }};height:10px}
.to{margin:14px 0 10px}.to .l{color:#789;font-size:9px;text-transform:uppercase}
.items th{background:{{ $color }};color:#fff;text-align:left;padding:6px 7px;font-size:9.5px}
.items td{padding:6px 7px;border-bottom:1px solid #e3ebe6}
.n,.items th.n{text-align:right;white-space:nowrap}
.tot{width:46%;margin-left:54%;margin-top:8px}.tot td{padding:3px 7px}
.tot .big td{font-size:13px;font-weight:bold;border-top:2px solid #1b2a24}
.notes{margin-top:16px;color:#345;white-space:pre-line}
.sign{margin-top:34px}.sign td{width:50%;padding-top:26px;border-top:1px solid #99a;font-size:9px;color:#567}
.foot{margin-top:24px;text-align:center;color:#789;font-size:9px}
.stamp{display:inline-block;border:2px solid {{ $color }};color:{{ $color }};padding:3px 10px;font-weight:bold;text-transform:uppercase;font-size:11px;margin-top:6px}
</style></head><body>
<table class="head"><tr>
  <td style="width:55%">
    @if ($logo)<img src="{{ $logo }}" alt=""><br>@endif
    <div class="biz">{{ $biz['name'] }}</div>
    <div style="line-height:1.5">@foreach (array_filter($biz['lines']) as $l){{ $l }}<br>@endforeach</div>
  </td>
  <td><h1>{{ $p['title'] }}</h1>
    <div class="meta"><b>{{ $p['number'] }}</b>@foreach ($p['meta'] as $k => $v)@if ($v)<br>{{ $k }}: {{ $v }}@endif @endforeach
    @if (! empty($p['stamp']))<br><span class="stamp">{{ $p['stamp'] }}</span>@endif</div></td>
</tr></table>
<div class="rule"></div>
<div class="to"><div class="l">{{ $p['to_label'] }}</div><b>{{ $p['to'][0] ?? '' }}</b>@foreach (array_slice(array_filter($p['to']), 1) as $l)<br>{{ $l }}@endforeach</div>
<table class="items">
  <thead><tr><th style="width:5%">#</th><th style="width:47%">Item</th><th class="n" style="width:10%">Qty</th><th class="n" style="width:18%">Price ({{ $cur }})</th><th class="n">Total ({{ $cur }})</th></tr></thead>
  <tbody>@foreach ($p['items'] as $i => $it)<tr><td>{{ $i + 1 }}</td><td>{{ $it[0] }}</td><td class="n">{{ $it[1] }}</td><td class="n">{{ $it[2] }}</td><td class="n">{{ $it[3] }}</td></tr>@endforeach</tbody>
</table>
<table class="tot">@foreach ($p['totals'] as $t)<tr class="{{ ! empty($t[2]) ? 'big' : '' }}"><td>{{ $t[0] }}</td><td class="n">{{ $t[1] }}</td></tr>@endforeach</table>
@if (! empty($p['notes']))<div class="notes">{{ $p['notes'] }}</div>@endif
@if (! empty($p['sign']))<table class="sign"><tr>@foreach ($p['sign'] as $s)<td>{{ $s }}</td>@if (! $loop->last)<td style="width:8%;border:0"></td>@endif @endforeach</tr></table>@endif
<div class="foot">{{ $p['footer'] ?? 'Thank you for your business.' }}</div>
</body></html>
