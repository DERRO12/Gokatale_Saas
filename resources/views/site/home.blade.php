@extends('layouts.site')

@section('content')

@if ($slides->isNotEmpty())
@include('site._slider')
@else
<header class="gk-hero">
  <div class="gk-wrap">
    <div>
      <span class="gk-eyebrow">Restaurants &amp; shops &middot; POS &middot; Stock &middot; Reports</span>
      <h1>Run your shop or restaurant <em>from one place.</em></h1>
      <p class="lead">Gokatale POS records every sale, tracks your stock, takes orders online and shows you today's profit. The Windows till keeps selling when the internet drops.</p>
      <div class="gk-hero-cta">
        @php($gkFree = $plans->first(fn ($p) => $p->isFree()))
        <a class="gk-btn gk-btn-primary" href="{{ route('start') }}">{{ $gkFree ? 'Start free' : 'Start your free trial' }}</a>
        <a class="gk-btn gk-btn-ghost" href="#pricing">See pricing</a>
      </div>
      <div class="gk-hero-note">{{ $gkFree ? 'Free plan with no end date. No card needed.' : 'No card needed. Set up in under 10 minutes.' }}</div>
      <div class="gk-trust"><span>Works offline</span><span>Mobile money ready</span><span>Local WhatsApp support</span></div>
    </div>
    <div class="gk-mock" aria-hidden="true">
      <div class="gk-mock-bar"><i></i><i></i><i></i></div>
      <div class="gk-mock-grid">
        <div class="gk-tiles">
          <div class="gk-tile hot">Rolex<small>7,000</small></div>
          <div class="gk-tile">Pilau<small>15,000</small></div>
          <div class="gk-tile green">Fresh juice<small>6,000</small></div>
          <div class="gk-tile">Luwombo<small>25,000</small></div>
          <div class="gk-tile">Fish fillet<small>28,000</small></div>
          <div class="gk-tile hot">Chips &amp; chicken<small>18,000</small></div>
          <div class="gk-tile">Matooke<small>9,000</small></div>
          <div class="gk-tile green">Tea<small>3,000</small></div>
          <div class="gk-tile">Samosa<small>2,000</small></div>
        </div>
        <div class="gk-ticket">
          <div><b>Table 4</b><span>Dine in</span></div>
          <div><span>2 &times; Luwombo</span><span>50,000</span></div>
          <div><span>1 &times; Fresh juice</span><span>6,000</span></div>
          <div><span>2 &times; Tea</span><span>6,000</span></div>
          <div class="total"><span>Total</span><span>UGX 62,000</span></div>
          <div style="margin-top:10px"><span class="gk-badge active">Sent to kitchen</span></div>
        </div>
      </div>
    </div>
  </div>
</header>
@endif

@include('site._ask')

@if ($platform['customers'])
<section class="gk-users" aria-label="Businesses using {{ $platform['name'] }}">
  <div class="gk-wrap">
    <p>Used every day by businesses across Uganda</p>
    <ul>@foreach ($platform['customers'] as $c)<li><b>{{ $c['name'] }}</b>@if ($c['town'] || $c['kind'])<span>{{ trim($c['kind'].($c['kind'] && $c['town'] ? ', ' : '').$c['town']) }}</span>@endif</li>@endforeach</ul>
  </div>
</section>
@endif

