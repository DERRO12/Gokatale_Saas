<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SupportTicket;
use App\Services\PlatformStats;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Platform overview with trends: growth, revenue, conversion, churn, usage and businesses at risk. */
class DashboardController extends Controller
{
    public const PERIODS = ['7d' => '7 days', '30d' => '30 days', '90d' => '90 days', 'month' => 'This month', 'year' => 'This year'];

    public function __invoke(Request $request, SubscriptionService $subscriptions): View
    {
        $subscriptions->refreshAll();

        $period = array_key_exists($request->query('period'), self::PERIODS) ? $request->query('period') : '30d';
        $t = CarbonImmutable::today();
        $from = match ($period) {
            '7d' => $t->subDays(6),
            '90d' => $t->subDays(89),
            'month' => $t->startOfMonth(),
            'year' => $t->startOfYear(),
            default => $t->subDays(29),
        };
        $stats = new PlatformStats($from, $t);

        return view('admin.dashboard', [
            'period' => $period,
            'periods' => self::PERIODS,
            'k' => $stats->kpis(),
            'compare' => 'vs previous '.$stats->days().' days',
            'revenue' => $stats->revenueByMonth(),
            'signups' => $stats->signups(),
            'orders' => $stats->ordersTrend(),
            'status' => $stats->statusMix(),
            'plans' => $stats->planMix(),
            'countries' => $stats->countries(),
            'gmv' => $stats->salesByCurrency(),
            'top' => $stats->topBusinesses(),
            'kinds' => $stats->kinds(),
            'customNew' => \App\Models\CustomRequest::where('status', 'new')->count(),
            'risk' => $stats->atRisk(),
            'expiring' => Company::tenants()->whereBetween('subscription_ends_at', [$t->toDateString(), $t->addDays(7)->toDateString()])
                ->orderBy('subscription_ends_at')->limit(8)->get(['id', 'business_name', 'subscription_status', 'subscription_ends_at']),
            'openTickets' => SupportTicket::whereIn('status', ['open', 'pending'])->count(),
        ]);
    }
}
