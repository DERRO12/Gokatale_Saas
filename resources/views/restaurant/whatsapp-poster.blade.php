<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Order online · {{ $outlet->outlet_name }}</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;display:flex;justify-content:center;background:#eee}
.p{width:210mm;min-height:297mm;background:#fff;padding:22mm 18mm;box-sizing:border-box;text-align:center}
h1{font-size:40px;margin:0 0 6px}h2{font-size:26px;margin:0 0 26px;color:{{ $look['color'] }}}.logo{display:block;width:120px;height:120px;object-fit:contain;border-radius:22px;margin:0 auto 12px}
.qr{display:inline-block;padding:14px;border:6px solid #25d366;border-radius:24px}
ol{text-align:left;display:inline-block;font-size:20px;line-height:1.8;margin:26px 0}
.l{font-size:18px;color:#345;word-break:break-all}.btn{margin:20px;padding:10px 18px;font-size:16px}
@media print{body{background:#fff}.btn{display:none}}
</style></head>
<body><div class="p">
  <button class="btn" onclick="print()">Print this poster</button>
  @if ($look['logo'])<img class="logo" src="{{ $look['logo'] }}" alt="">@endif
  <h1>{{ $outlet->outlet_name }}</h1>
  <h2>{{ app(\App\Support\Tenant::class)->isRetail() ? 'See our items and prices, and order online' : 'See our menu and order online' }}</h2>
  <div class="qr">{!! $qr !!}</div>
  <ol><li>Scan with your phone camera</li><li>Pick what you want</li><li>Tap <b>Send order on WhatsApp</b></li></ol>
  <div class="l">{{ $link }}</div>
</div></body></html>
