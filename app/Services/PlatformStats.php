<?php

namespace App\Services;

use App\Support\BusinessKind;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Trends for the super admin: growth, subscription revenue, conversion, churn and how much the
 * restaurants actually use the POS. Restaurants sell in their own currencies, so sales value is
 * reported per currency; order counts are compared across the whole platform.
 */
class PlatformStats
{
    private CarbonImmutable $today;

    public function __construct(private CarbonImmutable $from, private CarbonImmutable $to)
    {
        $this->today = CarbonImmutable::today();
    }

    public function days(): int
    {
        return (int) round(abs($this->from->diffInDays($this->to))) + 1;
    }

    /** The period of the same length just before this one. */
    public function previous(): array
    {
        return [$this->from->subDays($this->days()), $this->from->subDay()];
    }

    private function tenants(): Builder
    {
        return DB::table('tbl_companies as c')->where('c.id', '>', Company::PLATFORM_ID)->where('c.del_status', 'Live');
    }

    private function payments(): Builder
    {
        return DB::table('tbl_payment_histories as p')->where('p.company_id', '>', Company::PLATFORM_ID)
            ->where('p.del_status', 'Live')->where('p.payment_type', 'subscription');
    }

    private function sales(): Builder
    {
        return DB::table('tbl_sales as s')->where('s.company_id', '>', Company::PLATFORM_ID)->where('s.del_status', 'Live')->where('s.order_status', 3);
    }

    private static function pct(float $a, float $b): ?int
    {
        return $b > 0 ? (int) round(($a - $b) / $b * 100) : null;
    }

    public function kpis(): array
    {
        [$pf, $pt] = $this->previous();
        $range = fn ($q, $col, $f, $t) => $q->whereBetween($col, [$f->toDateString().' 00:00:00', $t->toDateString().' 23:59:59']);

        $signups = $range($this->tenants(), 'c.created_date', $this->from, $this->to)->count();
        $signupsPrev = $range($this->tenants(), 'c.created_date', $pf, $pt)->count();
        $collected = (float) $range($this->payments(), 'p.created_at', $this->from, $this->to)->sum('p.amount');
        $collectedPrev = (float) $range($this->payments(), 'p.created_at', $pf, $pt)->sum('p.amount');
        $orders = $this->sales()->whereBetween('s.sale_date', [$this->from->toDateString(), $this->to->toDateString()])->count();
        $ordersPrev = $this->sales()->whereBetween('s.sale_date', [$pf->toDateString(), $pt->toDateString()])->count();

        $mrr = (float) $this->tenants()->join('tbl_pricing_plans as pl', 'pl.id', '=', 'c.plan_id')->where('c.subscription_status', 'active')
            ->selectRaw("COALESCE(SUM(CASE WHEN c.billing_interval='yearly' THEN COALESCE(NULLIF(pl.price_for_month2,0), pl.monthly_cost) ELSE pl.monthly_cost END),0) v")->value('v');
        $paying = $this->tenants()->where('c.subscription_status', 'active')->count();

        // Trial to paid: of the restaurants whose trial is over, how many have ever paid.
        $trialDays = (int) \App\Models\PlatformSetting::read('default_trial_days') ?: 14;
        $matured = $this->tenants()->where('c.created_date', '<=', $this->today->subDays($trialDays)->toDateString())->pluck('c.id');
        $converted = $matured->isEmpty() ? 0 : $this->payments()->whereIn('p.company_id', $matured)->distinct()->count('p.company_id');

        $churned = DB::table('gk_account_events')->where('action', 'deactivated')
            ->whereBetween('created_at', [$this->from->toDateString().' 00:00:00', $this->to->toDateString().' 23:59:59'])->distinct()->count('company_id')
            + $this->tenants()->where('c.subscription_status', 'expired')->whereBetween('c.subscription_ends_at', [$this->from->toDateString(), $this->to->toDateString()])->count();

        $activeUsers = $this->sales()->where('s.sale_date', '>=', $this->today->subDays(6)->toDateString())->distinct()->count('s.company_id');
        $live = $this->tenants()->whereIn('c.subscription_status', ['active', 'trial', 'free'])->count();

        return [
            'signups' => ['value' => $signups, 'change' => self::pct($signups, $signupsPrev)],
            'collected' => ['value' => $collected, 'change' => self::pct($collected, $collectedPrev)],
            'orders' => ['value' => $orders, 'change' => self::pct($orders, $ordersPrev)],
            'mrr' => $mrr, 'arr' => $mrr * 12, 'arpu' => $paying ? $mrr / $paying : 0, 'paying' => $paying,
            'conversion' => $matured->count() ? (int) round($converted / $matured->count() * 100) : null,
            'converted' => $converted, 'matured' => $matured->count(),
            'churned' => $churned,
            'engaged' => $activeUsers, 'live' => $live,
            'engagement' => $live ? (int) round($activeUsers / $live * 100) : 0,
        ];
    }

