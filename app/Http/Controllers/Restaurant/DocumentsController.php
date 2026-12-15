<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Support\Tenant;
use App\Support\Xlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Sales → Quotations and Invoices: documents for customers outside the till (catering, events,
 * wholesale orders). A quote turns into an invoice; invoices take payments. Invoices and their
 * payments go into Accounts by themselves (see Books).
 */
class DocumentsController extends Controller
{
    public const KINDS = ['quotes' => 'quote', 'invoices' => 'invoice', 'lpos' => 'lpo'];

    public const LABEL = ['quote' => 'Quotation', 'invoice' => 'Invoice', 'lpo' => 'LPO'];

    public const PLURAL = ['quote' => 'quotes', 'invoice' => 'invoices', 'lpo' => 'lpos'];

    /** Quotations and invoices need Sales; LPOs (purchase orders to suppliers) need Purchases. */
    private function guard(Tenant $t, ?string $kind = null): void
    {
        $ok = $kind === 'lpo' ? $t->can('view', 106) : ($kind ? $t->can('view', 123) : ($t->can('view', 123) || $t->can('view', 106)));
        abort_unless($ok, 403, $kind === 'lpo' ? 'Your role does not allow purchases. Ask the owner to give you access to Purchases.' : 'Your role does not allow sales documents. Ask the owner to give you access to Sales.');
    }

    private function doc(Tenant $t, int $id): object
    {
        $d = DB::table('gk_docs')->where('company_id', $t->company->id)->where('id', $id)->where('del_status', 'Live')->first();
        abort_unless($d, 404);
        $this->guard($t, $d->kind);

        return $d;
    }

    /** Invoice status from what was paid; quotes keep the status they were given. */
    public static function status(object $d): string
    {
        if ($d->kind !== 'invoice' || $d->status === 'cancelled') return $d->status;
        if ((float) $d->paid >= (float) $d->total - 0.005) return 'paid';

        return (float) $d->paid > 0 ? 'part paid' : (($d->due_date && $d->due_date < now()->toDateString()) ? 'overdue' : 'unpaid');
    }

