<!doctype html><html><head><meta charset="utf-8"><title>{{ $doc->number }} {{ $doc->customer_name }}</title>
<style>body{margin:0;background:#f3f6f4}@media print{body{background:#fff}.gkp{border:0!important;padding:0!important}.noprint{display:none}}@page{size:A4;margin:14mm}</style></head>
<body><div class="noprint" style="text-align:center;padding:12px"><button onclick="window.print()" style="padding:10px 18px;font-size:15px">Print or save as PDF</button></div>
@include('restaurant.documents._paper')
<script>setTimeout(function () { window.print(); }, 400);</script></body></html>
