@php
  $n = $platform['name'];
  $grace = (int) \App\Models\PlatformSetting::read('grace_days');
@endphp
@extends('layouts.site', ['title' => 'Terms of service | '.$n, 'description' => 'The rules for using '.$n.': your account, plans and payment, your data, and what we both promise.', 'crumbs' => [['Terms of service', route('terms')]], 'askCard' => false])

@section('content')
@include('site._legal', ['h1' => 'Terms of service', 'lead' => 'The rules for using '.$n.', in plain words. You accept them when you create an account or use the system.', 'changed' => '30 December 2026'])
<section class="gk-section"><div class="gk-wrap" style="display:block"><article class="gk-article">
  <h2 style="margin-top:0">1. What we provide</h2>
  <p>{{ $n }} is software for running a business: a till, stock, customers, staff, reports and an online order page. You use it in a browser, on the Windows till app or on the Android app. What you can use depends on your plan, shown under <a href="{{ route('home') }}#pricing">Pricing</a>.</p>

  <h2>2. Your account</h2>
  <ul>
    <li>Give your real business name, phone number and email, and keep them up to date. We use them to reach you and to give you back your account when you lose the password.</li>
    <li>You decide who works in your account and what they may do. What your staff do with their logins and PINs counts as done by your business.</li>
    <li>Keep passwords and PINs secret. Tell us quickly if you think someone else is using your account.</li>
  </ul>

  <h2>3. Plans and payment</h2>
  <ul>
    <li>The free plan has no end date. Paid plans can start with a free trial, and no card is needed.</li>
    <li>Paid plans are paid in advance, by the month or the year, by mobile money or bank. We send the payment details when you choose a plan under My plan.</li>
    <li>@if ($grace > 0)If a renewal is late, your account goes on working for {{ $grace }} more {{ $grace === 1 ? 'day' : 'days' }}. After that it is paused until you pay.@else If a renewal is late, your account is paused until you pay.@endif Your records stay in the system while it is paused.</li>
    <li>You can stop at any time by not renewing. If you paid twice or by mistake, contact us and we will put it right.</li>
    <li>If a price changes, we tell you before your next renewal. A period you have already paid for does not change.</li>
  </ul>

  <h2>4. Your data belongs to you</h2>
  <p>Your items, sales, customers and reports are yours. You can download them to Excel when your plan includes it, or ask us for them. We use them only to run the service for you, as the <a href="{{ route('privacy') }}">privacy policy</a> says.</p>

  <h2>5. What you may not do</h2>
  <ul>
    <li>Use {{ $n }} for anything against the law, or to sell what the law does not allow.</li>
    <li>Try to get into another business's data, break the security, or overload the service.</li>
    <li>Copy or resell the software as your own.</li>
    <li>Send unwanted messages to people through the system.</li>
  </ul>
  <p>We can pause an account that does these things. When we can, we talk to you first.</p>

  <h2>6. Your part as a business</h2>
  <p>Your prices, taxes, receipts and what you sell are your responsibility, and so are your orders and payments with your own customers. {{ $n }} helps you count, but it does not replace your accountant and does not file taxes for you. Check the figures before you rely on them for tax or a loan.</p>

  <h2>7. When something goes wrong</h2>
  <p>We work to keep the service running and we back up the database every night. Still, no software or internet connection works all the time, so we cannot promise that the service never stops or never has a mistake. The Windows till app keeps selling without internet. Download your reports from time to time so that you have your own copy.</p>

  <h2>8. Closing an account</h2>
  <p>Ask us to delete your account at any time. It closes at once and can be brought back for 30 days. After that its records are erased for good. Records of your subscription payments are kept for our own books.</p>

  <h2>9. Changes and law</h2>
  <p>When we change these terms, we put the new text and date on this page. If a change matters for you, we also tell you inside the system. The laws of Uganda apply.</p>

  <h2>10. Contact</h2>
  @include('site._legal-contact')
</article></div></section>
@endsection
