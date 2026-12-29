{{-- Home page: for people who need something other than the ready system. --}}
<section class="gk-section" aria-labelledby="gk-custom-h">
  <div class="gk-wrap" style="max-width:860px;text-align:center">
    <h2 id="gk-custom-h" style="font-size:28px;margin:0 0 10px">Need software made just for you?</h2>
    <p style="margin:0 0 20px;color:var(--gk-muted)">A website, a mobile app or a system for the way you work. Tell us what it should do and we write back to you.</p>
    <div class="gk-pains" style="margin-bottom:22px">
      @foreach (\App\Models\CustomRequest::KINDS as $k => [$label, $icon])<a href="{{ route('custom', ['kind' => $k]) }}"><i aria-hidden="true">{{ $icon }}</i> {{ $label }}</a>@endforeach
    </div>
    <a class="gk-btn gk-btn-primary" href="{{ route('custom') }}">Ask for custom software</a>
  </div>
</section>
