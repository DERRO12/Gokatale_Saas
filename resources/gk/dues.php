<?php

/**
 * What customers owe on invoices. Used by the Laravel pages and the older ones, so that every screen shows the same
 * balance: opening balance + credit sales + invoices - what the customer paid (tbl_customer_due_receives, invoice payments included).
 */
if (! function_exists('gk_invoiced_where')) {
    /** The invoices a customer has to pay, for "FROM gk_docs WHERE ...". */
    function gk_invoiced_where($outlet = null): string
    {
        return "kind='invoice' AND status<>'cancelled' AND del_status='Live' AND customer_id IS NOT NULL".($outlet ? ' AND outlet_id='.(int) $outlet : '');
    }
}

if (! function_exists('gk_opening_where')) {
    /**
     * What a customer owed ($kind 'customer') or the business owed a supplier ('supplier') before it started with Gokatale, for
     * "FROM gk_opening_balances WHERE ...". One row for a person and an outlet. It is the oldest debt, and never a sale or a purchase.
     */
    function gk_opening_where(string $kind, $outlet = null): string
    {
        return "kind='".($kind === 'supplier' ? 'supplier' : 'customer')."' AND amount>0".($outlet ? ' AND outlet_id='.(int) $outlet : '');
    }

    /** Values: company, outlet, kind, person, amount, day, user. The day stays the one it was first typed. */
    function gk_opening_save_sql(): string
    {
        return 'INSERT INTO gk_opening_balances (company_id, outlet_id, kind, person_id, amount, as_of, user_id, created_at, updated_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW())
            ON DUPLICATE KEY UPDATE amount=VALUES(amount), user_id=VALUES(user_id), updated_at=NOW()';
    }
}

if (! function_exists('gk_dues_share')) {
    /**
     * Shares payments out over debts: a payment made on a document clears that document, any other the oldest debt first.
     * Sets on each debt: left (still owed) and here (cleared by payments made on its own document).
     *
     * @param  array<object>  $debts  who, outlet_id, doc, day, amount
     * @param  array<object>  $payments  who, outlet_id, doc, booking, amount
     */
    function gk_dues_share(array $debts, array $payments): void
    {
        $lists = $pool = $rooms = [];
        foreach ($debts as $d) {
            $d->left = round((float) $d->amount, 2);
            $d->here = 0.0;
            $lists[$d->who.'-'.$d->outlet_id][] = $d;
        }
        foreach ($lists as &$list) {
            usort($list, function ($a, $b) { return strcmp(substr((string) $a->day, 0, 10), substr((string) $b->day, 0, 10)); });   // equal days keep their order
        }
        unset($list);
        $pay = function (array $list, float $money, bool $here = false): float {
            foreach ($list as $d) {
                $take = min($money, $d->left);
                if ($take <= 0) continue;
                $d->left = round($d->left - $take, 2);
                if ($here) $d->here += $take;
                $money -= $take;
            }

            return $money;
        };
        foreach ($payments as $p) {
            $k = $p->who.'-'.$p->outlet_id;
            if (! isset($lists[$k])) continue;
            $money = (float) $p->amount;
            if ($p->doc) $money = $pay(array_filter($lists[$k], function ($d) use ($p) { return $d->doc == $p->doc; }), $money, true);
            if (! $p->doc && ! empty($p->booking)) $rooms[$k] = ($rooms[$k] ?? 0) + $money;   // a hotel guest's bill: it was for their sales
            else $pool[$k] = ($pool[$k] ?? 0) + $money;
        }
        foreach ($lists as $k => $list) {
            $extra = $pay(array_filter($list, function ($d) { return ! $d->doc; }), (float) ($rooms[$k] ?? 0));
            $pay($list, (float) ($pool[$k] ?? 0) + $extra);
        }
    }
}