<section class="gk-section" id="features">
  <div class="gk-wrap">
    <div class="gk-section-head">
      <h2>Everything your business needs, already connected</h2>
      <p>One system for the till, the stock, the kitchen, online orders and the books, so nothing is typed twice. You only see the parts your kind of business uses.</p>
    </div>
    <div class="gk-features">
      <div class="gk-feature"><div class="ico">&#9783;</div><h3>Fast point of sale</h3><p>Dine in, takeaway and delivery orders with modifiers, discounts, split bills and several payment methods, including mobile money.</p></div>
      <div class="gk-feature"><div class="ico">&#9832;</div><h3>Kitchen display and KOT</h3><p>Orders go straight to the right kitchen screen or printer. Cooks mark items started and done, and waiters see it live.</p></div>
      <div class="gk-feature"><div class="ico">&#9638;</div><h3>Tables and waiters</h3><p>See which tables are busy, move and merge orders, and let waiters take orders from their phones.</p></div>
      <div class="gk-feature"><div class="ico">&#9878;</div><h3>Stock that counts itself</h3><p>Each sale takes products off the shelf, or ingredients by recipe. Track purchases, suppliers, waste and low-stock alerts.</p></div>
      <div class="gk-feature"><div class="ico">&#128722;</div><h3>Sell online</h3><p>Your own order page with your items and prices. Customers pick what they want and the order comes to your WhatsApp and your order list.</p></div>
      <div class="gk-feature"><div class="ico">&#9636;</div><h3>Reports that add up</h3><p>Daily sales, profit and loss, item sales, staff performance, register close and tax reports for every outlet.</p></div>
      <div class="gk-feature"><div class="ico">&#9881;</div><h3>Printers and cash drawers</h3><p>Receipt, bill and kitchen printers per outlet, with automatic KOT printing and cash drawer kick.</p></div>
      <div class="gk-feature"><div class="ico">&#9741;</div><h3>QR self-ordering</h3><p>Guests scan the table QR code, browse your menu and order. You approve and it goes to the kitchen.</p></div>
      <div class="gk-feature"><div class="ico">&#9733;</div><h3>Customers and loyalty</h3><p>Customer history, credit and due collection, loyalty points, reservations and SMS or WhatsApp receipts.</p></div>
      <div class="gk-feature"><div class="ico">&#128202;</div><h3>Accounts built in</h3><p>Cash book, profit and loss, balance sheet, cash flow and trial balance. Sales, purchases and expenses post themselves; add bank deposits, loans and bills directly.</p></div>
      <div class="gk-feature"><div class="ico">&#128196;</div><h3>Quotations and invoices</h3><p>Send a quotation for catering or a big order, turn it into an invoice, take part payments and share it on WhatsApp or as a PDF.</p></div>
      <div class="gk-feature"><div class="ico">&#128229;</div><h3>Excel downloads</h3><p>Sales, items sold, purchases, expenses, payments and a full workbook for your accountant, in one click.</p></div>
      <div class="gk-feature"><div class="ico">&#128179;</div><h3>Barcodes and labels</h3><p>Scan barcodes at the till and print price labels for your products.</p></div>
      <div class="gk-feature"><div class="ico">&#128190;</div><h3>Daily backups</h3><p>Your data is backed up every night, and the Windows till keeps its own copy when the internet is off.</p></div>
      <div class="gk-feature"><div class="ico">&#9873;</div><h3>Many outlets, one login</h3><p>Run several branches with their own menus, prices and staff, and compare them on one dashboard.</p></div>
    </div>
  </div>
</section>

@include('site._shots', ['shotsFor' => 'all'])

