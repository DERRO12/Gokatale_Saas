@extends('admin.layout', ['title' => 'Delete '.$c->business_name])

@section('content')
<div style="max-width:720px">
  <p><a href="{{ route('admin.restaurants.show', $c) }}">Back to {{ $c->business_name }}</a></p>
  @if ($state['status'] === 'active' || ($lastSale && $lastSale >= today()->subDays(7)->toDateString()))
    <div class="gk-alert gk-alert-error"><b>This business looks in use.</b>
      @if ($state['status'] === 'active') Its subscription is paid{{ $state['ends_at'] ? ' until '.\Carbon\Carbon::parse($state['ends_at'])->format('j M Y') : '' }}.@endif
      @if ($lastSale) Its last sale was on {{ \Carbon\Carbon::parse($lastSale)->format('j M Y') }}.@endif</div>
  @endif
  <div class="gk-card" style="margin-bottom:16px">
    <h3 style="font-size:16px">What it holds</h3>
    <dl class="gk-dl">
      <dt>Owner</dt><dd>{{ $c->owner_name }} &middot; {{ $c->owner_phone }} &middot; {{ $c->owner_email }}</dd>
      <dt>Sales</dt><dd>{{ number_format($sales) }}{{ $lastSale ? ', the last one on '.\Carbon\Carbon::parse($lastSale)->format('j M Y') : '' }}</dd>
      <dt>Staff accounts</dt><dd>{{ number_format($staff) }}</dd>
      <dt>Paid to Gokatale</dt><dd>{{ $paid > 0 ? number_format($paid).' '.$currency.' (these payments stay in your Payments page)' : 'Nothing yet' }}</dd>
      <dt>Space</dt><dd>About {{ \Illuminate\Support\Number::fileSize($size['bytes'], 1) }} in {{ number_format($size['rows']) }} records, plus its pictures</dd>
      @if ($devices->isNotEmpty())
        <dt>Tills and phones</dt><dd>@foreach ($devices as $d){{ $d->device_name ?: $d->device_type }}, last seen {{ $d->last_used_at?->format('j M Y H:i') ?? 'never' }}@if (! $loop->last)<br>@endif @endforeach</dd>
      @endif
    </dl>
  </div>
  <div class="gk-card">
    <h3 style="font-size:16px">What happens</h3>
    <ul style="margin:0 0 16px;padding-left:20px;font-size:14px;line-height:1.7">
      <li>Its staff are logged out at once, and its online page closes.</li>
      <li>For {{ $days }} days you can restore it with everything in it.</li>
      <li>On {{ now()->addDays($days)->format('j M Y') }} its sales, stock, staff, customers and pictures are erased. That cannot be undone.</li>
      <li>To keep it for longer, <a href="{{ route('admin.restaurants.data.show', $c) }}">download its backup</a> first. You can import that even after it is erased.</li>
      @if ($devices->isNotEmpty())<li>Sales a Windows till has not sent yet stay on that computer. They are sent only if you restore the business.</li>@endif
    </ul>
    <form method="post" action="{{ route('admin.restaurants.destroy', $c) }}" autocomplete="off">@csrf @method('DELETE')
      <div class="gk-field"><label for="del-reason">Reason</label><select id="del-reason" name="reason">@foreach ($reasons as $r)<option @selected(old('reason') === $r)>{{ $r }}</option>@endforeach</select></div>
      <div class="gk-field"><label for="del-code">Type the business code <b>{{ $c->slug }}</b></label><input id="del-code" type="text" name="code" value="{{ old('code') }}" required autocapitalize="none" spellcheck="false" autocomplete="off"></div>
      <div class="gk-field"><label for="del-pw">Your password</label><input id="del-pw" type="password" name="password" required autocomplete="current-password"></div>
      <label class="gk-check"><input type="checkbox" name="notify[]" value="sms"> Tell the owner by SMS</label>
      <label class="gk-check"><input type="checkbox" name="notify[]" value="email"> Tell the owner by email</label>
      <button class="gk-btn gk-btn-danger" style="margin-top:12px">Delete {{ $c->business_name }}</button>
      <a class="gk-btn gk-btn-ghost" style="margin-top:12px" href="{{ route('admin.restaurants.show', $c) }}">Keep it</a>
    </form>
  </div>
</div>
@endsection
