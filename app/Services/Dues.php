<?php

namespace App\Services;

use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Follows the money of LPOs and invoices. Nothing here is stored twice: a customer's debts are credit sales and invoices,
 * a supplier's are received goods, both after an opening balance (gk_opening_balances, what was owed before Gokatale), and payments sit in one table for each (tbl_customer_due_receives, tbl_supplier_payments).
 * A payment made on a document counts for that document; any other payment clears the oldest debt first.
 */
class Dues
{
    /**
     * Fills in, for each document: paid, owed, paid_here (payments made on this very document), and for LPOs got (value received).
     *
     * @param  iterable<object>  $docs  rows of gk_docs
     */
    public static function settle(iterable $docs): void
    {
        $docs = collect($docs);
        foreach ($docs as $d) {
            $d->got = 0.0;
            $d->paid = $d->kind === 'invoice' ? (float) $d->paid : 0.0;
            $d->paid_here = $d->paid;
            $d->owed = $d->kind === 'invoice' && $d->status !== 'cancelled' ? round((float) $d->total - $d->paid, 2) : 0.0;
        }
        $invoices = $docs->filter(fn ($d) => $d->kind === 'invoice' && $d->customer_id && $d->outlet_id);
        if ($invoices->isNotEmpty()) {
            [$who, $where] = [$invoices->pluck('customer_id')->unique()->values(), $invoices->pluck('outlet_id')->unique()->values()];
            $sales = DB::table('tbl_sales')->whereIn('customer_id', $who)->whereIn('outlet_id', $where)->where('del_status', 'Live')->where('order_status', 3)->where('due_amount', '>', 0)
                ->get([DB::raw('NULL as doc'), 'customer_id as who', 'outlet_id', 'sale_date as day', 'due_amount as amount']);
            $billed = DB::table('gk_docs')->whereIn('customer_id', $who)->whereIn('outlet_id', $where)->where('kind', 'invoice')->where('status', '!=', 'cancelled')->where('del_status', 'Live')
                ->orderBy('id')->get(['id as doc', 'customer_id as who', 'outlet_id', 'doc_date as day', 'total as amount']);
            $paid = DB::table('tbl_customer_due_receives')->whereIn('customer_id', $who)->whereIn('outlet_id', $where)->where('del_status', 'Live')
                ->get(['gk_doc_id as doc', 'gk_booking_id as booking', 'customer_id as who', 'outlet_id', 'amount']);
            $share = self::share(self::openingDebts('customer', $who, $where)->concat($sales)->concat($billed), $paid);
            foreach ($invoices as $d) {
                $s = $share[$d->id] ?? ['paid' => 0.0, 'here' => 0.0];
                $d->paid = $s['paid'];
                $d->paid_here = $s['here'];
                $d->owed = $d->status === 'cancelled' ? 0.0 : max(0.0, round((float) $d->total - $d->paid, 2));
            }
        }
        $lpos = $docs->where('kind', 'lpo');
        if ($lpos->isEmpty()) {
            return;
        }
        $in = DB::table('tbl_purchase')->whereIn('gk_doc_id', $lpos->pluck('id'))->where('del_status', 'Live')->get(['gk_doc_id', 'supplier_id', 'outlet_id', 'grand_total', 'paid']);
        if ($in->isEmpty()) {
            return;
        }
        [$who, $where] = [$in->pluck('supplier_id')->unique()->values(), $in->pluck('outlet_id')->unique()->values()];
        $share = self::share(self::openingDebts('supplier', $who, $where)->concat(
            DB::table('tbl_purchase')->whereIn('supplier_id', $who)->whereIn('outlet_id', $where)->where('del_status', 'Live')->where('due', '>', 0)->orderBy('id')
                ->get(['gk_doc_id as doc', 'supplier_id as who', 'outlet_id', 'date as day', 'due as amount'])),
            DB::table('tbl_supplier_payments')->whereIn('supplier_id', $who)->whereIn('outlet_id', $where)->where('del_status', 'Live')
                ->get(['gk_doc_id as doc', DB::raw('NULL as booking'), 'supplier_id as who', 'outlet_id', 'amount']));
        foreach ($lpos as $d) {
            $mine = $in->where('gk_doc_id', $d->id);
            $s = $share[$d->id] ?? ['paid' => 0.0, 'here' => 0.0];
            $d->got = round((float) $mine->sum('grand_total'), 2);
            $d->paid = round((float) $mine->sum('paid') + $s['paid'], 2);
            $d->paid_here = round((float) $mine->sum('paid') + $s['here'], 2);
            $d->owed = max(0.0, round($d->got - $d->paid, 2));
        }
    }

