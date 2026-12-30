<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the restaurant dashboard. A completed sale is order_status 3 (closed), as in
 * Restora's own dashboard; orders 1 and 2 are still running. All queries are limited to the
 * restaurant and the outlets the user may see, and use the indexed sale_date column.
 */
class DashboardStats
{
    private CarbonImmutable $today;

    /** @param  list<int>  $outletIds */
    public function __construct(private int $companyId, private array $outletIds)
    {
        $this->today = CarbonImmutable::today();
    }

    private function sales(): Builder
    {
        return DB::table('tbl_sales as s')->where('s.company_id', $this->companyId)->whereIn('s.outlet_id', $this->outletIds ?: [0])
            ->where('s.del_status', 'Live');
    }

    /**
     * Orders placed at the POS and not paid yet. The POS keeps them in tbl_kitchen_sales until
     * they are invoiced, so tbl_sales alone shows none.
     */
    public static function openOrders(int $companyId, array $outletIds): Builder
    {
        return DB::table('tbl_kitchen_sales as k')->where('k.company_id', $companyId)->whereIn('k.outlet_id', $outletIds)
            ->where('k.del_status', 'Live')->whereIn('k.order_status', [1, 2])
            ->where('k.sale_date', '>=', CarbonImmutable::today()->subDays(2)->toDateString())
            ->whereNotExists(fn ($q) => $q->from('tbl_sales as s')->whereColumn('s.sale_no', 'k.sale_no')
                ->whereColumn('s.company_id', 'k.company_id')->where('s.order_status', 3));
    }

    /** Invoices are sales too: they count in the figures from the day on the invoice, paid or not. */
    public static function invoices(int $companyId, array $outletIds): Builder
    {
        return DB::table('gk_docs as d')->where('d.company_id', $companyId)->whereIn('d.outlet_id', $outletIds ?: [0])
            ->where('d.kind', 'invoice')->where('d.status', '!=', 'cancelled')->where('d.del_status', 'Live');
    }

    private function billed(string $from, string $to): Builder
    {
        return self::invoices($this->companyId, $this->outletIds)->whereBetween('d.doc_date', [$from, $to]);
    }

    private function billedItems(string $from, string $to): Builder
    {
        return $this->billed($from, $to)->join('gk_doc_items as i', 'i.doc_id', '=', 'd.id');
    }

    private function closed(): Builder
    {
        return $this->sales()->where('s.order_status', 3);
    }

