<section class="gk-section">
  <div class="gk-wrap">
    <div class="gk-cta-band">
      <div><h2>Ready to get started?</h2><p>Tell us what you need and we set up {{ isset($ctaType) && $ctaType ? 'everything' : 'your shop or restaurant' }} to fit. You can make your first sale today.</p></div>
      <div style="display:flex;gap:12px;flex-wrap:wrap">
        <a class="gk-btn gk-btn-accent" href="{{ route('start', array_filter(['type' => $ctaType ?? null])) }}">{{ \App\Models\Plan::free() ? 'Start free' : 'Start free trial' }}</a>
        @if ($platform['whatsapp'])<a class="gk-btn gk-btn-ghost" style="color:#fff!important;border-color:#43524c" href="https://wa.me/{{ $platform['whatsapp'] }}" target="_blank" rel="noopener">Talk to us on WhatsApp</a>@endif
      </div>
    </div>
  </div>
</section>