    /** @return Collection<int, array{paid: float, here: float}> by document */
    private static function share(Collection $debts, Collection $payments): Collection
    {
        require_once resource_path('gk/dues.php');
        gk_dues_share($debts->all(), $payments->all());

        return $debts->whereNotNull('doc')->groupBy('doc')->map(fn ($l) => ['paid' => round((float) $l->sum('amount') - $l->sum('left'), 2), 'here' => round($l->sum('here'), 2)]);
    }

    /** Opening balances as debts older than any other. @param  iterable<int>  $who @param  iterable<int>  $where */
    public static function openingDebts(string $kind, iterable $who, iterable $where): Collection
    {
        return DB::table('gk_opening_balances')->where('kind', $kind)->whereIn('person_id', $who)->whereIn('outlet_id', $where)->where('amount', '>', 0)
            ->get([DB::raw('NULL as doc'), 'person_id as who', 'outlet_id', DB::raw("'' as day"), 'amount', DB::raw("'Opening balance' as number")]);
    }

    public static function opening(string $kind, int $id, int $outlet): float
    {
        return (float) DB::table('gk_opening_balances')->where(['kind' => $kind, 'person_id' => $id, 'outlet_id' => $outlet])->value('amount');
    }

    /** Changing a debt is for people who may see the balances, so a cashier cannot make one smaller. */
    public static function maySetOpening(Tenant $t, string $kind): bool
    {
        return $t->can('view', $kind === 'supplier' ? 183 : 185);
    }

    public static function setOpening(Tenant $t, string $kind, int $id, float $amount, int $outlet): void
    {
        $amount = max(0.0, round($amount, 2));
        $was = self::opening($kind, $id, $outlet);
        $name = DB::table($kind === 'supplier' ? 'tbl_suppliers' : 'tbl_customers')->where('company_id', $t->company->id)->where('id', $id)->value('name');
        if (! $outlet || abs($was - $amount) < 0.005 || $name === null || $name === 'Walk-in Customer') {
            return;
        }
        require_once resource_path('gk/dues.php');
        DB::statement(gk_opening_save_sql(), [$t->company->id, $outlet, $kind, $id, $amount, now()->toDateString(), $t->user->id]);
        DB::table('tbl_audit_logs')->insert(['user_id' => $t->user->id, 'event_title' => 'Opening balance', 'date_time' => now()->toDateTimeString(), 'date' => now()->toDateString(), 'outlet_id' => $outlet,
            'details' => 'Opening balance of '.$name.': '.number_format($was).' to '.number_format($amount)]);
    }