    /** Totals for a day range: revenue, orders, average ticket, items, discounts. */
    public function totals(string $from, string $to): object
    {
        $t = $this->closed()->whereBetween('s.sale_date', [$from, $to])
            ->selectRaw('COALESCE(SUM(s.total_payable),0) revenue, COUNT(*) orders, COALESCE(SUM(s.total_items),0) items,
                COALESCE(SUM(s.total_discount_amount),0) discounts, COALESCE(SUM(s.vat),0) tax, COUNT(DISTINCT NULLIF(s.customer_id,0)) customers')
            ->first();
        $i = $this->billed($from, $to)->selectRaw('COALESCE(SUM(d.total),0) revenue, COUNT(*) orders, COALESCE(SUM(d.discount),0) discounts, COALESCE(SUM(d.tax),0) tax, COUNT(DISTINCT d.customer_id) customers')->first();
        $t->items += (float) $this->billedItems($from, $to)->sum('i.qty');
        foreach (['revenue', 'orders', 'discounts', 'tax', 'customers'] as $k) {
            $t->$k += $i->$k;
        }
        $t->avg = $t->orders ? $t->revenue / $t->orders : 0;

        return $t;
    }

    /**
     * Figures for a period against the period before it. A single day is compared with the same
     * weekday last week, so a busy Friday is set against a Friday.
     */
    public function kpis(string $from, string $to): array
    {
        $f = CarbonImmutable::parse($from);
        $t = CarbonImmutable::parse($to);
        $len = (int) round(abs($f->diffInDays($t))) + 1;
        [$pf, $pt, $label] = $len === 1
            ? [$f->subWeek(), $t->subWeek(), 'vs last '.$f->format('l')]
            : [$f->subDays($len), $f->subDay(), "vs previous $len days"];
        $now = $this->totals($from, $to);
        $then = $this->totals($pf->toDateString(), $pt->toDateString());
        $cost = $this->costOfSales($from, $to);
        $expenses = (float) DB::table('tbl_expenses')->whereIn('outlet_id', $this->outletIds ?: [0])->where('del_status', 'Live')
            ->whereBetween('date', [$from, $to])->sum('amount');
        $change = fn ($a, $b) => $b > 0 ? (int) round(($a - $b) / $b * 100) : null;

        return [
            'revenue' => ['value' => (float) $now->revenue, 'change' => $change($now->revenue, $then->revenue)],
            'orders' => ['value' => (int) $now->orders, 'change' => $change($now->orders, $then->orders)],
            'avg' => ['value' => (float) $now->avg, 'change' => $change($now->avg, $then->avg)],
            'profit' => ['value' => $now->revenue - $now->tax - $cost - $expenses, 'cost' => $cost, 'expenses' => $expenses],
            'discounts' => (float) $now->discounts,
            'customers' => (int) $now->customers,
            'running' => self::openOrders($this->companyId, $this->outletIds ?: [0])
                ->selectRaw('COUNT(*) n, COALESCE(SUM(k.total_payable),0) v')->first(),
            'compare_label' => $label,
        ];
    }

    /** Revenue per hour today and on the same weekday last week. */
    public function hourly(): array
    {
        $get = fn (string $date) => $this->closed()->where('s.sale_date', $date)
            ->selectRaw('HOUR(COALESCE(s.date_time, s.order_time)) h, SUM(s.total_payable) v')->groupBy('h')->get()
            ->concat($this->billed($date, $date)->selectRaw('HOUR(d.created_at) h, SUM(d.total) v')->groupBy('h')->get())
            ->groupBy('h')->map(fn ($r) => $r->sum('v'))->all();
        $today = $get($this->today->toDateString());
        $last = $get($this->today->subWeek()->toDateString());
        $rows = [];
        for ($h = 6; $h <= 23; $h++) {
            $rows[] = ['label' => sprintf('%02d', $h), 'a' => (float) ($today[$h] ?? 0), 'b' => (float) ($last[$h] ?? 0)];
        }

        return $rows;
    }

    /** Daily revenue and orders for the last N days. */
    public function daily(int $days = 14): array
    {
        $from = $this->today->subDays($days - 1);
        $data = $this->closed()->whereBetween('s.sale_date', [$from->toDateString(), $this->today->toDateString()])
            ->selectRaw('s.sale_date d, SUM(s.total_payable) v, COUNT(*) n')->groupBy('d')->get()->keyBy('d');
        $bills = $this->billed($from->toDateString(), $this->today->toDateString())->selectRaw('d.doc_date d, SUM(d.total) v, COUNT(*) n')->groupBy('d.doc_date')->get()->keyBy('d');
        $rows = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->addDays($i);
            $rows[] = ['label' => $d->format('j M'), 'day' => $d->format('D'), 'a' => (float) ($data[$d->toDateString()]->v ?? 0) + (float) ($bills[$d->toDateString()]->v ?? 0),
                'n' => (int) ($data[$d->toDateString()]->n ?? 0) + (int) ($bills[$d->toDateString()]->n ?? 0)];
        }

        return $rows;
    }

    public function topItems(string $from, string $to, int $limit = 6): array
    {
        return DB::table('tbl_sales_details as d')->join('tbl_sales as s', 's.id', '=', 'd.sales_id')
            ->where('s.company_id', $this->companyId)->whereIn('s.outlet_id', $this->outletIds ?: [0])->where('s.del_status', 'Live')
            ->where('s.order_status', 3)->whereBetween('s.sale_date', [$from, $to])->where('d.del_status', 'Live')
            ->groupBy('d.food_menu_id', 'd.menu_name')->get(['d.menu_name as name', DB::raw('SUM(d.qty) qty'), DB::raw('SUM(d.menu_price_with_discount) revenue')])
            ->concat($this->billedItems($from, $to)->whereNotNull('i.food_menu_id')->groupBy('i.food_menu_id', 'i.name')->get(['i.name', DB::raw('SUM(i.qty) qty'), DB::raw('SUM(i.total) revenue')]))
            ->groupBy('name')->map(fn ($r, $name) => (object) ['name' => (string) $name, 'qty' => $r->sum('qty'), 'revenue' => $r->sum('revenue')])
            ->sortByDesc('revenue')->take($limit)->values()->all();
    }

    public function byPayment(string $from, string $to): array
    {
        return DB::table('tbl_sale_payments as p')->join('tbl_sales as s', 's.id', '=', 'p.sale_id')
            ->where('s.company_id', $this->companyId)->whereIn('s.outlet_id', $this->outletIds ?: [0])->where('s.del_status', 'Live')
            ->where('s.order_status', 3)->whereBetween('s.sale_date', [$from, $to])->where(fn ($q) => $q->where('p.del_status', 'Live')->orWhereNull('p.del_status'))
            ->groupBy('p.payment_name')->orderByDesc('v')->get(['p.payment_name as name', DB::raw('SUM(p.amount) v')])->all();
    }

