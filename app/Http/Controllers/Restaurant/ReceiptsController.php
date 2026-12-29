<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Paperwork;
use App\Support\Pdf;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sales → E-receipts: any sale as a PDF receipt, sent by email or as a WhatsApp link. */
class ReceiptsController extends Controller
{
    private function sale(Tenant $t, int $id): object
    {
        abort_unless($t->can('view', 123), 403, 'Your role does not allow sales. Ask the owner to give you access to Sales.');
        $s = DB::table('tbl_sales')->where('company_id', $t->company->id)->where('id', $id)->where('del_status', 'Live')->first();
        abort_unless($s, 404);

        return $s;
    }

    public function index(Request $r, Tenant $t)
    {
        abort_unless($t->can('view', 123), 403, 'Your role does not allow sales. Ask the owner to give you access to Sales.');
        $q = trim((string) $r->query('q'));
        $day = $r->query('date') && preg_match('/^\d{4}-\d{2}-\d{2}$/', $r->query('date')) ? $r->query('date') : null;
        $rows = DB::table('tbl_sales as s')->leftJoin('tbl_customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.company_id', $t->company->id)->where('s.del_status', 'Live')
            ->when($t->outletId, fn ($w) => $w->where('s.outlet_id', $t->outletId))
            ->when($r->boolean('credit'), fn ($w) => $w->where('s.due_amount', '>', 0))
            ->when($day, fn ($w) => $w->where('s.sale_date', $day))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('s.sale_no', 'like', "%$q%")->orWhere('c.name', 'like', "%$q%")->orWhere('c.phone', 'like', "%$q%")))
            ->orderByDesc('s.id')->limit(100)
            ->get(['s.id', 's.sale_no', 's.sale_date', 's.date_time', 's.total_payable', 's.due_amount', 'c.name as customer', 'c.phone', 'c.email']);
        $rows->each(function ($s) { $s->link = Paperwork::link('sale', $s->id); });

        return view('restaurant.receipts.index', ['rows' => $rows, 'q' => $q, 'day' => $day, 'company' => $t->company, 'tab' => $r->boolean('credit') ? 'credit' : 'all', 'canPayments' => $t->can('view', 151)]);
    }

    /** Money customers paid later towards what they owe (Credit payments), each with its receipt. */
    public function payments(Request $r, Tenant $t)
    {
        $this->needPayments($t);
        $q = trim((string) $r->query('q'));
        $day = $r->query('date') && preg_match('/^\d{4}-\d{2}-\d{2}$/', $r->query('date')) ? $r->query('date') : null;
        $rows = DB::table('tbl_customer_due_receives as p')->leftJoin('tbl_customers as c', 'c.id', '=', 'p.customer_id')->leftJoin('tbl_payment_methods as m', 'm.id', '=', 'p.payment_id')
            ->where('p.company_id', $t->company->id)->where('p.del_status', 'Live')
            ->when($t->outletId, fn ($w) => $w->where('p.outlet_id', $t->outletId))
            ->when($day, fn ($w) => $w->where('p.only_date', $day))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('p.reference_no', 'like', "%$q%")->orWhere('c.name', 'like', "%$q%")->orWhere('c.phone', 'like', "%$q%")))
            ->orderByDesc('p.id')->limit(100)->get(['p.id', 'p.reference_no', 'p.only_date', 'p.amount', 'c.name as customer', 'c.phone', 'c.email', 'm.name as method']);
        $rows->each(function ($s) { $s->link = Paperwork::link('due', $s->id); });

        return view('restaurant.receipts.payments', ['rows' => $rows, 'q' => $q, 'day' => $day, 'company' => $t->company, 'tab' => 'payments', 'canPayments' => true, 'canSales' => $t->can('view', 123)]);
    }

    public function paymentPdf(Request $r, Tenant $t, int $id)
    {
        [$bytes, $name] = Paperwork::duePdf($this->payment($t, $id));

        return Pdf::response($bytes, $name, (bool) $r->query('download'));
    }

    public function paymentEmail(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $p = $this->payment($t, $id);
        $v = $r->validate(['to' => ['required', 'email', 'max:120']]);
        [$bytes, $name] = Paperwork::duePdf($p);
        $err = Paperwork::email($t->company, $v['to'], 'Payment receipt '.$p->reference_no.' from '.$t->company->business_name,
            "Hello,\n\nThank you for your payment. Your receipt ".$p->reference_no.' is attached.', $bytes, $name);

        return $err !== null ? back()->withErrors(['to' => 'The receipt was not sent: '.$err]) : back()->with('ok', 'Payment receipt '.$p->reference_no.' was emailed to '.$v['to'].'.');
    }

    private function needPayments(Tenant $t): void
    {
        abort_unless($t->can('view', 151), 403, 'Your role does not allow credit payments. Ask the owner to give you access.');
    }

    private function payment(Tenant $t, int $id): object
    {
        $p = DB::table('tbl_customer_due_receives')->where('company_id', $t->company->id)->where('id', $id)->where('del_status', 'Live')->first() ?? abort(404);
        if (! $p->gk_doc_id || ! $t->can('view', 920)) $this->needPayments($t);   // staff who see the invoice may print its receipts

        return $p;
    }

    public function pdf(Request $r, Tenant $t, int $id)
    {
        [$bytes, $name] = Paperwork::salePdf($this->sale($t, $id));

        return Pdf::response($bytes, $name, (bool) $r->query('download'));
    }

    public function email(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $s = $this->sale($t, $id);
        $v = $r->validate(['to' => ['required', 'email', 'max:120']]);
        [$bytes, $name] = Paperwork::salePdf($s);
        $err = Paperwork::email($t->company, $v['to'], 'Your receipt '.$s->sale_no.' from '.$t->company->business_name,
            "Hello,\n\nThank you for your purchase. Your receipt ".$s->sale_no.' is attached.', $bytes, $name);
        if ($err !== null) return back()->withErrors(['to' => 'The receipt was not sent: '.$err]);
        if ($s->customer_id) {
            DB::table('tbl_customers')->where('id', $s->customer_id)->where('company_id', $t->company->id)->where(fn ($w) => $w->whereNull('email')->orWhere('email', ''))->update(['email' => $v['to']]);
        }

        return back()->with('ok', 'Receipt '.$s->sale_no.' was emailed to '.$v['to'].'.');
    }
}
