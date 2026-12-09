<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\DashboardStats;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The restaurant's live dashboard. Refreshes itself every minute while open. */
class DashboardController extends Controller
{
    public const PERIODS = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', 'month' => 'This month', '30d' => 'Last 30 days'];

    public function __invoke(Request $request): View
    {
        $tenant = app(Tenant::class);
        $allowed = $tenant->outletIds();
        $outlets = DB::table('tbl_outlets')->whereIn('id', $allowed ?: [0])->where('del_status', 'Live')->orderBy('outlet_name')->get(['id', 'outlet_name']);
        $outlet = (int) $request->query('outlet');
        $ids = $outlet && in_array($outlet, $allowed, true) ? [$outlet] : $allowed;

        $period = array_key_exists($request->query('period'), self::PERIODS) ? $request->query('period') : 'today';
        $t = CarbonImmutable::today();
        [$from, $to] = match ($period) {
            'yesterday' => [$t->subDay(), $t->subDay()],
            '7d' => [$t->subDays(6), $t],
            '30d' => [$t->subDays(29), $t],
            'month' => [$t->startOfMonth(), $t],
            default => [$t, $t],
        };
        [$from, $to] = [$from->toDateString(), $to->toDateString()];

        $stats = new DashboardStats($tenant->company->id, $ids);
        $data = [
            'period' => $period,
            'periods' => self::PERIODS,
            'outlets' => $outlets,
            'outlet' => $outlet,
            'currency' => $tenant->company->currency ?: 'UGX',
            'kpis' => $stats->kpis($from, $to),
            'hourly' => $stats->hourly(),
            'daily' => $stats->daily(14),
            'top' => $stats->topItems($from, $to),
            'payments' => $stats->byPayment($from, $to),
            'types' => $stats->byOrderType($from, $to),
            'staff' => $stats->staff($from, $to),
            'recent' => $stats->recent(),
            'updated' => now()->format('H:i'),
            'greeting' => now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening'),
            'name' => strtok((string) $tenant->user->full_name, ' '),
        ];

        return view($request->boolean('partial') ? 'restaurant.dashboard._body' : 'restaurant.dashboard.index', $data);
    }
}
