<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Dues;
use App\Services\Stock;
use App\Support\Tenant;
use App\Support\Xlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Sales → Quotations and Invoices: documents for customers outside the till (catering, events,
 * wholesale orders). A quote turns into an invoice; invoices take payments. LPOs bring goods into stock.
 * Each document is followed from the first step to the money (steps, Dues); Accounts reads the same records (Books).
 */
class DocumentsController extends Controller
{
    public const KINDS = ['quotes' => 'quote', 'invoices' => 'invoice', 'lpos' => 'lpo'];

    public const LABEL = ['quote' => 'Quotation', 'invoice' => 'Invoice', 'lpo' => 'LPO'];

    public const PLURAL = ['quote' => 'quotes', 'invoice' => 'invoices', 'lpo' => 'lpos'];

    /** Rights the owner gives in Staff > Roles and rights: module 910 for LPOs, 920 for quotations and invoices. */
    public static function allowed(Tenant $t, string $kind, string $right): bool
    {
        return $t->can($right, $kind === 'lpo' ? 910 : 920);
    }

    private function guard(Tenant $t, string $kind, string $right = 'view'): void
    {
        abort_unless(self::allowed($t, $kind, $right), 403, 'Your role does not allow this. The owner can give you access to '
            .($kind === 'lpo' ? 'Purchase orders (LPO)' : 'Quotations and invoices').' in Staff, Roles and rights.');
    }

    private function doc(Tenant $t, int $id, string $right = 'view'): object
    {
        $d = DB::table('gk_docs')->where('company_id', $t->company->id)->where('id', $id)->where('del_status', 'Live')->first();
        abort_unless($d, 404);
        $this->guard($t, $d->kind, $right);

        return $d;
    }

    /** Invoice status from what was paid; quotes keep the status they were given. */
    public static function status(object $d): string
    {
        if ($d->kind !== 'invoice' || $d->status === 'cancelled') return $d->status;
        if ((float) $d->paid >= (float) $d->total - 0.005) return 'paid';

        return (float) $d->paid > 0 ? 'part paid' : (($d->due_date && $d->due_date < now()->toDateString()) ? 'overdue' : 'unpaid');
    }

    /** A status in the words the pages and Excel lists use. */
    public static function say(string $status, string $kind): string
    {
        return ['unpaid' => 'On credit', 'converted' => 'Invoice made', 'open' => $kind === 'lpo' ? 'Waiting for goods' : 'Waiting for answer'][$status] ?? ucfirst($status);
    }

    /**
     * Where a document stands, from the first step to the money, for the line on top of its page.
     *
     * @return list<array{0: string, 1: string, 2: string, 3?: int}> title, detail, state (done, part, wait, off), document to open
     */
    private function steps(Tenant $t, object $d, ?object $linked): array
    {
        $cur = $t->company->currency ?: 'UGX';
        $m = fn ($v) => $cur.' '.number_format((float) $v);
        $day = fn ($v) => \Carbon\Carbon::parse($v)->format('j M');
        $money = fn (object $x, float $all) => $x->owed <= 0.005 ? ['Paid', $m($all), 'done'] : ($x->paid > 0.005 ? ['Part paid', $m($x->owed).' still owed', 'part'] : ['On credit', $m($x->owed).' owed', 'part']);
        if ($d->kind === 'lpo') {
            if ($d->status === 'cancelled') return [['Ordered', $day($d->doc_date), 'done'], ['Cancelled', 'No goods expected', 'off']];
            $q = DB::table('gk_doc_items')->where('doc_id', $d->id)->selectRaw('SUM(qty) q, SUM(LEAST(received_qty, qty)) got')->first();

            return [['Ordered', $day($d->doc_date).' · '.$m($d->total), 'done'],
                $d->status === 'received' ? ['Received', 'Added to stock', 'done'] : ((float) $q->got > 0 ? ['Part received', (float) $q->got.' of '.(float) $q->q.' in stock', 'part'] : ['Receive goods', 'Not in stock yet', 'wait']),
                $d->got > 0 ? $money($d, $d->got) : ['Pay', 'After the goods arrive', 'wait']];
        }
        $quote = $d->kind === 'quote' ? $d : ($linked && $linked->kind === 'quote' ? $linked : null);
        $inv = $d->kind === 'invoice' ? $d : ($linked && $linked->kind === 'invoice' ? $linked : null);
        $s = $quote ? [['Quotation', $quote->number.' · '.$day($quote->doc_date), 'done', $quote->id]] : [];
        if (! $inv) {
            $s[] = $d->status === 'declined' ? ['Declined', 'The customer said no', 'off'] : ['Invoice', 'Not made yet', 'wait'];
            if ($d->status === 'declined') return $s;

            return array_merge($s, $t->isRetail() ? [['Stock', 'Goes out with the invoice', 'wait']] : [], [['Payment', $m($d->total), 'wait']]);
        }
        $s[] = ['Invoice', $inv->number.' · '.$day($inv->doc_date), 'done', $inv->id];
        if ($inv->status === 'cancelled') return array_merge($s, [['Cancelled', $inv->takes_stock ? 'Items are back in stock' : 'Nothing is owed', 'off']]);
        if ($inv->takes_stock) $s[] = ['Out of stock', 'Items taken out', 'done'];
        elseif ($t->isRetail()) $s[] = ['Stock', 'Not changed by this invoice', 'off'];
        $s[] = $money($inv, (float) $inv->total);

        return $s;
    }

