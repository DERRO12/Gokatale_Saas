@extends('layouts.backoffice', ['title' => $title])

@push('head')
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk-quick.css') }}?v={{ @filemtime(public_path('assets/gokatale/gk-quick.css')) }}">
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@php
  $lists = [
    ['key' => $key, 'cfg' => $cfg, 'rows' => $rows, 'can' => $can],
  ];
  if ($with) { $lists[] = ['key' => $with['key'], 'cfg' => $with['cfg'], 'rows' => $with['rows'], 'can' => $with['can']]; }
  $areaOptions = $areas;
@endphp

@section('content')
<div class="gk-q-wrap {{ $with ? 'two' : '' }}">
@foreach ($lists as $L)
  @php $c = $L['cfg']; $fields = $c['fields']; $first = array_key_first($fields); @endphp
  <section class="gk-q" data-list="{{ $L['key'] }}" data-url="{{ url('manage/'.$L['key']) }}" data-one="{{ $c['one'] }}" style="--gkq-cols: minmax(0,2fr){{ str_repeat(' minmax(0,1fr)', count($fields) - 1) }} auto">
    <header class="gk-q-head">
      <div><h2>{{ $c['title'] }} <span class="gk-q-count">{{ count($L['rows']) }}</span></h2><p>{{ $c['help'] ?? '' }}</p></div>
    </header>

    @if ($L['can']['add'])
    <form class="gk-q-add" autocomplete="off">
      @foreach ($fields as $col => [$label, $type, $req, $def])
        @if ($type === 'area')
          <select name="{{ $col }}" class="gk-q-in" data-area-select title="{{ $label }}">
            @foreach ($areaOptions as $aid => $aname)<option value="{{ $aid }}">{{ $aname }}</option>@endforeach
            @if (! count($areaOptions))<option value="">Main area</option>@endif
          </select>
        @else
          <input name="{{ $col }}" class="gk-q-in {{ $col === $first ? 'grow' : '' }}" type="{{ $type === 'number' ? 'number' : 'text' }}" placeholder="{{ $label }}{{ $col === $first && !empty($c['many']) ? ' (optional)' : '' }}" @if($type === 'number') min="0" step="any" @endif @if($def !== '' && $def !== null && $type === 'number') value="{{ $def }}" @endif maxlength="50">
        @endif
      @endforeach
      @if (! empty($c['many']))
        <label class="gk-q-many" title="How many to add">× <input name="count" type="number" min="1" max="50" value="1"></label>
      @endif
      <button class="gk-q-btn primary" type="submit">Add</button>
    </form>
    @endif

    <div class="gk-q-list">
      <div class="gk-q-row gk-q-cols">
        @foreach ($fields as $col => [$label])<span class="c-{{ $col === $first ? 'main' : 'sub' }}">{{ $label }}</span>@endforeach
        <span class="c-act"></span>
      </div>
      @foreach ($L['rows'] as $row)
        @include('restaurant._quick-row', ['row' => $row, 'fields' => $fields, 'first' => $first, 'can' => $L['can'], 'areaOptions' => $areaOptions])
      @endforeach
      <p class="gk-q-empty" @if(count($L['rows'])) hidden @endif>Nothing here yet. Add the first {{ $c['one'] }} above.</p>
    </div>
    <template class="gk-q-tpl">@include('restaurant._quick-row', ['row' => (object) array_merge(['id' => 0], array_fill_keys(array_keys($fields), '')), 'fields' => $fields, 'first' => $first, 'can' => $L['can'], 'areaOptions' => $areaOptions])</template>
  </section>
@endforeach
</div>
<div class="gk-q-toast" id="gk-q-toast" hidden></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/gokatale/gk-quick.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-quick.js')) }}"></script>
@endpush