    public function index(Request $r, Tenant $t, string $plural)
    {
        $kind = self::KINDS[$plural] ?? abort(404);
        $this->guard($t, $kind);
        $q = trim((string) $r->query('q'));
        $rows = DB::table('gk_docs')->where('company_id', $t->company->id)->where('kind', $kind)->where('del_status', 'Live')
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('number', 'like', "%$q%")->orWhere('customer_name', 'like', "%$q%")->orWhere('customer_phone', 'like', "%$q%")))
            ->orderByDesc('doc_date')->orderByDesc('id')->limit(500)->get();
        if ($r->query('export') === 'xlsx') {
            $x = [[self::LABEL[$kind], 'Date', ['quote' => 'Valid until', 'invoice' => 'Due', 'lpo' => 'Deliver by'][$kind], $kind === 'lpo' ? 'Supplier' : 'Customer', 'Phone', 'Subtotal', 'Discount', 'Tax', 'Total', 'Paid', 'Balance', 'Status']];
            foreach ($rows as $d) {
                $x[] = [$d->number, $d->doc_date, $d->due_date, $d->customer_name, $d->customer_phone, (float) $d->subtotal, (float) $d->discount, (float) $d->tax, (float) $d->total,
                    (float) $d->paid, (float) $d->total - (float) $d->paid, self::status($d)];
            }

            return Xlsx::download($plural.'-'.now()->toDateString().'.xlsx', [ucfirst($plural) => $x]);
        }
        $open = $kind === 'invoice' ? $rows->filter(fn ($d) => ! in_array(self::status($d), ['paid', 'cancelled'], true))->sum(fn ($d) => $d->total - $d->paid) : null;

        return view('restaurant.documents.index', ['kind' => $kind, 'plural' => $plural, 'rows' => $rows, 'q' => $q, 'open' => $open, 'company' => $t->company]);
    }

    public function create(Request $r, Tenant $t, string $plural)
    {
        $kind = self::KINDS[$plural] ?? abort(404);
        $this->guard($t, $kind);

        return $this->form($t, $kind, null);
    }

    public function edit(Tenant $t, int $id)
    {
        $this->guard($t);
        $d = $this->doc($t, $id);
        abort_if($d->kind === 'invoice' && (float) $d->paid > 0, 403, 'This invoice has payments, so it cannot be changed. Cancel it and make a new one.');
        abort_if($d->status === 'converted', 403, 'This quotation is already an invoice.');

        return $this->form($t, $d->kind, $d);
    }

    private function form(Tenant $t, string $kind, ?object $d)
    {
        $c = $t->company->id;

        return view('restaurant.documents.form', [
            'kind' => $kind, 'doc' => $d, 'company' => $t->company,
            'items' => $d ? DB::table('gk_doc_items')->where('doc_id', $d->id)->orderBy('id')->get() : collect(),
            'menu' => $kind === 'lpo'
                ? DB::table('tbl_ingredients')->where('company_id', $c)->where('del_status', 'Live')->orderBy('name')->get(['id', 'name', 'purchase_price as sale_price'])
                : DB::table('tbl_food_menus')->where('company_id', $c)->where('del_status', 'Live')->orderBy('name')->get(['id', 'name', 'sale_price']),
            'customers' => DB::table($kind === 'lpo' ? 'tbl_suppliers' : 'tbl_customers')->where('company_id', $c)->where('del_status', 'Live')->orderBy('name')->limit(2000)->get(['id', 'name', 'phone', 'address', 'email']),
        ]);
    }

    public function store(Request $r, Tenant $t, ?string $plural = null, ?int $id = null): RedirectResponse
    {
        $this->guard($t);
        $old = $id ? $this->doc($t, $id) : null;
        $kind = $old ? $old->kind : (self::KINDS[$plural] ?? abort(404));
        $this->guard($t, $kind);
        if ($old) {
            abort_if(($old->kind === 'invoice' && (float) $old->paid > 0) || $old->status === 'converted', 403);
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
        $sub = array_sum(array_column($lines, 'total'));
        $disc = min($sub, round((float) ($d['discount'] ?? 0), 2));
        $tax = round(($sub - $disc) * (float) ($d['tax_percent'] ?? 0) / 100, 2);
        $customerId = ! empty($d['customer_id']) && DB::table($kind === 'lpo' ? 'tbl_suppliers' : 'tbl_customers')->where('company_id', $t->company->id)->where('id', $d['customer_id'])->exists() ? (int) $d['customer_id'] : null;
        $values = [
            'doc_date' => $d['doc_date'], 'due_date' => $d['due_date'] ?? null, 'customer_id' => $kind === 'lpo' ? null : $customerId, 'supplier_id' => $kind === 'lpo' ? $customerId : null,
            'customer_name' => $d['customer_name'], 'customer_phone' => (string) ($d['customer_phone'] ?? ''), 'customer_email' => (string) ($d['customer_email'] ?? ''), 'customer_address' => (string) ($d['customer_address'] ?? ''), 'notes' => $d['notes'] ?? null,
            'subtotal' => $sub, 'discount' => $disc, 'tax_percent' => (float) ($d['tax_percent'] ?? 0), 'tax' => $tax, 'total' => $sub - $disc + $tax, 'updated_at' => now(),
        ];
        $docId = DB::transaction(function () use ($old, $values, $lines, $kind, $t) {
            if ($old) {
                DB::table('gk_docs')->where('id', $old->id)->update($values);
                DB::table('gk_doc_items')->where('doc_id', $old->id)->delete();
                $id = $old->id;
            } else {
                $id = DB::table('gk_docs')->insertGetId($values + ['company_id' => $t->company->id, 'outlet_id' => $t->outletId, 'kind' => $kind,
                    'number' => $this->nextNumber($t->company->id, $kind), 'status' => $kind === 'invoice' ? 'unpaid' : 'open', 'user_id' => $t->user->id, 'created_at' => now()]);
            }
            foreach ($lines as $l) DB::table('gk_doc_items')->insert($l + ['doc_id' => $id]);

            return $id;
        });

        return redirect()->route('docs.show', $docId)->with('ok', self::LABEL[$kind].' saved.');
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
        $this->guard($t);
        $d = $this->doc($t, $id);
        $outlet = DB::table('tbl_outlets')->where('id', $d->outlet_id ?: $t->outletId)->first();

        return view($r->query('print') ? 'restaurant.documents.print' : 'restaurant.documents.show', [
            'doc' => $d, 'company' => $t->company, 'outlet' => $outlet, 'status' => self::status($d),
            'items' => DB::table('gk_doc_items')->where('doc_id', $d->id)->orderBy('id')->get(),
            'payments' => DB::table('gk_doc_payments as p')->leftJoin('tbl_payment_methods as m', 'm.id', '=', 'p.payment_method_id')
                ->where('p.doc_id', $d->id)->where('p.del_status', 'Live')->orderBy('p.pay_date')->get(['p.*', 'm.name as method']),
            'methods' => DB::table('tbl_payment_methods')->where('company_id', $t->company->id)->where('del_status', 'Live')->orderBy('order_by')->orderBy('id')->get(['id', 'name']),
            'linked' => DB::table('gk_docs')->where('company_id', $t->company->id)->where('del_status', 'Live')
                ->where(fn ($q) => $q->where('from_doc_id', $d->id)->orWhere('id', $d->from_doc_id ?: 0))->first(),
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
        $this->guard($t);
        $q = $this->doc($t, $id);
        abort_unless($q->kind === 'quote' && $q->status !== 'converted', 403);
        $newId = DB::transaction(function () use ($q, $t) {
            $row = (array) $q;
            unset($row['id']);
            $new = DB::table('gk_docs')->insertGetId(array_merge($row, ['kind' => 'invoice', 'number' => $this->nextNumber($t->company->id, 'invoice'), 'doc_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(), 'status' => 'unpaid', 'paid' => 0, 'from_doc_id' => $q->id, 'user_id' => $t->user->id, 'created_at' => now(), 'updated_at' => now()]));
            foreach (DB::table('gk_doc_items')->where('doc_id', $q->id)->get() as $it) {
                $it = (array) $it;
                unset($it['id']);
                DB::table('gk_doc_items')->insert(['doc_id' => $new] + $it);
            }
            DB::table('gk_docs')->where('id', $q->id)->update(['status' => 'converted', 'updated_at' => now()]);

            return $new;
        });

        return redirect()->route('docs.show', $newId)->with('ok', 'Invoice made from quotation '.$q->number.'.');
    }

    public function setStatus(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $this->guard($t);
        $d = $this->doc($t, $id);
        $allowed = ['quote' => ['open', 'accepted', 'declined'], 'invoice' => ['cancelled', 'unpaid'], 'lpo' => ['open', 'received', 'cancelled']][$d->kind];
        $s = $r->validate(['status' => ['required', Rule::in($allowed)]])['status'];
        abort_if($d->kind === 'invoice' && $s === 'cancelled' && (float) $d->paid > 0, 403, 'Remove the payments before cancelling this invoice.');
        abort_if($d->status === 'converted', 403);
        DB::table('gk_docs')->where('id', $d->id)->update(['status' => $s, 'updated_at' => now()]);

        return back()->with('ok', self::LABEL[$d->kind].' marked '.$s.'.');
    }

    public function pay(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $this->guard($t);
        $d = $this->doc($t, $id);
        abort_unless($d->kind === 'invoice' && $d->status !== 'cancelled', 403);
        $p = $r->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'pay_date' => ['required', 'date'],
            'payment_method_id' => ['required', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $t->company->id)],
            'note' => ['nullable', 'string', 'max:190'],
        ]);
        $left = round((float) $d->total - (float) $d->paid, 2);
        if ($p['amount'] > $left + 0.005) return back()->withErrors(['amount' => 'That is more than the balance of '.number_format($left).'.']);
        DB::transaction(function () use ($d, $p, $t) {
            DB::table('gk_doc_payments')->insert(['doc_id' => $d->id, 'company_id' => $t->company->id, 'pay_date' => $p['pay_date'], 'amount' => round($p['amount'], 2),
                'payment_method_id' => $p['payment_method_id'], 'note' => (string) ($p['note'] ?? ''), 'user_id' => $t->user->id, 'created_at' => now()]);
            $this->refreshPaid($d->id);
        });

        return back()->with('ok', 'Payment recorded.');
    }

    public function unpay(Tenant $t, int $id, int $payment): RedirectResponse
    {
        $this->guard($t);
        abort_unless($t->user->isAdmin(), 403, 'Only the owner can remove payments.');
        $d = $this->doc($t, $id);
        DB::table('gk_doc_payments')->where('doc_id', $d->id)->where('id', $payment)->update(['del_status' => 'Deleted']);
        $this->refreshPaid($d->id);

        return back()->with('ok', 'Payment removed.');
    }

    private function refreshPaid(int $docId): void
    {
        $paid = (float) DB::table('gk_doc_payments')->where('doc_id', $docId)->where('del_status', 'Live')->sum('amount');
        $d = DB::table('gk_docs')->where('id', $docId)->first();
        DB::table('gk_docs')->where('id', $docId)->update(['paid' => $paid, 'status' => $d->status === 'cancelled' ? 'cancelled' : ($paid >= (float) $d->total - 0.005 ? 'paid' : ($paid > 0 ? 'part paid' : 'unpaid')), 'updated_at' => now()]);
    }

    public function destroy(Tenant $t, int $id): RedirectResponse
    {
        $this->guard($t);
        abort_unless($t->user->isAdmin(), 403, 'Only the owner can delete.');
        $d = $this->doc($t, $id);
        abort_if((float) $d->paid > 0, 403, 'This invoice has payments. Remove them first.');
        DB::table('gk_docs')->where('id', $d->id)->update(['del_status' => 'Deleted']);

        return redirect()->route('docs.index', self::PLURAL[$d->kind])->with('ok', self::LABEL[$d->kind].' '.$d->number.' deleted.');
    }
}