    public function index(Request $r, Tenant $t, string $plural)
    {
        $kind = self::KINDS[$plural] ?? abort(404);
        $this->guard($t, $kind);
        $q = trim((string) $r->query('q'));
        $rows = DB::table('gk_docs')->where('company_id', $t->company->id)->where('kind', $kind)->where('del_status', 'Live')
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('number', 'like', "%$q%")->orWhere('customer_name', 'like', "%$q%")->orWhere('customer_phone', 'like', "%$q%")))
            ->orderByDesc('doc_date')->orderByDesc('id')->limit(500)->get();
        Dues::settle($rows);
        if ($r->query('export') === 'xlsx') {
            $x = [[self::LABEL[$kind], 'Date', ['quote' => 'Valid until', 'invoice' => 'Due', 'lpo' => 'Deliver by'][$kind], $kind === 'lpo' ? 'Supplier' : 'Customer', 'Phone', 'Subtotal', 'Discount', 'Tax', 'Total', 'Paid', 'Balance', 'Status']];
            foreach ($rows as $d) {
                $x[] = [$d->number, $d->doc_date, $d->due_date, $d->customer_name, $d->customer_phone, (float) $d->subtotal, (float) $d->discount, (float) $d->tax, (float) $d->total,
                    $d->paid, $d->owed, self::say(self::status($d), $kind)];
            }

            return Xlsx::download($plural.'-'.now()->toDateString().'.xlsx', [ucfirst($plural) => $x]);
        }
        $open = $kind === 'quote' ? null : $rows->sum('owed');

        return view('restaurant.documents.index', ['kind' => $kind, 'plural' => $plural, 'rows' => $rows, 'q' => $q, 'open' => $open, 'company' => $t->company, 'canAdd' => self::allowed($t, $kind, 'add')]);
    }

    public function create(Request $r, Tenant $t, string $plural)
    {
        $kind = self::KINDS[$plural] ?? abort(404);
        $this->guard($t, $kind, 'add');

        return $this->form($t, $kind, null, $kind === 'lpo' ? array_slice(array_filter(array_map('intval', explode(',', (string) $r->query('items')))), 0, 200) : []);
    }

    public function edit(Tenant $t, int $id)
    {
        $d = $this->doc($t, $id, 'update');
        abort_if($this->received($d), 403, 'Goods on this LPO were already received, so it cannot be changed.');
        abort_if($this->hasPayments($d), 403, 'This invoice has payments, so it cannot be changed. Cancel it and make a new one.');
        abort_if($d->status === 'converted', 403, 'This quotation is already an invoice.');

        return $this->form($t, $d->kind, $d);
    }

    /** Some or all goods of this LPO are in stock already. */
    private function received(object $d): bool
    {
        return $d->kind === 'lpo' && DB::table('gk_doc_items')->where('doc_id', $d->id)->where('received_qty', '>', 0)->exists();
    }

    /** @param  list<int>  $order  stock lines to put on a new LPO */
    private function form(Tenant $t, string $kind, ?object $d, array $order = [])
    {
        $c = $t->company->id;
        $left = ($outlet = $d->outlet_id ?? $t->outletId) ? (new Stock($c, (int) $outlet))->left() : collect();
        $byLine = $left->keyBy('ingredient_id');
        $menu = $kind === 'lpo'
            ? DB::table('tbl_ingredients as i')->leftJoin('tbl_food_menus as m', fn ($j) => $j->on('m.id', '=', 'i.food_id')->where('i.is_direct_food', 2))
                ->where('i.company_id', $c)->where('i.del_status', 'Live')->where(fn ($q) => $q->whereNull('m.id')->orWhere('m.del_status', 'Live'))
                ->orderBy('i.name')->get(['i.id', DB::raw('COALESCE(m.name, i.name) as name'), DB::raw('COALESCE(m.code, i.code) as code'), 'i.purchase_price as sale_price'])
            : DB::table('tbl_food_menus')->where('company_id', $c)->where('del_status', 'Live')->orderBy('name')->get(['id', 'name', 'code', 'sale_price']);
        $stock = $kind === 'lpo' ? $byLine : $left;
        $menu = $menu->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'code' => (string) $m->code, 'price' => (float) $m->sale_price,
            'left' => isset($stock[$m->id]) ? (float) $stock[$m->id]->stock_left : null, 'alert' => isset($stock[$m->id]) ? (float) $stock[$m->id]->alert : null]);

        return view('restaurant.documents.form', [
            'kind' => $kind, 'doc' => $d, 'company' => $t->company,
            'items' => $d ? DB::table('gk_doc_items')->where('doc_id', $d->id)->orderBy('id')->get()
                // Suggested amount: enough to reach twice the "warn below" level.
                : $menu->whereIn('id', $order)->map(fn ($m) => (object) ['food_menu_id' => $m['id'], 'name' => $m['name'], 'qty' => max(1, ceil(2 * $m['alert'] - $m['left'])), 'price' => $m['price']])->values(),
            'methods' => ! $d && $kind === 'invoice' && self::allowed($t, $kind, 'payment') ? $this->methods($t) : collect(),
            'menu' => $menu, 'mayDiscount' => $kind === 'lpo' || $t->can('pos_4', 73), 'retail' => $t->isRetail(),
            'customers' => DB::table($kind === 'lpo' ? 'tbl_suppliers' : 'tbl_customers')->where('company_id', $c)->where('del_status', 'Live')->orderBy('name')->limit(2000)->get(['id', 'name', 'phone', 'address', 'email']),
        ]);
    }

    public function store(Request $r, Tenant $t, ?string $plural = null, ?int $id = null): RedirectResponse
    {
        $old = $id ? $this->doc($t, $id, 'update') : null;
        $kind = $old ? $old->kind : (self::KINDS[$plural] ?? abort(404));
        $this->guard($t, $kind, $old ? 'update' : 'add');
        if ($old) {
            abort_if($this->received($old), 403, 'Goods on this LPO were already received, so it cannot be changed.');
            abort_if($this->hasPayments($old) || $old->status === 'converted', 403);
        }
        $d = $r->validate([
            'doc_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:120'],
            'customer_address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'takes_stock' => ['nullable', 'boolean'],
            'paid_now' => ['nullable', 'numeric', 'min:0'],
            'payment_method_id' => ['nullable', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $t->company->id)],
            'item' => ['required', 'array'],
            'item.*.name' => ['nullable', 'string', 'max:190'],
            'item.*.menu' => ['nullable', 'integer'],
            'item.*.qty' => ['nullable', 'numeric', 'min:0'],
            'item.*.price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $lines = [];
        foreach ($d['item'] as $it) {
            $name = trim((string) ($it['name'] ?? ''));
            $qty = (float) ($it['qty'] ?? 0);
            if ($name === '' || $qty <= 0) continue;
            $lines[] = ['food_menu_id' => ! empty($it['menu']) ? (int) $it['menu'] : null, 'name' => $name, 'qty' => $qty, 'price' => round((float) ($it['price'] ?? 0), 2), 'total' => round($qty * (float) ($it['price'] ?? 0), 2)];
        }
        if (! $lines) return back()->withInput()->withErrors(['item' => 'Add at least one item with a quantity.']);
        if ($kind !== 'lpo' && ! $t->can('pos_4', 73) && ($why = $this->discounted($t, $old, $lines, (float) ($d['discount'] ?? 0)))) {
            return back()->withInput()->withErrors(['discount' => $why]);
        }
        $sub = array_sum(array_column($lines, 'total'));
        $disc = min($sub, round((float) ($d['discount'] ?? 0), 2));
        $tax = round(($sub - $disc) * (float) ($d['tax_percent'] ?? 0) / 100, 2);
        $customerId = ! empty($d['customer_id']) && DB::table($kind === 'lpo' ? 'tbl_suppliers' : 'tbl_customers')->where('company_id', $t->company->id)->where('id', $d['customer_id'])->exists() ? (int) $d['customer_id'] : null;
        // Someone new is saved as a supplier or customer by this, so what is owed can stand against them.
        if ($kind !== 'quote') $customerId ??= Dues::person($t, $kind, $d['customer_name'], (string) ($d['customer_phone'] ?? ''), (string) ($d['customer_email'] ?? ''), (string) ($d['customer_address'] ?? ''));
        $paidNow = $kind === 'invoice' && ! $old && self::allowed($t, $kind, 'payment') ? round((float) ($d['paid_now'] ?? 0), 2) : 0.0;
        if ($paidNow > $sub - $disc + $tax + 0.005) return back()->withInput()->withErrors(['paid_now' => 'You typed more money than the invoice is for ('.number_format($sub - $disc + $tax).').']);
        if ($paidNow > 0 && empty($d['payment_method_id'])) return back()->withInput()->withErrors(['payment_method_id' => 'Choose how the customer paid.']);
        $values = [
            'doc_date' => $d['doc_date'], 'due_date' => $d['due_date'] ?? null, 'customer_id' => $kind === 'lpo' ? null : $customerId, 'supplier_id' => $kind === 'lpo' ? $customerId : null,
            'customer_name' => $d['customer_name'], 'customer_phone' => (string) ($d['customer_phone'] ?? ''), 'customer_email' => (string) ($d['customer_email'] ?? ''), 'customer_address' => (string) ($d['customer_address'] ?? ''), 'notes' => $d['notes'] ?? null,
            'subtotal' => $sub, 'discount' => $disc, 'tax_percent' => (float) ($d['tax_percent'] ?? 0), 'tax' => $tax, 'total' => $sub - $disc + $tax, 'updated_at' => now(),
        ];
        if ($kind === 'invoice') $values['takes_stock'] = (int) ! empty($d['takes_stock']);
        $docId = DB::transaction(function () use ($old, $values, $lines, $kind, $t, $paidNow, $d) {
            if ($old) {
                DB::table('gk_docs')->where('id', $old->id)->update($values);
                DB::table('gk_doc_items')->where('doc_id', $old->id)->delete();
                $id = $old->id;
            } else {
                $id = DB::table('gk_docs')->insertGetId($values + ['company_id' => $t->company->id, 'outlet_id' => $this->outlet($t), 'kind' => $kind,
                    'number' => $this->nextNumber($t->company->id, $kind), 'status' => $kind === 'invoice' ? 'unpaid' : 'open', 'user_id' => $t->user->id, 'created_at' => now()]);
            }
            foreach ($lines as $l) DB::table('gk_doc_items')->insert($l + ['doc_id' => $id]);
            $this->moveStock($t, $id);
            if ($paidNow > 0) Dues::pay($t, DB::table('gk_docs')->find($id), $paidNow, $d['doc_date'], (int) $d['payment_method_id']);

            return $id;
        });

        return redirect()->route('docs.show', $docId)->with('ok', self::LABEL[$kind].' saved.');
    }

    /** For staff without the right to give discounts: what on this document is a discount, or null. What is on it already may stay. */
    private function discounted(Tenant $t, ?object $old, array $lines, float $discount): ?string
    {
        if ($discount > (float) ($old->discount ?? 0) + 0.005) {
            return 'Your role does not allow discounts. Ask the owner.';
        }
        $ids = array_filter(array_column($lines, 'food_menu_id'));
        $price = DB::table('tbl_food_menus')->where('company_id', $t->company->id)->whereIn('id', $ids)->pluck('sale_price', 'id');
        $had = $old ? DB::table('gk_doc_items')->where('doc_id', $old->id)->whereNotNull('food_menu_id')->pluck('price', 'food_menu_id') : collect();
        foreach ($lines as $l) {
            $least = min((float) ($price[$l['food_menu_id']] ?? 0), (float) ($had[$l['food_menu_id']] ?? INF));
            if ($l['price'] < $least - 0.005) {
                return $l['name'].' sells at '.number_format($least).'. Your role does not allow a lower price.';
            }
        }

        return null;
    }

    private function outlet(Tenant $t): int
    {
        return (int) ($t->outletId ?: DB::table('tbl_outlets')->where('company_id', $t->company->id)->where('del_status', 'Live')->min('id'));
    }

    private function methods(Tenant $t): \Illuminate\Support\Collection
    {
        return DB::table('tbl_payment_methods')->where('company_id', $t->company->id)->where('del_status', 'Live')->orderBy('order_by')->orderBy('id')->get(['id', 'name']);
    }

    /** Makes the stock match an invoice: its items are taken out once, and put back when it is cancelled or deleted. */
    private function moveStock(Tenant $t, int $id): void
    {
        $d = DB::table('gk_docs')->where('id', $id)->first();
        if ($d->kind !== 'invoice' || ! ($outlet = (int) ($d->outlet_id ?: $t->outletId))) return;
        $stock = new Stock($t->company->id, $outlet);
        $stock->undoInvoice($id);
        if (! $d->takes_stock || $d->status === 'cancelled' || $d->del_status !== 'Live') return;
        $qty = DB::table('gk_doc_items')->where('doc_id', $id)->whereNotNull('food_menu_id')->groupBy('food_menu_id')->selectRaw('food_menu_id, SUM(qty) q')->pluck('q', 'food_menu_id')->map(fn ($q) => (float) $q)->all();
        if ((int) $t->company->gk_sell_zero !== 1 && ($short = $stock->short($qty))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['item' => 'Not enough in stock. '.implode(', ', $short).'. The owner has turned off selling below zero.']);
        }
        $stock->takeForInvoice($id, $d->number, $d->doc_date, $qty, $t->user->id);
    }

    /** Goods of an LPO arrived, all or part of them: they go into stock as one purchase. */
    public function receive(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $this->doc($t, $id, 'receive');
        $v = $r->validate([
            'got' => ['required', 'array'], 'got.*.qty' => ['nullable', 'numeric', 'min:0'], 'got.*.price' => ['nullable', 'numeric', 'min:0'],
            'paid' => ['nullable', 'numeric', 'min:0'], 'supplier_invoice' => ['nullable', 'string', 'max:60'],
            'payment_method_id' => ['required', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $t->company->id)],
        ]);
        $msg = DB::transaction(function () use ($t, $id, $v) {
            $d = DB::table('gk_docs')->where('id', $id)->lockForUpdate()->first();   // two people pressing Receive count once
            abort_unless($d->kind === 'lpo' && in_array($d->status, ['open', 'part received'], true), 403, 'This LPO is '.$d->status.'.');
            $outlet = (int) ($d->outlet_id ?: $t->outletId);
            $known = DB::table('tbl_ingredients')->where('company_id', $t->company->id)->where('del_status', 'Live')->pluck('id')->flip();
            $lines = [];
            $other = 0.0;
            $loose = [];
            foreach (DB::table('gk_doc_items')->where('doc_id', $id)->get() as $it) {
                $qty = round((float) ($v['got'][$it->id]['qty'] ?? 0), 3);
                $price = round((float) ($v['got'][$it->id]['price'] ?? $it->price), 2);
                if ($qty <= 0) continue;
                if ($it->food_menu_id && isset($known[$it->food_menu_id])) $lines[] = ['ingredient_id' => (int) $it->food_menu_id, 'qty' => $qty, 'price' => $price];
                else { $other += $qty * $price; $loose[] = $it->name; }
                DB::table('gk_doc_items')->where('id', $it->id)->update(['received_qty' => DB::raw('received_qty + '.$qty)]);
            }
            if (! $lines && ! $loose) throw \Illuminate\Validation\ValidationException::withMessages(['got' => 'Type how many of at least one item you received.']);
            $total = $other + array_sum(array_map(fn ($l) => $l['qty'] * $l['price'], $lines));
            // The LPO's own discount and tax are part of what the supplier is owed.
            if ((float) $d->subtotal > 0 && ($extra = round($total * ((float) $d->total / (float) $d->subtotal - 1), 2))) { $other += $extra; $total += $extra; }
            if ((float) ($v['paid'] ?? 0) > $total + 0.005) throw \Illuminate\Validation\ValidationException::withMessages(['paid' => 'You typed more money than these goods cost ('.number_format($total).').']);
            $supplier = (int) ($d->supplier_id ?: Dues::person($t, 'lpo', $d->customer_name, (string) $d->customer_phone, (string) $d->customer_email, (string) $d->customer_address));
            (new Stock($t->company->id, $outlet))->receive($d, $supplier, $lines, $other, (float) ($v['paid'] ?? 0), (int) $v['payment_method_id'], $t->user->id, trim((string) ($v['supplier_invoice'] ?? '')) ?: null);
            $open = DB::table('gk_doc_items')->where('doc_id', $id)->whereRaw('received_qty < qty - 0.0005')->exists();
            DB::table('gk_docs')->where('id', $id)->update(['status' => $open ? 'part received' : 'received', 'supplier_id' => $supplier, 'updated_at' => now()]);

            $owe = $total - (float) ($v['paid'] ?? 0);

            return count($lines).' item(s) added to stock.'.($owe > 0.005 ? ' '.number_format($owe).' was added to what you owe '.$d->customer_name.'.' : ' Fully paid.').($loose ? ' Not counted in stock, because they are not in your items: '.implode(', ', $loose).'.' : '').($open ? ' The rest can be received later.' : '');
        });

        return back()->with('ok', $msg);
    }

    public function update(Request $r, Tenant $t, int $id): RedirectResponse
    {
        return $this->store($r, $t, null, $id);
    }

    private function nextNumber(int $company, string $kind): string
    {
        $prefix = ['quote' => 'Q-', 'invoice' => 'INV-', 'lpo' => 'LPO-'][$kind];
        $last = DB::table('gk_docs')->where('company_id', $company)->where('kind', $kind)->lockForUpdate()->orderByDesc('id')->value('number');
        $n = $last && preg_match('/(\d+)$/', $last, $m) ? (int) $m[1] + 1 : 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    public function show(Request $r, Tenant $t, int $id)
    {
        $d = $this->doc($t, $id);
        $outlet = DB::table('tbl_outlets')->where('id', $d->outlet_id ?: $t->outletId)->first();
        $linked = DB::table('gk_docs')->where('company_id', $t->company->id)->where('del_status', 'Live')
            ->where(fn ($q) => $q->where('from_doc_id', $d->id)->orWhere('id', $d->from_doc_id ?: 0))->orderByDesc('id')->first();
        Dues::settle(array_filter([$d, $linked]));
        $lpo = $d->kind === 'lpo';
        $whose = $lpo ? $d->supplier_id : $d->customer_id;

        return view($r->query('print') ? 'restaurant.documents.print' : 'restaurant.documents.show', [
            'doc' => $d, 'company' => $t->company, 'outlet' => $outlet, 'status' => self::status($d),
            'items' => DB::table('gk_doc_items')->where('doc_id', $d->id)->orderBy('id')->get(),
            'steps' => $this->steps($t, $d, $linked), 'linked' => $linked,
            'payments' => DB::table($lpo ? 'tbl_supplier_payments as p' : 'tbl_customer_due_receives as p')->leftJoin('tbl_payment_methods as m', 'm.id', '=', 'p.payment_id')
                ->where('p.gk_doc_id', $d->id)->where('p.del_status', 'Live')->orderBy('p.id')->get(['p.id', ($lpo ? 'p.date' : 'p.only_date').' as pay_date', 'p.amount', 'p.note', 'm.name as method']),
            'methods' => $this->methods($t), 'mayPay' => $this->mayPay($t, $d->kind),
            'theirBalance' => ! $whose ? null : ($lpo ? Dues::supplier((int) $whose, (int) $d->outlet_id) : \App\Services\Paperwork::balance((int) $whose, (int) $d->outlet_id)),
            'may' => fn (string $right) => self::allowed($t, $d->kind, $right),
            'purchases' => $d->kind === 'lpo' ? DB::table('tbl_purchase')->where('gk_doc_id', $d->id)->where('del_status', 'Live')->orderBy('id')->get() : collect(),
            'received' => $this->received($d),
            'logo' => $t->company->invoice_logo ? url('images/'.$t->company->invoice_logo) : null,
            'pdfLink' => \App\Services\Paperwork::link('doc', $d->id),
            'emailTo' => $d->customer_email ?: (string) DB::table($d->kind === 'lpo' ? 'tbl_suppliers' : 'tbl_customers')->where('id', $d->kind === 'lpo' ? ($d->supplier_id ?: 0) : ($d->customer_id ?: 0))->value('email'),
        ]);
    }

    /** The document as a PDF file. */
    public function pdf(Request $r, Tenant $t, int $id)
    {
        [$bytes, $name] = \App\Services\Paperwork::docPdf($this->doc($t, $id));

        return \App\Support\Pdf::response($bytes, $name, (bool) $r->query('download'));
    }

    /** Emails the PDF to the customer or supplier. */
    public function email(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $d = $this->doc($t, $id);
        $v = $r->validate(['to' => ['required', 'email', 'max:120'], 'message' => ['nullable', 'string', 'max:2000']]);
        [$bytes, $name] = \App\Services\Paperwork::docPdf($d);
        $label = $d->kind === 'lpo' ? 'Purchase order (LPO)' : self::LABEL[$d->kind];
        $err = \App\Services\Paperwork::email($t->company, $v['to'], $label.' '.$d->number.' from '.$t->company->business_name,
            trim((string) ($v['message'] ?? '')) ?: 'Hello '.$d->customer_name.",\n\nPlease find attached ".strtolower($label).' '.$d->number.'.', $bytes, $name);
        if ($err !== null) return back()->withErrors(['to' => 'The email was not sent: '.$err]);
        DB::table('gk_docs')->where('id', $d->id)->update(['sent_at' => now()] + ($d->customer_email ? [] : ['customer_email' => $v['to']]));

        return back()->with('ok', $label.' '.$d->number.' was emailed to '.$v['to'].' as a PDF.');
    }

    public function convert(Tenant $t, int $id): RedirectResponse
    {
        $q = $this->doc($t, $id, 'add');
        abort_unless($q->kind === 'quote' && $q->status !== 'converted', 403);
        $newId = DB::transaction(function () use ($q, $t) {
            $row = (array) $q;
            unset($row['id']);
            $new = DB::table('gk_docs')->insertGetId(array_merge($row, ['kind' => 'invoice', 'number' => $this->nextNumber($t->company->id, 'invoice'), 'doc_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(), 'status' => 'unpaid', 'paid' => 0, 'sent_at' => null, 'outlet_id' => $q->outlet_id ?: $this->outlet($t),
                'customer_id' => $q->customer_id ?: Dues::person($t, 'invoice', $q->customer_name, (string) $q->customer_phone, (string) $q->customer_email, (string) $q->customer_address), 'from_doc_id' => $q->id, 'takes_stock' => (int) $t->isRetail(), 'user_id' => $t->user->id, 'created_at' => now(), 'updated_at' => now()]));
            foreach (DB::table('gk_doc_items')->where('doc_id', $q->id)->get() as $it) {
                $it = (array) $it;
                unset($it['id']);
                DB::table('gk_doc_items')->insert(['doc_id' => $new] + $it);
            }
            DB::table('gk_docs')->where('id', $q->id)->update(['status' => 'converted', 'updated_at' => now()]);
            $this->moveStock($t, $new);

            return $new;
        });

        return redirect()->route('docs.show', $newId)->with('ok', 'Invoice made from quotation '.$q->number.'.');
    }

    public function setStatus(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $d = $this->doc($t, $id, 'update');
        $allowed = ['quote' => ['open', 'accepted', 'declined'], 'invoice' => ['cancelled', 'unpaid'], 'lpo' => ['open', 'cancelled']][$d->kind];
        $s = $r->validate(['status' => ['required', Rule::in($allowed)]])['status'];
        abort_if($s === 'cancelled' && $this->hasPayments($d), 403, 'Remove the payments before cancelling this invoice.');
        abort_if($d->status === 'converted', 403);
        if ($d->kind === 'lpo' && $this->received($d)) {
            abort_if(DB::table('tbl_purchase')->where('gk_doc_id', $d->id)->where('del_status', 'Live')->exists(), 403, 'Goods on this LPO are in stock. Delete the purchase under Stock received first.');
            DB::table('gk_doc_items')->where('doc_id', $d->id)->update(['received_qty' => 0]);
        }
        DB::transaction(function () use ($t, $d, $s) {
            DB::table('gk_docs')->where('id', $d->id)->update(['status' => $s, 'updated_at' => now()]);
            $this->moveStock($t, $d->id);
        });

        return back()->with('ok', self::LABEL[$d->kind].' marked '.$s.'.');
    }

    public function pay(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $d = $this->doc($t, $id);
        abort_unless($d->kind !== 'quote' && $d->status !== 'cancelled' && $this->mayPay($t, $d->kind), 403, 'Your role does not allow payments. Ask the owner.');
        $p = $r->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'pay_date' => ['required', 'date'],
            'payment_method_id' => ['required', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $t->company->id)],
            'note' => ['nullable', 'string', 'max:190'],
        ]);
        $over = DB::transaction(function () use ($id, $p, $t) {
            $d = DB::table('gk_docs')->where('id', $id)->lockForUpdate()->first();   // two people paying at once count once
            $d->supplier_id ??= DB::table('tbl_purchase')->where('gk_doc_id', $id)->where('del_status', 'Live')->value('supplier_id');
            Dues::settle([$d]);
            if ($p['amount'] > $d->owed + 0.005) return $d->owed;
            Dues::pay($t, $d, (float) $p['amount'], $p['pay_date'], (int) $p['payment_method_id'], (string) ($p['note'] ?? ''));

            return null;
        });
        if ($over !== null) return back()->withErrors(['amount' => 'That is more than the balance of '.number_format($over).'.']);

        return back()->with('ok', 'Payment recorded.');
    }

    public function unpay(Tenant $t, int $id, int $payment): RedirectResponse
    {
        abort_unless($t->user->isAdmin(), 403, 'Only the owner can remove payments.');
        $d = $this->doc($t, $id);
        DB::table($d->kind === 'lpo' ? 'tbl_supplier_payments' : 'tbl_customer_due_receives')->where('gk_doc_id', $d->id)->where('id', $payment)->update(['del_status' => 'Deleted']);

        return back()->with('ok', 'Payment removed.');
    }

    private function mayPay(Tenant $t, string $kind): bool
    {
        return $kind === 'lpo' ? self::allowed($t, 'lpo', 'receive') || $t->can('add', 147) : self::allowed($t, 'invoice', 'payment');
    }

    /** Payments made on this very document: it can no longer be changed or removed. */
    private function hasPayments(object $d): bool
    {
        return $d->kind === 'invoice' && DB::table('tbl_customer_due_receives')->where('gk_doc_id', $d->id)->where('del_status', 'Live')->exists();
    }

    public function destroy(Tenant $t, int $id): RedirectResponse
    {
        $d = $this->doc($t, $id, 'delete');
        abort_if($this->received($d), 403, 'Goods on this LPO are in stock, so it stays as the record of them.');
        // Everything the invoice did is undone with it: its payments, the customer's debt, the sales figures and the stock.
        abort_if($this->hasPayments($d) && ! $t->user->isAdmin(), 403, 'This invoice has payments, so only the owner can delete it.');
        DB::transaction(function () use ($t, $d) {
            DB::table('gk_docs')->where('id', $d->id)->update(['del_status' => 'Deleted', 'updated_at' => now()]);
            if ($d->kind === 'invoice') {
                DB::table('tbl_customer_due_receives')->where('gk_doc_id', $d->id)->where('del_status', 'Live')->update(['del_status' => 'Deleted']);
                if ($d->from_doc_id) DB::table('gk_docs')->where('id', $d->from_doc_id)->where('company_id', $t->company->id)->where('kind', 'quote')->where('status', 'converted')->update(['status' => 'accepted', 'updated_at' => now()]);
            }
            $this->moveStock($t, $d->id);
        });

        return redirect()->route('docs.index', self::PLURAL[$d->kind])->with('ok', self::LABEL[$d->kind].' '.$d->number.' deleted.'.($d->kind === 'invoice' ? ' Its payments, balance and stock were put back.' : ''));
    }
}
