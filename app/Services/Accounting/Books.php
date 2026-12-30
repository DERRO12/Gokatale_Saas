<?php

namespace App\Services\Accounting;

use App\Services\Hotel;
use Illuminate\Support\Facades\DB;

/**
 * A restaurant's books, by double entry.
 *
 * Nothing from the POS is copied: sales, refunds, customer payments, purchases, supplier payments and
 * expenses are read from Restora's own tables and turned into debits and credits when a report asks,
 * so the books always match the till. Entries typed in Accounts (money in/out, transfers, direct sales,
 * bills, journals) are stored in gk_acc_entries / gk_acc_lines.
 *
 * Money accounts follow the restaurant's payment methods (Cash, Mobile Money, Card...), so every
 * payment lands in the right one. Expense types become expense accounts.
 */
class Books
{
    /** system key => [code, name, type] */
    public const DEFAULTS = [
        'ar' => ['1100', 'Customers owe us (receivable)', 'asset'],
        'stock' => ['1200', 'Stock on hand', 'asset'],
        'equipment' => ['1500', 'Equipment and furniture', 'asset'],
        'ap' => ['2000', 'We owe suppliers (payable)', 'liability'],
        'tax' => ['2100', 'Tax collected (VAT payable)', 'liability'],
        'loan' => ['2200', 'Loans', 'liability'],
        'capital' => ['3000', 'Owner\'s capital', 'equity'],
        'drawings' => ['3100', 'Owner drawings', 'equity'],
        'retained' => ['3900', 'Retained earnings', 'equity'],
        'sales' => ['4000', 'Sales', 'income'],
        'rooms' => ['4010', 'Room income', 'income'],
        'returns' => ['4100', 'Refunds and returns', 'income'],
        'other_income' => ['4900', 'Other income', 'income'],
        'purchases' => ['5000', 'Purchases (cost of goods)', 'expense'],
        'other_expense' => ['6900', 'Other expenses', 'expense'],
    ];

    public const TYPES = ['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Owner\'s equity', 'income' => 'Income', 'expense' => 'Expenses'];

    private array $byKey = [];

    private array $byPm = [];

    private array $byExp = [];

    private ?int $cash = null;

    /** @param  list<int>  $outletIds  outlets the figures cover */
    public function __construct(public readonly object $company, public readonly array $outletIds)
    {
        $this->ensureAccounts();
    }

    /* ------------------------------------------------------------ accounts */

    /** Creates the standard accounts, one money account per payment method and one expense account per expense type. */
    public function ensureAccounts(): void
    {
        $cid = (int) $this->company->id;
        $have = DB::table('gk_acc_accounts')->where('company_id', $cid)->whereNotNull('system_key')->pluck('id', 'system_key')->all();
        $now = now();
        $add = function (string $key, string $code, string $name, string $type, int $money = 0, ?int $pm = null) use ($cid, $now, &$have) {
            if (isset($have[$key])) return;
            $have[$key] = DB::table('gk_acc_accounts')->insertGetId(['company_id' => $cid, 'code' => $code, 'name' => mb_substr($name, 0, 120),
                'type' => $type, 'is_money' => $money, 'payment_method_id' => $pm, 'system_key' => $key, 'is_active' => 1, 'created_at' => $now]);
        };
        foreach (self::DEFAULTS as $key => [$code, $name, $type]) {
            $add($key, $code, $name, $type);
        }
        $n = 0;
        foreach (DB::table('tbl_payment_methods')->where('company_id', $cid)->where('del_status', 'Live')->orderBy('id')->get(['id', 'name']) as $pm) {
            $add('pm:'.$pm->id, (string) (1001 + $n++), $pm->name, 'asset', 1, (int) $pm->id);
        }
        $n = 0;
        foreach (DB::table('tbl_expense_items')->where('company_id', $cid)->where('del_status', 'Live')->orderBy('id')->get(['id', 'name']) as $e) {
            $add('exp:'.$e->id, (string) (6001 + $n++), $e->name, 'expense');
        }
        // Payments with no method still need a money account.
        $add('cash', '1099', 'Cash (other)', 'asset', 1);

        $this->byKey = $have;
        foreach ($have as $key => $id) {
            if (str_starts_with($key, 'pm:')) $this->byPm[(int) substr($key, 3)] = (int) $id;
            if (str_starts_with($key, 'exp:')) $this->byExp[(int) substr($key, 4)] = (int) $id;
        }
        $cashPm = DB::table('tbl_payment_methods')->where('company_id', $cid)->where('del_status', 'Live')->where('name', 'like', '%cash%')->orderBy('id')->value('id');
        $this->cash = $cashPm && isset($this->byPm[$cashPm]) ? $this->byPm[$cashPm] : (int) $have['cash'];
    }

