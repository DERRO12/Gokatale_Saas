<div class="gkd-tabs" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px">
  @if ($canSales ?? true)
  <a @class(['gk-btn gk-btn-sm', 'gk-btn-primary' => $tab === 'all', 'gk-btn-ghost' => $tab !== 'all']) href="{{ route('receipts.index') }}">All sales</a>
  <a @class(['gk-btn gk-btn-sm', 'gk-btn-primary' => $tab === 'credit', 'gk-btn-ghost' => $tab !== 'credit']) href="{{ route('receipts.index', ['credit' => 1]) }}">Sold on credit</a>
  @endif
  @if ($canPayments)<a @class(['gk-btn gk-btn-sm', 'gk-btn-primary' => $tab === 'payments', 'gk-btn-ghost' => $tab !== 'payments']) href="{{ route('receipts.payments') }}">Payments by credit customers</a>@endif
</div>
