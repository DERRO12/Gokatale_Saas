<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Messaging\Broadcaster;
use App\Services\Messaging\EgoSms;
use App\Services\Messaging\PlatformMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Email and SMS to restaurant owners: compose, send to a group, and see what was sent. */
class MessageController extends Controller
{
    public function index(Request $request, PlatformMailer $mailer, EgoSms $sms): View
    {
        return view('admin.messages', [
            'audiences' => Broadcaster::AUDIENCES,
            'placeholders' => Broadcaster::PLACEHOLDERS,
            'restaurants' => Company::tenants()->orderBy('business_name')->get(['id', 'business_name', 'slug']),
            'emailReady' => $mailer->configured(),
            'smsReady' => $sms->configured(),
            'selected' => (int) $request->query('restaurant'),
            'history' => DB::table('gk_messages as m')->leftJoin('tbl_companies as c', 'c.id', '=', 'm.company_id')
                ->orderByDesc('m.id')->limit(50)
                ->get(['m.created_at', 'm.channel', 'm.recipient', 'm.subject', 'm.body', 'm.kind', 'm.status', 'm.error', 'c.business_name', 'm.company_id']),
        ]);
    }

    public function send(Request $request, Broadcaster $broadcaster): RedirectResponse
    {
        $d = $request->validate([
            'audience' => ['required', Rule::in(array_keys(Broadcaster::AUDIENCES))],
            'company_id' => ['nullable', 'required_if:audience,one', 'integer'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(['email', 'sms'])],
            'subject' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
        ], ['channels.required' => 'Tick email, SMS or both.']);
        if (in_array('email', $d['channels'], true) && trim((string) ($d['subject'] ?? '')) === '') {
            return back()->withInput()->withErrors(['subject' => 'Emails need a subject.']);
        }

        $companies = $broadcaster->audience($d['audience'], $d['company_id'] ?? null)->get();
        if ($companies->isEmpty()) {
            return back()->withInput()->withErrors(['audience' => 'No restaurants in that group.']);
        }
        @set_time_limit(0);   // large groups: email goes one by one
        $r = $broadcaster->send($companies, $d['channels'], (string) ($d['subject'] ?? ''), $d['body'], 'broadcast', $request->user()->id);

        $parts = [];
        if (in_array('email', $d['channels'], true)) {
            $parts[] = "{$r['email_sent']} emails sent".($r['email_failed'] ? ", {$r['email_failed']} failed" : '');
        }
        if (in_array('sms', $d['channels'], true)) {
            $parts[] = "{$r['sms_sent']} SMS sent".($r['sms_failed'] ? ", {$r['sms_failed']} failed" : '').($r['cost'] ? ' (cost '.number_format($r['cost'], 2).')' : '');
        }
        if ($r['skipped']) {
            $parts[] = "{$r['skipped']} skipped for a missing email or phone";
        }
        $back = back()->with('ok', implode('; ', $parts).'.');

        return $r['errors'] ? $back->withErrors(['send' => 'Problem: '.implode(' | ', array_slice($r['errors'], 0, 2))]) : $back;
    }
}
