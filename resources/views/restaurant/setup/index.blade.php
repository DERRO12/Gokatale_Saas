@extends('layouts.backoffice', ['title' => 'Getting started'])

@section('content')
<div class="gk-setup-head">
  <div>
    <h1>Getting started</h1>
    <p class="gk-help">{{ $progress['done'] }} of {{ $progress['total'] }} done. Each step opens the right page and shows you where to click.</p>
  </div>
  <div class="gk-progress" role="progressbar" aria-valuenow="{{ $progress['done'] }}" aria-valuemax="{{ $progress['total'] }}"><span style="width:{{ round($progress['done'] / max(1, $progress['total']) * 100) }}%"></span></div>
</div>

<div class="gk-grid-3">
  <ol class="gk-checklist">
    @foreach ($steps as $s)
      <li class="gk-task {{ $s['done'] ? 'done' : '' }}">
        <span class="gk-task-dot">{!! $s['done'] ? '&#10003;' : $loop->iteration !!}</span>
        <div class="gk-task-body">
          <b>{{ $s['title'] }}</b>
          <p>{{ $s['text'] }}</p>
          <div class="gk-task-actions">
            <a class="gk-btn gk-btn-sm {{ $s['done'] ? 'gk-btn-ghost' : 'gk-btn-primary' }}" href="{{ url(strtok($s['url'], '#')) }}{{ $s['tour'] ? '?gk_tour='.$s['tour'] : '' }}{{ strstr($s['url'], '#') }}">{{ $s['done'] ? 'Open' : 'Show me' }}</a>
            @if ($s['manual'] && ! $s['done'] && $isOwner)
              <form method="post" action="{{ route('setup.tick', $s['key']) }}">@csrf<button class="gk-btn gk-btn-ghost gk-btn-sm">Mark as done</button></form>
            @endif
          </div>
        </div>
      </li>
    @endforeach
  </ol>

  <div>
    <div class="gk-card" style="margin-bottom:16px">
      @php($gkShop = app(\App\Support\Tenant::class)->isRetail())
      <h3 style="font-size:16px">{{ $gkShop ? 'Your items' : 'Your menu' }}</h3>
      <p class="gk-help">{{ number_format($itemCount) }} items {{ $gkShop ? 'in your shop' : 'on your menu' }}.</p>
      @if ($canImport)
        <a class="gk-btn gk-btn-primary gk-btn-block" href="{{ route('setup.import') }}">Import my products</a>
        <p class="gk-help" style="margin-top:8px">Paste your price list from Excel or WhatsApp, or upload a CSV file.</p>
      @endif
    </div>
    @if ($isOwner)
    <form class="gk-card" method="post" action="{{ route('setup.business') }}" style="margin-bottom:16px" data-gk-keep>@csrf
      <h3 style="font-size:16px">What Gokatale shows you</h3>
      <p class="gk-help">The menu and the POS only show what your kind of business uses. Your items, sales and staff stay when you change this.{{ $gkShop ? ' Not a shop? Ask us in Help and support to change it.' : '' }}</p>
      <div class="gk-field"><label for="business_kind">Your business</label>
        <select id="business_kind" name="business_kind">
          @foreach ($groups as $group => $list)<optgroup label="{{ $group }}">@foreach ($list as $k => $label)<option value="{{ $k }}" @selected($k === $kind)>{{ $label }}</option>@endforeach</optgroup>@endforeach
        </select>
      </div>
      <div class="gk-field"><label for="goal">What you use it for</label>
        <select id="goal" name="goal">
          @foreach (config('gokatale.goals') as $k => $g)<option value="{{ $k }}" @selected($k === $goal)>{{ $g['label'] }}</option>@endforeach
        </select>
      </div>
      <button class="gk-btn gk-btn-ghost gk-btn-block">Save</button>
    </form>
    @endif
    @if ($canAddItems)
    <form class="gk-card" method="post" action="{{ route('setup.starter') }}">@csrf
      <h3 style="font-size:16px">{{ $gkShop ? 'Add starter items' : 'Add a starter menu' }}</h3>
      <p class="gk-help">{{ $gkShop ? 'Ready-made items with usual prices.' : 'Ready-made items with usual prices, a kitchen and tables.' }} Edit or delete any of them later.</p>
      <div class="gk-field"><label for="business_type">Kind of business</label>
        <select id="business_type" name="business_type" data-gk-keep>
          @foreach ($types as $k => $label)<option value="{{ $k }}" @selected($k === $kind)>{{ $label }}</option>@endforeach
        </select>
      </div>
      <button class="gk-btn gk-btn-ghost gk-btn-block">Add starter items</button>
    </form>
    @endif
  </div>
</div>
@endsection