    /** All accounts, ordered by code. */
    public function accounts(bool $activeOnly = false)
    {
        return DB::table('gk_acc_accounts')->where('company_id', $this->company->id)
            ->when($activeOnly, fn ($q) => $q->where('is_active', 1))
            ->orderByRaw("FIELD(type,'asset','liability','equity','income','expense')")->orderBy('code')->orderBy('name')->get()->keyBy('id');
    }

    public function key(string $key): int
    {
        return (int) $this->byKey[$key];
    }

    public function moneyFor($paymentId): int
    {
        return $this->byPm[(int) $paymentId] ?? $this->cash;
    }

    public function expenseFor($categoryId): int
    {
        return $this->byExp[(int) $categoryId] ?? $this->key('other_expense');
    }

    public static function debitNormal(string $type): bool
    {
        return in_array($type, ['asset', 'expense'], true);
    }

    /** Signed balance in the account's normal direction. */
    public static function balance(object $account, float $debit, float $credit): float
    {
        return self::debitNormal($account->type) ? $debit - $credit : $credit - $debit;
    }

    /* ------------------------------------------------------------ figures */

    private function sales(?string $from, string $to)
    {
        return DB::table('tbl_sales as s')->where('s.company_id', $this->company->id)->where('s.del_status', 'Live')
            ->where('s.order_status', 3)->whereIn('s.outlet_id', $this->outletIds)
            ->when($from, fn ($q) => $q->where('s.sale_date', '>=', $from))->where('s.sale_date', '<=', $to);
    }

    private function refunds(?string $from, string $to)
    {
        return DB::table('tbl_sales as s')->where('s.company_id', $this->company->id)->where('s.del_status', 'Live')
            ->whereIn('s.outlet_id', $this->outletIds)->where('s.total_refund', '>', 0)->whereNotNull('s.refund_date_time')
            ->when($from, fn ($q) => $q->whereRaw('DATE(s.refund_date_time) >= ?', [$from]))->whereRaw('DATE(s.refund_date_time) <= ?', [$to]);
    }

    private function dueReceives(?string $from, string $to)
    {
        return DB::table('tbl_customer_due_receives as r')->where('r.company_id', $this->company->id)->where('r.del_status', 'Live')
            ->whereIn('r.outlet_id', $this->outletIds)
            ->when($from, fn ($q) => $q->where('r.only_date', '>=', $from))->where('r.only_date', '<=', $to);
    }

    private function purchases(?string $from, string $to)
    {
        return DB::table('tbl_purchase as p')->where('p.del_status', 'Live')->whereIn('p.outlet_id', $this->outletIds)
            ->when($from, fn ($q) => $q->where('p.date', '>=', $from))->where('p.date', '<=', $to);
    }

    private function supplierPayments(?string $from, string $to)
    {
        return DB::table('tbl_supplier_payments as p')->where('p.del_status', 'Live')->whereIn('p.outlet_id', $this->outletIds)
            ->when($from, fn ($q) => $q->where('p.date', '>=', $from))->where('p.date', '<=', $to);
    }

