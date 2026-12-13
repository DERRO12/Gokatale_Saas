<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Messaging\PlatformMailer;
use App\Services\SubscriptionService;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "My plan" for the restaurant owner: the current plan and its status, what it allows and how
 * much of it is used, what it includes, the other plans, how to pay, and past payments.
 * Choosing a plan sends a billing request to the Gokatale team, who switch it once paid.
 */
class MyPlanController extends Controller
{
    public function show(Request $request, Tenant $tenant, SubscriptionService $subs): View
    {
        abort_unless($tenant->user->isAdmin(), 403, 'Only the owner can see the plan.');
        require_once resource_path('gk/plan_features.php');
        $c = $tenant->company;
        $plan = $c->plan_id ? Plan::find($c->plan_id) : null;
        $plans = Plan::live()->orderBy('monthly_cost')->get();
        $outletIds = DB::table('tbl_outlets')->where('company_id', $c->id)->where('del_status', 'Live')->pluck('id');
        $usage = [
            'outlets' => [$outletIds->count(), (int) ($plan->number_of_maximum_outlets ?? $c->number_of_maximum_outlets)],
            'staff' => [DB::table('tbl_users')->where('company_id', $c->id)->where('del_status', 'Live')->count(), (int) ($plan->number_of_maximum_users ?? $c->number_of_maximum_users)],
            'sales' => [DB::table('tbl_sales')->whereIn('outlet_id', $outletIds)->where('del_status', 'Live')
                ->where('sale_date', '>=', now()->startOfMonth()->toDateString())->count(), (int) ($plan->number_of_maximum_invoices ?? $c->number_of_maximum_invoices)],
        ];
        $feature = (string) $request->query('feature', '');
        $features = gk_plan_features();

        return view('restaurant.plan', [
            'company' => $c,
            'plan' => $plan,
            'state' => $subs->state($c),
            'plans' => $plans,
            'usage' => $usage,
            'catalog' => gk_plan_catalog(),
            'on' => gk_plan_feature_keys($plan?->gk_features),
            'missing' => $features[$feature] ?? null,
            'missingKey' => $feature,
            'payments' => Payment::where('company_id', $c->id)->where('del_status', 'Live')->orderByDesc('id')->limit(12)->get(),
            'currency' => PlatformSetting::read('currency') ?: 'UGX',
            'instructions' => (string) PlatformSetting::read('mobile_money_instructions'),
            'whatsapp' => preg_replace('/\D/', '', (string) PlatformSetting::read('support_whatsapp')),
            'invite' => url('signup?ref='.$c->slug),
            'invited' => DB::table('tbl_companies')->where('gk_referred_by', $c->id)->count(),
            'rewarded' => DB::table('tbl_companies')->where('gk_referred_by', $c->id)->where('gk_referral_rewarded', 1)->count(),
            'pending' => SupportTicket::where('company_id', $c->id)->where('category', 'billing')->where('status', '!=', 'closed')
                ->where('subject', 'like', 'Plan request:%')->latest('id')->first(),
        ]);
    }

    /** The owner picks a plan and billing period: the request goes to the team as a billing ticket. */
    public function request(Request $request, Tenant $tenant, PlatformMailer $mailer): RedirectResponse
    {
        abort_unless($tenant->user->isAdmin(), 403);
        $d = $request->validate([
            'plan_id' => ['required', Rule::exists(Plan::class, 'id')->where('del_status', 'Live')],
            'interval' => ['required', Rule::in(['monthly', 'yearly'])],
        ]);
        $plan = Plan::findOrFail($d['plan_id']);
        if ($plan->isFree()) {
            return $this->moveToFree($tenant, $plan);
        }
        $currency = PlatformSetting::read('currency') ?: 'UGX';
        $perMonth = $d['interval'] === 'yearly' ? (float) ($plan->price_for_month2 ?: $plan->monthly_cost) : (float) $plan->monthly_cost;
        $total = $d['interval'] === 'yearly' ? $perMonth * 12 : $perMonth;
        $body = "Please move us to the {$plan->plan_name} plan, billed {$d['interval']}.\n"
            ."Amount: {$currency} ".number_format($total).($d['interval'] === 'yearly' ? ' a year' : ' a month')."\n"
            .'Current plan: '.(optional(Plan::find($tenant->company->plan_id))->plan_name ?? 'none').'.';
        $now = now();
        $t = DB::transaction(function () use ($tenant, $plan, $d, $body, $now) {
            $t = SupportTicket::forceCreate(['company_id' => $tenant->company->id, 'user_id' => $tenant->user->id,
                'subject' => "Plan request: {$plan->plan_name} ({$d['interval']})", 'category' => 'billing', 'priority' => 'high',
                'status' => 'open', 'last_reply_at' => $now, 'last_reply_by' => 'client', 'created_at' => $now]);
            SupportMessage::forceCreate(['ticket_id' => $t->id, 'company_id' => $t->company_id, 'user_id' => $tenant->user->id,
                'is_staff' => 0, 'body' => $body, 'created_at' => $now, 'attachment' => null]);

            return $t;
        });
        $to = PlatformSetting::read('support_email');
        if ($to && $mailer->configured()) {
            try {
                $mailer->send($to, "Plan request #{$t->id}: {$tenant->company->business_name}", $body."\n\nOpen it: ".route('admin.tickets.show', $t));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('plan.show')->with('ok', "Request sent for the {$plan->plan_name} plan. Pay {$currency} ".number_format($total)
            .' using the steps below; your plan changes as soon as the payment is confirmed.');
    }

    /** A trial that ends, or a plan that is not renewed, can carry on free. Paid days still left are never thrown away. */
    private function moveToFree(Tenant $tenant, Plan $plan): RedirectResponse
    {
        $c = $tenant->company;
        $subs = app(SubscriptionService::class);
        $state = $subs->state($c);
        if (! in_array($state['status'], ['trial', 'expired', 'grace'], true)) {
            return redirect()->route('plan.show')->withErrors(['plan' => $state['status'] === 'free'
                ? 'You are already on the free plan.' : 'Your paid plan is still running. You can move to the free plan after it ends.']);
        }
        $c->forceFill([
            'plan_id' => $plan->id, 'monthly_cost' => 0, 'subscription_status' => 'free', 'subscription_ends_at' => null,
            'number_of_maximum_users' => $plan->number_of_maximum_users,
            'number_of_maximum_outlets' => $plan->number_of_maximum_outlets,
            'number_of_maximum_invoices' => $plan->number_of_maximum_invoices,
            'outlet_qty' => $plan->number_of_maximum_outlets,
        ])->save();
        $subs->syncLegacyAccess($c);

        return redirect()->route('plan.show')->with('ok', 'You are now on the free plan. It has no end date, and you can upgrade any time.');
    }
}
