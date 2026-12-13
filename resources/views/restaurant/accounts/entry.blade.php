@extends('layouts.backoffice', ['title' => $title])
@php
  $active = $accounts->where('is_active', 1);
  $moneyAcc = $active->where('is_money', 1);
  $opts = function ($list, $selected = null, $blank = false) {
      $h = $blank ? '<option value="">Choose…</option>' : '';
      foreach (\App\Services\Accounting\Books::TYPES as $type => $label) {
          $g = $list->where('type', $type);
          if ($g->isEmpty()) continue;
          $h .= '<optgroup label="'.e($label).'">';
          foreach ($g as $a) $h .= '<option value="'.$a->id.'"'.((string) $selected === (string) $a->id ? ' selected' : '').'>'.e(trim($a->code.' '.$a->name)).'</option>';
          $h .= '</optgroup>';
      }
      return $h;
  };
  $key = fn ($k) => $accounts->firstWhere('system_key', $k)?->id;
  $hint = [
    'in' => 'Money that came in outside the till: a loan, the owner putting in capital, rent from a tenant, a customer paying an invoice.',
    'out' => 'Money paid out that is not an expense or purchase in the system: rent, salaries, loan repayments, owner drawings, equipment.',
    'transfer' => 'Moving money between your own accounts: banking the day\'s cash, withdrawing mobile money, topping up the till float.',
    'sale' => 'A sale made outside the POS, such as catering or an event. Unpaid amounts go to "Customers owe us".',
    'bill' => 'A bill from a supplier entered straight into the books, such as a service or a purchase not recorded in stock. Unpaid amounts go to "We owe suppliers".',
    'journal' => 'For your accountant: any entry with debits and credits, such as opening balances, depreciation or corrections. Debits must equal credits.',
  ][$kind];