    private function expenses(?string $from, string $to)
    {
        return DB::table('tbl_expenses as e')->where('e.del_status', 'Live')->whereIn('e.outlet_id', $this->outletIds)
            ->when($from, fn ($q) => $q->where('e.date', '>=', $from))->where('e.date', '<=', $to);
    }

    /** Invoices from Sales → Invoices (not quotations, not cancelled). */
    private function invoices(?string $from, string $to)
    {
        return DB::table('gk_docs as d')->where('d.company_id', $this->company->id)->where('d.kind', 'invoice')->where('d.del_status', 'Live')
            ->where('d.status', '!=', 'cancelled')->where(fn ($q) => $q->whereNull('d.outlet_id')->orWhereIn('d.outlet_id', $this->outletIds))
            ->when($from, fn ($q) => $q->where('d.doc_date', '>=', $from))->where('d.doc_date', '<=', $to);
    }

    private function invoicePayments(?string $from, string $to)
    {
        return DB::table('gk_doc_payments as p')->join('gk_docs as d', 'd.id', '=', 'p.doc_id')->where('p.company_id', $this->company->id)->where('p.del_status', 'Live')
            ->where('d.del_status', 'Live')->where(fn ($q) => $q->whereNull('d.outlet_id')->orWhereIn('d.outlet_id', $this->outletIds))
            ->when($from, fn ($q) => $q->where('p.pay_date', '>=', $from))->where('p.pay_date', '<=', $to);
    }

    /** Deposits, payments and refunds for hotel rooms. Until the guest leaves they stand against what customers owe. */
    private function roomPayments(?string $from, string $to)
    {
        return DB::table('gk_booking_payments as p')->join('gk_bookings as b', 'b.id', '=', 'p.booking_id')->where('p.company_id', $this->company->id)->where('p.del_status', 'Live')
            ->whereIn('p.outlet_id', $this->outletIds)
            ->when($from, fn ($q) => $q->where('p.pay_date', '>=', $from))->where('p.pay_date', '<=', $to);
    }

    /** What customers and suppliers owed or were owed at the start: it is part of what the owner put into the business. */
    private function openings(?string $from, string $to)
    {
        return DB::table('gk_opening_balances as o')->where('o.company_id', $this->company->id)->where('o.amount', '>', 0)->whereIn('o.outlet_id', $this->outletIds)
            ->when($from, fn ($q) => $q->where('o.as_of', '>=', $from))->where('o.as_of', '<=', $to);
    }

    private function manual(?string $from, string $to)
    {
        return DB::table('gk_acc_entries as m')->where('m.company_id', $this->company->id)->where('m.del_status', 'Live')
            ->where(fn ($q) => $q->whereNull('m.outlet_id')->orWhereIn('m.outlet_id', $this->outletIds))
            ->when($from, fn ($q) => $q->where('m.entry_date', '>=', $from))->where('m.entry_date', '<=', $to);
    }