    /**
     * What each customer owes, or what each supplier is owed, now. Below 0: paid ahead.
     *
     * @param  list<int>  $outlets
     * @return Collection<int, float> by person id
     */
    public static function balances(string $kind, array $outlets): Collection
    {
        require_once resource_path('gk/dues.php');
        $in = implode(',', array_map('intval', $outlets ?: [0]));
        $debts = $kind === 'supplier'
            ? "SELECT supplier_id who, SUM(due) amount FROM tbl_purchase WHERE outlet_id IN ($in) AND del_status='Live' GROUP BY supplier_id
               UNION ALL SELECT supplier_id, -SUM(amount) FROM tbl_supplier_payments WHERE outlet_id IN ($in) AND del_status='Live' GROUP BY supplier_id"
            : "SELECT customer_id who, SUM(due_amount) amount FROM tbl_sales WHERE outlet_id IN ($in) AND del_status='Live' AND order_status=3 GROUP BY customer_id
               UNION ALL SELECT customer_id, SUM(total) FROM gk_docs WHERE outlet_id IN ($in) AND ".gk_invoiced_where()." GROUP BY customer_id
               UNION ALL SELECT customer_id, -SUM(amount) FROM tbl_customer_due_receives WHERE outlet_id IN ($in) AND del_status='Live' GROUP BY customer_id";

        return collect(DB::select("SELECT who, ROUND(SUM(amount),2) owed FROM ($debts
               UNION ALL SELECT person_id, SUM(amount) FROM gk_opening_balances WHERE outlet_id IN ($in) AND ".gk_opening_where($kind).' GROUP BY person_id) x WHERE who > 0 GROUP BY who'))
            ->pluck('owed', 'who')->map(fn ($v) => (float) $v);
    }

    /** Everything the shop still owes a supplier. */
    public static function supplier(int $supplier, int $outlet): float
    {
        return round(self::opening('supplier', $supplier, $outlet) + (float) DB::table('tbl_purchase')->where('supplier_id', $supplier)->where('outlet_id', $outlet)->where('del_status', 'Live')->sum('due')
            - (float) DB::table('tbl_supplier_payments')->where('supplier_id', $supplier)->where('outlet_id', $outlet)->where('del_status', 'Live')->sum('amount'), 2);
    }

    /** The customer or supplier with this name, saved now if they are new, so that what is owed has someone to stand against. */
    public static function person(Tenant $t, string $kind, string $name, string $phone = '', string $email = '', string $address = ''): int
    {
        $table = $kind === 'lpo' ? 'tbl_suppliers' : 'tbl_customers';
        $name = mb_substr(trim($name), 0, 50);
        $tail = fn ($p) => substr(preg_replace('/\D/', '', (string) $p), -9);
        $same = DB::table($table)->where('company_id', $t->company->id)->where('del_status', 'Live')->where('name', $name)->orderBy('id')->get(['id', 'phone'])
            ->first(fn ($c) => $tail($phone) === '' || $tail($c->phone) === '' || $tail($c->phone) === $tail($phone));
        if ($same) return (int) $same->id;
        $row = ['name' => $name, 'phone' => mb_substr($phone, 0, 15), 'email' => mb_substr($email, 0, 50), 'address' => mb_substr($address, 0, 200), 'user_id' => $t->user->id, 'company_id' => $t->company->id, 'del_status' => 'Live'];

        return (int) DB::table($table)->insertGetId($row + ($kind === 'lpo' ? ['contact_person' => '', 'description' => ''] : []));
    }

    /** Money paid on an invoice (in) or an LPO (out): the same records as "Take a customer payment" and "Pay a supplier". */
    public static function pay(Tenant $t, object $d, float $amount, string $day, int $method, string $note = ''): void
    {
        $outlet = (int) ($d->outlet_id ?: $t->outletId);
        $row = ['amount' => round($amount, 2), 'payment_id' => $method, 'note' => mb_substr('Payment on '.$d->number.($note !== '' ? ': '.$note : ''), 0, 200), 'user_id' => $t->user->id, 'outlet_id' => $outlet, 'gk_doc_id' => $d->id, 'del_status' => 'Live',
            'counter_id' => (int) DB::table('tbl_register')->where('outlet_id', $outlet)->where('register_status', 1)->orderByRaw('user_id = ? DESC', [$t->user->id])->orderByDesc('id')->value('counter_id')];
        if ($d->kind === 'lpo') {
            DB::table('tbl_supplier_payments')->insert($row + ['supplier_id' => $d->supplier_id, 'date' => $day, 'added_date_time' => now()]);

            return;
        }
        $n = DB::table('tbl_customer_due_receives')->where('outlet_id', $outlet)->lockForUpdate()->count() + 1;
        DB::table('tbl_customer_due_receives')->insert($row + ['reference_no' => str_pad((string) $n, 6, '0', STR_PAD_LEFT), 'customer_id' => $d->customer_id, 'only_date' => $day, 'date' => now()->toDateTimeString(), 'company_id' => $t->company->id]);
    }
}
