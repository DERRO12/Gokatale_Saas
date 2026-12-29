<?php

namespace App\Services;

use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What Gokatale AI knows about people, papers and goods: what a customer owes, what we owe a supplier, the goods on an
 * invoice, LPO, quotation, sale or delivery, and what is left in stock. Read only, always this business's own outlets, and
 * each part needs the same right as its page. answer() works without any outside AI, so these names never leave Gokatale.
 */
class AssistantRecords
{
    /** Words of a question that are never part of a name. */
    private const NOISE = ['a', 'an', 'the', 'i', 'me', 'my', 'we', 'our', 'us', 'you', 'your', 'he', 'she', 'they', 'is', 'are', 'was', 'were', 'do', 'does', 'did', 'has', 'have', 'had', 'of', 'to', 'in', 'on', 'at', 'for', 'from', 'by', 'with', 'and', 'or', 'it',
        'this', 'that', 'there', 'please', 'pls', 'show', 'tell', 'give', 'get', 'check', 'find', 'see', 'know', 'about', 'what', 'whats', 'which', 'who', 'whose', 'how', 'much', 'many', 'any', 'all', 'still', 'now', 'today', 'left', 'remaining', 'remain', 'available',
        'stock', 'balance', 'balances', 'owe', 'owes', 'owed', 'owing', 'debt', 'debts', 'due', 'credit', 'account', 'statement', 'details', 'detail', 'customer', 'customers', 'client', 'clients', 'supplier', 'suppliers', 'vendor', 'money', 'amount', 'paid', 'pay', 'payment',
        'payments', 'unpaid', 'bought', 'buy', 'buys', 'sell', 'sold', 'supply', 'supplied', 'price', 'cost', 'costs', 'invoice', 'invoices', 'item', 'items', 'product', 'products', 'goods', 'number', 'no', 'last', 'most', 'usually', 'pieces', 'pcs', 'units', 'can', 'could', 'if', 'be', 'yet', 'out'];

    public function __construct(private Tenant $t, private array $outlets) {}

    /* ------------------------------------------------------------------ rights */

    public function may(string $what): bool
    {
        $any = fn (array $rights) => (bool) array_filter($rights, fn ($r) => $this->t->can($r[0], $r[1]));

        return match ($what) {
            'customers' => $any([['view', 185], ['view', 187], ['view', 151], ['add', 151]]),
            'suppliers' => $any([['view', 183], ['view', 181], ['view', 147], ['add', 147]]),
            'invoice', 'quote' => $this->t->can('view', 920),
            'lpo' => $this->t->can('view', 910),
            'sale' => $this->t->can('view', 123),
            'purchase' => $this->t->can('view', 106),
            'stock' => $any([['view', 129], ['view', 171], ['pos_1', 73]]),
            default => false,
        };
    }

    private const PLACE = ['customers' => 'customer balances', 'suppliers' => 'supplier balances', 'invoice' => 'invoices', 'quote' => 'quotations', 'lpo' => 'LPOs', 'sale' => 'sales', 'purchase' => 'goods received', 'stock' => 'stock'];

    private function need(string $what): void
    {
        if (! $this->may($what)) throw new \InvalidArgumentException('Your role cannot see '.self::PLACE[$what].'. The owner can allow it in Staff, Roles and rights.');
    }

    /* ------------------------------------------------------------------ customers */

