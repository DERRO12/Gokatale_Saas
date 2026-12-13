@extends('layouts.backoffice', ['title' => 'Chart of accounts'])
@section('content')
<div class="gkac">
  @include('restaurant.accounts._top')
  <div class="gk-card">
    <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
      <div><h2>Chart of accounts</h2><p class="gk-help" style="margin:0">Money accounts follow your payment methods and expense accounts follow your expense types. Add a bank account, a loan or anything else below.</p></div>
      <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}">Download Excel</a>
    </div>
    <div class="gkac-scroll"><table>
      <thead><tr><th>Code</th><th>Account</th><th>Kind</th><th class="n">Balance</th><th></th></tr></thead>
      <tbody>
      @foreach ($rows as $row)
        @if (isset($row['_bold']))<tr class="b"><td colspan="5">{{ $row[0] }}</td></tr>
        @else
        @php($a = $accounts[$row['id']])
        <tr>
          <td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td class="gk-help">{{ $row[2] }}</td><td class="n {{ $row[3] < 0 ? 'neg' : '' }}">{{ $fmt($row[3]) }}</td>
          <td style="white-space:nowrap"><a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('accounts.ledger', ['account' => $a->id, 'from' => now()->startOfYear()->toDateString(), 'to' => $to]) }}">Statement</a>
            <details style="display:inline-block"><summary class="gk-btn gk-btn-ghost gk-btn-sm" style="list-style:none;cursor:pointer">Edit</summary>
              <form method="post" action="{{ route('accounts.account.save') }}" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px">@csrf
                <input type="hidden" name="id" value="{{ $a->id }}">
                <input name="code" value="{{ $a->code }}" size="5" placeholder="Code"><input name="name" value="{{ $a->name }}" required>
                @if (!$a->system_key || str_starts_with($a->system_key, 'pm:') || str_starts_with($a->system_key, 'exp:'))<label class="gk-help"><input type="checkbox" name="is_active" value="1" @checked($a->is_active)> Show in lists</label>@endif
                <button class="gk-btn gk-btn-primary gk-btn-sm">Save</button>
              </form></details></td>
        </tr>
        @endif
      @endforeach
      </tbody>
    </table></div>
  </div>
  <form class="gk-card" method="post" action="{{ route('accounts.account.save') }}">@csrf
    <h2>Add an account</h2>
    <div class="gkac-filter">
      <label>Name<input name="name" required maxlength="120" placeholder="Stanbic bank account"></label>
      <label>Code (optional)<input name="code" maxlength="20" size="6" placeholder="1050"></label>
      <label>Group<select name="type">@foreach (\App\Services\Accounting\Books::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
      <label style="flex-direction:row;display:flex;gap:6px;align-items:center"><input type="checkbox" name="is_money" value="1"> It holds money (bank, mobile money, till)</label>
      <button class="gk-btn gk-btn-primary gk-btn-sm">Add account</button>
    </div>
  </form>
</div>
@endsection
