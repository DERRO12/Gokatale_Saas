<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PlatformSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Subscriptions. tbl_companies.subscription_ends_at is the source of truth. Restora's own fields
 * (access_day, payment_clear) are kept in step so the legacy login check agrees.
 * Statuses: platform, trial, active, grace, expired, suspended.
 */
class SubscriptionService
{
    /** @return array{status:string, ends_at:?string, days_left:?int, can_use:bool} */
    public function state(Company $c): array
    {
        if ($c->isPlatform()) {
            return ['status' => 'platform', 'ends_at' => null, 'days_left' => null, 'can_use' => true];
        }
        $ends = $c->getRawOriginal('subscription_ends_at');
        if ((int) $c->is_active !== 1 || $c->is_block_all_user === 'Yes' || $c->subscription_status === 'suspended') {
            return ['status' => 'suspended', 'ends_at' => $ends, 'days_left' => 0, 'can_use' => false];
        }
        if (! $ends) {
            return ['status' => $c->subscription_status ?: 'trial', 'ends_at' => null, 'days_left' => null, 'can_use' => true];
        }
        $days = (int) CarbonImmutable::today()->diffInDays(CarbonImmutable::parse($ends), false);
        $wasTrial = $c->subscription_status === 'trial';
        if ($days >= 0) {
            return ['status' => $wasTrial ? 'trial' : 'active', 'ends_at' => $ends, 'days_left' => $days, 'can_use' => true];
        }
        if (! $wasTrial && -$days <= (int) PlatformSetting::read('grace_days')) {
            return ['status' => 'grace', 'ends_at' => $ends, 'days_left' => $days, 'can_use' => true];
        }

        return ['status' => 'expired', 'ends_at' => $ends, 'days_left' => $days, 'can_use' => false];
    }

    /** Mirrors subscription_ends_at into the fields Restora's login check reads. */
    public function syncLegacyAccess(Company $c): void
    {
        if ($c->isPlatform()) {
            return;
        }
        $c->refresh();
        if ($c->del_status !== 'Live') {
            return;   // deleted: its status stays as it was, for a restore
        }
        $state = $this->state($c);
        // A trial that ends unpaid carries on with the free plan, so the restaurant keeps selling.
        if ($state['status'] === 'expired' && $c->subscription_status === 'trial'
            && ($free = Plan::live()->where('monthly_cost', '<=', 0)->orderBy('id')->first())) {
            $c->forceFill([
                'plan_id' => $free->id, 'monthly_cost' => 0, 'subscription_status' => 'free', 'subscription_ends_at' => null,
                'number_of_maximum_users' => $free->number_of_maximum_users,
                'number_of_maximum_outlets' => $free->number_of_maximum_outlets,
                'number_of_maximum_invoices' => $free->number_of_maximum_invoices,
                'outlet_qty' => $free->number_of_maximum_outlets,
            ])->save();
            $state = $this->state($c);
        }
        if ($state['status'] === 'free') {
            $c->forceFill(['access_day' => Plan::FREE_ACCESS_DAYS, 'payment_clear' => 'Yes'])->save();

            return;
        }
        $grace =$state['status'] === 'trial' ? 0 : (int) PlatformSetting::read('grace_days');
        $ends = $c->getRawOriginal('subscription_ends_at') ?: now()->addDays((int) PlatformSetting::read('default_trial_days'))->toDateString();
        $start = CarbonImmutable::parse($c->created_date ?: 'today')->startOfDay();
        $last = Payment::where('company_id', $c->id)->where('del_status', 'Live')->latest('id')->first();
        if ($last && $last->payment_date) {
            $start = CarbonImmutable::parse($last->payment_date)->startOfDay();
        }
        // Restora allows access while today < start + access_day, so add one day to include the end date.
        $accessDay = max(0, (int) round((strtotime($ends) - $start->timestamp) / 86400) + 1 + $grace);
        $c->forceFill([
            'access_day' => $accessDay,
            'payment_clear' => $state['can_use'] ? 'Yes' : 'No',
            'subscription_status' => $state['status'] === 'grace' ? 'active' : $state['status'],
        ])->save();
    }

    /** Daily job: brings every restaurant's status up to date. Returns how many changed. */
    public function refreshAll(): int
    {
        $changed = 0;
        Company::tenants()->select('id')->chunkById(500, function ($rows) use (&$changed) {
            foreach ($rows as $row) {
                $c = Company::find($row->id);
                $before = $c->subscription_status;
                $this->syncLegacyAccess($c);
                $changed += $c->subscription_status !== $before ? 1 : 0;
            }
        });

        return $changed;
    }

