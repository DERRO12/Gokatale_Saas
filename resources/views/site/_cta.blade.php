<section class="gk-section">
  <div class="gk-wrap">
    <div class="gk-cta-band">
      <div><h2>Ready for a calmer service?</h2><p>Create your restaurant account and take your first order today.</p></div>
      <div style="display:flex;gap:12px;flex-wrap:wrap">
        <a class="gk-btn gk-btn-accent" href="{{ \App\Models\Plan::free() ? route('signup', ['plan' => \App\Models\Plan::free()->id]) : route('signup') }}">{{ \App\Models\Plan::free() ? 'Start free' : 'Start free trial' }}</a>
        @if ($platform['whatsapp'])<a class="gk-btn gk-btn-ghost" style="color:#fff!important;border-color:#43524c" href="https://wa.me/{{ $platform['whatsapp'] }}" target="_blank" rel="noopener">Talk to us on WhatsApp</a>@endif
      </div>
    </div>
  </div>
</section>
