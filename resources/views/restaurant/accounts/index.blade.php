@extends('layouts.backoffice', ['title' => 'Accounts'])
@section('content')
<div class="gkac">
  @include('restaurant.accounts._top')
  <div class="gk-card">
    <h2>Add to the books</h2>
    <p class="gk-help" style="margin:0 0 10px">POS sales, refunds, customer payments, purchases, supplier payments and expenses are already in the books. Add anything else here.</p>
    <div class="gkac-acts">
      @foreach (\App\Services\Accounting\Books::KINDS as $k => $label)
      <a class="gk-btn {{ in_array($k, ['in', 'out'], true) ? 'gk-btn-primary' : 'gk-btn-ghost' }} gk-btn-sm" href="{{ route('accounts.create', $k) }}">{{ $label }}</a>
      @endforeach
    </div>
  </div>
  <div class="gk-card">
    <h2>Money at {{ \Carbon\Carbon::parse($to)->format('j M Y') }}</h2>
    <div class="gkac-money">
      @foreach ($money as $m)
      <a href="{{ route('accounts.ledger', array_filter(['account' => $m->a->id, 'from' => $from, 'to' => $to, 'outlet' => $pick ?: null])) }}"><span class="gk-help">{{ $m->a->name }}</span><b class="{{ $m->bal < 0 ? 'neg' : '' }}">{{ $currency }} {{ $fmt($m->bal) }}</b></a>
      @endforeach
    </div>
  </div>
  <div class="gk-card">
    <h2>{{ \Carbon\Carbon::parse($from)->format('j M Y') }} to {{ \Carbon\Carbon::parse($to)->format('j M Y') }}</h2>
    <div class="gkac-sum">
      <div><span class="gk-help">Income</span><b>{{ $currency }} {{ $fmt($income) }}</b></div>
      <div><span class="gk-help">Costs and expenses</span><b>{{ $currency }} {{ $fmt($expense) }}</b></div>
      <div><span class="gk-help">{{ $income - $expense >= 0 ? 'Profit' : 'Loss' }}</span><b class="{{ $income - $expense < 0 ? 'neg' : '' }}">{{ $currency }} {{ $fmt($income - $expense) }}</b></div>
      <div><span class="gk-help">Customers owe you</span><b>{{ $currency }} {{ $fmt($receivable) }}</b></div>
      <div><span class="gk-help">You owe suppliers</span><b>{{ $currency }} {{ $fmt($payable) }}</b></div>
      <div><span class="gk-help">Tax collected</span><b>{{ $currency }} {{ $fmt($taxDue) }}</b></div>
    </div>
  </div>
  @if ($recent->isNotEmpty())
  <div class="gk-card">
    <h2>Entries you added</h2>
    <table><thead><tr><th>Date</th><th>Type</th><th>Details</th><th>Reference</th></tr></thead><tbody>
    @foreach ($recent as $e)
      <tr><td>{{ $e->entry_date }}</td><td>{{ \App\Services\Accounting\Books::KINDS[$e->kind] ?? $e->kind }}</td><td>{{ $e->description }}@if ($e->party) · {{ $e->party }}@endif</td><td>{{ $e->reference }}</td></tr>
    @endforeach
    </tbody></table>
    <p class="gk-help" style="margin:8px 0 0">To see the amounts or delete an entry, open the <a href="{{ route('accounts.journal', ['from' => $recent->min('entry_date'), 'to' => $to]) }}">journal</a>.</p>
  </div>
  @endif
</div>
@endsection