@endphp
@section('content')
<div class="gkac">
  @include('restaurant.accounts._top')
  <form class="gk-card" method="post" action="{{ route('accounts.store', $kind) }}" style="max-width:760px">@csrf
    <h2>{{ $title }}</h2>
    <p class="gk-help" style="margin:0 0 14px">{{ $hint }}</p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 16px">
      <div class="gk-field"><label>Date</label><input type="date" name="entry_date" value="{{ old('entry_date', now()->toDateString()) }}" required></div>
      <div class="gk-field"><label>Reference (optional)</label><input name="reference" maxlength="60" value="{{ old('reference') }}" placeholder="Receipt or invoice number"></div>

      @if ($kind === 'in' || $kind === 'out')
      <div class="gk-field"><label>{{ $kind === 'in' ? 'Money went into' : 'Paid from' }}</label><select name="money_account" required>{!! $opts($moneyAcc, old('money_account')) !!}</select></div>
      <div class="gk-field"><label>Amount ({{ $currency }})</label><input type="number" name="amount" min="0" step="any" value="{{ old('amount') }}" required></div>
      <div class="gk-field" style="grid-column:1/-1"><label>{{ $kind === 'in' ? 'Where it came from' : 'What it was for' }}</label>
        <select name="other_account" required>{!! $opts($active->where('is_money', 0)->whereIn('type', $kind === 'in' ? ['income', 'equity', 'liability', 'asset'] : ['expense', 'asset', 'liability', 'equity']), old('other_account', $kind === 'in' ? $key('other_income') : $key('other_expense'))) !!}</select>
        <span class="gk-help">Missing one? Add it in <a href="{{ route('accounts.chart') }}">Chart of accounts</a>.</span></div>
      @elseif ($kind === 'transfer')
      <div class="gk-field"><label>From</label><select name="from_account" required>{!! $opts($moneyAcc, old('from_account')) !!}</select></div>
      <div class="gk-field"><label>To</label><select name="to_account" required>{!! $opts($moneyAcc, old('to_account', $moneyAcc->skip(1)->first()?->id)) !!}</select></div>
      <div class="gk-field"><label>Amount ({{ $currency }})</label><input type="number" name="amount" min="0" step="any" value="{{ old('amount') }}" required></div>
      @elseif ($kind === 'sale' || $kind === 'bill')
      <div class="gk-field"><label>{{ $kind === 'sale' ? 'Customer' : 'Supplier' }}</label><input name="party" maxlength="120" value="{{ old('party') }}" required></div>
      <div class="gk-field"><label>{{ $kind === 'sale' ? 'Income account' : 'Cost or asset account' }}</label>
        <select name="other_account">{!! $opts($active->where('is_money', 0)->whereIn('type', $kind === 'sale' ? ['income'] : ['expense', 'asset']), old('other_account', $kind === 'sale' ? $key('sales') : $key('purchases'))) !!}</select></div>
      <div class="gk-field"><label>Amount before tax ({{ $currency }})</label><input type="number" name="amount" min="0" step="any" value="{{ old('amount') }}" required></div>
      <div class="gk-field"><label>Tax / VAT ({{ $currency }}, optional)</label><input type="number" name="tax" min="0" step="any" value="{{ old('tax', 0) }}"></div>
      <div class="gk-field"><label>{{ $kind === 'sale' ? 'Paid now' : 'Paid now' }} ({{ $currency }})</label><input type="number" name="paid" min="0" step="any" value="{{ old('paid', 0) }}"><span class="gk-help">Leave 0 if {{ $kind === 'sale' ? 'the customer pays later' : 'you pay later' }}.</span></div>
      <div class="gk-field"><label>{{ $kind === 'sale' ? 'Paid into' : 'Paid from' }}</label><select name="money_account">{!! $opts($moneyAcc, old('money_account'), true) !!}</select></div>
      @elseif ($kind === 'journal')
      <div style="grid-column:1/-1">
        <table id="gkj"><thead><tr><th>Account</th><th class="n">Debit</th><th class="n">Credit</th></tr></thead><tbody>
        @for ($i = 0; $i < 6; $i++)
          <tr><td><select name="line[{{ $i }}][account]" style="width:100%">{!! $opts($active, old("line.$i.account"), true) !!}</select></td>
            <td><input type="number" name="line[{{ $i }}][debit]" min="0" step="any" value="{{ old("line.$i.debit") }}" style="width:120px"></td>
            <td><input type="number" name="line[{{ $i }}][credit]" min="0" step="any" value="{{ old("line.$i.credit") }}" style="width:120px"></td></tr>
        @endfor
        </tbody><tfoot><tr class="b"><td>Total</td><td class="n" id="gkjd">0</td><td class="n" id="gkjc">0</td></tr></tfoot></table>
        <p class="gk-help" id="gkjm"></p>
      </div>
      @endif

      @if ($all->count() > 1)
      <div class="gk-field"><label>Outlet</label><select name="outlet_id"><option value="">Whole business</option>@foreach ($all as $o)<option value="{{ $o->id }}" @selected(old('outlet_id', $pick) == $o->id)>{{ $o->outlet_name }}</option>@endforeach</select></div>
      @endif
      <div class="gk-field" style="grid-column:1/-1"><label>Description</label><input name="description" maxlength="255" value="{{ old('description') }}" placeholder="What is this for?"></div>
    </div>
    <div style="display:flex;gap:10px"><button class="gk-btn gk-btn-primary">Save</button><a class="gk-btn gk-btn-ghost" href="{{ route('accounts.index') }}">Cancel</a></div>
  </form>
</div>
@if ($kind === 'journal')
<script>
(function () {
  var t = document.getElementById('gkj');
  function sum() {
    var d = 0, c = 0;
    t.querySelectorAll('input[name$="[debit]"]').forEach(function (i) { d += parseFloat(i.value) || 0; });
    t.querySelectorAll('input[name$="[credit]"]').forEach(function (i) { c += parseFloat(i.value) || 0; });
    document.getElementById('gkjd').textContent = d.toLocaleString(); document.getElementById('gkjc').textContent = c.toLocaleString();
    document.getElementById('gkjm').textContent = Math.abs(d - c) < 0.005 ? (d ? 'Balanced.' : '') : 'Difference: ' + (d - c).toLocaleString();
  }
  t.addEventListener('input', sum); sum();
})();
</script>
@endif
@endsection