    /**
     * Debit and credit totals per account for a period (no start = from the beginning).
     *
     * @return array<int, array{0: float, 1: float}>
     */
    public function totals(?string $from, string $to): array
    {
        $t = [];
        $put = function (int $acc, float $dr, float $cr) use (&$t) {
            if (abs($dr) < 0.005 && abs($cr) < 0.005) return;
            if ($dr < 0) { $cr -= $dr; $dr = 0; }
            if ($cr < 0) { $dr -= $cr; $cr = 0; }
            $t[$acc][0] = ($t[$acc][0] ?? 0) + $dr;
            $t[$acc][1] = ($t[$acc][1] ?? 0) + $cr;
        };

        // Sales: income and tax credited, payments to their money accounts, the rest owed by customers.
        $s = $this->sales($from, $to)->selectRaw('COALESCE(SUM(s.total_payable),0) total, COALESCE(SUM(s.vat),0) vat')->first();
        $put($this->key('sales'), 0, (float) $s->total - (float) $s->vat);
        $put($this->key('tax'), 0, (float) $s->vat);
        $paid = 0.0;
        foreach ($this->sales($from, $to)->join('tbl_sale_payments as sp', 'sp.sale_id', '=', 's.id')->where('sp.del_status', 'Live')
            ->groupBy('sp.payment_id')->selectRaw('sp.payment_id pid, SUM(sp.amount) amt')->get() as $r) {
            $put($this->moneyFor($r->pid), (float) $r->amt, 0);
            $paid += (float) $r->amt;
        }
        $put($this->key('ar'), (float) $s->total - $paid, 0);

        foreach ($this->refunds($from, $to)->groupBy('s.refund_payment_id')->selectRaw('s.refund_payment_id pid, SUM(s.total_refund) amt')->get() as $r) {
            $put($this->key('returns'), (float) $r->amt, 0);
            $put($this->moneyFor($r->pid), 0, (float) $r->amt);
        }
        foreach ($this->dueReceives($from, $to)->groupBy('r.payment_id')->selectRaw('r.payment_id pid, SUM(r.amount) amt')->get() as $r) {
            $put($this->moneyFor($r->pid), (float) $r->amt, 0);
            $put($this->key('ar'), 0, (float) $r->amt);
        }
        foreach ($this->purchases($from, $to)->groupBy('p.payment_id')->selectRaw('p.payment_id pid, SUM(p.grand_total) total, SUM(p.paid) paid')->get() as $r) {
            $put($this->key('purchases'), (float) $r->total, 0);
            $put($this->moneyFor($r->pid), 0, (float) $r->paid);
            $put($this->key('ap'), 0, (float) $r->total - (float) $r->paid);
        }
        foreach ($this->supplierPayments($from, $to)->groupBy('p.payment_id')->selectRaw('p.payment_id pid, SUM(p.amount) amt')->get() as $r) {
            $put($this->key('ap'), (float) $r->amt, 0);
            $put($this->moneyFor($r->pid), 0, (float) $r->amt);
        }
        foreach ($this->expenses($from, $to)->groupBy('e.category_id', 'e.payment_id')->selectRaw('e.category_id cat, e.payment_id pid, SUM(e.amount) amt')->get() as $r) {
            $put($this->expenseFor($r->cat), (float) $r->amt, 0);
            $put($this->moneyFor($r->pid), 0, (float) $r->amt);
        }
        $inv = $this->invoices($from, $to)->selectRaw('COALESCE(SUM(d.total),0) total, COALESCE(SUM(d.tax),0) tax')->first();
        $put($this->key('ar'), (float) $inv->total, 0);
        $put($this->key('sales'), 0, (float) $inv->total - (float) $inv->tax);
        $put($this->key('tax'), 0, (float) $inv->tax);
        foreach ($this->invoicePayments($from, $to)->groupBy('p.payment_method_id')->selectRaw('p.payment_method_id pid, SUM(p.amount) amt')->get() as $r) {
            $put($this->moneyFor($r->pid), (float) $r->amt, 0);
            $put($this->key('ar'), 0, (float) $r->amt);
        }
        $rooms = (float) Hotel::closed((int) $this->company->id, $this->outletIds, $from, $to)->sum('total');
        $put($this->key('ar'), $rooms, 0);
        $put($this->key('rooms'), 0, $rooms);
        foreach ($this->roomPayments($from, $to)->groupBy('p.payment_method_id')->selectRaw('p.payment_method_id pid, SUM(p.amount) amt')->get() as $r) {
            $put($this->moneyFor($r->pid), (float) $r->amt, 0);
            $put($this->key('ar'), 0, (float) $r->amt);
        }
        foreach ($this->openings($from, $to)->groupBy('o.kind')->selectRaw('o.kind, SUM(o.amount) amt')->get() as $r) {
            $customers = $r->kind === 'customer';
            $put($this->key($customers ? 'ar' : 'capital'), (float) $r->amt, 0);
            $put($this->key($customers ? 'capital' : 'ap'), 0, (float) $r->amt);
        }
        foreach ($this->manual($from, $to)->join('gk_acc_lines as l', 'l.entry_id', '=', 'm.id')->groupBy('l.account_id')
            ->selectRaw('l.account_id acc, SUM(l.debit) dr, SUM(l.credit) cr')->get() as $r) {
            $put((int) $r->acc, (float) $r->dr, (float) $r->cr);
        }

        return $t;
    }

