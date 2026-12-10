<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Shown when a restaurant opens a feature its plan leaves out. */
class UpgradeController extends Controller
{
    public function show(Request $request, Tenant $tenant): View|\Illuminate\Http\RedirectResponse
    {
        if ($tenant->user->isAdmin()) {
            return redirect()->route('plan.show', ['feature' => $request->query('feature', '')]);   // owners pick a plan there
        }
        require_once resource_path('gk/plan_features.php');
        $features = gk_plan_features();
        $key = (string) $request->query('feature', '');
        $feature = $features[$key] ?? null;
        $current = $tenant->company->plan_id ? Plan::find($tenant->company->plan_id) : null;
        $plans = Plan::live()->orderBy('monthly_cost')->get()
            ->filter(fn ($p) => $feature && gk_plan_has($p->gk_features, $key) && (! $current || $p->id !== $current->id));

        return view('restaurant.upgrade', [
            'feature' => $feature, 'key' => $key, 'current' => $current, 'plans' => $plans,
            'currency' => \App\Models\PlatformSetting::read('currency') ?: 'UGX',
            'whatsapp' => preg_replace('/\D/', '', (string) \App\Models\PlatformSetting::read('support_whatsapp')),
            'business' => $tenant->company->business_name,
            'included' => $current ? array_map(fn ($k) => $features[$k][0], gk_plan_feature_keys($current->gk_features)) : [],
            'group' => $feature[1] ?? null,
        ]);
    }
}
