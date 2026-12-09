<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Restaurants: search, details, payments, plan, access and devices. */
class RestaurantController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $status = (string) $request->query('status');

        $rows = Company::tenants()->with('plan:id,plan_name')
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('business_name', 'like', "%$q%")->orWhere('slug', 'like', "%$q%")
                ->orWhere('owner_email', 'like', "%$q%")->orWhere('owner_phone', 'like', "%$q%")))
            ->when($status !== '', fn ($w) => $w->where('subscription_status', $status))
            ->orderByDesc('id')
            ->paginate(25, ['id', 'business_name', 'slug', 'owner_name', 'owner_phone', 'owner_email', 'subscription_status', 'subscription_ends_at', 'created_date', 'plan_id'])
            ->withQueryString();

        return view('admin.restaurants.index', compact('rows', 'q', 'status'));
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

        return back()->with('ok', "Plan changed to {$plan->plan_name}.");
    }

    public function suspend(Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $this->subscriptions->suspend($company);

        return back()->with('ok', 'Restaurant suspended. Its users and devices are logged out.');
    }

    public function reactivate(Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $this->subscriptions->reactivate($company);

        return back()->with('ok', 'Restaurant reactivated.');
    }

    public function ownerPassword(Request $request, Company $company): RedirectResponse
    {
        $this->tenantOnly($company);
        $pw = $request->validate(['password' => ['required', 'string', 'min:8', 'max:25']])['password'];
        User::where('company_id', $company->id)->where('email_address', $company->owner_email)
            ->update(['password' => md5($pw)]);   // MD5 while the legacy login checks it

        return back()->with('ok', 'Owner password changed.');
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
            return back()->withErrors(['impersonate' => 'This restaurant has no user account to sign in as.']);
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
        abort_unless((int) $token->company_id === (int) $company->id, 404);
        $token->forceFill(['revoked_at' => now()])->save();

        return back()->with('ok', 'Device disconnected.');
    }

    private function tenantOnly(Company $company): void
    {
        abort_if($company->isPlatform(), 404);
    }
}