    /** Subscription money collected per month for the last 12 months. */
    public function revenueByMonth(): array
    {
        $start = $this->today->startOfMonth()->subMonths(11);
        $data = $this->payments()->where('p.created_at', '>=', $start->toDateString())
            ->selectRaw("DATE_FORMAT(p.created_at,'%Y-%m') m, SUM(p.amount) v, COUNT(DISTINCT p.company_id) n")->groupBy('m')->get()->keyBy('m');
        $rows = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $start->addMonths($i);
            $rows[] = ['label' => $m->format('M'), 'day' => $m->format('Y'), 'a' => (float) ($data[$m->format('Y-m')]->v ?? 0), 'n' => (int) ($data[$m->format('Y-m')]->n ?? 0)];
        }

        return $rows;
    }

    /** Signups per day (or per week for long periods) in the chosen period. */
    public function signups(): array
    {
        $weekly = $this->days() > 45;
        $expr = $weekly ? "YEARWEEK(c.created_date, 1)" : 'DATE(c.created_date)';
        $data = $this->tenants()->whereBetween('c.created_date', [$this->from->toDateString(), $this->to->toDateString().' 23:59:59'])
            ->selectRaw("$expr k, COUNT(*) n")->groupBy('k')->pluck('n', 'k')->all();
        $rows = [];
        for ($d = $this->from; $d <= $this->to; $d = $d->addDays($weekly ? 7 : 1)) {
            $key = $weekly ? $d->format('oW') : $d->toDateString();
            $rows[] = ['label' => $d->format('j M'), 'day' => $weekly ? 'Week of' : $d->format('D'), 'a' => (float) ($data[$key] ?? 0), 'n' => (int) ($data[$key] ?? 0)];
        }

        return $rows;
    }

    /** Orders processed on the platform per day, this period against the previous one. */
    public function ordersTrend(): array
    {
        [$pf] = $this->previous();
        $get = fn ($f, $t) => $this->sales()->whereBetween('s.sale_date', [$f->toDateString(), $t->toDateString()])
            ->selectRaw('s.sale_date d, COUNT(*) n')->groupBy('d')->pluck('n', 'd')->all();
        $now = $get($this->from, $this->to);
        $prev = $get($pf, $this->from->subDay());
        $rows = [];
        for ($i = 0; $i < $this->days(); $i++) {
            $d = $this->from->addDays($i);
            $rows[] = ['label' => $d->format('j M'), 'a' => (float) ($now[$d->toDateString()] ?? 0), 'b' => (float) ($prev[$pf->addDays($i)->toDateString()] ?? 0)];
        }

        return $rows;
    }

    public function statusMix(): array
    {
        $names = ['trial' => 'Trial', 'free' => 'Free plan', 'active' => 'Paying', 'expired' => 'Expired', 'suspended' => 'Deactivated'];

        return $this->tenants()->selectRaw('c.subscription_status s, COUNT(*) v')->groupBy('s')->orderByDesc('v')->get()
            ->map(fn ($r) => (object) ['name' => $names[$r->s] ?? ucfirst((string) $r->s), 'v' => (float) $r->v])->all();
    }

    public function planMix(): array
    {
        return $this->tenants()->leftJoin('tbl_pricing_plans as pl', 'pl.id', '=', 'c.plan_id')
            ->selectRaw("COALESCE(pl.plan_name,'No plan') name, COUNT(*) v")->groupBy('name')->orderByDesc('v')->get()
            ->map(fn ($r) => (object) ['name' => $r->name, 'v' => (float) $r->v])->all();
    }

    public function countries(): array
    {
        $names = collect(config('gokatale.countries'))->map(fn ($c, $k) => $c['name'] ?? $k)->all();

        return $this->tenants()->selectRaw("COALESCE(NULLIF(c.country,''),'?') k, COUNT(*) n, SUM(c.subscription_status='active') paying")
            ->groupBy('k')->orderByDesc('n')->get()
            ->map(fn ($r) => (object) ['name' => $names[$r->k] ?? $r->k, 'n' => (int) $r->n, 'paying' => (int) $r->paying])->all();
    }

    /** How many businesses of each kind (restaurant, pharmacy, hotel...) and how many pay. */
    public function kinds(): array
    {
        $rows = $this->tenants()->selectRaw("c.gk_business_kind, c.gk_business_type, COUNT(*) n, SUM(c.subscription_status='active') paying")
            ->groupBy('c.gk_business_kind', 'c.gk_business_type')->get()->groupBy(fn ($r) => BusinessKind::of($r));

        return $rows->map(fn ($g, $k) => (object) ['key' => $k, 'name' => BusinessKind::label($k), 'n' => (int) $g->sum('n'), 'paying' => (int) $g->sum('paying')])
            ->sortByDesc('n')->values()->all();
    }

    /** Sales value processed in the period, per currency, with the busiest restaurants. */
    public function salesByCurrency(): array
    {
        return $this->sales()->join('tbl_companies as c', 'c.id', '=', 's.company_id')
            ->whereBetween('s.sale_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->selectRaw("COALESCE(NULLIF(c.currency,''),'?') cur, SUM(s.total_payable) v, COUNT(*) n, COUNT(DISTINCT s.company_id) r")
            ->groupBy('cur')->orderByDesc('n')->get()->all();
    }

    public function topBusinesses(int $limit = 8): array
    {
        return $this->sales()->join('tbl_companies as c', 'c.id', '=', 's.company_id')->where('c.del_status', 'Live')
            ->whereBetween('s.sale_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->groupBy('c.id', 'c.business_name', 'c.currency', 'c.subscription_status')->orderByDesc('n')->limit($limit)
            ->get(['c.id', 'c.business_name', 'c.currency', 'c.subscription_status', DB::raw('COUNT(*) n'), DB::raw('SUM(s.total_payable) v'), DB::raw('MAX(s.sale_date) last')])->all();
    }

    /**
     * Restaurants that need a call: paying or on trial but no sale for 7 days, trials ending in
     * 3 days that have never paid, and restaurants that expired in the last 14 days.
     */
    public function atRisk(int $limit = 12): array
    {
        $last = DB::table('tbl_sales')->where('del_status', 'Live')->selectRaw('company_id, MAX(sale_date) last')->groupBy('company_id');
        $rows = $this->tenants()->leftJoinSub($last, 'l', 'l.company_id', '=', 'c.id')
            ->where(function ($w) {
                $w->where(fn ($q) => $q->whereIn('c.subscription_status', ['active', 'trial'])
                    ->where(fn ($x) => $x->whereNull('l.last')->orWhere('l.last', '<', $this->today->subDays(7)->toDateString()))
                    ->where('c.created_date', '<', $this->today->subDays(3)->toDateString()))
                    ->orWhere(fn ($q) => $q->where('c.subscription_status', 'trial')->whereBetween('c.subscription_ends_at', [$this->today->toDateString(), $this->today->addDays(3)->toDateString()]))
                    ->orWhere(fn ($q) => $q->where('c.subscription_status', 'expired')->where('c.subscription_ends_at', '>=', $this->today->subDays(14)->toDateString()));
            })
            ->orderBy('c.subscription_ends_at')->limit($limit)
            ->get(['c.id', 'c.business_name', 'c.owner_phone', 'c.subscription_status', 'c.subscription_ends_at', 'l.last']);

        return $rows->map(function ($r) {
            $ends = $r->subscription_ends_at ? CarbonImmutable::parse($r->subscription_ends_at) : null;
            $r->why = match (true) {
                $r->subscription_status === 'expired' => 'Expired '.$ends?->diffForHumans(['parts' => 1]),
                $r->subscription_status === 'trial' && $ends && $ends->lte($this->today->addDays(3)) => 'Trial ends '.$ends->diffForHumans(['parts' => 1]),
                default => $r->last ? 'No sales since '.CarbonImmutable::parse($r->last)->format('j M') : 'Has never made a sale',
            };

            return $r;
        })->all();
    }
}