    /**
     * Every transaction of a period with its debit and credit lines, oldest first.
     * Each: date, ref, source, description, party, manual_id (typed entries only), lines [[account, debit, credit]].
     */
    public function entries(string $from, string $to): array
    {
        $out = [];
        $cust = fn ($ids) => DB::table('tbl_customers')->whereIn('id', $ids)->pluck('name', 'id');

        $rows = $this->sales($from, $to)->orderBy('s.sale_date')->orderBy('s.id')
            ->get(['s.id', 's.sale_no', 's.sale_date', 's.total_payable', 's.vat', 's.customer_id']);
        $pays = [];
        foreach ($rows->pluck('id')->chunk(1000) as $ids) {
            foreach (DB::table('tbl_sale_payments')->whereIn('sale_id', $ids)->where('del_status', 'Live')
                ->groupBy('sale_id', 'payment_id')->selectRaw('sale_id, payment_id, SUM(amount) amt')->get() as $p) {
                $pays[$p->sale_id][] = $p;
            }
        }
        $names = $cust($rows->pluck('customer_id')->unique()->filter()->all());
        foreach ($rows as $s) {
            $lines = [];
            $paid = 0;
            foreach ($pays[$s->id] ?? [] as $p) {
                $lines[] = [$this->moneyFor($p->payment_id), (float) $p->amt, 0];
                $paid += (float) $p->amt;
            }
            $due = (float) $s->total_payable - $paid;
            if (abs($due) >= 0.005) $lines[] = $due > 0 ? [$this->key('ar'), $due, 0] : [$this->key('ar'), 0, -$due];
            $lines[] = [$this->key('sales'), 0, (float) $s->total_payable - (float) $s->vat];
            if ((float) $s->vat) $lines[] = [$this->key('tax'), 0, (float) $s->vat];
            $out[] = ['date' => $s->sale_date, 'ref' => $s->sale_no, 'source' => 'Sale', 'description' => 'POS sale', 'party' => $names[$s->customer_id] ?? '', 'manual_id' => null, 'lines' => $lines];
        }

        foreach ($this->refunds($from, $to)->get(['s.sale_no', 's.refund_date_time', 's.total_refund', 's.refund_payment_id']) as $r) {
            $out[] = ['date' => substr($r->refund_date_time, 0, 10), 'ref' => $r->sale_no, 'source' => 'Refund', 'description' => 'Refund of sale', 'party' => '', 'manual_id' => null,
                'lines' => [[$this->key('returns'), (float) $r->total_refund, 0], [$this->moneyFor($r->refund_payment_id), 0, (float) $r->total_refund]]];
        }
        $rec = $this->dueReceives($from, $to)->get(['r.reference_no', 'r.only_date', 'r.amount', 'r.payment_id', 'r.customer_id', 'r.note']);
        $names = $cust($rec->pluck('customer_id')->unique()->filter()->all());
        foreach ($rec as $r) {
            $out[] = ['date' => $r->only_date, 'ref' => $r->reference_no, 'source' => 'Customer payment', 'description' => $r->note ?: 'Customer paid what they owed', 'party' => $names[$r->customer_id] ?? '', 'manual_id' => null,
                'lines' => [[$this->moneyFor($r->payment_id), (float) $r->amount, 0], [$this->key('ar'), 0, (float) $r->amount]]];
        }
        $sup = fn ($ids) => DB::table('tbl_suppliers')->whereIn('id', $ids)->pluck('name', 'id');
        $pur = $this->purchases($from, $to)->get(['p.reference_no', 'p.date', 'p.grand_total', 'p.paid', 'p.payment_id', 'p.supplier_id', 'p.note']);
        $names = $sup($pur->pluck('supplier_id')->unique()->filter()->all());
        foreach ($pur as $p) {
            $lines = [[$this->key('purchases'), (float) $p->grand_total, 0]];
            if ((float) $p->paid) $lines[] = [$this->moneyFor($p->payment_id), 0, (float) $p->paid];
            if (abs((float) $p->grand_total - (float) $p->paid) >= 0.005) $lines[] = [$this->key('ap'), 0, (float) $p->grand_total - (float) $p->paid];
            $out[] = ['date' => $p->date, 'ref' => $p->reference_no, 'source' => 'Purchase', 'description' => $p->note ?: 'Stock purchase', 'party' => $names[$p->supplier_id] ?? '', 'manual_id' => null, 'lines' => $lines];
        }
        $sp = $this->supplierPayments($from, $to)->get(['p.id', 'p.date', 'p.amount', 'p.payment_id', 'p.supplier_id', 'p.note']);
        $names = $sup($sp->pluck('supplier_id')->unique()->filter()->all());
        foreach ($sp as $p) {
            $out[] = ['date' => $p->date, 'ref' => 'SP-'.$p->id, 'source' => 'Supplier payment', 'description' => $p->note ?: 'Paid a supplier', 'party' => $names[$p->supplier_id] ?? '', 'manual_id' => null,
                'lines' => [[$this->key('ap'), (float) $p->amount, 0], [$this->moneyFor($p->payment_id), 0, (float) $p->amount]]];
        }
        foreach ($this->expenses($from, $to)->get(['e.id', 'e.date', 'e.amount', 'e.payment_id', 'e.category_id', 'e.note']) as $e) {
            $out[] = ['date' => $e->date, 'ref' => 'EX-'.$e->id, 'source' => 'Expense', 'description' => $e->note ?: 'Expense', 'party' => '', 'manual_id' => null,
                'lines' => [[$this->expenseFor($e->category_id), (float) $e->amount, 0], [$this->moneyFor($e->payment_id), 0, (float) $e->amount]]];
        }
        foreach ($this->invoices($from, $to)->get(['d.number', 'd.doc_date', 'd.total', 'd.tax', 'd.customer_name']) as $d) {
            $lines = [[$this->key('ar'), (float) $d->total, 0], [$this->key('sales'), 0, (float) $d->total - (float) $d->tax]];
            if ((float) $d->tax) $lines[] = [$this->key('tax'), 0, (float) $d->tax];
            $out[] = ['date' => $d->doc_date, 'ref' => $d->number, 'source' => 'Invoice', 'description' => 'Invoice', 'party' => $d->customer_name, 'manual_id' => null, 'lines' => $lines];
        }
        foreach ($this->invoicePayments($from, $to)->get(['d.number', 'd.customer_name', 'p.pay_date', 'p.amount', 'p.payment_method_id', 'p.note']) as $p) {
            $out[] = ['date' => $p->pay_date, 'ref' => $p->number, 'source' => 'Invoice payment', 'description' => $p->note ?: 'Payment on invoice', 'party' => $p->customer_name, 'manual_id' => null,
                'lines' => [[$this->moneyFor($p->payment_method_id), (float) $p->amount, 0], [$this->key('ar'), 0, (float) $p->amount]]];
        }
        foreach (Hotel::closed((int) $this->company->id, $this->outletIds, $from, $to) as $b) {
            $out[] = ['date' => $b->closed_on, 'ref' => $b->ref, 'source' => 'Room stay', 'description' => $b->status === 'out' ? 'Guest checked out' : 'Money kept from a booking that ended', 'party' => $b->guest_name, 'manual_id' => null,
                'lines' => [[$this->key('ar'), $b->total, 0], [$this->key('rooms'), 0, $b->total]]];
        }
        foreach ($this->roomPayments($from, $to)->orderBy('p.id')->get(['b.ref', 'b.guest_name', 'p.pay_date', 'p.amount', 'p.payment_method_id', 'p.note']) as $p) {
            $v = abs((float) $p->amount);
            $in = (float) $p->amount >= 0;
            $out[] = ['date' => $p->pay_date, 'ref' => $p->ref, 'source' => $in ? 'Room payment' : 'Room refund', 'description' => $p->note ?: 'Payment for a room', 'party' => $p->guest_name, 'manual_id' => null,
                'lines' => [[$this->moneyFor($p->payment_method_id), $in ? $v : 0, $in ? 0 : $v], [$this->key('ar'), $in ? 0 : $v, $in ? $v : 0]]];
        }
        $open = $this->openings($from, $to)->orderBy('o.id')->get(['o.id', 'o.kind', 'o.person_id', 'o.amount', 'o.as_of']);
        $names = ['customer' => $cust($open->where('kind', 'customer')->pluck('person_id')->all()), 'supplier' => $sup($open->where('kind', 'supplier')->pluck('person_id')->all())];
        foreach ($open as $o) {
            $customers = $o->kind === 'customer';
            $out[] = ['date' => $o->as_of, 'ref' => 'OB-'.$o->id, 'source' => 'Opening balance', 'description' => $customers ? 'Owed by a customer before Gokatale' : 'Owed to a supplier before Gokatale',
                'party' => $names[$o->kind][$o->person_id] ?? '', 'manual_id' => null,
                'lines' => [[$this->key($customers ? 'ar' : 'capital'), (float) $o->amount, 0], [$this->key($customers ? 'capital' : 'ap'), 0, (float) $o->amount]]];
        }
        $man = $this->manual($from, $to)->orderBy('m.id')->get(['m.id', 'm.entry_date', 'm.kind', 'm.reference', 'm.party', 'm.description']);
        $lines = DB::table('gk_acc_lines')->whereIn('entry_id', $man->pluck('id'))->orderBy('id')->get()->groupBy('entry_id');
        foreach ($man as $m) {
            $out[] = ['date' => $m->entry_date, 'ref' => $m->reference ?: 'AC-'.$m->id, 'source' => self::KINDS[$m->kind] ?? 'Entry', 'description' => $m->description, 'party' => $m->party, 'manual_id' => (int) $m->id,
                'lines' => ($lines[$m->id] ?? collect())->map(fn ($l) => [(int) $l->account_id, (float) $l->debit, (float) $l->credit])->all()];
        }

        usort($out, fn ($a, $b) => [$a['date'], $a['manual_id'] ?? 0] <=> [$b['date'], $b['manual_id'] ?? 0]);

        return $out;
    }

