@php
  $q = array_filter(['from' => $from, 'to' => $to, 'outlet' => $pick ?: null]);
  $tabs = ['index' => ['Overview', 'accounts.index'], 'cashbook' => ['Cash book', 'accounts.cashbook'], 'journal' => ['Journal', 'accounts.journal'], 'ledger' => ['Account statement', 'accounts.ledger'],
    'pnl' => ['Profit and loss', 'accounts.pnl'], 'balance' => ['Balance sheet', 'accounts.balance'], 'cashflow' => ['Cash flow', 'accounts.cashflow'], 'staff' => ['Staff performance', 'accounts.staff'], 'trial' => ['Trial balance', 'accounts.trial'], 'chart' => ['Chart of accounts', 'accounts.chart'], 'exports' => ['Excel', 'accounts.exports']];
  $current = request()->route()->getActionMethod();
  $current = ['saveAccount' => 'chart', 'create' => 'index', 'store' => 'index'][$current] ?? $current;
  $asOf = in_array($current, ['balance', 'trial', 'chart'], true);
@endphp
<style>
.gkac{display:grid;gap:16px;max-width:1200px}
.gkac h2{margin:0 0 6px;font-size:18px}
.gkac-tabs{display:flex;gap:6px;flex-wrap:wrap}
.gkac-tabs a{padding:7px 13px;border-radius:999px;border:1px solid #d6e4dc;text-decoration:none;color:#244;font-size:14px;background:#fff}
.gkac-tabs a.on{background:#0b7a4b;color:#fff;border-color:#0b7a4b}
.gkac-filter{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap}
.gkac-filter label{display:grid;gap:3px;font-size:12px;color:#567;font-weight:600}
.gkac-filter input,.gkac-filter select{padding:7px 9px;border:1px solid #cfdcd5;border-radius:8px;font-size:14px}
.gkac-money{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:12px}
.gkac-money a{display:block;border:1px solid #e3ebe6;border-radius:14px;padding:14px;background:#fff;text-decoration:none;color:inherit}
.gkac-money b{display:block;font-size:22px;color:#0b3d2c;margin-top:4px}
.gkac-acts{display:flex;gap:8px;flex-wrap:wrap}
.gkac table{width:100%;border-collapse:collapse;font-size:14px;background:#fff}
.gkac th{text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#678;padding:9px 10px;border-bottom:1px solid #e3ebe6;background:#fafbfa}
.gkac td{padding:8px 10px;border-bottom:1px solid #eef2f0;vertical-align:top}
.gkac td.n,.gkac th.n{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
.gkac tr.b td{font-weight:700;background:#f6faf8}
.gkac .neg{color:#b42318}
.gkac-scroll{overflow:auto;max-height:70vh;border:1px solid #e3ebe6;border-radius:12px}
.gkac-scroll thead th{position:sticky;top:0}
.gkac-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}
.gkac-sum div{background:#f6faf8;border-radius:12px;padding:12px}.gkac-sum b{display:block;font-size:20px}
</style>
<nav class="gkac-tabs">@foreach ($tabs as $k => [$label, $route])<a class="{{ $current === $k ? 'on' : '' }}" href="{{ route($route, $q) }}">{{ $label }}</a>@endforeach</nav>
<form class="gkac-filter gk-card" style="padding:12px 14px" method="get">
  @if (!$asOf)<label>From<input type="date" name="from" value="{{ $from }}"></label>@endif
  <label>{{ $asOf ? 'As at' : 'To' }}<input type="date" name="to" value="{{ $to }}"></label>
  @if ($current === 'ledger')
  <label>Account<select name="account">@foreach ($accounts as $a)<option value="{{ $a->id }}" @selected((int) request('account', $accounts->firstWhere('is_money', 1)?->id) === (int) $a->id)>{{ $a->code }} {{ $a->name }}</option>@endforeach</select></label>
  @endif
  @if ($all->count() > 1)
  <label>Outlet<select name="outlet"><option value="">All outlets</option>@foreach ($all as $o)<option value="{{ $o->id }}" @selected($pick == $o->id)>{{ $o->outlet_name }}</option>@endforeach</select></label>
  @endif
  <button class="gk-btn gk-btn-primary gk-btn-sm">Show</button>
  @if (!$asOf)
  <span class="gk-help">
    <a href="{{ request()->fullUrlWithQuery(['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]) }}">This month</a> ·
    <a href="{{ request()->fullUrlWithQuery(['from' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'to' => now()->subMonthNoOverflow()->endOfMonth()->toDateString()]) }}">Last month</a> ·
    <a href="{{ request()->fullUrlWithQuery(['from' => now()->startOfYear()->toDateString(), 'to' => now()->toDateString()]) }}">This year</a>
  </span>
  @endif
</form>
