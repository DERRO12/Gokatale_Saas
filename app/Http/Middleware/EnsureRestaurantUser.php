<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\LegacySession;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office pages built in Laravel: the user must be logged in to the back office (shared
 * legacy session), still active, and their restaurant must be able to use the system, the
 * same rules as legacy/application/hooks/Gk_tenant_guard.php. Rights are reloaded per request.
 */
class EnsureRestaurantUser
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $s = LegacySession::read($request);
        $user = ! empty($s['user_id']) ? User::find((int) $s['user_id']) : null;
        if (! $user || ! $user->isActive() || (int) $user->company_id !== (int) ($s['company_id'] ?? 0)) {
            return $this->toLogin($request);
        }
        $company = Company::find($user->company_id);
        $support = ! empty($s['gk_impersonated_by']);
        if ($company && ! $company->isPlatform() && $company->subscription_status === 'trial' && ! $this->subscriptions->state($company)['can_use']) {
            $this->subscriptions->syncLegacyAccess($company);   // an ended trial moves to the free plan
            $company->refresh();
        }
        if (! $company || $company->del_status !== 'Live' || (! $company->isPlatform() && ! $support && ! $this->subscriptions->state($company)['can_use'])) {
            return $this->toLogin($request);
        }

        $access = $user->isAdmin() ? [] : DB::table('tbl_role_access as ra')
            ->join('tbl_access as a', 'a.id', '=', 'ra.access_child_id')
            ->join('tbl_roles as r', 'r.id', '=', 'ra.role_id')
            ->where('ra.role_id', (int) $user->role_id)->where('r.company_id', $user->company_id)
            ->where(fn ($q) => $q->where('ra.del_status', 'Live')->orWhereNull('ra.del_status'))
            ->get(['a.function_name', 'a.parent_id'])->map(fn ($r) => $r->function_name.'-'.$r->parent_id)->all();

        require_once resource_path('gk/plan_features.php');
        $features = $company->isPlatform() || ! $company->plan_id ? null
            : DB::table('tbl_pricing_plans')->where('id', $company->plan_id)->value('gk_features');
        $blocked = $company->isPlatform() ? [] : gk_plan_blocked_modules($features);
        $module = $blocked ? gk_plan_path_module($request->path()) : 0;
        if ($module && in_array($module, $blocked, true)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'This feature is not in your plan.'], 403)
                : redirect('upgrade?feature='.urlencode((string) gk_plan_feature_of_module($module)));
        }

        Auth::setUser($user);
        $tenant = new Tenant($company, $user, isset($s['outlet_id']) ? (int) $s['outlet_id'] : null, $access, $support,
            $blocked, ! $company->isPlatform() && ! gk_plan_has($features, 'apps'));
        app()->instance(Tenant::class, $tenant);
        // Restaurant and hotel pages do not exist for a shop: an old link to one opens the dashboard.
        require_once resource_path('gk/sidenav.php');
        if ($request->isMethod('get') && ! $request->expectsJson() && $tenant->isRetail() && gk_retail_hides($request->path())) {
            return redirect('overview');
        }

        return $next($request);
    }

    private function toLogin(Request $request): Response
    {
        return $request->expectsJson()
            ? response()->json(['message' => 'Please log in again.'], 401)
            : redirect()->to(url('Authentication/index'));
    }
}
