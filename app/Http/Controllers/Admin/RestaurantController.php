<?php

namespace App\Http\Controllers\Admin;

use App\Services\Messaging\Broadcaster;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\BusinessKind;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Businesses: search, details, payments, plan, access and devices. */
class RestaurantController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $kind = (string) $request->query('kind');
        $kind = BusinessKind::exists($kind) ? $kind : '';
        // Businesses from before kinds were kept have only their type (see BusinessKind::of).
        $ofKind = fn ($query) => $query->when($kind !== '', fn ($w) => $w->where(fn ($s) => $s->where('gk_business_kind', $kind)
            ->orWhere(fn ($o) => $o->whereNull('gk_business_kind')->where('gk_business_type', $kind))));

        $rows = $ofKind(Company::tenants())->with('plan:id,plan_name')
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('business_name', 'like', "%$q%")->orWhere('slug', 'like', "%$q%")
                ->orWhere('owner_email', 'like', "%$q%")->orWhere('owner_phone', 'like', "%$q%")))
            ->when($status !== '', fn ($w) => $w->where('subscription_status', $status))
            ->orderByDesc('id')
            ->paginate(25, ['id', 'business_name', 'slug', 'owner_name', 'owner_phone', 'owner_email', 'subscription_status', 'subscription_ends_at', 'created_date', 'plan_id', 'gk_suspend_reason', 'gk_business_kind', 'gk_business_type'])
            ->withQueryString();

        $counts = $ofKind(Company::tenants())->selectRaw('subscription_status s, COUNT(*) n')->groupBy('s')->pluck('n', 's')->all();
        $counts[''] = array_sum($counts);
        $counts['deleted'] = DB::table('gk_deleted_businesses')->whereNull('erased_at')->count();

        return view('admin.restaurants.index', compact('rows', 'q', 'status', 'counts', 'kind'));
    }

    public function show(Company $company): View
    {
        $this->tenantOnly($company);

        return view('admin.restaurants.show', [
            'c' => $company,
            'state' => $this->subscriptions->state($company),
            'plans' => Plan::live()->orderBy('monthly_cost')->get(),
            'payments' => $company->payments()->limit(20)->get(),
            'users' => $company->users()->get(['id', 'full_name', 'email_address', 'phone', 'role', 'designation', 'active_status']),
            'outlets' => $company->outlets()->get(['id', 'outlet_name', 'address', 'phone', 'active_status']),
            'stats' => DB::table('tbl_sales')->where('company_id', $company->id)->where('del_status', 'Live')
                ->where('sale_date', '>=', today()->subDays(30)->toDateString())
                ->selectRaw('COUNT(*) orders, COALESCE(SUM(total_payable),0) amount, MAX(sale_date) last_sale')->first(),
            'devices' => $company->tokens()->whereNull('revoked_at')->orderByDesc('last_used_at')->get(),
        ]);
    }

    public function recordPayment(Request $request, Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $d = $request->validate([
            'plan_id' => ['required', Rule::exists(Plan::class, 'id')],
            'interval' => ['required', Rule::in(['monthly', 'yearly'])],
            'periods' => ['required', 'integer', 'min:1', 'max:36'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', Rule::in(['mobile_money', 'bank', 'cash', 'card'])],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
        $this->subscriptions->recordPayment($company, Plan::findOrFail($d['plan_id']), $d['interval'], (float) $d['amount'],
            $d['method'], (string) ($d['reference'] ?? ''), $request->user()->id, (int) $d['periods']);

        return back()->with('ok', 'Payment recorded and subscription extended.');
    }

    public function extend(Request $request, Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:1', 'max:730']])['days'];
        $this->subscriptions->extend($company, $days);

        return back()->with('ok', "Access extended by $days days.");
    }

    public function changePlan(Request $request, Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $plan = Plan::findOrFail($request->validate(['plan_id' => ['required', 'integer']])['plan_id']);
        $company->forceFill([
            'plan_id' => $plan->id,
            'monthly_cost' => $plan->monthly_cost,
            'number_of_maximum_users' => $plan->number_of_maximum_users,
            'number_of_maximum_outlets' => $plan->number_of_maximum_outlets,
            'number_of_maximum_invoices' => $plan->number_of_maximum_invoices,
            'outlet_qty' => $plan->number_of_maximum_outlets,
        ])->save();
        // The free plan has no end date; leaving it for a paid plan starts that plan's free trial.
        if ($plan->isFree()) {
            $company->forceFill(['subscription_status' => 'free', 'subscription_ends_at' => null])->save();
        } elseif ($company->subscription_status === 'free') {
            $days = (int) ($plan->trail_days ?: \App\Models\PlatformSetting::read('default_trial_days'));
            $company->forceFill(['subscription_status' => 'trial', 'subscription_ends_at' => now()->addDays($days)->toDateString()])->save();
        }
        $this->subscriptions->syncLegacyAccess($company);

        return back()->with('ok', "Plan changed to {$plan->plan_name}.");
    }

    public function suspend(Request $request, Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $d = $this->switchRules($request);
        $this->subscriptions->suspend($company, $d['reason'] ?? null, $request->user()->id);
        $this->tellOwner($company->refresh(), 'deactivated', $d);

        return back()->with('ok', "{$company->business_name} is deactivated. Its users and devices are logged out.");
    }

    public function reactivate(Request $request, Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $d = $this->switchRules($request);
        $this->subscriptions->reactivate($company, $request->user()->id);
        $this->tellOwner($company->refresh(), 'activated', $d);

        return back()->with('ok', "{$company->business_name} is active again.");
    }

    /** Activate or deactivate several businesses ticked on the list at once. */
    public function bulk(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
        ] + $this->switchFields());
        $done = 0;
        foreach (Company::tenants()->whereIn('id', $d['ids'])->get() as $c) {
            $was = $c->subscription_status;
            $d['action'] === 'deactivate'
                ? $this->subscriptions->suspend($c, $d['reason'] ?? null, $request->user()->id)
                : $this->subscriptions->reactivate($c, $request->user()->id);
            if ($c->refresh()->subscription_status !== $was) {
                $done++;
                $this->tellOwner($c, $d['action'] === 'deactivate' ? 'deactivated' : 'activated', $d);
            }
        }

        return back()->with('ok', $done.' '.($done === 1 ? 'business' : 'businesses').' '.($d['action'] === 'deactivate' ? 'deactivated' : 'activated').'.');
    }

    private function switchFields(): array
    {
        return ['reason' => ['nullable', 'string', 'max:255'], 'notify' => ['nullable', 'array'], 'notify.*' => [Rule::in(['email', 'sms'])]];
    }

    private function switchRules(Request $request): array
    {
        return $request->validate($this->switchFields());
    }

    /** Optional email or SMS to the owner saying the account was switched off or on. */
    private function tellOwner(Company $c, string $what, array $d): void
    {
        $channels = $d['notify'] ?? [];
        if (! $channels) {
            return;
        }
        $body = $what === 'deactivated'
            ? "Hello {owner}, your {business} account on Gokatale POS has been paused".(! empty($d['reason']) ? ': '.$d['reason'] : '.')." Please call {support_phone} to switch it back on."
            : 'Hello {owner}, your {business} account on Gokatale POS is active again. You and your staff can log in now.';
        try {
            app(Broadcaster::class)->send([$c], $channels, $what === 'deactivated' ? 'Your account is paused' : 'Your account is active again', $body, 'account:'.$what, auth()->id());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Recent activate / deactivate history for the business page. */
    public static function events(Company $c): \Illuminate\Support\Collection
    {
        return DB::table('gk_account_events as e')->leftJoin('tbl_users as u', 'u.id', '=', 'e.admin_user_id')
            ->where('e.company_id', $c->id)->orderByDesc('e.id')->limit(10)->get(['e.action', 'e.reason', 'e.created_at', 'u.full_name as by']);
    }

    public function ownerPassword(Request $request, Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $pw = $request->validate(['password' => ['required', 'string', 'min:8', 'max:25']])['password'];
        $ids = User::where('company_id', $company->id)->where('email_address', $company->owner_email)->pluck('id');
        if ($ids->isEmpty()) {
            return back()->withErrors(['password' => "No user has the owner's email {$company->owner_email}, so nothing was changed."]);
        }
        User::whereIn('id', $ids)->update(['password' => gk_password_hash($pw)]);

        return back()->with('ok', 'Owner password changed. Send it to the owner and ask them to change it after signing in.');
    }

    /**
     * Support login: signs the super admin into the restaurant's back office as its owner, in a new
     * tab, through a one-time token that the legacy app redeems (Authentication/impersonate).
     * Every hand-off is kept in gk_impersonations.
     */
    public function impersonate(Request $request, Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $owner = User::where('company_id', $company->id)->where('del_status', 'Live')
            ->orderByRaw('email_address = ? DESC', [$company->owner_email])->orderByRaw("role = 'Admin' DESC")->orderBy('id')
            ->first();
        if (! $owner) {
            return back()->withErrors(['impersonate' => 'This business has no user account to sign in as.']);
        }
        $token = bin2hex(random_bytes(32));
        DB::table('gk_impersonations')->insert([
            'token_hash' => hash('sha256', $token),
            'admin_user_id' => $request->user()->id,
            'company_id' => $company->id,
            'target_user_id' => $owner->id,
            'ip' => $request->ip(),
            // Database clock on both sides, so the PHP time zones of the two apps never matter.
            'created_at' => DB::raw('NOW()'),
            'expires_at' => DB::raw('NOW() + INTERVAL 2 MINUTE'),
        ]);

        return redirect()->to(url('Authentication/impersonate/'.$token));
    }

    public function disconnectDevice(Company $company, ApiToken $token): RedirectResponse
    {
        $this->tenantOnly($company);
        abort_unless((int) $token->company_id === (int) $company->id, 404);
        $token->forceFill(['revoked_at' => now()])->save();

        return back()->with('ok', 'Device disconnected.');
    }

    private function tenantOnly(Company $company): void
    {
        abort_if($company->isPlatform(), 404);
        if ($company->del_status !== 'Live') {   // deleted: it can only be restored or erased, from the Deleted tab
            abort(redirect()->route('admin.restaurants.deleted'));
        }
    }
}
