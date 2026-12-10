@extends('layouts.backoffice', ['title' => 'Not in your plan'])

@section('content')
<div class="gk-card" style="max-width:760px">
  <h2 style="margin:0 0 6px;font-size:21px">{{ $feature ? $feature[0] : 'This page' }} is not in your plan</h2>
  @if ($feature)<p style="margin:0 0 12px;color:#334">Part of {{ $group }}.</p>@endif
  <p class="gk-help" style="margin:0 0 16px">You are on the <b>{{ $current?->plan_name ?? 'current' }}</b> plan. To use this, move to a plan that includes it. Your sales, menu and settings stay as they are.</p>

  @if ($plans->isNotEmpty())
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:18px">
    @foreach ($plans as $p)
    <div style="border:1px solid #dfe7e3;border-radius:12px;padding:14px">
      <b style="font-size:16px">{{ $p->plan_name }}</b>
      <div style="font-size:20px;font-weight:800;margin:4px 0">{{ $currency }} {{ number_format((float) $p->monthly_cost) }}<small style="font-size:12px;font-weight:500"> / month</small></div>
      <div class="gk-help">Includes {{ $feature[0] }}</div>
    </div>
    @endforeach
  </div>
  @endif

  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <a class="gk-btn gk-btn-primary" href="{{ url('support') }}?{{ http_build_query(['category' => 'billing', 'subject' => 'Please upgrade my plan'.($feature ? ' to get '.$feature[0] : '')]) }}">Ask to upgrade</a>
    @if ($whatsapp)
    <a class="gk-btn gk-btn-ghost" target="_blank" rel="noopener" href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Hello, I want to upgrade my Gokatale plan'.($feature ? ' to get '.$feature[0] : '').'. Business: '.$business) }}">WhatsApp us</a>
    @endif
  </div>

  @if ($included)
  <details style="margin:18px 0 0"><summary class="gk-help" style="cursor:pointer">What your plan includes</summary><p class="gk-help">The POS, plus: {{ implode(', ', $included) }}.</p></details>
  @endif
</div>
@endsection
