@extends('layouts.backoffice', ['title' => $title])

@push('head')
<link rel="stylesheet" href="{{ asset('assets/gokatale/gk-quick.css') }}?v={{ @filemtime(public_path('assets/gokatale/gk-quick.css')) }}">
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
@include('restaurant._quick-sections')
<div class="gk-q-toast" id="gk-q-toast" hidden></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/gokatale/gk-quick.js') }}?v={{ @filemtime(public_path('assets/gokatale/gk-quick.js')) }}"></script>
@endpush
