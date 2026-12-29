<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Accounting\Books;
use App\Support\Tenant;
use App\Support\Xlsx;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Manage → Accounts: the books of the restaurant. Money accounts, chart of accounts, typed entries
 * (money in/out, transfers, direct sales, bills, journals), the standard reports and Excel downloads.
 * Uses the "Profit and loss" right (view-175), so plans and roles that have it get accounts too.
 */
class AccountsController extends Controller
{
    private const RIGHT = ['view', 175];

    /* ---------------------------------------------------------------- scope */

    private function scope(Request $r, Tenant $t): array
    {
        abort_unless($t->can(...self::RIGHT), 403, 'Your role does not allow accounts. Ask the owner to give you access to Profit and loss.');
        $all = DB::table('tbl_outlets')->where('company_id', $t->company->id)->where('del_status', 'Live')
            ->when(! $t->user->isAdmin(), fn ($q) => $q->whereIn('id', $t->outletIds()))->orderBy('id')->get(['id', 'outlet_name']);
        $pick = $r->integer('outlet');
        $ids = $pick && $all->contains('id', $pick) ? [$pick] : $all->pluck('id')->map(fn ($v) => (int) $v)->all();
        $today = CarbonImmutable::today();
        $from = $this->date($r->query('from')) ?? $today->startOfMonth()->toDateString();
        $to = $this->date($r->query('to')) ?? $today->toDateString();
        if ($from > $to) [$from, $to] = [$to, $from];
        $books = new Books($t->company, $ids ?: [0]);

        return compact('books', 'from', 'to', 'all', 'pick') + ['company' => $t->company, 'tenant' => $t];
    }

    private function date($v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
    }

    private function money(Tenant $t): \Closure
    {
        $p = (int) ($t->company->precision ?? 0);

        return fn ($v) => number_format((float) $v, $p);
    }

    private function view(string $page, array $s, array $data = [])
    {
        return view('restaurant.accounts.'.$page, $data + $s + ['page' => $page, 'fmt' => $this->money($s['tenant']),
            'currency' => $s['company']->currency ?: 'UGX', 'accounts' => $s['books']->accounts()]);
    }

    /** "report" pages show and download the same rows. */
    private function report(Request $r, array $s, string $title, array $head, array $rows, string $file, string $note = '')
    {
        if ($r->query('export') === 'xlsx') {
            return Xlsx::download($file.'.xlsx', [$title => array_merge([$head], $rows)]);
        }

        return $this->view('report', $s, compact('title', 'head', 'rows', 'note'));
    }

    /* ---------------------------------------------------------------- overview */

    public function index(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);
        $b = $s['books'];
        $acc = $b->accounts();
        $all = $b->totals(null, $s['to']);
        $period = $b->totals($s['from'], $s['to']);
        $money = $acc->where('is_money', 1)->map(fn ($a) => (object) ['a' => $a, 'bal' => Books::balance($a, ...($all[$a->id] ?? [0, 0]))])
            ->filter(fn ($m) => abs($m->bal) >= 0.005 || ($m->a->is_active && $m->a->system_key !== 'cash'));
        $sum = fn (string $type) => $acc->where('type', $type)->sum(fn ($a) => Books::balance($a, ...($period[$a->id] ?? [0, 0])));
        $income = $sum('income');
        $expense = $sum('expense');
        $owe = fn (string $key) => Books::balance($acc[$b->key($key)], ...($all[$b->key($key)] ?? [0, 0]));
        $recent = DB::table('gk_acc_entries')->where('company_id', $t->company->id)->where('del_status', 'Live')->orderByDesc('id')->limit(8)->get();

