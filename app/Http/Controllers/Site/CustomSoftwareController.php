<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\CustomRequest;
use App\Models\PlatformSetting;
use App\Services\Messaging\PlatformMailer;
use App\Services\WhatsAppOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Custom software": people who need something made for them say what; the super admin sees it under Custom software. */
class CustomSoftwareController extends Controller
{
    public function show(Request $request): View
    {
        $kind = (string) $request->string('kind');

        return view('site.custom-software', ['kind' => isset(CustomRequest::KINDS[$kind]) ? $kind : null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'kind' => ['required', Rule::in(array_keys(CustomRequest::KINDS))],
            'details' => ['required', 'string', 'min:15', 'max:5000'],
            'wanted' => ['nullable', Rule::in(array_keys(CustomRequest::WHEN))],
            'budget' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:80'],
            'business' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:25', 'regex:/^\+?(?:[\s\-()]*\d){9,15}[\s\-()]*$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'website' => ['prohibited'],   // honeypot
        ], ['kind.*' => 'Pick what you need.', 'details.*' => 'Tell us in a sentence or two what the software should do.', 'name.*' => 'Please enter your name.',
            'phone.*' => 'Please enter a full phone number, for example 0772 123456.', 'email.*' => 'That email address does not look right.']);
        unset($d['website']);
        $country = (string) $request->header('CF-IPCountry');
        $values = array_map(fn ($v) => $v === null ? null : trim($v), $d);
        $values['phone'] = WhatsAppOrders::phone($d['phone']);

        // Pressing Send twice keeps one request.
        $same = CustomRequest::where('phone', $values['phone'])->where('details', $values['details'])->where('created_at', '>', now()->subDay())->exists();
        if (! $same) {
            $row = CustomRequest::create($values + ['status' => 'new', 'source' => $request->session()->get('gk_source'),
                'country' => preg_match('/^[A-Z]{2}$/', $country) ? $country : null]);
            app()->terminating(fn () => self::tellUs($row));   // after the page is sent, so a slow mail server keeps nobody waiting
        }

        return redirect()->route('custom')->with('sent', $values['name']);
    }

    /** An email to the support address in Platform settings, when email is set up. The request is in the panel either way. */
    private static function tellUs(CustomRequest $r): void
    {
        $to = (string) PlatformSetting::read('support_email', '');
        $mailer = app(PlatformMailer::class);
        if ($to === '' || ! $mailer->configured()) {
            return;
        }
        $body = "{$r->name}".($r->business ? " ({$r->business})" : '')." asked for custom software: {$r->kindLabel()}.\n\n{$r->details}\n\nPhone: +{$r->phone}"
            .($r->email ? "\nEmail: {$r->email}" : '').($r->budget ? "\nBudget: {$r->budget}" : '')."\n\nOpen it: ".route('admin.custom.index');
        if ($error = $mailer->send($to, 'New custom software request', $body)) {
            logger()->warning('Custom software request email failed: '.$error);
        }
    }
}
