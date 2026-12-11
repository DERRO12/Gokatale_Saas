<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/** The owner's day in a few lines: sales, takings, expenses, best sellers, WhatsApp orders. */
class DailySummary
{
    public function figures(Company $c, ?string $date = null): array
    {
        $date ??= today()->toDateString();
        $outlets = DB::table('tbl_outlets')->where('company_id', $c->id)->where('del_status', 'Live')->pluck('id')->all() ?: [0];
        $sales = DB::table('tbl_sales')->where('company_id', $c->id)->whereIn('outlet_id', $outlets)->where('del_status', 'Live')
            ->where('order_status', 3)->where('sale_date', $date);
        $ids = (clone $sales)->pluck('id');
        $top = $ids->isEmpty() ? collect() : DB::table('tbl_sales_details')->whereIn('sales_id', $ids)->where('del_status', 'Live')
            ->selectRaw('menu_name, SUM(qty) q')->groupBy('menu_name')->orderByDesc('q')->limit(3)->get();

        return [
            'date' => $date,
            'count' => $ids->count(),
            'total' => (float) (clone $sales)->sum('total_payable'),
            'expenses' => (float) DB::table('tbl_expenses')->whereIn('outlet_id', $outlets)->where('del_status', 'Live')->where('date', $date)->sum('amount'),
            'top' => $top->map(fn ($r) => trim($r->menu_name).' ('.(0 + $r->q).')')->all(),
            'wa' => DB::table('gk_wa_orders')->where('company_id', $c->id)->whereDate('created_at', $date)->where('status', '!=', 'cancelled')->count(),
        ];
    }

    public function text(Company $c, ?array $f = null): string
    {
        $f ??= $this->figures($c);
        $cur = $c->currency ?: 'UGX';
        $day = \Carbon\Carbon::parse($f['date'])->format('D j M');
        $t = "{$c->business_name}, {$day}: {$f['count']} ".($f['count'] === 1 ? 'sale' : 'sales').", {$cur} ".number_format($f['total']).'.';
        if ($f['expenses'] > 0) $t .= " Expenses {$cur} ".number_format($f['expenses']).'.';
        if ($f['top']) $t .= ' Best sellers: '.implode(', ', $f['top']).'.';
        if ($f['wa']) $t .= " WhatsApp orders: {$f['wa']}.";

        return $t;
    }
}
