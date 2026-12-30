@extends('admin.layout', ['title' => $c->business_name])

@section('actions')
  <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('admin.messages.index', ['restaurant' => $c->id]) }}">Email or SMS</a>
  <form method="post" action="{{ route('admin.restaurants.impersonate', $c) }}" target="_blank" style="display:inline">
    @csrf
    <button class="gk-btn gk-btn-primary gk-btn-sm" type="submit" title="Opens the business's back office as its owner, in a new tab">Log in as owner</button>
  </form>
@endsection

@section('content')
@php $wa = preg_replace('/\D/', '', (string) $c->owner_phone); @endphp
<div class="gk-grid-3">
  <div>
    <div class="gk-card" style="margin-bottom:20px">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
        <div>
          <span class="gk-badge {{ $state['status'] }}">{{ ucfirst($state['status']) }}</span>
          @if ($state['ends_at'])<span class="gk-help">&nbsp;until {{ \Carbon\Carbon::parse($state['ends_at'])->format('j M Y') }}@if ($state['days_left'] !== null) ({{ $state['days_left'] }} days)@endif</span>@endif
        </div>
        @if ($wa)<a class="gk-btn gk-btn-sm" style="background:#25d366;color:#fff!important" target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}">WhatsApp owner</a>@endif
      </div>
      <dl class="gk-dl" style="margin-top:16px">
        <dt>Business code</dt><dd><b>{{ $c->slug }}</b></dd>
        <dt>Kind</dt><dd>{{ \App\Support\BusinessKind::label(\App\Support\BusinessKind::of($c)) }}</dd>
        <dt>Owner</dt><dd>{{ $c->owner_name }} &middot; {{ $c->owner_email }} &middot; {{ $c->owner_phone }}</dd>
        <dt>Country</dt><dd>{{ $c->country }}</dd>
        <dt>Joined</dt><dd>{{ $c->created_date }}</dd>
        <dt>Billing</dt><dd>{{ ucfirst((string) $c->billing_interval) }}</dd>
        <dt>Last 30 days</dt><dd>{{ number_format($stats->orders) }} sales, {{ number_format($stats->amount) }} {{ $c->currency }} in total{{ $stats->last_sale ? ', last sale ' . $stats->last_sale : '' }}</dd>
      </dl>
    </div>

    <h3 style="font-size:16px">Payments</h3>
    <div class="gk-table-wrap" style="margin-bottom:20px">
      <table class="gk-table">
        <thead><tr><th>Date</th><th>Period</th><th>Amount</th><th>Method</th><th>Reference</th></tr></thead>
        <tbody>
        @forelse ($payments as $p)
          <tr><td>{{ $p->created_at ?? $p->payment_date }}</td><td>{{ $p->period_start?->toDateString() }} to {{ $p->period_end?->toDateString() }}</td>
            <td>{{ number_format($p->amount) }}</td><td>{{ $p->method ?: $p->payment_type }}</td><td>{{ $p->trans_id }}</td></tr>
        @empty
          <tr><td colspan="5" class="gk-help">No payments yet.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>

    <div class="gk-grid-2">
      <div>
        <h3 style="font-size:16px">Outlets</h3>
        <div class="gk-table-wrap"><table class="gk-table"><tbody>
          @foreach ($outlets as $o)<tr><td>{{ $o->outlet_name }}<br><small class="gk-help">{{ $o->address }}</small></td><td>{{ $o->active_status }}</td></tr>@endforeach
        </tbody></table></div>
      </div>
      <div>
        <h3 style="font-size:16px">Staff ({{ $users->count() }})</h3>
        <div class="gk-table-wrap"><table class="gk-table"><tbody>
          @foreach ($users as $u)<tr><td>{{ $u->full_name }}<br><small class="gk-help">{{ $u->email_address ?: $u->phone }}</small></td><td>{{ $u->designation ?: $u->role }}</td></tr>@endforeach
        </tbody></table></div>
      </div>
    </div>

    <h3 style="font-size:16px;margin-top:20px">Connected devices</h3>
    <div class="gk-table-wrap">
      <table class="gk-table">
        <thead><tr><th>Device</th><th>Type</th><th>App version</th><th>Last seen</th><th></th></tr></thead>
        <tbody>
        @forelse ($devices as $d)
          <tr><td>{{ $d->device_name }}</td><td>{{ $d->device_type }}</td><td>{{ $d->app_version }}</td><td>{{ $d->last_used_at }}</td>
            <td><form method="post" action="{{ route('admin.restaurants.devices.destroy', [$c, $d]) }}">@csrf @method('DELETE')<button class="gk-btn gk-btn-ghost gk-btn-sm">Disconnect</button></form></td></tr>
        @empty
          <tr><td colspan="5" class="gk-help">No desktop or mobile apps connected.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Record a payment</h3>
      <form method="post" action="{{ route('admin.restaurants.payments.store', $c) }}">@csrf
        <div class="gk-field"><label>Plan</label><select name="plan_id">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected((int) $p->id === (int) $c->plan_id)>{{ $p->plan_name }} ({{ $platform['currency'] }} {{ number_format($p->monthly_cost) }}/mo)</option>@endforeach</select></div>
        <div class="gk-row">
          <div class="gk-field"><label>Billing</label><select name="interval"><option value="monthly">Monthly</option><option value="yearly" @selected($c->billing_interval === 'yearly')>Yearly</option></select></div>
          <div class="gk-field"><label>Periods</label><input type="number" name="periods" value="1" min="1" max="36"></div>
        </div>
        <div class="gk-row">
          <div class="gk-field"><label>Amount</label><input type="number" name="amount" step="any" min="1" required></div>
          <div class="gk-field"><label>Method</label><select name="method"><option value="mobile_money">Mobile money</option><option value="bank">Bank</option><option value="cash">Cash</option><option value="card">Card</option></select></div>
        </div>
        <div class="gk-field"><label>Reference</label><input type="text" name="reference" placeholder="Transaction ID"></div>
        <button class="gk-btn gk-btn-primary gk-btn-block">Save payment and extend</button>
      </form>
    </div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Extend access for free</h3>
      <form method="post" action="{{ route('admin.restaurants.extend', $c) }}" style="display:flex;gap:8px">@csrf
        <input type="number" name="days" value="7" min="1" max="730"><button class="gk-btn gk-btn-ghost">Add days</button></form>
    </div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Change plan</h3>
      <form method="post" action="{{ route('admin.restaurants.plan', $c) }}" style="display:flex;gap:8px">@csrf
        <select name="plan_id">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected((int) $p->id === (int) $c->plan_id)>{{ $p->plan_name }}</option>@endforeach</select>
        <button class="gk-btn gk-btn-ghost">Save</button></form>
    </div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Owner password</h3>
      <form method="post" action="{{ route('admin.restaurants.owner-password', $c) }}" style="display:flex;gap:8px">@csrf
        <input type="text" name="password" minlength="8" placeholder="New password" required><button class="gk-btn gk-btn-ghost">Set</button></form>
      <p class="gk-help" style="margin:10px 0 0">Only for an owner who writes or calls from {{ $c->owner_phone ?: $c->owner_email }}. Anyone else could be trying to get into this business.</p>
    </div>
    <div class="gk-card">
      <h3 style="font-size:16px">Account</h3>
      @if ($state['status'] === 'suspended')
        <p class="gk-acct off"><b>Deactivated</b>{{ $c->gk_suspended_at ? ' on '.\Carbon\Carbon::parse($c->gk_suspended_at)->format('j M Y, H:i') : '' }}.
          @if ($c->gk_suspend_reason)<br>Reason: {{ $c->gk_suspend_reason }}@endif
          <br><small>Nobody at this business can log in. You can still use "Log in as owner".</small></p>
        <form method="post" action="{{ route('admin.restaurants.reactivate', $c) }}">@csrf
          <label class="gk-check"><input type="checkbox" name="notify[]" value="sms" checked> Tell the owner by SMS</label>
          <label class="gk-check"><input type="checkbox" name="notify[]" value="email" checked> Tell the owner by email</label>
          <button class="gk-btn gk-btn-primary gk-btn-block">Activate business</button></form>
      @else
        <p class="gk-acct on"><b>Active.</b> <small>Staff can log in and sell.</small></p>
        <form method="post" action="{{ route('admin.restaurants.suspend', $c) }}" onsubmit="return confirm('Deactivate {{ addslashes($c->business_name) }}? All its staff and devices will be logged out until you activate it again.')">@csrf
          <div class="gk-field"><label>Reason (shown to you and, if ticked, sent to the owner)</label>
            <select name="reason" onchange="var i = this.nextElementSibling; i.disabled = this.value !== ''; i.style.display = i.disabled ? 'none' : 'block'; if (!i.disabled) i.focus()">
              <option value="Unpaid subscription">Unpaid subscription</option>
              <option value="Requested by the owner">Requested by the owner</option>
              <option value="Business closed">Business closed</option>
              <option value="Under review">Under review</option>
              <option value="">Other…</option>
            </select>
            <input type="text" name="reason" maxlength="255" placeholder="Type the reason" style="display:none;margin-top:6px" disabled>
          </div>
          <label class="gk-check"><input type="checkbox" name="notify[]" value="sms"> Tell the owner by SMS</label>
          <label class="gk-check"><input type="checkbox" name="notify[]" value="email"> Tell the owner by email</label>
          <button class="gk-btn gk-btn-danger gk-btn-block">Deactivate business</button></form>
      @endif
      @php $events = \App\Http\Controllers\Admin\RestaurantController::events($c); @endphp
      @if ($events->isNotEmpty())
        <h4 class="gk-help" style="margin:16px 0 6px">History</h4>
        @foreach ($events as $e)
          <div class="gk-muted-row"><span class="gk-badge {{ $e->action === 'activated' ? 'active' : 'suspended' }}">{{ ucfirst(str_replace('_', ' ', $e->action)) }}</span>
            {{ \Carbon\Carbon::parse($e->created_at)->format('j M Y H:i') }}{{ $e->by ? ' by '.$e->by : '' }}{{ $e->reason ? ': '.$e->reason : '' }}</div>
        @endforeach
      @endif
      <p style="margin:16px 0 0;padding-top:12px;border-top:1px solid var(--gk-line);font-size:13px"><a href="{{ route('admin.restaurants.data.show', $c) }}">Backup, restore, reset sales or empty</a></p>
      <p style="margin:8px 0 0;font-size:13px"><a href="{{ route('admin.restaurants.delete', $c) }}" style="color:var(--gk-danger)">Delete this business and free its space</a></p>
    </div>
  </div>
</div>
@endsection
