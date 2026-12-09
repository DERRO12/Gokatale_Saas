<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Payment;
use App\Models\SupportTicket;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Platform overview: restaurants by status, recurring revenue, signups, renewals and busiest kitchens. */
class DashboardController extends Controller
{
    public function __invoke(SubscriptionService $subscriptions): View
    {
        $subscriptions->refreshAll();

        $counts = Company::tenants()->selectRaw('subscription_status s, COUNT(*) n')->groupBy('subscription_status')->pluck('n', 's')->all();

        $mrr = (float) DB::table('tbl_companies as c')->join('tbl_pricing_plans as p', 'p.id', '=', 'c.plan_id')
            ->where('c.id', '>', Company::PLATFORM_ID)->where('c.del_status', 'Live')->where('c.subscription_status', 'active')
            ->selectRaw("COALESCE(SUM(CASE WHEN c.billing_interval='yearly' THEN COALESCE(NULLIF(p.price_for_month2,0), p.monthly_cost) ELSE p.monthly_cost END),0) v")
            ->value('v');

        $revenueMonth = (float) Payment::where('del_status', 'Live')->where('company_id', '>', Company::PLATFORM_ID)
            ->where('payment_type', 'subscription')->where('created_at', '>=', now()->startOfMonth())->sum('amount');

        $signups = [];
        for ($i = 29; $i >= 0; $i--) {
            $signups[CarbonImmutable::today()->subDays($i)->toDateString()] = 0;
        }
        Company::tenants()->where('created_date', '>=', array_key_first($signups))
            ->selectRaw('DATE(created_date) d, COUNT(*) n')->groupByRaw('DATE(created_date)')->get()
            ->each(function ($r) use (&$signups) {
                if (isset($signups[$r->d])) {
                    $signups[$r->d] = (int) $r->n;
                }
            });

        $top = DB::table('tbl_sales as s')->join('tbl_companies as c', 'c.id', '=', 's.company_id')
            ->where('s.sale_date', today()->toDateString())->where('s.del_status', 'Live')->where('c.id', '>', Company::PLATFORM_ID)
            ->groupBy('c.id', 'c.business_name')->orderByDesc('amount')->limit(8)
            ->get(['c.id', 'c.business_name', DB::raw('COUNT(s.id) orders'), DB::raw('COALESCE(SUM(s.total_payable),0) amount')]);

        $expiring = Company::tenants()->whereBetween('subscription_ends_at', [today()->toDateString(), today()->addDays(7)->toDateString()])
            ->orderBy('subscription_ends_at')->limit(10)->get(['id', 'business_name', 'subscription_status', 'subscription_ends_at']);

        return view('admin.dashboard', [
            'counts' => $counts,
            'total' => array_sum($counts),
            'mrr' => $mrr,
            'revenueMonth' => $revenueMonth,
            'signups' => $signups,
            'top' => $top,
            'expiring' => $expiring,
            'openTickets' => SupportTicket::whereIn('status', ['open', 'pending'])->count(),
        ]);
    }
}