    /** @return Collection<int, float> customer id => what they owe (below 0: they paid ahead) */
    private function owing(): Collection
    {
        require_once resource_path('gk/dues.php');
        $in = implode(',', array_map('intval', $this->outlets));

        return collect(DB::select("SELECT who, ROUND(SUM(amount),2) owed FROM (
            SELECT customer_id who, SUM(due_amount) amount FROM tbl_sales WHERE outlet_id IN ($in) AND del_status='Live' AND order_status=3 GROUP BY customer_id
            UNION ALL SELECT customer_id, SUM(total) FROM gk_docs WHERE outlet_id IN ($in) AND ".gk_invoiced_where()." GROUP BY customer_id
            UNION ALL SELECT customer_id, -SUM(amount) FROM tbl_customer_due_receives WHERE outlet_id IN ($in) AND del_status='Live' GROUP BY customer_id) x WHERE who > 0 GROUP BY who"))
            ->pluck('owed', 'who')->map(fn ($v) => (float) $v);
    }

    public function customersOwing(): array
    {
        $this->need('customers');

        return $this->ranked($this->owing(), 'tbl_customers');
    }

    public function suppliersOwed(): array
    {
        $this->need('suppliers');

        return $this->ranked($this->owedToSuppliers(), 'tbl_suppliers');
    }

    private function ranked(Collection $owed, string $table): array
    {
        $owed = $owed->filter(fn ($v) => $v > 0.5)->sortDesc();
        $people = DB::table($table)->where('company_id', $this->t->company->id)->whereIn('id', $owed->keys())->get(['id', 'name', 'phone'])->keyBy('id');
        $owed = $owed->filter(fn ($v, $id) => isset($people[$id]));

        return ['total' => round($owed->sum()), 'count' => $owed->count(), 'people' => $owed->take(15)->map(fn ($v, $id) => ['name' => $people[$id]->name, 'phone' => $people[$id]->phone, 'owes' => round($v)])->values()->all()];
    }

    public function customer(int $id): array
    {
        $this->need('customers');
        $c = DB::table('tbl_customers')->where('company_id', $this->t->company->id)->where('id', $id)->first();
        $sales = DB::table('tbl_sales')->where('customer_id', $id)->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live')->where('order_status', 3);
        $debts = (clone $sales)->where('due_amount', '>', 0)->orderBy('id')->get([DB::raw('NULL as doc'), 'customer_id as who', 'outlet_id', 'sale_date as day', 'due_amount as amount', 'sale_no as number'])
            ->concat(DB::table('gk_docs')->where('customer_id', $id)->whereIn('outlet_id', $this->outlets)->where('kind', 'invoice')->where('status', '!=', 'cancelled')->where('del_status', 'Live')
                ->orderBy('id')->get(['id as doc', 'customer_id as who', 'outlet_id', 'doc_date as day', 'total as amount', 'number']));
        $paid = DB::table('tbl_customer_due_receives')->where('customer_id', $id)->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live')->orderByDesc('only_date')->orderByDesc('id')
            ->get(['gk_doc_id as doc', 'gk_booking_id as booking', 'customer_id as who', 'outlet_id', 'amount', 'only_date as day']);
        $n = (clone $sales)->selectRaw('COUNT(*) n, COALESCE(SUM(total_payable),0) t, MAX(sale_date) d')->first();
        $i = DB::table('gk_docs')->where('customer_id', $id)->whereIn('outlet_id', $this->outlets)->where('kind', 'invoice')->where('status', '!=', 'cancelled')->where('del_status', 'Live');
        $in = (clone $i)->selectRaw('COUNT(*) n, COALESCE(SUM(total),0) t, MAX(doc_date) d')->first();
        $goods = DB::table('tbl_sales_details')->whereIn('sales_id', (clone $sales)->select('id'))->where('del_status', 'Live')->selectRaw('TRIM(menu_name) item, SUM(qty) qty')->groupBy('item')->get()
            ->concat(DB::table('gk_doc_items')->whereIn('doc_id', (clone $i)->select('id'))->selectRaw('TRIM(name) item, SUM(qty) qty')->groupBy('item')->get());

        return ['name' => $c->name, 'phone' => $c->phone] + $this->settled($debts, $paid) + [
            'times_bought' => $n->n + $in->n, 'bought_total' => round($n->t + $in->t), 'last_bought' => max((string) $n->d, (string) $in->d) ?: null, 'buys_most' => $this->most($goods)];
    }

    /* ------------------------------------------------------------------ suppliers */

    private function owedToSuppliers(): Collection
    {
        $in = implode(',', array_map('intval', $this->outlets));

        return collect(DB::select("SELECT who, ROUND(SUM(amount),2) owed FROM (
            SELECT supplier_id who, SUM(due) amount FROM tbl_purchase WHERE outlet_id IN ($in) AND del_status='Live' GROUP BY supplier_id
            UNION ALL SELECT supplier_id, -SUM(amount) FROM tbl_supplier_payments WHERE outlet_id IN ($in) AND del_status='Live' GROUP BY supplier_id) x WHERE who > 0 GROUP BY who"))
            ->pluck('owed', 'who')->map(fn ($v) => (float) $v);
    }

    public function supplier(int $id): array
    {
        $this->need('suppliers');
        $s = DB::table('tbl_suppliers')->where('company_id', $this->t->company->id)->where('id', $id)->first();
        $in = DB::table('tbl_purchase')->where('supplier_id', $id)->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live');
        $debts = (clone $in)->where('due', '>', 0)->orderBy('id')->get(['gk_doc_id as doc', 'supplier_id as who', 'outlet_id', 'date as day', 'due as amount', 'reference_no as number', 'gk_supplier_invoice as theirs']);
        $paid = DB::table('tbl_supplier_payments')->where('supplier_id', $id)->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live')->orderByDesc('date')->orderByDesc('id')
            ->get(['gk_doc_id as doc', DB::raw('NULL as booking'), 'supplier_id as who', 'outlet_id', 'amount', 'date as day']);
        $goods = DB::table('tbl_purchase_ingredients as p')->join('tbl_ingredients as i', 'i.id', '=', 'p.ingredient_id')->whereIn('p.purchase_id', (clone $in)->select('id'))->where('p.del_status', 'Live')
            ->selectRaw('i.name item, SUM(p.quantity_amount) qty')->groupBy('i.name')->get();
        $all = (clone $in)->selectRaw('COUNT(*) n, COALESCE(SUM(grand_total),0) t, MAX(date) d')->first();
        $lpos = ! $this->may('lpo') ? [] : DB::table('gk_docs')->where('supplier_id', $id)->whereIn('outlet_id', $this->outlets)->where('kind', 'lpo')->whereIn('status', ['open', 'part received'])->where('del_status', 'Live')->pluck('number')->all();

        return ['name' => $s->name, 'phone' => $s->phone] + $this->settled($debts, $paid) + [
            'times_supplied' => (int) $all->n, 'supplied_total' => round($all->t), 'last_supplied' => $all->d, 'supplies_most' => $this->most($goods), 'lpos_waiting_for_goods' => $lpos];
    }

    /** Balance, what is still unpaid (oldest first) and the last payments. */
    private function settled(Collection $debts, Collection $payments): array
    {
        require_once resource_path('gk/dues.php');
        gk_dues_share($debts->all(), $payments->all());

        return ['balance' => round($debts->sum('amount') - $payments->sum('amount')),
            'unpaid' => $debts->filter(fn ($d) => $d->left > 0.5)->sortBy('day')->take(10)->map(fn ($d) => ['number' => ($d->theirs ?? null) ? $d->number.' (their invoice '.$d->theirs.')' : $d->number, 'date' => substr((string) $d->day, 0, 10), 'owed' => round($d->left)])->values()->all(),
            'last_payments' => $payments->take(3)->map(fn ($p) => ['date' => substr((string) $p->day, 0, 10), 'amount' => round((float) $p->amount)])->values()->all()];
    }

    private function most(Collection $goods): array
    {
        return $goods->groupBy(fn ($g) => mb_strtolower($g->item))->map(fn ($l) => ['item' => $l[0]->item, 'qty' => round((float) $l->sum('qty'), 2)])->sortByDesc('qty')->take(5)->values()->all();
    }

    /* ------------------------------------------------------------------ papers */

    /**
     * Every paper with this number: our invoice, LPO, quotation or sale, goods received, or the supplier's own invoice number.
     *
     * @return list<array>
     */
    public function documents(string $number, ?string $kind = null): array
    {
        $number = trim($number, " \t#.,:;?!");
        if ($number === '') return [];
        $n = preg_match('/^(?:(?:inv|lpo|q|quo)[\s-]*)?0*(\d{1,9})$/i', $number, $m) ? (int) $m[1] : null;
        if (preg_match('/^(inv|lpo|q|quo)[\s-]*\d/i', $number, $m)) $kind ??= ['inv' => 'invoice', 'lpo' => 'lpo', 'q' => 'quote', 'quo' => 'quote'][strtolower($m[1])];
        $out = [];
        $hidden = null;
        if (in_array($kind, [null, 'invoice', 'lpo', 'quote'], true)) {
            $docs = DB::table('gk_docs')->where('company_id', $this->t->company->id)->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live')->when($kind, fn ($q) => $q->where('kind', $kind))
                ->where(fn ($q) => $q->where('number', $number)->when($n !== null, fn ($w) => $w->orWhereRaw("CAST(SUBSTRING_INDEX(number,'-',-1) AS UNSIGNED) = ?", [$n])))->orderByDesc('id')->limit(4)->get();
            Dues::settle($docs);
            foreach ($docs as $d) $this->may($d->kind) ? $out[] = $this->paper($d) : $hidden = $d->kind;
        }
        if (in_array($kind, [null, 'invoice', 'purchase'], true)) {
            $in = DB::table('tbl_purchase')->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live')->where(fn ($q) => $q->where('gk_supplier_invoice', $number)
                ->when($kind === 'purchase' && $n !== null, fn ($w) => $w->orWhere('reference_no', str_pad((string) $n, 6, '0', STR_PAD_LEFT)))->when($kind === null, fn ($w) => $w->orWhere('reference_no', $number)))->orderByDesc('id')->limit(4)->get();
            foreach ($in as $p) $this->may('purchase') ? $out[] = $this->delivery($p) : $hidden = 'purchase';
        }
        if (in_array($kind, [null, 'invoice', 'sale'], true)) {
            $sales = DB::table('tbl_sales')->where('company_id', $this->t->company->id)->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live')->where('sale_no', $number)->limit(2)->get();
            foreach ($sales as $s) $this->may('sale') ? $out[] = $this->sale($s) : $hidden = 'sale';
        }
        if (! $out && $hidden) $this->need($hidden);

        return $out;
    }

    private function paper(object $d): array
    {
        $left = $d->kind === 'invoice' || ! $this->may('stock') ? collect() : (new Stock($this->t->company->id, (int) $d->outlet_id))->left();
        if ($d->kind === 'lpo') $left = $left->keyBy('ingredient_id');
        $lines = DB::table('gk_doc_items')->where('doc_id', $d->id)->orderBy('id')->get()->map(fn ($i) => ['item' => $i->name, 'qty' => (float) $i->qty, 'price' => (float) $i->price, 'total' => (float) $i->total]
            + ($d->kind === 'lpo' ? ['received' => (float) $i->received_qty] : []) + (isset($left[$i->food_menu_id]) ? ['in_stock_now' => (float) $left[$i->food_menu_id]->stock_left] : []))->all();

        return ['type' => ['invoice' => 'Invoice', 'lpo' => 'LPO', 'quote' => 'Quotation'][$d->kind], 'number' => $d->number, 'date' => $d->doc_date, 'due_date' => $d->due_date, $d->kind === 'lpo' ? 'supplier' : 'customer' => $d->customer_name,
            'status' => $d->kind === 'invoice' && $d->status !== 'cancelled' ? ($d->owed <= 0.005 ? 'paid' : ($d->paid > 0 ? 'part paid' : 'unpaid')) : $d->status, 'goods' => $lines, 'total' => round((float) $d->total)]
            + ($d->kind === 'quote' ? [] : ['paid' => round($d->paid), 'owed' => round($d->owed)]) + ($d->kind === 'lpo' ? ['value_received' => round($d->got)] : []) + ['page' => '/documents/'.$d->id];
    }

    private function delivery(object $p): array
    {
        $lines = DB::table('tbl_purchase_ingredients as p')->leftJoin('tbl_ingredients as i', 'i.id', '=', 'p.ingredient_id')->where('p.purchase_id', $p->id)->where('p.del_status', 'Live')->orderBy('p.id')
            ->get(['i.name', 'p.quantity_amount', 'p.unit_price', 'p.total'])->map(fn ($i) => ['item' => (string) $i->name, 'qty' => (float) $i->quantity_amount, 'price' => (float) $i->unit_price, 'total' => (float) $i->total])->all();
        $lpo = $p->gk_doc_id ? DB::table('gk_docs')->where('id', $p->gk_doc_id)->value('number') : null;

        return ['type' => 'Goods received', 'number' => $p->reference_no, 'supplier_invoice' => $p->gk_supplier_invoice, 'lpo' => $lpo, 'date' => $p->date, 'supplier' => (string) DB::table('tbl_suppliers')->where('id', $p->supplier_id)->value('name'),
            'goods' => $lines, 'total' => round((float) $p->grand_total), 'paid_on_the_day' => round((float) $p->paid), 'left_to_pay_on_the_day' => round((float) $p->due), 'page' => '/Purchase/purchases'];
    }

    private function sale(object $s): array
    {
        $lines = DB::table('tbl_sales_details')->where('sales_id', $s->id)->where('del_status', 'Live')->orderBy('id')->get()
            ->map(fn ($i) => ['item' => trim($i->menu_name), 'qty' => (float) $i->qty, 'price' => (float) $i->menu_unit_price, 'total' => (float) $i->menu_price_with_discount])->all();

        return ['type' => 'Sale', 'number' => $s->sale_no, 'date' => $s->sale_date, 'customer' => (string) DB::table('tbl_customers')->where('id', $s->customer_id)->value('name'), 'sold_by' => (string) DB::table('tbl_users')->where('id', $s->user_id)->value('full_name'),
            'goods' => $lines, 'total' => round((float) $s->total_payable), 'paid_at_the_sale' => round((float) $s->paid_amount), 'left_on_credit' => round((float) $s->due_amount), 'page' => '/documents/receipts/'.$s->id.'/pdf'];
    }

    /** Invoices customers have not finished paying, or LPOs still waiting for goods. */
    public function waiting(string $kind): array
    {
        $this->need($kind);
        $docs = DB::table('gk_docs')->where('company_id', $this->t->company->id)->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live')->where('kind', $kind)
            ->when($kind === 'lpo', fn ($q) => $q->whereIn('status', ['open', 'part received']), fn ($q) => $q->where('status', '!=', 'cancelled'))->orderBy('doc_date')->orderBy('id')->get();
        Dues::settle($docs);
        if ($kind === 'invoice') $docs = $docs->filter(fn ($d) => $d->owed > 0.5);

        return ['count' => $docs->count(), 'total' => round($docs->sum($kind === 'lpo' ? 'total' : 'owed')), 'list' => $docs->take(15)->map(fn ($d) => ['number' => $d->number, 'date' => $d->doc_date, 'name' => $d->customer_name,
            'amount' => round($kind === 'lpo' ? (float) $d->total : $d->owed), 'late' => $kind === 'invoice' && $d->due_date && $d->due_date < today()->toDateString(), 'page' => '/documents/'.$d->id])->values()->all()];
    }

    /* ------------------------------------------------------------------ goods */

    /** @param  list<int>|null  $ids  null: everything that is low or finished */
    public function goods(?array $ids): array
    {
        $this->need('stock');
        $cost = $this->t->can('view', 106);
        $rows = [];
        foreach ($this->outlets as $outlet) {
            foreach ((new Stock($this->t->company->id, (int) $outlet))->items() as $i) {
                if ($ids === null ? (float) $i->stock_left > max(0, (float) $i->alert) : ! in_array((int) $i->id, $ids, true)) continue;
                $r = $rows[$i->id] ?? ['item' => $i->name, 'code' => (string) $i->code, 'price' => (float) $i->price, 'left' => 0.0, 'alert' => (float) $i->alert];
                $r['left'] += (float) $i->stock_left;
                if ($cost && $ids !== null) $r['last'] = DB::table('tbl_purchase_ingredients as p')->join('tbl_purchase as b', 'b.id', '=', 'p.purchase_id')->leftJoin('tbl_suppliers as s', 's.id', '=', 'b.supplier_id')
                    ->where('p.ingredient_id', $i->ingredient_id)->whereIn('b.outlet_id', $this->outlets)->where('p.del_status', 'Live')->where('b.del_status', 'Live')->orderByDesc('b.date')->orderByDesc('b.id')->first(['b.date', 's.name', 'p.unit_price', 'p.quantity_amount as qty']);
                $rows[$i->id] = $r;
            }
        }

        return array_values($rows);
    }

    /* ------------------------------------------------------------------ finding names */

    /**
     * People or items this question names, best match first. A full name beats part of a name.
     *
     * @return list<int>
     */
    public function match(string $question, string $table): array
    {
        $q = ' '.$this->plain($question).' ';
        $words = array_values(array_filter(explode(' ', trim($q)), fn ($w) => strlen($w) > 1 && ! in_array($w, self::NOISE, true)));
        if (! $words) return [];
        $score = [];
        $rows = DB::table($table)->where('company_id', $this->t->company->id)->where('del_status', 'Live')->orderByDesc('id')->limit(20000)
            ->get($table === 'tbl_food_menus' ? ['id', 'name', 'code'] : ['id', 'name', 'phone as code']);
        foreach ($rows as $r) {
            $name = $this->plain($r->name);
            if ($name === '' || ($table === 'tbl_customers' && $name === 'walk in customer')) continue;
            $s = str_contains($q, " $name ") ? 100 + strlen($name) : 0;
            if (! $s) {
                $parts = explode(' ', $name);
                foreach ($words as $w) {
                    foreach ($parts as $p) {
                        if ($p === $w || rtrim($p, 's') === rtrim($w, 's')) { $s += strlen($w) > 2 ? 10 : 2; break; }
                        if (strlen($w) > 3 && str_starts_with($p, $w)) { $s += 6; break; }
                    }
                }
                if ($s < 6) $s = 0;
            }
            $code = preg_replace('/\W/', '', (string) $r->code);
            if (strlen($code) > 5 && in_array(strtolower($code), $words, true)) $s = 200;
            if ($s) $score[(int) $r->id] = $s;
        }
        arsort($score);
        $top = $score ? reset($score) : 0;

        return array_keys(array_filter($score, fn ($s) => $s === $top));
    }

    private function plain(string $s): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(str_replace(["'s ", '’s ', "'", '’'], [' ', ' ', '', ''], $s.' '))));
    }

    /* ------------------------------------------------------------------ answers in words */

    /** Null when the question is not about a person, a paper or goods. */
    public function answer(string $question): ?string
    {
        try {
            return $this->find($question);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }
    }

    private function find(string $question): ?string
    {
        $q = ' '.$this->plain($question).' ';
        if (mb_strlen($question) > 300 || preg_match('/ (how (do|can|to|should)|where (do|can|is|are)|explain|steps?|teach|should i) /', $q) && ! preg_match('/ how (do|can|should) (they|he|she) owe/', $q)) {
            return null;
        }
        if ($r = $this->paperAsked($question, $q)) return $r;

        if (preg_match('/ (unpaid|overdue|late|pending|not paid|outstanding) (\w+ )?invoices? | invoices? .*(unpaid|not paid|overdue|outstanding) /', $q)) return $this->sayWaiting('invoice');
        if (preg_match('/ (open|waiting|pending|unreceived|not received|coming) (\w+ )?lpos? | lpos? .*(waiting|open|pending|not (yet )?received) /', $q)) return $this->sayWaiting('lpo');

        $owe = (bool) preg_match('/ (owe|owes|owed|owing|debts?|debtors?|creditors?|balances?|statement|unpaid|credit) /', $q);
        $weOwe = (bool) preg_match('/ (do|does|did) (we|i|our \w+) (still )?owe | (we|i) (still )?owe | creditors? /', $q);
        $supplier = $weOwe || preg_match('/ (suppliers?|vendors?|supplies|supplied|supply) /', $q);
        $customer = (bool) preg_match('/ (customers?|clients?|debtors?|owes|owe us|owe me|owing us) /', $q);

        if ($owe || $supplier || $customer) {
            $sides = $supplier && ! $customer ? ['suppliers'] : ($customer && ! $supplier ? ['customers'] : ['customers', 'suppliers']);
            if (count($sides) === 1) {
                $rest = preg_replace('/ (page|list|add|new|import|report|loyalty|birthdays?) /', ' ', $q);
                if ($rest !== $q) return null;   // about the page, not about a person
                if ($owe) $this->need($sides[0]);
            }
            foreach ($sides as $side) {
                if (! $this->may($side)) continue;
                $ids = $this->match($question, $side === 'customers' ? 'tbl_customers' : 'tbl_suppliers');
                if (count($ids) > 1) return $this->sayWhich($ids, $side);
                if ($ids) return $side === 'customers' ? $this->sayCustomer($this->customer($ids[0])) : $this->saySupplier($this->supplier($ids[0]));
            }
            if ($customer && preg_match('/ (top|best|biggest|most|highest) /', $q)) return $this->sayTop();
            if ($owe && preg_match('/ (balances?|owe|owes|debts?|statement) /', $q) && ! preg_match('/ (sheet|trial|opening|closing|cash|bank|stock|loyalty|points|bank) /', $q)) {
                if (count($sides) === 2) {
                    $sides = array_values(array_filter($sides, fn ($s) => $this->may($s)));
                    if (! $sides) return 'Your role cannot see balances. The owner can allow it in Staff, Roles and rights.';
                    if (! array_diff(explode(' ', trim($q)), self::NOISE)) return null;
                }
                $named = array_diff(explode(' ', trim($q)), self::NOISE, ['list', 'top', 'biggest', 'total', 'debtors', 'debtor', 'creditors', 'creditor', 'people', 'everyone', 'altogether', 'outstanding', 'suppliers', 'most']);
                if ($named) return 'I found no '.(count($sides) === 2 ? 'customer or supplier' : ($side === 'customers' ? 'customer' : 'supplier')).' called *'.implode(' ', $named).'*. Check the spelling, or look in '.(count($sides) === 2 ? '[All customers](/manage/customers) or [Suppliers](/manage/suppliers)' : ($side === 'customers' ? '[All customers](/manage/customers)' : '[Suppliers](/manage/suppliers)')).'.';

                return $side === 'customers' ? $this->sayOwing($this->customersOwing(), true) : $this->sayOwing($this->suppliersOwed(), false);
            }
        }

        $low = preg_match('/ (running low|low (on )?stock|out of stock|finished|finishing|reorder|re order|restock) /', $q);
        $stock = preg_match('/ (stock|left|remaining|remain|available|in store) /', $q) || preg_match('/ (do we have|have we got|how many) /', $q);
        $price = preg_match('/ (price of|price for|price|how much (is|are|for)|cost of) /', $q);
        if (! $low && ! $stock && ! $price) return $this->onlyAName($question);
        if (preg_match('/ (value|worth|report|staff|users|outlets|branches|customers|sales|sold|expenses?|gokatale|plan|days|questions) /', $q)) return null;
        $ids = $this->match($question, 'tbl_food_menus');
        if ($ids) {
            if (! $this->may('stock')) return null;

            return $this->sayGoods(array_slice($ids, 0, 60));
        }

        return $low && $this->may('stock') ? $this->sayLow() : null;
    }

    /** Just a name was typed: a customer, a supplier or an item. Every word must fit, so ordinary questions are left alone. */
    private function onlyAName(string $question): ?string
    {
        $words = explode(' ', $this->plain($question));
        if (count($words) > 5 || mb_strlen(implode('', $words)) < 3 || array_intersect($words, self::NOISE)) return null;
        foreach (['customers' => 'tbl_customers', 'suppliers' => 'tbl_suppliers', 'stock' => 'tbl_food_menus'] as $what => $table) {
            if (! $this->may($what)) continue;
            $ids = $this->match($question, $table);
            if (! $ids || count($ids) > 200) continue;
            $name = ' '.$this->plain((string) DB::table($table)->where('id', $ids[0])->value('name'));
            if (array_filter($words, fn ($w) => ! str_contains($name, ' '.rtrim($w, 's')))) continue;
            if ($what === 'stock') return $this->sayGoods(array_slice($ids, 0, 60));
            if (count($ids) > 1) return $this->sayWhich($ids, $what);

            return $what === 'customers' ? $this->sayCustomer($this->customer($ids[0])) : $this->saySupplier($this->supplier($ids[0]));
        }

        return null;
    }

    private function sayTop(): string
    {
        $this->need('customers');
        $from = today()->subYear()->toDateString();
        $rows = DB::table('tbl_sales')->whereIn('outlet_id', $this->outlets)->where('del_status', 'Live')->where('order_status', 3)->where('sale_date', '>=', $from)->where('customer_id', '>', 0)
            ->selectRaw('customer_id who, COUNT(*) n, SUM(total_payable) t')->groupBy('customer_id')->get()
            ->concat(DashboardStats::invoices($this->t->company->id, $this->outlets)->where('d.doc_date', '>=', $from)->whereNotNull('d.customer_id')->selectRaw('d.customer_id who, COUNT(*) n, SUM(d.total) t')->groupBy('d.customer_id')->get())
            ->groupBy('who')->map(fn ($l) => ['n' => $l->sum('n'), 't' => $l->sum('t')])->sortByDesc('t');
        $names = DB::table('tbl_customers')->where('company_id', $this->t->company->id)->whereIn('id', $rows->keys())->where('name', '!=', 'Walk-in Customer')->pluck('name', 'id');
        $rows = $rows->filter(fn ($r, $id) => isset($names[$id]))->take(10);
        if ($rows->isEmpty()) return 'No sales to named customers yet. Pick the customer on the POS or on an invoice, and they will show here.';
        $i = 0;

        return "**Customers who bought most in the last 12 months:**\n".$rows->map(function ($r, $id) use (&$i, $names) { return ++$i.'. '.$names[$id].': '.$this->money($r['t']).' ('.$r['n'].' '.($r['n'] == 1 ? 'time' : 'times').')'; })->implode("\n");
    }

    private const NUM = '((?:(?:inv|lpo|quo|q)[- ]?)?[a-z]{0,5}[-\/]?[a-z0-9]*\d[a-z0-9\-\/]*)';

    private function paperAsked(string $question, string $q): ?string
    {
        $text = ' '.mb_strtolower(trim(preg_replace('/\s+/', ' ', $question)), 'UTF-8').' ';
        $kinds = ['invoice' => 'invoice', 'inv' => 'invoice', 'lpo' => 'lpo', 'purchase order' => 'lpo', 'quotation' => 'quote', 'quote' => 'quote', 'goods received' => 'purchase', 'purchase' => 'purchase', 'delivery' => 'purchase', 'receipt' => 'sale', 'sale' => 'sale', 'order' => 'sale'];
        $sure = false;
        if (preg_match('/[^a-z](invoice|inv|lpo|purchase order|quotation|quote|goods received|purchase|delivery|receipt|sale|order)s?(?: ?(?:number|no|nr|num))?[ .:#-]*(?:is )?'.self::NUM.'(?= |[?!,.;])/', $text, $m)
            && ! preg_match('/^\d+$/', $m[2]) | ! preg_match('/'.preg_quote($m[2], '/').' (days?|weeks?|months?|years?|items?|pcs|pieces|customers?|clients?)/', $text) && ! preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $m[2])) {
            [$number, $kind, $sure] = [$m[2], $kinds[$m[1]], true];
        } elseif (preg_match('/ ((?:inv|lpo|q)[- ]?\d+) /', str_replace(['?', '!', ',', '.'], ' ', $text), $m)) {
            [$number, $kind, $sure] = [$m[1], null, true];
        } elseif (preg_match('/^ #?([a-z]{0,6}[\-\/]?[0-9][a-z0-9\-\/]{2,29})[?!.]? $/', $text, $m) || preg_match('/ ([a-z]{1,3}\d{6,12}[a-z0-9]{0,4}-\d{2,5})(?= |[?!,.;])/', $text, $m)) {
            [$number, $kind] = [$m[1], null];   // only a number, or a till receipt number inside a question
        } else {
            return null;
        }
        $found = $this->documents($number, $kind) ?: $this->documents($number);
        if ($found) return implode("\n\n", array_map(fn ($d) => $this->sayPaper($d), array_slice($found, 0, 3)));
        if (! $sure) {   // a bare number may also be a barcode
            $ids = $this->may('stock') ? $this->match($question, 'tbl_food_menus') : [];

            return $ids ? $this->sayGoods($ids) : null;
        }

        return 'I found nothing with the number **'.strtoupper($number).'**. Check the number, or look in [Invoices](/documents/invoices), [Purchase orders](/documents/lpos), [Goods received](/Purchase/purchases) or [All sales](/Sale/sales).';
    }

    private function money(float|int $v): string
    {
        return $this->t->company->currency.' '.number_format((float) $v);
    }

    private function day(?string $d): string
    {
        return $d ? Carbon::parse($d)->format('j M Y') : '';
    }

    private function qty(float $v): string
    {
        require_once resource_path('gk/stock.php');

        return gk_stock_text($v);
    }

    private function sayPeople(array $list): string
    {
        return implode(', ', array_map(fn ($g) => $g['item'].' ('.$this->qty($g['qty']).')', $list));
    }

    private function sayCustomer(array $c): string
    {
        $out = '**'.$c['name'].'** '.($c['balance'] > 0 ? 'owes you **'.$this->money($c['balance']).'**.' : ($c['balance'] < 0 ? 'has paid ahead by '.$this->money(-$c['balance']).'.' : 'owes nothing.')).($c['phone'] ? ' Phone: '.$c['phone'].'.' : '');
        if ($c['balance'] > 0 && $c['unpaid']) $out .= "\n\nNot fully paid:\n".implode("\n", array_map(fn ($u) => '- '.$u['number'].', '.$this->day($u['date']).': '.$this->money($u['owed']), $c['unpaid']));
        if ($c['last_payments']) $out .= "\n\nLast payment: ".$this->money($c['last_payments'][0]['amount']).' on '.$this->day($c['last_payments'][0]['date']).'.';
        if ($c['times_bought']) $out .= "\n\nBought ".$c['times_bought'].' '.($c['times_bought'] === 1 ? 'time' : 'times').', '.$this->money($c['bought_total']).' in all, last on '.$this->day($c['last_bought']).'.'.($c['buys_most'] ? ' Buys most: '.$this->sayPeople($c['buys_most']).'.' : '');

        return $out."\n\n".($c['balance'] > 0 ? '[Take a customer payment](/Customer_due_receive/addCustomerDueReceive) · ' : '').'[Customer statement](/Report/customerLedgerReport)';
    }

    private function saySupplier(array $s): string
    {
        $out = $s['balance'] > 0 ? 'You owe **'.$s['name'].'** **'.$this->money($s['balance']).'**.' : ($s['balance'] < 0 ? 'You have paid **'.$s['name'].'** '.$this->money(-$s['balance']).' ahead.' : 'You owe **'.$s['name'].'** nothing.');
        if ($s['phone']) $out .= ' Phone: '.$s['phone'].'.';
        if ($s['balance'] > 0 && $s['unpaid']) $out .= "\n\nNot fully paid:\n".implode("\n", array_map(fn ($u) => '- Goods received '.$u['number'].', '.$this->day($u['date']).': '.$this->money($u['owed']), $s['unpaid']));
        if ($s['last_payments']) $out .= "\n\nLast payment: ".$this->money($s['last_payments'][0]['amount']).' on '.$this->day($s['last_payments'][0]['date']).'.';
        if ($s['times_supplied']) $out .= "\n\nSupplied ".$s['times_supplied'].' '.($s['times_supplied'] === 1 ? 'time' : 'times').', '.$this->money($s['supplied_total']).' in all, last on '.$this->day($s['last_supplied']).'.'.($s['supplies_most'] ? ' Supplies most: '.$this->sayPeople($s['supplies_most']).'.' : '');
        if ($s['lpos_waiting_for_goods']) $out .= "\n\nLPOs still waiting for goods: ".implode(', ', $s['lpos_waiting_for_goods']).'.';

        return $out."\n\n".($s['balance'] > 0 ? '[Pay a supplier](/SupplierPayment/addSupplierPayment) · ' : '').'[Supplier statement](/Report/supplierLedgerReport)';
    }

    private function sayOwing(array $r, bool $customers): string
    {
        if (! $r['count']) return $customers ? 'No customer owes you money.' : 'You owe no supplier money.';
        $out = ($customers ? 'Customers owe you **' : 'You owe suppliers **').$this->money($r['total']).'** in all ('.$r['count'].' '.($customers ? ($r['count'] === 1 ? 'customer' : 'customers') : ($r['count'] === 1 ? 'supplier' : 'suppliers'))."):\n"
            .implode("\n", array_map(fn ($p) => '- '.$p['name'].': '.$this->money($p['owes']), $r['people']));
        if ($r['count'] > count($r['people'])) $out .= "\n- and ".($r['count'] - count($r['people'])).' more';

        return $out."\n\nType a name to see the details, for example *balance of ".$r['people'][0]['name']."*.\n\n".($customers ? '[Customer balances](/Report/customerDueReport)' : '[Supplier balances](/Report/supplierDueReport)');
    }

    private function sayWhich(array $ids, string $side): string
    {
        $rows = DB::table($side === 'customers' ? 'tbl_customers' : 'tbl_suppliers')->whereIn('id', array_slice($ids, 0, 10))->orderBy('name')->get(['id', 'name', 'phone']);
        $owed = $side === 'customers' ? $this->owing() : $this->owedToSuppliers();

        return 'I found '.count($ids).' '.$side." like that. Type the full name or the phone number:\n".$rows->map(fn ($r) => '- '.$r->name.($r->phone ? ' ('.$r->phone.')' : '').': '.(($owed[$r->id] ?? 0) > 0.5 ? $this->money($owed[$r->id]).' owed' : 'nothing owed'))->implode("\n");
    }

    private function sayWaiting(string $kind): string
    {
        $r = $this->waiting($kind);
        if (! $r['count']) return $kind === 'invoice' ? 'All invoices are paid.' : 'No LPO is waiting for goods.';

        return '**'.$r['count'].' '.($kind === 'invoice' ? ($r['count'] === 1 ? 'invoice is' : 'invoices are').' not fully paid** ('.$this->money($r['total']).' owed)' : ($r['count'] === 1 ? 'LPO is' : 'LPOs are').' waiting for goods**').":\n"
            .implode("\n", array_map(fn ($d) => '- ['.$d['number'].']('.$d['page'].'), '.$d['name'].', '.$this->day($d['date']).': '.$this->money($d['amount']).($d['late'] ? ' (late)' : ''), $r['list']))
            ."\n\n".($kind === 'invoice' ? '[Invoices](/documents/invoices)' : '[Purchase orders (LPO)](/documents/lpos)');
    }

    private function sayPaper(array $d): string
    {
        $who = $d['customer'] ?? $d['supplier'];
        $out = '**'.($d['type'] === 'LPO' ? '' : $d['type'].' ').$d['number'].'**, '.$this->day($d['date']).($who !== '' ? (isset($d['supplier']) ? ', supplier ' : ', ').$who : '').(isset($d['status']) ? ': '.$d['status'] : '').'.';
        if (! empty($d['supplier_invoice'])) $out .= ' Supplier\'s invoice '.$d['supplier_invoice'].'.';
        if (! empty($d['lpo'])) $out .= ' Ordered on '.$d['lpo'].'.';
        $out .= "\n\nGoods:\n".implode("\n", array_map(fn ($g) => '- '.$g['item'].': '.$this->qty($g['qty']).' x '.number_format($g['price']).' = '.number_format($g['total'])
            .(isset($g['received']) ? ', received '.$this->qty($g['received']) : '').(isset($g['in_stock_now']) ? ', in stock now '.$this->qty($g['in_stock_now']) : ''), array_slice($d['goods'], 0, 25)));
        if (count($d['goods']) > 25) $out .= "\n- and ".(count($d['goods']) - 25).' more';
        $out .= "\n\nTotal: **".$this->money($d['total']).'**';
        if (isset($d['owed'])) $out .= isset($d['value_received']) ? '. Goods received: '.$this->money($d['value_received']).'. Paid: '.$this->money($d['paid']).'. You owe: '.$this->money($d['owed']) : '. Paid: '.$this->money($d['paid']).'. Still owed: '.$this->money($d['owed']);
        if (isset($d['paid_on_the_day'])) $out .= '. Paid that day: '.$this->money($d['paid_on_the_day']).'. Left to pay that day: '.$this->money($d['left_to_pay_on_the_day']);
        if (isset($d['left_on_credit'])) $out .= '. Paid at the sale: '.$this->money($d['paid_at_the_sale']).($d['left_on_credit'] > 0 ? '. Left on credit: '.$this->money($d['left_on_credit']) : '');

        return $out.".\n\n[Open ".($d['type'] === 'Goods received' ? 'stock received' : $d['number']).']('.$d['page'].')';
    }

    private function sayGoods(array $ids): ?string
    {
        $rows = $this->goods($ids);
        if (! $rows) {   // not counted in stock (made to order): still say the price
            $m = DB::table('tbl_food_menus')->whereIn('id', array_slice($ids, 0, 10))->orderBy('name')->get(['name', 'sale_price']);

            return $m->map(fn ($r) => '- **'.$r->name.'**: '.$this->money((float) $r->sale_price).'. Not counted in stock.')->implode("\n");
        }
        $one = count($rows) === 1;
        $out = implode("\n", array_map(fn ($r) => ($one ? '' : '- ').'**'.$r['item'].'**: '.($r['left'] > 0 ? $this->qty($r['left']).' left in stock' : ($r['left'] < 0 ? 'out of stock ('.$this->qty($r['left']).')' : 'out of stock'))
            .($r['left'] > 0 && $r['left'] <= $r['alert'] ? ' (running low)' : '').'. Price: '.$this->money($r['price']).'.', array_slice($rows, 0, 12)));
        if (count($rows) > 12) $out .= "\n- and ".(count($rows) - 12).' more. Type more of the name.';
        if ($one && ($l = $rows[0]['last'] ?? null)) $out .= "\n\nLast bought: ".$this->qty((float) $l->qty).' at '.$this->money((float) $l->unit_price).' each'.($l->name ? ' from '.$l->name : '').' on '.$this->day($l->date).'.';

        return $out;
    }

    private function sayLow(): string
    {
        $rows = collect($this->goods(null))->sortBy('left')->values();
        if ($rows->isEmpty()) return 'Nothing is running low.';

        return '**'.$rows->count().' '.($rows->count() === 1 ? 'item is' : 'items are')." low or out of stock:**\n".$rows->take(20)->map(fn ($r) => '- '.$r['item'].': '.$this->qty($r['left']).' left')->implode("\n").($rows->count() > 20 ? "\n- and ".($rows->count() - 20).' more' : '')
            ."\n\n[Running low](/Inventory/getInventoryAlertList)";
    }
}
