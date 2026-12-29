@extends('admin.layout', ['title' => 'Backup and reset: '.$c->business_name])

@section('content')
@php $names = ['sales-reset' => 'Before the sales were reset', 'emptied' => 'Before it was emptied', 'import' => 'Before a backup was imported']; @endphp
<style>.gk-sure{display:grid;grid-template-columns:1fr 1fr;gap:12px}@media(max-width:640px){.gk-sure{grid-template-columns:1fr}} .gk-data .gk-card{margin-bottom:16px} .gk-data h3{font-size:16px} .gk-data p{font-size:14px;margin:0 0 12px} .gk-data details summary{cursor:pointer;color:var(--gk-danger);font-size:14px}</style>
<div class="gk-data" style="max-width:760px">
  <p><a href="{{ route('admin.restaurants.show', $c) }}">Back to {{ $c->business_name }}</a></p>
  <p class="gk-help">A very big business can take a few minutes. If the page stops loading, the work still finishes: open this page again after a while.</p>

  <div class="gk-card">
    <h3>Download a backup</h3>
    <p>One file with everything this business has: sales, stock, customers, staff, settings and pictures. The file is locked and opens only on this website, so nobody else can read it.</p>
    <form method="post" action="{{ route('admin.restaurants.data.download', $c) }}">@csrf
      <div class="gk-field"><label for="b-pw">Your password</label><input id="b-pw" type="password" name="password" required autocomplete="current-password"></div>
      <button class="gk-btn gk-btn-primary">Download backup</button></form>
  </div>

  <div class="gk-card">
    <h3>Import a backup</h3>
    <p>Puts the business back as it was when the backup was made. Everything added since then is replaced. The plan and its end date do not change.</p>
    <form method="post" action="{{ route('admin.restaurants.data.import', $c) }}" enctype="multipart/form-data" autocomplete="off" onsubmit="this.querySelector('button').disabled = true">@csrf
      <div class="gk-field"><label for="i-file">Backup file (up to 100 MB)</label><input id="i-file" type="file" name="file" accept=".gkbackup" required></div>
      @include('admin.restaurants._sure')
      <button class="gk-btn gk-btn-danger">Import and replace</button></form>
  </div>

  <div class="gk-card">
    <h3>Reset sales</h3>
    <p>Removes {{ $sales ? 'all '.number_format($sales).' sales' : 'all sales' }}, orders, invoices, customer debts and payments, and till openings and closings. Finished hotel bookings go too. Items, prices, purchases, expenses, customers and staff stay.</p>
    <p><b>Stock goes back up</b> by what was sold, as if nothing had been sold. Sales that a till has not sent yet still come in later.</p>
    <details><summary>Reset the sales</summary>
      <form method="post" action="{{ route('admin.restaurants.data.reset-sales', $c) }}" autocomplete="off" style="margin-top:12px" onsubmit="this.querySelector('button').disabled = true">@csrf
        @include('admin.restaurants._sure')
        <button class="gk-btn gk-btn-danger">Reset sales to zero</button></form></details>
  </div>

  <div class="gk-card">
    <h3>Empty the business</h3>
    <p>Removes everything it has entered: items, stock, sales, invoices, purchases, expenses, customers, suppliers, tables, rooms and bookings.</p>
    <p>Its settings, branches, staff logins and rights, tills, printers, kitchens and payment methods stay, and so does its plan.</p>
    <details><summary>Empty it</summary>
      <form method="post" action="{{ route('admin.restaurants.data.empty', $c) }}" autocomplete="off" style="margin-top:12px" onsubmit="this.querySelector('button').disabled = true">@csrf
        @include('admin.restaurants._sure')
        <button class="gk-btn gk-btn-danger">Empty {{ $c->business_name }}</button></form></details>
  </div>

  <div class="gk-card">
    <h3>Copies kept on the server</h3>
    <p>Before a reset, an empty or an import, a copy is saved here for {{ $keep }} days, so you can go back.</p>
    @forelse ($copies as $copy)
      <div style="border-top:1px solid var(--gk-line);padding:12px 0">
        <b>{{ $copy['at']->format('j M Y, H:i') }}</b> &middot; {{ $names[$copy['before']] ?? $copy['before'] }} &middot; {{ \Illuminate\Support\Number::fileSize($copy['size'], 1) }}
        <details style="margin-top:6px"><summary>Go back to this copy</summary>
          <form method="post" action="{{ route('admin.restaurants.data.import', $c) }}" autocomplete="off" style="margin-top:12px" onsubmit="this.querySelector('button').disabled = true">@csrf
            <input type="hidden" name="copy" value="{{ $copy['name'] }}">
            @include('admin.restaurants._sure')
            <button class="gk-btn gk-btn-danger gk-btn-sm">Go back to this copy</button></form></details>
      </div>
    @empty
      <p class="gk-help">No copies yet.</p>
    @endforelse
  </div>
</div>
@endsection