        return $this->view('index', $s, compact('money', 'income', 'expense', 'recent') + ['receivable' => $owe('ar'), 'payable' => $owe('ap'), 'taxDue' => $owe('tax')]);
    }

    /* ---------------------------------------------------------------- chart of accounts */

    public function chart(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);
        $all = $s['books']->totals(null, $s['to']);
        $rows = [];
        foreach (Books::TYPES as $type => $label) {
            $rows[] = ['_bold' => 1, $label, '', '', null];
            foreach ($s['books']->accounts()->where('type', $type) as $a) {
                if ($a->code === '4010' && ! $t->isHotel() && empty($all[$a->id])) continue;   // room income is only for hotels
                $rows[] = [$a->code, $a->name.($a->is_active ? '' : ' (hidden)'), $a->is_money ? 'Money account' : '', round(Books::balance($a, ...($all[$a->id] ?? [0, 0])), 2), 'id' => $a->id];
            }
        }
        if ($r->query('export') === 'xlsx') {
            return Xlsx::download('chart-of-accounts-'.$s['to'].'.xlsx', ['Chart of accounts' => array_merge([['Code', 'Account', 'Kind', 'Balance at '.$s['to']]], $rows)]);
        }

        return $this->view('chart', $s, compact('rows'));
    }

    public function saveAccount(Request $r, Tenant $t): RedirectResponse
    {
        $s = $this->scope($r, $t);
        $d = $r->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:20'],
            'type' => ['required_without:id', Rule::in(array_keys(Books::TYPES))],
            'is_money' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        if (! empty($d['id'])) {
            $a = DB::table('gk_acc_accounts')->where('company_id', $t->company->id)->where('id', $d['id'])->first();
            abort_unless($a, 404);
            DB::table('gk_acc_accounts')->where('id', $a->id)->update(['name' => $d['name'], 'code' => (string) ($d['code'] ?? $a->code),
                'is_active' => $a->system_key && ! str_starts_with($a->system_key, 'pm:') && ! str_starts_with($a->system_key, 'exp:') ? 1 : (int) $r->boolean('is_active')]);

            return back()->with('ok', 'Account saved.');
        }
        DB::table('gk_acc_accounts')->insert(['company_id' => $t->company->id, 'code' => (string) ($d['code'] ?? ''), 'name' => $d['name'], 'type' => $d['type'],
            'is_money' => $d['type'] === 'asset' && $r->boolean('is_money') ? 1 : 0, 'is_active' => 1, 'created_at' => now()]);

        return back()->with('ok', 'Account "'.$d['name'].'" added.');
    }

    /* ---------------------------------------------------------------- typed entries */

    public function create(Request $r, Tenant $t, string $kind)
    {
        abort_unless(isset(Books::KINDS[$kind]), 404);
        $s = $this->scope($r, $t);

        return $this->view('entry', $s, ['kind' => $kind, 'title' => Books::KINDS[$kind]]);
    }

    public function store(Request $r, Tenant $t, string $kind): RedirectResponse
    {
        abort_unless(isset(Books::KINDS[$kind]), 404);
        $s = $this->scope($r, $t);
        $b = $s['books'];
        $acc = $b->accounts();
        $ids = $acc->keys()->all();
        $moneyIds = $acc->where('is_money', 1)->keys()->all();
        $base = $r->validate([
            'entry_date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:60'],
            'party' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'outlet_id' => ['nullable', 'integer'],
        ]);
        $amount = fn (string $f, bool $req = true) => [$req ? 'required' : 'nullable', 'numeric', 'min:0', 'max:9999999999'];
        $lines = [];
        $desc = (string) ($base['description'] ?? '');
        switch ($kind) {
            case 'in':
            case 'out':
                $d = $r->validate(['money_account' => ['required', Rule::in($moneyIds)], 'other_account' => ['required', Rule::in($ids), 'different:money_account'], 'amount' => ['required', 'numeric', 'gt:0']]);
                $lines = $kind === 'in'
                    ? [[$d['money_account'], $d['amount'], 0], [$d['other_account'], 0, $d['amount']]]
                    : [[$d['other_account'], $d['amount'], 0], [$d['money_account'], 0, $d['amount']]];
                break;
            case 'transfer':
                $d = $r->validate(['from_account' => ['required', Rule::in($moneyIds)], 'to_account' => ['required', Rule::in($moneyIds), 'different:from_account'], 'amount' => ['required', 'numeric', 'gt:0']]);
                $lines = [[$d['to_account'], $d['amount'], 0], [$d['from_account'], 0, $d['amount']]];
                $desc = $desc ?: 'Moved from '.$acc[$d['from_account']]->name.' to '.$acc[$d['to_account']]->name;
                break;
            case 'sale':
            case 'bill':
                $d = $r->validate(['amount' => ['required', 'numeric', 'gt:0'], 'tax' => $amount('tax', false), 'paid' => $amount('paid', false),
                    'money_account' => ['nullable', Rule::in($moneyIds)], 'other_account' => ['nullable', Rule::in($ids)]]);
                $total = round((float) $d['amount'] + (float) ($d['tax'] ?? 0), 2);
                $paid = min($total, (float) ($d['paid'] ?? 0));
                if ($paid > 0 && empty($d['money_account'])) return back()->withInput()->withErrors(['money_account' => 'Pick the account the money '.($kind === 'sale' ? 'went into' : 'came from').'.']);
                if ($kind === 'sale') {
                    $lines = [[$d['other_account'] ?? $b->key('sales'), 0, (float) $d['amount']], [$b->key('tax'), 0, (float) ($d['tax'] ?? 0)]];
                    if ($paid > 0) $lines[] = [$d['money_account'], $paid, 0];
                    if ($total - $paid > 0) $lines[] = [$b->key('ar'), $total - $paid, 0];
                } else {
                    $lines = [[$d['other_account'] ?? $b->key('purchases'), (float) $d['amount'], 0], [$b->key('tax'), (float) ($d['tax'] ?? 0), 0]];
                    if ($paid > 0) $lines[] = [$d['money_account'], 0, $paid];
                    if ($total - $paid > 0) $lines[] = [$b->key('ap'), 0, $total - $paid];
                }
                break;
            case 'journal':
                $d = $r->validate(['line' => ['required', 'array', 'min:2'], 'line.*.account' => ['nullable', Rule::in($ids)],
                    'line.*.debit' => ['nullable', 'numeric', 'min:0'], 'line.*.credit' => ['nullable', 'numeric', 'min:0']]);
                foreach ($d['line'] as $l) {
                    if (! empty($l['account']) && ((float) ($l['debit'] ?? 0) || (float) ($l['credit'] ?? 0))) {
                        $lines[] = [$l['account'], (float) ($l['debit'] ?? 0), (float) ($l['credit'] ?? 0)];
                    }
                }
                break;
        }
        $outlet = ! empty($base['outlet_id']) && $s['all']->contains('id', $base['outlet_id']) ? (int) $base['outlet_id'] : null;
        try {
            $b->record(['outlet_id' => $outlet, 'entry_date' => $base['entry_date'], 'kind' => $kind, 'reference' => (string) ($base['reference'] ?? ''),
                'party' => (string) ($base['party'] ?? ''), 'description' => $desc ?: Books::KINDS[$kind], 'user_id' => $t->user->id], $lines);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['lines' => $e->getMessage()]);
        }

        return redirect()->route('accounts.index')->with('ok', Books::KINDS[$kind].' saved.');
    }

    public function destroy(Tenant $t, int $id): RedirectResponse
    {
        abort_unless($t->can(...self::RIGHT) && $t->user->isAdmin(), 403, 'Only the owner can delete entries.');
        DB::table('gk_acc_entries')->where('company_id', $t->company->id)->where('id', $id)->update(['del_status' => 'Deleted']);

        return back()->with('ok', 'Entry deleted.');
    }

    /* ---------------------------------------------------------------- reports */

    public function journal(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);
        $acc = $s['books']->accounts();
        $rows = [];
        $dr = $cr = 0;
        foreach ($s['books']->entries($s['from'], $s['to']) as $e) {
            foreach ($e['lines'] as $i => [$a, $d, $c]) {
                $rows[] = [$i ? '' : $e['date'], $i ? '' : $e['ref'], $i ? '' : $e['source'], $i ? '' : trim($e['description'].($e['party'] ? ' - '.$e['party'] : '')),
                    $acc[$a]->name ?? '?', $d ? round($d, 2) : null, $c ? round($c, 2) : null] + ($i || ! $e['manual_id'] ? [] : ['del' => $e['manual_id']]);
                $dr += $d;
                $cr += $c;
            }
        }
        $rows[] = ['_bold' => 1, 'Total', '', '', '', '', round($dr, 2), round($cr, 2)];

        return $this->report($r, $s, 'Journal', ['Date', 'Reference', 'Type', 'Description', 'Account', 'Debit', 'Credit'], $rows, 'journal-'.$s['from'].'-to-'.$s['to'],
            'Every sale, refund, purchase, payment and expense, with the entries you added here.');
    }

    public function ledger(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);
        $acc = $s['books']->accounts();
        $id = $r->integer('account') ?: $acc->firstWhere('is_money', 1)?->id;
        abort_unless($id && isset($acc[$id]), 404);
        $a = $acc[$id];
        $open = $s['books']->totals(null, CarbonImmutable::parse($s['from'])->subDay()->toDateString())[$id] ?? [0, 0];
        $bal = Books::balance($a, ...$open);
        $rows = [['_bold' => 1, '', '', 'Opening balance', null, null, round($bal, 2)]];
        $dr = $cr = 0;
        foreach ($s['books']->entries($s['from'], $s['to']) as $e) {
            foreach ($e['lines'] as [$la, $d, $c]) {
                if ($la !== $id) continue;
                $bal += Books::balance($a, $d, $c);
                $dr += $d;
                $cr += $c;
                $rows[] = [$e['date'], $e['ref'], trim($e['source'].': '.$e['description'].($e['party'] ? ' - '.$e['party'] : '')), $d ? round($d, 2) : null, $c ? round($c, 2) : null, round($bal, 2)];
            }
        }
        $rows[] = ['_bold' => 1, '', '', 'Closing balance', round($dr, 2), round($cr, 2), round($bal, 2)];
        return $this->report($r, $s, 'Account statement: '.$a->name, ['Date', 'Reference', 'Details', 'Debit (in)', 'Credit (out)', 'Balance'], $rows,
            'statement-'.\Illuminate\Support\Str::slug($a->name).'-'.$s['from'].'-to-'.$s['to']);
    }

    public function trial(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);
        $all = $s['books']->totals(null, $s['to']);
        $rows = [];
        $td = $tc = 0;
        foreach ($s['books']->accounts() as $a) {
            [$d, $c] = $all[$a->id] ?? [0, 0];
            $net = $d - $c;
            if (abs($net) < 0.005) continue;
            $rows[] = [$a->code, $a->name, Books::TYPES[$a->type], $net > 0 ? round($net, 2) : null, $net < 0 ? round(-$net, 2) : null];
            $net > 0 ? $td += $net : $tc -= $net;
        }
        $rows[] = ['_bold' => 1, '', 'Total', '', round($td, 2), round($tc, 2)];

        return $this->report($r, $s, 'Trial balance at '.$s['to'], ['Code', 'Account', 'Group', 'Debit', 'Credit'], $rows, 'trial-balance-'.$s['to'],
            abs($td - $tc) < 0.01 ? 'Debits equal credits, so the books balance.' : 'Debits and credits differ. Check entries in the journal.');
    }

    /** Profit and loss rows for a period, also used by the workbook. */
    private function pnlRows(Books $b, string $from, string $to): array
    {
        $tot = $b->totals($from, $to);
        $acc = $b->accounts();
        $rows = [];
        $sum = [];
        foreach (['income' => 'Income', 'expense' => 'Expenses'] as $type => $label) {
            $rows[] = ['_bold' => 1, $label, null];
            $sum[$type] = 0;
            foreach ($acc->where('type', $type) as $a) {
                $v = Books::balance($a, ...($tot[$a->id] ?? [0, 0]));
                if (abs($v) < 0.005) continue;
                $rows[] = ['   '.$a->name, round($v, 2)];
                $sum[$type] += $v;
            }
            $rows[] = ['_bold' => 1, 'Total '.strtolower($label), round($sum[$type], 2)];
            $rows[] = ['', null];
        }
        $net = $sum['income'] - $sum['expense'];
        $rows[] = ['_bold' => 1, $net >= 0 ? 'Profit' : 'Loss', round($net, 2)];

        return $rows;
    }

    public function pnl(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);

        return $this->report($r, $s, 'Profit and loss '.$s['from'].' to '.$s['to'], ['', 'Amount'], $this->pnlRows($s['books'], $s['from'], $s['to']),
            'profit-and-loss-'.$s['from'].'-to-'.$s['to'], 'Stock bought is counted as a cost when it is purchased.');
    }

    private function balanceRows(Books $b, string $to): array
    {
        $all = $b->totals(null, $to);
        $acc = $b->accounts();
        $rows = [];
        $sum = [];
        $profit = 0;
        foreach ($acc->whereIn('type', ['income', 'expense']) as $a) {
            $v = Books::balance($a, ...($all[$a->id] ?? [0, 0]));
            $profit += $a->type === 'income' ? $v : -$v;
        }
        foreach (['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Owner\'s equity'] as $type => $label) {
            $rows[] = ['_bold' => 1, $label, null];
            $sum[$type] = 0;
            foreach ($acc->where('type', $type) as $a) {
                $v = Books::balance($a, ...($all[$a->id] ?? [0, 0]));
                if (abs($v) < 0.005) continue;
                $rows[] = ['   '.$a->name, round($v, 2)];
                $sum[$type] += $v;
            }
            if ($type === 'equity') {
                $rows[] = ['   Profit to date', round($profit, 2)];
                $sum[$type] += $profit;
            }
            $rows[] = ['_bold' => 1, 'Total '.strtolower($label), round($sum[$type], 2)];
            $rows[] = ['', null];
        }
        $rows[] = ['_bold' => 1, 'Liabilities and equity', round($sum['liability'] + $sum['equity'], 2)];

        return $rows;
    }

    public function balance(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);

        return $this->report($r, $s, 'Balance sheet at '.$s['to'], ['', 'Amount'], $this->balanceRows($s['books'], $s['to']), 'balance-sheet-'.$s['to'],
            'Assets equal liabilities plus equity. Add opening cash, stock and equipment with a journal entry against Owner\'s capital.');
    }

    public function cashbook(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);
        $acc = $s['books']->accounts();
        $money = $acc->where('is_money', 1)->keys()->all();
        $open = $s['books']->totals(null, CarbonImmutable::parse($s['from'])->subDay()->toDateString());
        $bal = array_sum(array_map(fn ($id) => ($open[$id][0] ?? 0) - ($open[$id][1] ?? 0), $money));
        $rows = [['_bold' => 1, '', '', 'Opening balance (all money accounts)', '', null, null, round($bal, 2)]];
        foreach ($s['books']->entries($s['from'], $s['to']) as $e) {
            foreach ($e['lines'] as [$a, $d, $c]) {
                if (! in_array($a, $money, true)) continue;
                $bal += $d - $c;
                $rows[] = [$e['date'], $e['ref'], trim($e['source'].': '.$e['description'].($e['party'] ? ' - '.$e['party'] : '')), $acc[$a]->name, $d ? round($d, 2) : null, $c ? round($c, 2) : null, round($bal, 2)];
            }
        }
        $rows[] = ['_bold' => 1, '', '', 'Closing balance', '', null, null, round($bal, 2)];

        return $this->report($r, $s, 'Cash book', ['Date', 'Reference', 'Details', 'Account', 'Money in', 'Money out', 'Balance'], $rows, 'cash-book-'.$s['from'].'-to-'.$s['to'],
            'Money in and out of every money account: cash, mobile money, bank and card.');
    }

    /** Cash flow statement (direct method): where money came from and went, by activity. */
    private function cashflowRows(Books $b, string $from, string $to): array
    {
        $acc = $b->accounts();
        $money = $acc->where('is_money', 1)->keys()->all();
        $flow = [];
        foreach ($b->entries($from, $to) as $e) {
            $moves = array_filter($e['lines'], fn ($l) => in_array($l[0], $money, true));
            if (! $moves) continue;
            foreach ($e['lines'] as [$a, $d, $c]) {
                if (in_array($a, $money, true)) continue;
                $flow[$a] = ($flow[$a] ?? 0) + $c - $d;
            }
        }
        $section = function ($a) {
            $k = (string) $a->system_key;
            if (in_array($a->type, ['income', 'expense'], true) || in_array($k, ['ar', 'stock', 'ap', 'tax'], true)) return 'Operating';
            if ($a->type === 'asset') return 'Investing';

            return 'Financing';
        };
        $label = ['Operating' => 'Running the business', 'Investing' => 'Equipment and other assets', 'Financing' => 'Owner and loans'];
        $rows = [];
        $net = 0;
        foreach ($label as $sec => $name) {
            $rows[] = ['_bold' => 1, $name, null];
            $sum = 0;
            foreach ($flow as $a => $v) {
                if (abs($v) < 0.005 || $section($acc[$a]) !== $sec) continue;
                $rows[] = ['   '.$acc[$a]->name, round($v, 2)];
                $sum += $v;
            }
            $rows[] = ['_bold' => 1, 'Net cash from '.strtolower($name), round($sum, 2)];
            $rows[] = ['', null];
            $net += $sum;
        }
        $open = $b->totals(null, CarbonImmutable::parse($from)->subDay()->toDateString());
        $start = array_sum(array_map(fn ($id) => ($open[$id][0] ?? 0) - ($open[$id][1] ?? 0), $money));
        $rows[] = ['_bold' => 1, 'Net change in money', round($net, 2)];
        $rows[] = ['Money at the start', round($start, 2)];
        $rows[] = ['_bold' => 1, 'Money at the end', round($start + $net, 2)];

        return $rows;
    }

    public function cashflow(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);

        return $this->report($r, $s, 'Cash flow '.$s['from'].' to '.$s['to'], ['', 'Amount'], $this->cashflowRows($s['books'], $s['from'], $s['to']),
            'cash-flow-'.$s['from'].'-to-'.$s['to'], 'Money in and out of cash, mobile money, bank and card, grouped by what it was for. Transfers between your own accounts are left out.');
    }

    /** Staff performance: sales, average bill, items, discounts and refunds per cashier and per waiter. */
    public function staff(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);
        $ids = $s['books']->outletIds;
        $names = DB::table('tbl_users')->where('company_id', $t->company->id)->pluck('full_name', 'id');
        $base = fn () => DB::table('tbl_sales as s')->where('s.company_id', $t->company->id)->where('s.del_status', 'Live')->where('s.order_status', 3)
            ->whereIn('s.outlet_id', $ids)->whereBetween('s.sale_date', [$s['from'], $s['to']]);
        $rows = [];
        foreach ($t->isRetail() ? ['user_id' => 'Sold by'] : ['user_id' => 'Cashier (took the payment)', 'waiter_id' => 'Waiter (took the order)'] as $col => $title) {
            $list = $base()->groupBy("s.$col")->selectRaw("s.$col uid, COUNT(*) n, SUM(s.total_payable) total, SUM(s.total_items) items, SUM(s.total_discount_amount) disc, SUM(COALESCE(s.total_refund,0)) refund")
                ->orderByDesc('total')->get();
            if ($list->isEmpty()) continue;
            $rows[] = ['_bold' => 1, $title, null, null, null, null, null, null];
            $all = max(1, (float) $list->sum('total'));
            foreach ($list as $x) {
                $rows[] = ['   '.($names[$x->uid] ?? ($x->uid ? 'Staff #'.$x->uid : 'Not set')), (int) $x->n, round((float) $x->total, 2), round((float) $x->total / max(1, $x->n), 2),
                    (float) $x->items, round((float) $x->disc, 2), round((float) $x->refund, 2), round((float) $x->total / $all * 100, 1)];
            }
            $rows[] = ['', null, null, null, null, null, null, null];
        }

        return $this->report($r, $s, 'Staff performance '.$s['from'].' to '.$s['to'], ['Staff', 'Sales', 'Total sold', $t->isRetail() ? 'Average sale' : 'Average bill', 'Items', 'Discounts given', 'Refunds', '% of sales'], $rows,
            'staff-performance-'.$s['from'].'-to-'.$s['to'], 'Who sold how much. Sales count closed and paid orders.');
    }

    /* ---------------------------------------------------------------- Excel */

    public function exports(Request $r, Tenant $t)
    {
        $s = $this->scope($r, $t);
        $what = (string) $r->query('download', '');
        if ($what === '') return $this->view('exports', $s);
        $c = $t->company->id;
        $ids = $s['books']->outletIds;
        $outlets = DB::table('tbl_outlets')->where('company_id', $c)->pluck('outlet_name', 'id');
        $pm = DB::table('tbl_payment_methods')->where('company_id', $c)->pluck('name', 'id');
        $f = $s['from'];
        $to = $s['to'];
        $name = fn ($w) => $w.'-'.$f.'-to-'.$to.'.xlsx';
        $sales = fn () => DB::table('tbl_sales as s')->leftJoin('tbl_customers as cu', 'cu.id', '=', 's.customer_id')->leftJoin('tbl_users as u', 'u.id', '=', 's.user_id')
            ->where('s.company_id', $c)->where('s.del_status', 'Live')->where('s.order_status', 3)->whereIn('s.outlet_id', $ids)->whereBetween('s.sale_date', [$f, $to]);
        $types = $t->isRetail() ? [1 => 'Counter sale', 2 => 'Counter sale', 3 => 'Delivery'] : [1 => 'Dine in', 2 => 'Take away', 3 => 'Delivery'];

        switch ($what) {
            case 'sales':
                $rows = [['Date', 'Time', 'Sale no', 'Outlet', 'Type', 'Customer', 'Cashier', 'Items', 'Subtotal', 'Discount', 'Tax', 'Delivery/service', 'Total', 'Paid', 'Owed', 'Paid by', 'Refunded']];
                $list = $sales()->orderBy('s.sale_date')->orderBy('s.id')->get(['s.*', 'cu.name as cname', 'u.full_name as uname']);
                $pays = DB::table('tbl_sale_payments')->whereIn('sale_id', $list->pluck('id'))->where('del_status', 'Live')->get()->groupBy('sale_id');
                foreach ($list as $x) {
                    $rows[] = [$x->sale_date, substr((string) $x->date_time, 11, 5), $x->sale_no, $outlets[$x->outlet_id] ?? '', $types[$x->order_type] ?? '', $x->cname, $x->uname, (float) $x->total_items,
                        (float) $x->sub_total, (float) $x->total_discount_amount, (float) $x->vat, (float) $x->delivery_charge_actual_charge, (float) $x->total_payable, (float) $x->paid_amount, (float) $x->due_amount,
                        ($pays[$x->id] ?? collect())->map(fn ($p) => ($pm[$p->payment_id] ?? $p->payment_name ?? 'Other').' '.number_format((float) $p->amount))->implode(', '), (float) $x->total_refund];
                }

                return Xlsx::download($name('sales'), ['Sales' => $rows]);
            case 'items':
                $rows = [['Date', 'Sale no', 'Outlet', 'Item', 'Qty', 'Unit price', 'Discount', 'Total']];
                foreach ($sales()->join('tbl_sales_details as d', 'd.sales_id', '=', 's.id')->where('d.del_status', 'Live')->orderBy('s.sale_date')->orderBy('s.id')
                    ->get(['s.sale_date', 's.sale_no', 's.outlet_id', 'd.menu_name', 'd.qty', 'd.menu_unit_price', 'd.discount_amount', 'd.menu_price_with_discount']) as $x) {
                    $rows[] = [$x->sale_date, $x->sale_no, $outlets[$x->outlet_id] ?? '', $x->menu_name, (float) $x->qty, (float) $x->menu_unit_price, (float) $x->discount_amount, (float) $x->menu_price_with_discount];
                }
                $sum = [['Item', 'Qty', 'Total']];
                foreach ($sales()->join('tbl_sales_details as d', 'd.sales_id', '=', 's.id')->where('d.del_status', 'Live')->groupBy('d.menu_name')
                    ->selectRaw('d.menu_name n, SUM(d.qty) q, SUM(d.menu_price_with_discount) t')->orderByDesc('t')->get() as $x) {
                    $sum[] = [$x->n, (float) $x->q, (float) $x->t];
                }

                return Xlsx::download($name('items-sold'), ['Items by total' => $sum, 'Every item sold' => $rows]);
            case 'purchases':
                $rows = [['Date', 'Reference', 'Outlet', 'Supplier', 'Total', 'Paid', 'Owed', 'Paid by', 'Note']];
                $items = [['Date', 'Reference', 'Ingredient', 'Qty', 'Unit price', 'Total']];
                $list = DB::table('tbl_purchase as p')->leftJoin('tbl_suppliers as su', 'su.id', '=', 'p.supplier_id')->where('p.del_status', 'Live')->whereIn('p.outlet_id', $ids)
                    ->whereBetween('p.date', [$f, $to])->orderBy('p.date')->get(['p.*', 'su.name as sname']);
                foreach ($list as $x) {
                    $rows[] = [$x->date, $x->reference_no, $outlets[$x->outlet_id] ?? '', $x->sname, (float) $x->grand_total, (float) $x->paid, (float) $x->due, $pm[$x->payment_id] ?? '', $x->note];
                }
                foreach (DB::table('tbl_purchase_ingredients as pi')->join('tbl_purchase as p', 'p.id', '=', 'pi.purchase_id')->leftJoin('tbl_ingredients as i', 'i.id', '=', 'pi.ingredient_id')
                    ->whereIn('p.id', $list->pluck('id'))->where('pi.del_status', 'Live')->orderBy('p.date')->get(['p.date', 'p.reference_no', 'i.name', 'pi.quantity_amount', 'pi.unit_price', 'pi.total']) as $x) {
                    $items[] = [$x->date, $x->reference_no, $x->name, (float) $x->quantity_amount, (float) $x->unit_price, (float) $x->total];
                }

                return Xlsx::download($name('purchases'), ['Purchases' => $rows, 'Purchase items' => $items]);
            case 'expenses':
                $rows = [['Date', 'Outlet', 'Expense type', 'Amount', 'Paid by', 'Note']];
                foreach (DB::table('tbl_expenses as e')->leftJoin('tbl_expense_items as i', 'i.id', '=', 'e.category_id')->where('e.del_status', 'Live')->whereIn('e.outlet_id', $ids)
                    ->whereBetween('e.date', [$f, $to])->orderBy('e.date')->get(['e.*', 'i.name as iname']) as $x) {
                    $rows[] = [$x->date, $outlets[$x->outlet_id] ?? '', $x->iname, (float) $x->amount, $pm[$x->payment_id] ?? '', $x->note];
                }

                return Xlsx::download($name('expenses'), ['Expenses' => $rows]);
            case 'payments':
                $cust = [['Date', 'Reference', 'Customer', 'Amount', 'Paid by', 'Note']];
                foreach (DB::table('tbl_customer_due_receives as r')->leftJoin('tbl_customers as cu', 'cu.id', '=', 'r.customer_id')->where('r.company_id', $c)->where('r.del_status', 'Live')
                    ->whereIn('r.outlet_id', $ids)->whereBetween('r.only_date', [$f, $to])->orderBy('r.only_date')->get(['r.*', 'cu.name as cname']) as $x) {
                    $cust[] = [$x->only_date, $x->reference_no, $x->cname, (float) $x->amount, $pm[$x->payment_id] ?? '', $x->note];
                }
                $sup = [['Date', 'Supplier', 'Amount', 'Paid by', 'Note']];
                foreach (DB::table('tbl_supplier_payments as p')->leftJoin('tbl_suppliers as su', 'su.id', '=', 'p.supplier_id')->where('p.del_status', 'Live')->whereIn('p.outlet_id', $ids)
                    ->whereBetween('p.date', [$f, $to])->orderBy('p.date')->get(['p.*', 'su.name as sname']) as $x) {
                    $sup[] = [$x->date, $x->sname, (float) $x->amount, $pm[$x->payment_id] ?? '', $x->note];
                }

                return Xlsx::download($name('payments'), ['From customers' => $cust, 'To suppliers' => $sup]);
            case 'books':
                $b = $s['books'];
                $strip = fn ($rows) => $rows;
                $tb = [['Code', 'Account', 'Debit', 'Credit']];
                foreach ($b->totals(null, $to) as $id => [$d, $cr]) {
                    $a = $b->accounts()[$id];
                    $n = $d - $cr;
                    if (abs($n) >= 0.005) $tb[] = [$a->code, $a->name, $n > 0 ? round($n, 2) : null, $n < 0 ? round(-$n, 2) : null];
                }
                $acc = $b->accounts();
                $j = [['Date', 'Reference', 'Type', 'Description', 'Account', 'Debit', 'Credit']];
                foreach ($b->entries($f, $to) as $e) {
                    foreach ($e['lines'] as [$a, $d, $cr]) $j[] = [$e['date'], $e['ref'], $e['source'], trim($e['description'].($e['party'] ? ' - '.$e['party'] : '')), $acc[$a]->name ?? '', $d ? round($d, 2) : null, $cr ? round($cr, 2) : null];
                }

                return Xlsx::download('accounts-'.$f.'-to-'.$to.'.xlsx', [
                    'Profit and loss' => array_merge([['Profit and loss '.$f.' to '.$to, '']], $strip($this->pnlRows($b, $f, $to))),
                    'Balance sheet' => array_merge([['Balance sheet at '.$to, '']], $strip($this->balanceRows($b, $to))),
                    'Cash flow' => array_merge([['Cash flow '.$f.' to '.$to, '']], $this->cashflowRows($b, $f, $to)),
                    'Trial balance' => $tb,
                    'Journal' => $j,
                ]);
        }
        abort(404);
    }
}
