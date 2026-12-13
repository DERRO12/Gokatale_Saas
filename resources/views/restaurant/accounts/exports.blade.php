@extends('layouts.backoffice', ['title' => 'Excel downloads'])
@section('content')
<div class="gkac">
  @include('restaurant.accounts._top')
  @php($dl = fn ($w) => request()->fullUrlWithQuery(['download' => $w]))
  <div class="gk-card">
    <h2>Excel downloads, {{ \Carbon\Carbon::parse($from)->format('j M Y') }} to {{ \Carbon\Carbon::parse($to)->format('j M Y') }}</h2>
    <p class="gk-help" style="margin:0 0 12px">Pick the dates above, then download. The files open in Excel, Google Sheets and WPS, with numbers you can add up.</p>
    <table><tbody>
      <tr><td><b>Accounts workbook</b><br><span class="gk-help">Profit and loss, balance sheet, cash flow, trial balance and the full journal, for your accountant.</span></td><td class="n"><a class="gk-btn gk-btn-primary gk-btn-sm" href="{{ $dl('books') }}">Download</a></td></tr>
      <tr><td><b>Sales</b><br><span class="gk-help">Every sale: date, number, customer, cashier, discount, tax, total, how it was paid.</span></td><td class="n"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ $dl('sales') }}">Download</a></td></tr>
      <tr><td><b>Items sold</b><br><span class="gk-help">Totals per item, and every item on every sale.</span></td><td class="n"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ $dl('items') }}">Download</a></td></tr>
      <tr><td><b>Purchases</b><br><span class="gk-help">Every purchase with supplier, paid and owed, and the items bought.</span></td><td class="n"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ $dl('purchases') }}">Download</a></td></tr>
      <tr><td><b>Expenses</b><br><span class="gk-help">Every expense with its type and how it was paid.</span></td><td class="n"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ $dl('expenses') }}">Download</a></td></tr>
      <tr><td><b>Payments</b><br><span class="gk-help">Money customers paid on what they owed, and money paid to suppliers.</span></td><td class="n"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ $dl('payments') }}">Download</a></td></tr>
    </tbody></table>
    <p class="gk-help" style="margin:12px 0 0">Every report in Accounts also has its own "Download Excel" button.</p>
  </div>
</div>
@endsection
