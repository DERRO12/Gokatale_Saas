<?php

namespace App\Services\Messaging;

use App\Models\Company;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;

/** Messages the platform sends by itself: welcome on signup and renewal reminders. */
class AutoMessages
{
    public function __construct(private Broadcaster $broadcaster) {}

    public function welcome(Company $company): void
    {
        if (PlatformSetting::read('auto_welcome', '1') !== '1') {
            return;
        }
        if (! $channels = $this->channels('email,sms')) {
            return;
        }
        $name = PlatformSetting::read('platform_name');
        $login = url('Authentication/index');
        $this->broadcaster->send([$company], $channels, "Welcome to $name, {business} is ready",
            "Hello {owner},\n\nWelcome to $name! {business} is set up and your free trial runs until {ends}.\n\n".
            "Log in: $login\nRestaurant code: {code} (staff use it with their PIN, and the apps ask for it).\n\n".
            'Need help? Call or WhatsApp {support_phone}.', 'welcome');
    }

    /** Sends the reminders due today; each restaurant gets each reminder once per renewal date. */
    public function reminders(): int
    {
        $days = array_unique(array_filter(array_map('intval', explode(',', (string) PlatformSetting::read('reminder_days', '7,3,1'))), fn ($d) => $d >= 0));
        $channels = $this->channels((string) PlatformSetting::read('reminder_channels', 'email,sms'));
        if (! $days || ! $channels) {
            return 0;
        }
        $sent = 0;
        foreach ($days as $n) {
            $due = Company::tenants()->with('plan:id,plan_name')->whereIn('subscription_status', ['active', 'trial'])
                ->whereDate('subscription_ends_at', today()->addDays($n))->get()
                ->reject(fn ($c) => DB::table('gk_messages')->where('company_id', $c->id)
                    ->where('kind', "reminder:$n:".$c->subscription_ends_at->toDateString())->exists());
            if ($due->isEmpty()) {
                continue;
            }
            $when = $n === 0 ? 'today' : ($n === 1 ? 'tomorrow' : "in $n days");
            $pay = PlatformSetting::read('mobile_money_instructions', '');
            foreach ($due as $c) {
                $what = $c->subscription_status === 'trial' ? 'free trial' : '{plan} subscription';
                $this->broadcaster->send([$c], $channels, "Your $what ends $when",
                    "Hello {owner}, your $what for {business} ends $when ({ends}). Renew to keep selling without interruption.".
                    ($pay ? "\n\n$pay" : '')."\n\nHelp: {support_phone}", "reminder:$n:".$c->subscription_ends_at->toDateString());
                $sent++;
            }
        }

        return $sent;
    }

    /** End-of-day summary to each owner who sold something today (once a day, can be switched off per business). */
    public function dailySummaries(): int
    {
        $channels = $this->channels((string) PlatformSetting::read('daily_summary_channels', 'email'));
        if (! $channels) {
            return 0;
        }
        $kind = 'daily:'.today()->toDateString();
        $summary = app(\App\Services\DailySummary::class);
        $sent = 0;
        Company::tenants()->where('gk_daily_summary', 1)->whereIn('subscription_status', ['active', 'trial', 'grace', 'free'])
            ->whereExists(fn ($q) => $q->from('tbl_sales')->whereColumn('tbl_sales.company_id', 'tbl_companies.id')
                ->where('sale_date', today()->toDateString())->where('order_status', 3)->where('del_status', 'Live'))
            ->each(function (Company $c) use ($channels, $kind, $summary, &$sent) {
                if (DB::table('gk_messages')->where('company_id', $c->id)->where('kind', $kind)->exists()) {
                    return;
                }
                $text = $summary->text($c);
                $this->broadcaster->send([$c], $channels, 'Today at {business}', $text.(in_array('email', $channels, true)
                    ? "\n\nSee more: ".url('overview')."\nTo stop these, open the dashboard and turn off the daily summary." : ''), $kind);
                $sent++;
            });

        return $sent;
    }

    private function channels(string $list): array
    {
        $want = array_map('trim', explode(',', strtolower($list)));
        $ok = [];
        if (in_array('email', $want, true) && app(PlatformMailer::class)->configured()) {
            $ok[] = 'email';
        }
        if (in_array('sms', $want, true) && app(EgoSms::class)->configured()) {
            $ok[] = 'sms';
        }
        if (in_array('whatsapp', $want, true) && app(TwilioWhatsApp::class)->configured()) {
            $ok[] = 'whatsapp';
        }

        return $ok;
    }
}
