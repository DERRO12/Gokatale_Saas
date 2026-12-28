@extends('layouts.backoffice', ['title' => 'My plan'])

@php
  $statusText = ['trial' => 'Free trial', 'free' => 'Free plan', 'active' => 'Active', 'grace' => 'Payment overdue', 'expired' => 'Ended', 'suspended' => 'Suspended', 'platform' => 'Platform'][$state['status']] ?? ucfirst($state['status']);
  $statusClass = ['trial' => 'info', 'free' => 'ok', 'active' => 'ok', 'grace' => 'warn', 'expired' => 'bad', 'suspended' => 'bad'][$state['status']] ?? 'info';
  $money = fn ($v) => $currency.' '.number_format((float) $v);
  $daysLeft = $state['days_left'];
  // Shops: leave out the restaurant-only modules (kitchen, waiters, recipes...).
  $gkHide = app(\App\Support\Tenant::class)->isRetail() ? gk_plan_restaurant_only() : [];
  if (! app(\App\Support\Tenant::class)->isHotel()) $gkHide[] = 'm900';
  $gkShown = array_diff(array_keys(gk_plan_features()), $gkHide);
@endphp

@section('content')
<style>
.gk-mp{display:grid;gap:16px;max-width:1100px}
.gk-mp-top{display:grid;grid-template-columns:1.3fr 1fr;gap:16px}
@media(max-width:900px){.gk-mp-top{grid-template-columns:1fr}}
.gk-mp h2{margin:0;font-size:18px}
.gk-mp-badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700}
.gk-mp-badge.ok{background:#dcfce7;color:#166534}.gk-mp-badge.info{background:#e0f2fe;color:#075985}.gk-mp-badge.warn{background:#fef3c7;color:#92400e}.gk-mp-badge.bad{background:#fee2e2;color:#991b1b}
.gk-mp-big{font-size:30px;font-weight:800;margin:6px 0 2px;color:#0b3d2c}
.gk-mp-days{font-size:15px;margin:4px 0 0}
.gk-mp-use{display:grid;gap:12px}
.gk-mp-bar{height:8px;border-radius:6px;background:#e8efeb;overflow:hidden;margin-top:5px}
.gk-mp-bar i{display:block;height:100%;background:#10b981;border-radius:6px}
.gk-mp-bar i.full{background:#f59e0b}
.gk-mp-plans{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px}
.gk-mp-plan{border:1.5px solid #dfe7e3;border-radius:14px;padding:16px;display:flex;flex-direction:column;gap:6px;background:#fff}
.gk-mp-plan.cur{border-color:#10b981;box-shadow:0 0 0 3px #d1fae5}
.gk-mp-plan ul{margin:4px 0 8px;padding-left:18px;font-size:13px;color:#334}
.gk-mp-plan form{margin-top:auto;display:flex;gap:6px;flex-wrap:wrap}
.gk-mp-feats{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px 18px;font-size:13px}
.gk-mp-feats b{display:block;margin-bottom:3px}
.gk-mp-feats span{display:block;line-height:1.55}
.gk-mp-feats .no{color:#9aa5a0;text-decoration:line-through}
.gk-mp-tbl{width:100%;border-collapse:collapse;font-size:13px}.gk-mp-tbl td,.gk-mp-tbl th{padding:8px;border-bottom:1px solid #eef2f0;text-align:left}
</style>

<div class="gk-mp">
  @if ($missing)
  <div class="gk-alert" style="background:#fff7ed;border:1px solid #fed7aa;color:#7c2d12;padding:12px 14px;border-radius:12px">
    <b>{{ $missing[0] }}</b> is not in your plan. Pick a plan below that includes it.
  </div>
  @endif

  <div class="gk-mp-top">
    <div class="gk-card">
      <div style="display:flex;justify-content:space-between;gap:10px;align-items:center">
        <h2>Your plan</h2><span class="gk-mp-badge {{ $statusClass }}">{{ $statusText }}</span>
      </div>
      <div class="gk-mp-big">{{ $plan?->plan_name ?? 'No plan' }}</div>
      @if ($plan?->isFree())<div class="gk-help">Free, no end date</div>
      @elseif ($plan)<div class="gk-help">{{ $money($company->billing_interval === 'yearly' ? ($plan->price_for_month2 ?: $plan->monthly_cost) : $plan->monthly_cost) }} a month, billed {{ $company->billing_interval ?: 'monthly' }}</div>@endif
      <p class="gk-mp-days">
        @if ($state['status'] === 'trial' && $daysLeft !== null) Your free trial ends in <b>{{ $daysLeft }} {{ Str::plural('day', $daysLeft) }}</b> ({{ \Carbon\Carbon::parse($state['ends_at'])->format('j M Y') }}).
        @elseif ($state['status'] === 'active' && $daysLeft !== null) Paid until <b>{{ \Carbon\Carbon::parse($state['ends_at'])->format('j M Y') }}</b> ({{ $daysLeft }} {{ Str::plural('day', $daysLeft) }} left).
        @elseif ($state['status'] === 'grace') Your plan ended on <b>{{ \Carbon\Carbon::parse($state['ends_at'])->format('j M Y') }}</b>. Please pay now to keep using Gokatale.
        @elseif ($state['status'] === 'free') You are on the free plan. Upgrade any time for stock, purchases, profit reports, the offline Windows till and more outlets.
        @elseif ($state['status'] === 'platform') This is the platform account.
        @endif
      </p>
      @if ($pending)
      <p class="gk-help" style="margin-top:10px">You asked for a change: <a href="{{ route('support.show', $pending) }}">{{ $pending->subject }}</a>. It switches once your payment is confirmed.</p>
      @endif
    </div>

    <div class="gk-card gk-mp-use">
      <h2>What you are using</h2>
      @foreach (['outlets' => 'Outlets', 'staff' => 'Staff accounts', 'sales' => 'Sales this month'] as $k => $label)
        @php([$used, $max] = $usage[$k])
        <div>
          <div style="display:flex;justify-content:space-between;font-size:14px"><span>{{ $label }}</span><b>{{ number_format($used) }} @if ($max) of {{ number_format($max) }} @else <small style="font-weight:500">(no limit)</small> @endif</b></div>
          @if ($max)<div class="gk-mp-bar"><i class="{{ $used >= $max ? 'full' : '' }}" style="width:{{ min(100, round($used / max($max, 1) * 100)) }}%"></i></div>@endif
        </div>
      @endforeach
    </div>
  </div>

  <div class="gk-card">
    <h2 style="margin-bottom:4px">Change or renew your plan</h2>
    <p class="gk-help" style="margin:0 0 14px">Pick a plan and how you want to pay. We send you the amount, and your plan changes as soon as the payment is confirmed. Your sales, items and settings stay as they are.</p>
    <div class="gk-mp-plans">
      @foreach ($plans as $p)
      @php($has = $missingKey !== '' ? gk_plan_has($p->gk_features, $missingKey) : true)
      <div class="gk-mp-plan {{ $plan && $plan->id === $p->id ? 'cur' : '' }}" @if (!$has) style="opacity:.55" @endif>
        <div style="display:flex;justify-content:space-between;align-items:center"><b style="font-size:16px">{{ $p->plan_name }}</b>@if ($plan && $plan->id === $p->id)<span class="gk-mp-badge ok">Current</span>@elseif ($p->is_recommended === 'Yes')<span class="gk-mp-badge info">Popular</span>@endif</div>
        @if ($p->isFree())<div style="font-size:22px;font-weight:800">Free<small style="font-size:12px;font-weight:500"> no end date</small></div>
        @else<div style="font-size:22px;font-weight:800">{{ $money($p->monthly_cost) }}<small style="font-size:12px;font-weight:500"> / month</small></div>@endif
        @if ((float) $p->price_for_month2 > 0 && (float) $p->price_for_month2 < (float) $p->monthly_cost)<div class="gk-help">or {{ $money($p->price_for_month2) }} a month paid yearly</div>@endif
        <ul>
          <li>{{ (int) $p->number_of_maximum_outlets }} {{ Str::plural('outlet', (int) $p->number_of_maximum_outlets) }}, {{ (int) $p->number_of_maximum_users }} staff</li>
          <li>{{ (int) $p->number_of_maximum_invoices ? number_format($p->number_of_maximum_invoices).' sales a month' : 'Unlimited sales' }}</li>
          @php($pOn = gk_plan_feature_keys($p->gk_features))
          <li>{{ count($pOn) === count(gk_plan_features()) ? 'Every module' : count($pOn).' of '.count(gk_plan_features()).' modules' }}</li>
          @if ($missingKey !== '')<li>{{ $has ? 'Includes' : 'Does not include' }} {{ $missing[0] ?? '' }}</li>@endif
        </ul>
        @if ($p->isFree())
        @if (in_array($state['status'], ['trial', 'expired', 'grace'], true))
        <form method="post" action="{{ route('plan.request') }}" onsubmit="return confirm('Move to the free plan? Modules that are not on it will be hidden until you upgrade.')">@csrf
          <input type="hidden" name="plan_id" value="{{ $p->id }}">
          <button class="gk-btn gk-btn-ghost gk-btn-sm" name="interval" value="monthly">Use the free plan</button>
        </form>
        @endif
        @elseif ($has)
        <form method="post" action="{{ route('plan.request') }}">@csrf
          <input type="hidden" name="plan_id" value="{{ $p->id }}">
          <button class="gk-btn gk-btn-primary gk-btn-sm" name="interval" value="monthly">{{ $plan && $plan->id === $p->id ? 'Renew' : 'Choose' }} monthly</button>
          <button class="gk-btn gk-btn-ghost gk-btn-sm" name="interval" value="yearly">Yearly</button>
        </form>
        @endif
      </div>
      @endforeach
    </div>
  </div>

  <div class="gk-card">
    <h2 style="margin-bottom:8px">How to pay</h2>
    @if ($instructions !== '')<div style="white-space:pre-line;font-size:14px">{{ $instructions }}</div>
    @else<p class="gk-help" style="margin:0">Choose a plan above and our team will send you the payment details.</p>@endif
    <div style="display:flex;gap:10px;margin-top:12px;flex-wrap:wrap">
      @if ($whatsapp)<a class="gk-btn gk-btn-ghost gk-btn-sm" target="_blank" rel="noopener" href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Hello, I am paying for Gokatale. Business: '.$company->business_name) }}">Send payment proof on WhatsApp</a>@endif
      <a class="gk-btn gk-btn-ghost gk-btn-sm" href="{{ route('support.index') }}?{{ http_build_query(['category' => 'billing', 'subject' => 'Payment for my plan']) }}">Ask about billing</a>
    </div>
  </div>

  <div class="gk-card" style="background:linear-gradient(135deg,#ecfdf5,#fff)">
    <h2 style="margin-bottom:4px">Invite a business, get a free month</h2>
    <p class="gk-help" style="margin:0 0 10px">Send your link to another restaurant or shop owner. When they start paying, you get one month free. There's no limit.</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <code id="gk-invite" style="background:#fff;border:1px solid #d6e4dc;border-radius:10px;padding:8px 10px;word-break:break-all">{{ $invite }}</code>
      <button type="button" class="gk-btn gk-btn-ghost gk-btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('gk-invite').textContent);this.textContent='Copied'">Copy</button>
      <a class="gk-btn gk-btn-primary gk-btn-sm" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode('I use Gokatale POS for '.$company->business_name.'. Sales, stock and profit on phone and computer. Try it free: '.$invite) }}">Share on WhatsApp</a>
    </div>
    <p class="gk-help" style="margin:10px 0 0">{{ $invited }} {{ Str::plural('business', $invited) }} joined with your link · {{ $rewarded }} free {{ Str::plural('month', $rewarded) }} earned</p>
  </div>

  <details class="gk-card">
    <summary style="cursor:pointer"><b>What your plan includes</b> <span class="gk-help">({{ count(array_intersect($on, $gkShown)) }} of {{ count($gkShown) }} modules)</span></summary>
    <div class="gk-mp-feats" style="margin-top:12px">
      @foreach ($catalog as $group => $entries)
      @php($entries = array_diff_key($entries, array_flip($gkHide)))
      @continue(! $entries)
      <div><b>{{ $group }}</b>
        @foreach ($entries as $key => $e)<span class="{{ in_array($key, $on, true) ? '' : 'no' }}">{{ in_array($key, $on, true) ? '✓' : '✗' }} {{ $e[0] }}</span>@endforeach
      </div>
      @endforeach
    </div>
  </details>

  @if ($payments->isNotEmpty())
  <div class="gk-card">
    <h2 style="margin-bottom:8px">Your payments</h2>
    <table class="gk-mp-tbl">
      <tr><th>Date</th><th>Plan</th><th>Period</th><th>Amount</th><th>Method</th></tr>
      @foreach ($payments as $pay)
      <tr><td>{{ $pay->payment_date }}</td><td>{{ $pay->json_details['plan'] ?? '' }}</td><td>{{ optional($pay->period_start)->format('j M Y') }} to {{ optional($pay->period_end)->format('j M Y') }}</td><td>{{ ($pay->currency ?: $currency).' '.number_format((float) $pay->amount) }}</td><td>{{ $pay->method }}</td></tr>
      @endforeach
    </table>
  </div>
  @endif
</div>
@endsection
