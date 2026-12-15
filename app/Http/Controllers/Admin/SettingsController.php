<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Services\Messaging\EgoSms;
use App\Services\Messaging\PlatformMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /** Section => [key => [label, validation, type]]. Type "secret" is stored encrypted and never shown. */
    public const SECTIONS = [
        'Platform' => [
            'platform_name' => ['Platform name', ['required', 'string', 'max:60'], 'text'],
            'support_whatsapp' => ['Support WhatsApp number (with country code)', ['nullable', 'string', 'max:30'], 'text'],
            'support_phone' => ['Support phone', ['nullable', 'string', 'max:30'], 'text'],
            'support_email' => ['Support email (replies to platform emails go here)', ['nullable', 'email', 'max:100'], 'text'],
            'currency' => ['Billing currency', ['required', 'string', 'max:5'], 'text'],
            'default_trial_days' => ['Default trial days', ['required', 'integer', 'min:0', 'max:365'], 'number'],
            'grace_days' => ['Grace days after a missed payment', ['required', 'integer', 'min:0', 'max:60'], 'number'],
            'signup_enabled' => ['Allow self-signup (1 = yes, 0 = no)', ['required', 'in:0,1'], 'text'],
            'mobile_money_instructions' => ['Mobile money payment instructions shown to restaurants', ['nullable', 'string', 'max:2000'], 'textarea'],
        ],
        'Search engines and social' => [
            'seo_title' => ['Home page title in Google (empty = automatic)', ['nullable', 'string', 'max:70'], 'text'],
            'seo_description' => ['Home page description in Google (empty = automatic, best 140-160 letters)', ['nullable', 'string', 'max:300'], 'textarea'],
            'google_site_verification' => ['Google Search Console code (only the content="..." value)', ['nullable', 'string', 'max:120'], 'text'],
            'bing_site_verification' => ['Bing Webmaster code (only the content="..." value)', ['nullable', 'string', 'max:120'], 'text'],
            'featured_customers' => ['Businesses that use Gokatale, shown on the home page and to AI assistants. One per line: Name | Town | kind of business. Only list real customers who agreed to be named', ['nullable', 'string', 'max:2000'], 'textarea'],
            'google_analytics_id' => ['Google Analytics 4 measurement ID, for example G-AB12CD34EF (optional: visitor numbers in Google Analytics)', ['nullable', 'string', 'max:20', 'regex:/^G-[A-Z0-9]{4,15}$/'], 'text'],
            'business_address' => ['Business address or town shown to Google (for example Kampala, Uganda)', ['nullable', 'string', 'max:160'], 'text'],
            'social_facebook' => ['Facebook page link', ['nullable', 'url', 'max:200'], 'text'],
            'social_instagram' => ['Instagram link', ['nullable', 'url', 'max:200'], 'text'],
            'social_x' => ['X (Twitter) link', ['nullable', 'url', 'max:200'], 'text'],
            'social_tiktok' => ['TikTok link', ['nullable', 'url', 'max:200'], 'text'],
            'social_youtube' => ['YouTube link', ['nullable', 'url', 'max:200'], 'text'],
            'social_linkedin' => ['LinkedIn link', ['nullable', 'url', 'max:200'], 'text'],
        ],
        'Email (Gmail)' => [
            'smtp_username' => ['Gmail address that sends the emails', ['nullable', 'email', 'max:100'], 'text'],
            'smtp_password' => ['Gmail app password (16 letters). Leave empty to keep the saved one', ['nullable', 'string', 'max:100'], 'secret'],
            'smtp_from_name' => ['Sender name shown to clients', ['nullable', 'string', 'max:60'], 'text'],
            'smtp_host' => ['SMTP server (smtp.gmail.com for Gmail)', ['nullable', 'string', 'max:100'], 'text'],
            'smtp_port' => ['SMTP port (587 for Gmail)', ['nullable', 'integer', 'in:25,465,587,2525'], 'number'],
        ],
        'SMS (EgoSMS)' => [
            'egosms_username' => ['EgoSMS username', ['nullable', 'string', 'max:60'], 'text'],
            'egosms_password' => ['EgoSMS password or API key (Settings > API Settings in EgoSMS). Leave empty to keep the saved one', ['nullable', 'string', 'max:100'], 'secret'],
            'egosms_sender_id' => ['Sender ID approved on your EgoSMS account (up to 11 characters)', ['nullable', 'string', 'max:11'], 'text'],
        ],
        'WhatsApp (Twilio)' => [
            'twilio_sid' => ['Twilio Account SID (starts with AC)', ['nullable', 'string', 'max:64', 'regex:/^AC[0-9a-fA-F]{32}$/'], 'text'],
            'twilio_token' => ['Twilio Auth Token. Leave empty to keep the saved one', ['nullable', 'string', 'max:100'], 'secret'],
            'twilio_whatsapp_from' => ['WhatsApp sender number in Twilio, with country code (Sandbox: +14155238886)', ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s]{8,18}$/'], 'text'],
        ],
        'AI assistant (Claude)' => [
            'ai_assistant' => ['Gokatale AI chat button in every back office (1 = on, 0 = off)', ['required', 'in:0,1'], 'text'],
            'ai_engine' => ['Which AI answers: auto (Claude if its key is set, else the free AI, else built-in answers), claude, free (the free AI below) or basic (built-in answers only, no AI service)', ['required', 'in:auto,claude,free,basic'], 'select'],
            'anthropic_api_key' => ['Anthropic API key (from platform.claude.com, starts with sk-ant-). Leave empty to keep the saved one', ['nullable', 'string', 'max:300', 'regex:/^sk-ant-[A-Za-z0-9_\-]+$/'], 'secret'],
            'ai_site' => ['Gokatale AI on the public website for visitors (1 = on, 0 = off)', ['required', 'in:0,1'], 'text'],
            'ai_site_visitor_limit' => ['Website: questions each visitor can ask per day', ['required', 'integer', 'min:0', 'max:100'], 'number'],
            'ai_site_daily_limit' => ['Website: questions from all visitors together per day', ['required', 'integer', 'min:0', 'max:10000'], 'number'],
            'ai_daily_limit' => ['Questions each business can ask per day (all its users together). Each question costs about UGX 50-300 in Claude fees', ['required', 'integer', 'min:0', 'max:1000'], 'number'],
        ],
        'Free AI (no Claude fees)' => [
            'ai_free_provider' => ['Free AI service: groq, openrouter, gemini or custom. Used when there is no Anthropic key (or Claude fails). Free keys: console.groq.com, openrouter.ai/keys, aistudio.google.com/apikey', ['required', 'in:groq,openrouter,gemini,custom'], 'select'],
            'ai_free_key' => ['API key of that free service. Leave empty to keep the saved one', ['nullable', 'string', 'max:300', 'regex:/^[A-Za-z0-9_\-\.:]+$/'], 'secret'],
            'ai_free_model' => ['Model (empty = the usual free one: Groq llama-3.3-70b-versatile, OpenRouter meta-llama/llama-3.3-70b-instruct:free, Gemini gemini-2.5-flash)', ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-\.:\/]+$/'], 'text'],
            'ai_free_base_url' => ['Only for custom: the API address ending in /v1', ['nullable', 'url:https', 'max:200'], 'text'],
        ],
        'Automatic messages' => [
            'auto_welcome' => ['Welcome email and SMS when a restaurant signs up (1 = on, 0 = off)', ['required', 'in:0,1'], 'text'],
            'reminder_days' => ['Renewal reminders, days before the end (for example 7,3,1; empty = off)', ['nullable', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/'], 'text'],
            'reminder_channels' => ['Send reminders by (any of email, sms, whatsapp, separated by commas)', ['nullable', 'regex:/^\s*(email|sms|whatsapp)(\s*,\s*(email|sms|whatsapp)){0,2}\s*$/'], 'text'],
            'daily_summary_channels' => ['Owners\' end-of-day sales summary at 9:30 pm by (any of email, sms, whatsapp separated by commas, or off). SMS and WhatsApp cost credit for every business, every day.', ['nullable', 'regex:/^\s*(off|(email|sms|whatsapp)(\s*,\s*(email|sms|whatsapp)){0,2})\s*$/'], 'text'],
        ],
    ];

    public const DEFAULTS = ['smtp_host' => 'smtp.gmail.com', 'smtp_port' => '587', 'auto_welcome' => '1', 'reminder_days' => '7,3,1', 'reminder_channels' => 'email,sms', 'daily_summary_channels' => 'email', 'ai_assistant' => '1', 'ai_daily_limit' => '40', 'ai_site' => '1', 'ai_site_visitor_limit' => '10', 'ai_site_daily_limit' => '300', 'ai_free_provider' => 'groq', 'ai_engine' => 'auto'];

    public function edit(PlatformMailer $mailer, EgoSms $sms): View
    {
        $values = [];
        foreach (self::SECTIONS as $fields) {
            foreach ($fields as $k => $f) {
                $values[$k] = $f[2] === 'secret' ? '' : PlatformSetting::read($k, self::DEFAULTS[$k] ?? '');
            }
        }

        return view('admin.settings', [
            'sections' => self::SECTIONS,
            'values' => $values,
            'saved' => ['smtp_password' => PlatformSetting::read('smtp_password', '') !== '', 'egosms_password' => PlatformSetting::read('egosms_password', '') !== '', 'twilio_token' => PlatformSetting::read('twilio_token', '') !== '', 'anthropic_api_key' => PlatformSetting::read('anthropic_api_key', '') !== '', 'ai_free_key' => PlatformSetting::read('ai_free_key', '') !== ''],
            'waReady' => app(\App\Services\Messaging\TwilioWhatsApp::class)->configured(),
            'emailReady' => $mailer->configured(),
            'smsReady' => $sms->configured(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (self::SECTIONS as $fields) {
            foreach ($fields as $k => $f) {
                $rules[$k] = $f[1];
            }
        }
        $d = $request->validate($rules, ['reminder_days.regex' => 'Write reminder days like 7,3,1.', 'reminder_channels.regex' => 'Write email, sms or whatsapp, separated by commas.', 'daily_summary_channels.regex' => 'Write email, sms or whatsapp separated by commas, or off.', 'twilio_sid.regex' => 'The Account SID starts with AC and has 34 characters.', 'anthropic_api_key.regex' => 'The Anthropic API key starts with sk-ant-.']);
        foreach (self::SECTIONS as $fields) {
            foreach ($fields as $k => $f) {
                $v = trim((string) ($d[$k] ?? ''));
                if ($f[2] === 'secret') {
                    if ($v !== '') {
                        PlatformSetting::writeSecret($k, $k === 'smtp_password' ? str_replace(' ', '', $v) : $v);   // Gmail shows app passwords in groups of 4
                    }
                } else {
                    PlatformSetting::write($k, $v);
                }
            }
        }

        return back()->with('ok', 'Settings saved.');
    }

    public function testEmail(Request $request, PlatformMailer $mailer): RedirectResponse
    {
        $to = $request->validate(['to' => ['required', 'email']])['to'];
        $error = $mailer->send($to, 'Test email from '.PlatformSetting::read('platform_name'), 'Your email settings work. Restaurants will receive emails like this one.');

        return $error ? back()->withErrors(['to' => "Email failed: $error"]) : back()->with('ok', "Test email sent to $to.");
    }

    public function testWhatsApp(Request $request, \App\Services\Messaging\TwilioWhatsApp $wa): RedirectResponse
    {
        $to = $request->validate(['wa_to' => ['required', 'string', 'regex:/^\+?[\d\s()-]{9,20}$/']], ['wa_to.regex' => 'Type the number with its country code, for example +256772123456.'])['wa_to'];
        try {
            $name = $wa->check();
        } catch (\Throwable $e) {
            return back()->withErrors(['wa_to' => 'Twilio: '.$e->getMessage()]);
        }
        $r = $wa->send(\App\Services\Messaging\EgoSms::normalise($to) ?? $to, 'Test from '.PlatformSetting::read('platform_name').': WhatsApp messages work.');

        return $r['ok'] ? back()->with('ok', "Twilio account \"$name\" is connected. Test WhatsApp sent to $to.")
            : back()->withErrors(['wa_to' => $r['error'].(str_contains((string) $r['error'], '63') ? ' (On the Sandbox, the number must first send the join code to the Sandbox number on WhatsApp.)' : '')]);
    }

    public function smsBalance(EgoSms $sms): RedirectResponse
    {
        try {
            return back()->with('ok', 'EgoSMS is connected. Balance: '.number_format($sms->balance(), 2));
        } catch (\Throwable $e) {
            return back()->withErrors(['sms' => 'EgoSMS: '.$e->getMessage()]);
        }
    }
}
