@php $n = $platform['name']; @endphp
@extends('layouts.site', ['title' => 'Privacy policy | '.$n, 'description' => 'What '.$n.' keeps about you, your business and your customers, why, who can see it, and how to have it corrected or deleted.', 'crumbs' => [['Privacy policy', route('privacy')]], 'askCard' => false])

@section('content')
@include('site._legal', ['h1' => 'Privacy policy', 'lead' => 'What we keep, why we keep it, who can see it, and how to have it corrected or deleted.', 'changed' => '30 December 2026'])
<section class="gk-section"><div class="gk-wrap" style="display:block"><article class="gk-article">
  <h2 style="margin-top:0">1. Who this is about</h2>
  <ul>
    <li><b>Business owners and staff</b> who use {{ $n }}. We decide how their account details are used.</li>
    <li><b>Customers and suppliers of those businesses</b>. The business decides what it writes down about them, and we store it for the business. If you are a customer of a shop, restaurant or hotel, ask that business first.</li>
    <li><b>Visitors</b> of this website.</li>
  </ul>

  <h2>2. What we keep</h2>
  <ul>
    <li><b>Account details:</b> business name, owner's name, phone, email, country, kind of business, and the names, roles and contacts of staff. Passwords are stored scrambled, so nobody can read them.</li>
    <li><b>Business records:</b> items, stock, sales, payments, expenses, bookings, customers, suppliers and what the business types in.</li>
    <li><b>Orders and room requests:</b> the name, phone number, address and order that a customer types on a business's online page.</li>
    <li><b>Messages to us:</b> support requests, your answers to our setup questions, and requests for custom software.</li>
    <li><b>Activity:</b> pages opened, changes made, IP address, country and browser. We use it for security and to fix faults, and it is deleted after 90 days.</li>
  </ul>
  <p>We do not ask for or store your mobile money PIN or your card number.</p>

  <h2>3. Why we use it</h2>
  <p>To run the service, keep it safe, help you when you ask, send receipts, codes and renewal reminders, and improve the system. We do not sell your data, and we do not use your customers' contacts for our own advertising.</p>

  <h2>4. Who can see it</h2>
  <ul>
    <li><b>Your business only.</b> Each business sees its own records and never another one's. Inside your business, you decide what each staff member can see.</li>
    <li><b>Our support team</b> can open an account to help you or to fix a fault.</li>
    <li><b>Companies that help us run the service:</b> our hosting company, and Cloudflare, which carries the traffic to the site. When a message goes out by email, SMS or WhatsApp, the company that delivers it gets the address or number and the text. These companies can be outside Uganda.</li>
    <li><b>Gokatale AI:</b> a question you type to the assistant, and the sales figures and staff names needed to answer it, can be sent to an outside AI company, which may use them to improve its products. Records of single customers, suppliers and invoices are not sent to the free AI companies. If you don't want this, don't use the assistant.</li>
    @if ($platform['ga_id'] ?? null)<li><b>Google Analytics</b> counts visits to this website for us.</li>@endif
    <li><b>The authorities,</b> when the law requires it.</li>
  </ul>
  <p>Some pages can show a YouTube video. YouTube then learns that you opened the video.</p>

  <h2>5. Cookies</h2>
  <p>We use cookies to keep you signed in, to protect forms and to remember which link brought you to the site.@if ($platform['ga_id'] ?? null) Google Analytics sets its own cookies to count visits.@endif The Windows app keeps a copy of your items and sales on that computer, so that it works without internet.</p>

  <h2>6. How long we keep it</h2>
  <ul>
    <li>Business records stay for as long as the account exists, also while a plan is not renewed.</li>
    <li>When an account is deleted, it can be brought back for 30 days, then its records are erased.</li>
    <li>Nightly backups are deleted after 14 days, so erased records can stay in a backup for that time.</li>
    <li>Records of subscription payments are kept for our books.</li>
  </ul>

  <h2>7. Your rights</h2>
  <p>You can ask us what we hold about you, have it corrected or deleted, or object to how it is used. Uganda's Data Protection and Privacy Act, 2019 gives you these rights. If you are not happy with our answer, you can complain to the Personal Data Protection Office.</p>

  <h2>8. Safety</h2>
  <p>The connection to the site is encrypted, wrong sign-ins are limited, and records are backed up every night. No system is perfectly safe. If your data is ever exposed, we will tell you and the authorities as the law requires.</p>

  <h2>9. Contact</h2>
  <p>For questions about privacy, or to have something corrected or deleted:</p>
  @include('site._legal-contact')
  <p>See also the <a href="{{ route('terms') }}">terms of service</a>.</p>
</article></div></section>
@endsection