<section class="gk-section alt">
  <div class="gk-wrap">
    <div class="gk-section-head">
      <h2 id="how-it-works">How it works</h2>
      <p>No installer, no consultant, no waiting. You can sell today.</p>
    </div>
    @php($gkVid = \App\Models\PlatformSetting::read('howto_video'))
    @if ($gkVid)
      @php($gkPoster = \App\Models\PlatformSetting::read('howto_poster'))
      <div class="gk-howto-vid" id="how-it-works-video">
        @if ($t = \App\Models\PlatformSetting::read('howto_title'))<h3>{{ $t }}</h3>@endif
        <video src="{{ asset('storage/'.$gkVid) }}" @if ($gkPoster) poster="{{ asset('storage/'.$gkPoster) }}" @endif controls muted playsinline preload="metadata"></video>
      </div>
      <style>.gk-howto-vid{max-width:960px;margin:0 auto 34px;text-align:center}.gk-howto-vid h3{margin:0 0 12px;font-size:20px}.gk-howto-vid video{width:100%;border-radius:16px;box-shadow:0 18px 50px rgba(5,40,28,.22);background:#000;aspect-ratio:16/9}</style>
      <script>(function(){var v=document.querySelector('.gk-howto-vid video');if(!('IntersectionObserver'in window)||!v)return;var io=new IntersectionObserver(function(e){e.forEach(function(x){if(x.isIntersecting&&v.paused&&!v.dataset.done){v.play().catch(function(){});}else if(!x.isIntersecting&&!v.paused){v.pause();}});},{threshold:.5});io.observe(v);v.addEventListener('volumechange',function(){v.dataset.done=1;});})();</script>
    @endif
    <div class="gk-steps">
      <div class="gk-step"><h3>Create your account</h3><p>Tell us what you need and your kind of business. Start on the free plan, or try any paid plan free.</p></div>
      <div class="gk-step"><h3>Add your items and staff</h3><p>Edit the starter items or paste your price list from Excel or WhatsApp, then add your cashiers and other staff.</p></div>
      <div class="gk-step"><h3>Start selling</h3><p>Open the POS in your browser or install the Windows till app, connect a printer and make your first sale.</p></div>
    </div>
    <div style="margin-top:40px;text-align:center">
      <p class="gk-help" style="margin-bottom:12px">Built for</p>
      <div class="gk-who"><a href="{{ url('restaurant-pos') }}">Restaurants</a><a href="{{ url('cafe-pos') }}">Cafes</a><a href="{{ url('bar-pos') }}">Bars and lounges</a><a href="{{ url('fast-food-pos') }}">Fast food</a><a href="{{ url('hotel-pos') }}">Hotels</a><a href="{{ url('bakery-pos') }}">Bakeries</a><a href="{{ url('supermarket-pos') }}">Supermarkets</a><a href="{{ url('retail-shop-pos') }}">Shops</a><a href="{{ url('pharmacy-pos') }}">Pharmacies</a><a href="{{ url('hardware-shop-pos') }}">Hardware shops</a><a href="{{ url('boutique-pos') }}">Boutiques</a><a href="{{ url('electronics-shop-pos') }}">Phone and electronics shops</a><a href="{{ url('cosmetics-shop-pos') }}">Cosmetics shops</a><a href="{{ url('wholesale-pos') }}">Wholesalers</a><a href="{{ url('sell-online-uganda') }}">Online sellers</a><a href="{{ url('street-food-pos') }}">Kiosks and food trucks</a></div>
    </div>
  </div>
</section>

<section class="gk-section" id="apps">
  <div class="gk-wrap">
    <div class="gk-section-head">
      <h2>Keeps selling when the internet doesn't</h2>
      <p>Use Gokatale in the browser, on the Windows till app or on your phone. They all share the same items, sales and reports.</p>
    </div>
    <div class="gk-features">
      <div class="gk-feature"><div class="ico">&#128187;</div><h3>Windows till app</h3><p>An offline-first desktop till. Sales are saved locally and sync to the cloud as soon as the connection returns.</p></div>
      <div class="gk-feature"><div class="ico">&#128241;</div><h3>Mobile app</h3><p>Take orders at the table, check today's sales and get alerts on your phone, wherever you are.</p></div>
      <div class="gk-feature"><div class="ico">&#9729;</div><h3>Cloud back office</h3><p>Manage menus, stock, staff and reports from any browser. Updates arrive automatically.</p></div>
    </div>
    @include('site._download-buttons')
  </div>
</section>

@include('site._pricing')

@include('site._custom')

<section class="gk-section alt" id="faq">
  <div class="gk-wrap">
    <div class="gk-section-head"><h2>Questions business owners ask us</h2></div>
    <div class="gk-faq">
      @foreach (config('gokatale_seo.home_faq') as [$q, $a])<details><summary>{{ $q }}</summary><p>{{ $a }}</p></details>
      @endforeach
    </div>
  </div>
</section>

@include('site._cta')
@endsection
