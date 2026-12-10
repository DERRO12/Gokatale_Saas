<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Subscription plans shown on the website and used for limits. */
class PlanController extends Controller
{
    public function index(): View
    {
        $plans = Plan::live()->orderBy('monthly_cost')->get()->each(function ($p) {
            $p->restaurants = Company::tenants()->where('plan_id', $p->id)->count();
        });

        require_once resource_path('gk/plan_features.php');

        return view('admin.plans', ['plans' => $plans, 'catalog' => gk_plan_catalog(), 'total' => count(gk_plan_features())]);
    }

    public function save(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'id' => ['nullable', 'integer'],
            'plan_name' => ['required', 'string', 'max:100'],
            'monthly_cost' => ['required', 'numeric', 'min:0'],
            'price_for_month2' => ['nullable', 'numeric', 'min:0'],
            'number_of_maximum_users' => ['required', 'integer', 'min:0'],
            'number_of_maximum_outlets' => ['required', 'integer', 'min:0'],
            'number_of_maximum_invoices' => ['required', 'integer', 'min:0'],
            'trail_days' => ['required', 'integer', 'min:0', 'max:365'],
            'description' => ['nullable', 'string', 'max:255'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string'],
        ]);
        require_once resource_path('gk/plan_features.php');
        $all = array_keys(gk_plan_features());
        $picked = array_values(array_intersect($all, $d['features'] ?? []));
        $values = [
            'plan_name' => $d['plan_name'],
            'monthly_cost' => $d['monthly_cost'],
            'price_for_month2' => $d['price_for_month2'] ?? 0,
            'number_of_maximum_users' => $d['number_of_maximum_users'],
            'number_of_maximum_outlets' => $d['number_of_maximum_outlets'],
            'number_of_maximum_invoices' => $d['number_of_maximum_invoices'],
            'trail_days' => $d['trail_days'],
            'free_trial_status' => $d['trail_days'] > 0 ? 'Yes' : 'No',
            'is_recommended' => $request->boolean('is_recommended') ? 'Yes' : 'No',
            'description' => (string) ($d['description'] ?? ''),
            // Every feature ticked is stored as NULL, so features added later reach full plans by themselves.
            'gk_features' => count($picked) === count($all) ? null : json_encode($picked),
            'price_interval' => 'monthly',
            'payment_type' => 1,
            'del_status' => $request->boolean('archive') ? 'Deleted' : 'Live',
        ];
        DB::transaction(function () use ($d, $values) {
            if ($values['is_recommended'] === 'Yes') {
                Plan::query()->update(['is_recommended' => 'No']);
            }
            if (! empty($d['id'])) {
                Plan::findOrFail($d['id'])->forceFill($values)->save();
            } else {
                Plan::forceCreate($values + ['link_for_paypal' => '', 'link_for_stripe' => '']);
            }
        });

        return redirect()->route('admin.plans.index')->with('ok', 'Plan saved.');
    }
}