    public const KINDS = ['in' => 'Money in', 'out' => 'Money out', 'transfer' => 'Transfer', 'sale' => 'Direct sale', 'bill' => 'Direct purchase', 'journal' => 'Journal entry'];

    /** Stores a typed entry. Lines must balance. @param list<array{0:int,1:float,2:float}> $lines */
    public function record(array $head, array $lines): int
    {
        $dr = round(array_sum(array_column($lines, 1)), 2);
        $cr = round(array_sum(array_column($lines, 2)), 2);
        if ($dr <= 0 || abs($dr - $cr) > 0.009) {
            throw new \InvalidArgumentException('Debits and credits must be equal and more than zero.');
        }
        $valid = DB::table('gk_acc_accounts')->where('company_id', $this->company->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        foreach ($lines as $l) {
            if (! in_array((int) $l[0], $valid, true)) throw new \InvalidArgumentException('Unknown account.');
        }

        return DB::transaction(function () use ($head, $lines) {
            $id = DB::table('gk_acc_entries')->insertGetId($head + ['company_id' => $this->company->id, 'created_at' => now(), 'del_status' => 'Live']);
            foreach ($lines as $l) {
                if (round($l[1], 2) == 0 && round($l[2], 2) == 0) continue;
                DB::table('gk_acc_lines')->insert(['entry_id' => $id, 'account_id' => (int) $l[0], 'debit' => round($l[1], 2), 'credit' => round($l[2], 2)]);
            }

            return $id;
        });
    }
}