    /**
     * Records a paid period. It starts the day after the current end date when unused trial or paid
     * days remain, otherwise today.
     */
    public function recordPayment(Company $c, Plan $plan, string $interval, float $amount, string $method,
        string $reference = '', ?int $recordedBy = null, int $periods = 1): Payment
    {
        return DB::transaction(function () use ($c, $plan, $interval, $amount, $method, $reference, $recordedBy, $periods) {
            $c = Company::lockForUpdate()->findOrFail($c->id);
            $from = CarbonImmutable::today();
            $ends = $c->getRawOriginal('subscription_ends_at');
            if ($ends && $ends >= $from->toDateString()) {
                $from = CarbonImmutable::parse($ends)->addDay();
            }
            $to = $from->addDays(Plan::days($interval) * max(1, $periods) - 1);
            $payment = Payment::create([
                'payment_type' => 'subscription',
                'company_id' => $c->id,
                'payment_date' => $from->toDateString(),
                'amount' => $amount,
                'trans_id' => $reference,
                'json_details' => ['plan' => $plan->plan_name, 'interval' => $interval, 'months' => $periods],
                'plan_id' => $plan->id,
                'period_start' => $from->toDateString(),
                'period_end' => $to->toDateString(),
                'method' => $method,
                'status' => 'paid',
                'currency' => PlatformSetting::read('currency'),
                'recorded_by' => $recordedBy,
                'created_at' => now(),
                'del_status' => 'Live',
            ]);
            $c->forceFill([
                'plan_id' => $plan->id,
                'billing_interval' => $interval,
                'subscription_status' => 'active',
                'subscription_ends_at' => $to->toDateString(),
                'is_active' => 1,
                'is_block_all_user' => 'No',
                'monthly_cost' => $plan->monthly_cost,
                'number_of_maximum_users' => $plan->number_of_maximum_users,
                'number_of_maximum_outlets' => $plan->number_of_maximum_outlets,
                'number_of_maximum_invoices' => $plan->number_of_maximum_invoices,
            ])->save();
            $this->syncLegacyAccess($c);
            $this->rewardReferrer($c, $amount);

            return $payment;
        });
    }

    /** A business's first paid payment gives the business that invited it a free month, once. */
    private function rewardReferrer(Company $c, float $amount): void
    {
        if ($amount <= 0 || ! $c->gk_referred_by || (int) $c->gk_referral_rewarded === 1) {
            return;
        }
        $by = Company::find($c->gk_referred_by);
        $c->forceFill(['gk_referral_rewarded' => 1])->save();
        if (! $by || $by->isPlatform()) {
            return;
        }
        $this->extend($by, 30);
        \Illuminate\Support\Facades\DB::table('gk_account_events')->insert(['company_id' => $by->id, 'action' => 'referral_reward',
            'reason' => 'Free month: '.$c->business_name.' joined and paid', 'admin_user_id' => null, 'created_at' => now()]);
    }

    public function extend(Company $c, int $days): void
    {
        $base = $c->getRawOriginal('subscription_ends_at');
        $from = $base && $base >= today()->toDateString() ? CarbonImmutable::parse($base) : CarbonImmutable::today();
        $c->forceFill(['subscription_ends_at' => $from->addDays($days)->toDateString()])->save();
        $this->syncLegacyAccess($c);
    }

    /** Deactivates a restaurant: its users are logged out and cannot sign in until reactivated. */
    public function suspend(Company $c, ?string $reason = null, ?int $adminId = null): void
    {
        if ($c->subscription_status === 'suspended') {
            return;
        }
        $c->forceFill([
            'gk_status_before_suspend' => $c->subscription_status,
            'subscription_status' => 'suspended', 'is_block_all_user' => 'Yes',
            'gk_suspended_at' => now(), 'gk_suspend_reason' => $reason ? mb_substr($reason, 0, 255) : null,
        ])->save();
        $c->tokens()->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->syncLegacyAccess($c);
        $this->logEvent($c, 'deactivated', $reason, $adminId);
    }

    /** Activates it again, back to trial, active or expired as its dates say. */
    public function reactivate(Company $c, ?int $adminId = null): void
    {
        if ($c->subscription_status !== 'suspended' && $c->is_block_all_user !== 'Yes' && (int) $c->is_active === 1) {
            return;
        }
        $before = $c->gk_status_before_suspend === 'trial' ? 'trial' : 'active';
        $c->forceFill([
            'subscription_status' => $before, 'is_block_all_user' => 'No', 'is_active' => 1,
            'gk_suspended_at' => null, 'gk_suspend_reason' => null, 'gk_status_before_suspend' => null,
        ])->save();
        $this->syncLegacyAccess($c);
        $this->logEvent($c, 'activated', null, $adminId);
    }

    private function logEvent(Company $c, string $action, ?string $reason, ?int $adminId): void
    {
        DB::table('gk_account_events')->insert([
            'company_id' => $c->id, 'action' => $action, 'reason' => $reason ? mb_substr($reason, 0, 255) : null,
            'admin_user_id' => $adminId, 'created_at' => now(),
        ]);
    }
}