    public function byOrderType(string $from, string $to): array
    {
        $shop = DB::table('tbl_companies')->where('id', $this->companyId)->value('gk_business_type') === 'retail';
        $names = $shop ? [1 => 'Counter sales', 2 => 'Counter sales', 3 => 'Delivery'] : [1 => 'Dine in', 2 => 'Take away', 3 => 'Delivery'];
        $by = $shop ? 'IF(s.order_type=1,2,s.order_type)' : 's.order_type';

        return $this->closed()->whereBetween('s.sale_date', [$from, $to])->groupBy(DB::raw($by))
            ->get([DB::raw("$by order_type"), DB::raw('SUM(s.total_payable) v'), DB::raw('COUNT(*) n')])
            ->map(fn ($r) => (object) ['name' => $names[$r->order_type] ?? 'Other', 'v' => (float) $r->v, 'n' => (int) $r->n])
            ->concat(($i = $this->billed($from, $to)->selectRaw('COALESCE(SUM(d.total),0) v, COUNT(*) n')->first())->n ? [(object) ['name' => 'Invoices', 'v' => (float) $i->v, 'n' => (int) $i->n]] : [])->all();
    }

    public function staff(string $from, string $to): array
    {
        return $this->closed()->whereBetween('s.sale_date', [$from, $to])->join('tbl_users as u', 'u.id', '=', 's.user_id')
            ->groupBy('u.id', 'u.full_name')->get(['u.id', 'u.full_name as name', DB::raw('SUM(s.total_payable) v'), DB::raw('COUNT(*) n')])
            ->concat($this->billed($from, $to)->join('tbl_users as u', 'u.id', '=', 'd.user_id')->groupBy('u.id', 'u.full_name')->get(['u.id', 'u.full_name as name', DB::raw('SUM(d.total) v'), DB::raw('COUNT(*) n')]))
            ->groupBy('id')->map(fn ($r) => (object) ['name' => $r[0]->name, 'v' => $r->sum('v'), 'n' => $r->sum('n')])->sortByDesc('v')->take(6)->values()->all();
    }

    public function recent(int $limit = 8): array
    {
        return $this->sales()->leftJoin('tbl_tables as t', 't.id', '=', 's.table_id')
            ->leftJoin('tbl_customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.sale_date', '>=', $this->today->subDay()->toDateString())
            ->orderByDesc('s.id')->limit($limit)
            ->get(['s.sale_no', 's.total_payable', 's.due_amount', 's.order_status', 's.order_type', 's.date_time', 't.name as table_name', 'c.name as customer'])
            ->concat(self::invoices($this->companyId, $this->outletIds)->where('d.doc_date', '>=', $this->today->subDay()->toDateString())->orderByDesc('d.id')->limit($limit)
                ->get(['d.number as sale_no', 'd.total as total_payable', DB::raw('0 as due_amount'), DB::raw('0 as order_status'), DB::raw("'invoice' as order_type"), DB::raw("CONCAT(d.doc_date,' ',TIME(d.created_at)) as date_time"), DB::raw('NULL as table_name'), 'd.customer_name as customer']))
            ->sortByDesc('date_time')->take($limit)->values()->all();
    }

    /** Cost of the items sold, from each item's cost price (total_cost) on the menu. */
    public function costOfSales(string $from, string $to): float
    {
        return (float) DB::table('tbl_sales_details as d')->join('tbl_sales as s', 's.id', '=', 'd.sales_id')
            ->join('tbl_food_menus as f', 'f.id', '=', 'd.food_menu_id')
            ->where('s.company_id', $this->companyId)->whereIn('s.outlet_id', $this->outletIds ?: [0])->where('s.del_status', 'Live')
            ->where('s.order_status', 3)->whereBetween('s.sale_date', [$from, $to])->where('d.del_status', 'Live')
            ->selectRaw('COALESCE(SUM(d.qty * COALESCE(f.total_cost,0)),0) c')->value('c')
            + (float) $this->billedItems($from, $to)->join('tbl_food_menus as f', 'f.id', '=', 'i.food_menu_id')->selectRaw('COALESCE(SUM(i.qty * COALESCE(f.total_cost,0)),0) c')->value('c');
    }
}
