<?php

namespace App\Services;

use App\Http\Controllers\Restaurant\DocumentsController;
use App\Models\PlatformSetting;
use App\Services\Messaging\PlatformMailer;
use App\Support\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * PDFs of a business's paperwork (e-receipts, quotations, invoices, LPOs), the private links customers and
 * suppliers open from WhatsApp, and sending them by email with the PDF attached.
 */
class Paperwork
{
    private const COLOR = ['quote' => '#1d4ed8', 'invoice' => '#0b7a4b', 'lpo' => '#9a3412'];

    private static function company(int $id): object
    {
        return DB::table('tbl_companies')->where('id', $id)->first() ?? abort(404);
    }

    private static function biz(object $company, ?object $outlet): array
    {
        $tin = $company->tax_registration_no ? ($company->tax_title ?: 'TIN').': '.$company->tax_registration_no : null;

        return ['name' => $company->business_name, 'lines' => [$outlet->address ?? $company->address, trim(($outlet->phone ?? $company->phone).(! empty($outlet->email) ? ' · '.$outlet->email : '')), $tin]];
    }

    private static function money(object $company): \Closure
    {
        $dp = (int) ($company->precision ?? 0);

        return fn ($v) => number_format((float) $v, $dp);
    }

    private static function qty($q): string
    {
        return rtrim(rtrim(number_format((float) $q, 3), '0'), '.');
    }

    /** @return array{0:string,1:string} PDF bytes and file name of a quotation, invoice or LPO */
    public static function docPdf(object $d): array
    {
        $company = self::company($d->company_id);
        $outlet = DB::table('tbl_outlets')->where('id', $d->outlet_id)->first();
        $fmt = self::money($company);
        $cur = $company->currency ?: 'UGX';
        $label = DocumentsController::LABEL[$d->kind];
        $items = DB::table('gk_doc_items')->where('doc_id', $d->id)->orderBy('id')->get()
            ->map(fn ($i) => [$i->name, self::qty($i->qty), $fmt($i->price), $fmt($i->total)])->all();
        Dues::settle([$d]);
        $totals = [['Subtotal', $fmt($d->subtotal)]];
        if ((float) $d->discount) $totals[] = ['Discount', '-'.$fmt($d->discount)];
        if ((float) $d->tax) $totals[] = ['Tax ('.self::qty($d->tax_percent).'%)', $fmt($d->tax)];
        $totals[] = ['Total', $cur.' '.$fmt($d->total), true];
        if ($d->kind === 'invoice' && (float) $d->paid) {
            $totals[] = ['Paid', $fmt($d->paid)];
            $totals[] = ['Balance', $cur.' '.$fmt($d->total - $d->paid), true];
        }
        $date = fn ($v) => $v ? Carbon::parse($v)->format('j M Y') : null;
        $status = DocumentsController::status($d);
        $p = [
            'title' => $d->kind === 'lpo' ? 'Purchase order' : $label, 'number' => $d->number,
            'meta' => ['Date' => $date($d->doc_date), ['quote' => 'Valid until', 'invoice' => 'Due', 'lpo' => 'Deliver by'][$d->kind] => $date($d->due_date)] + ($d->kind === 'lpo' ? ['LPO' => 'Local Purchase Order'] : []),
            'stamp' => in_array($status, ['paid', 'cancelled'], true) ? $status : null,
            'to_label' => ['quote' => 'Prepared for', 'invoice' => 'Bill to', 'lpo' => 'Supplier'][$d->kind],
            'to' => [$d->customer_name, $d->customer_phone, $d->customer_email ?? '', $d->customer_address],
            'items' => $items, 'totals' => $totals, 'notes' => $d->notes,
            'sign' => $d->kind === 'lpo' ? ['Authorised by (name, signature and stamp)', 'Received by supplier (name and signature)'] : null,
            'footer' => $d->kind === 'lpo' ? 'Please quote '.$d->number.' on your delivery note and invoice.' : self::footer($company, 'Thank you for your business.'),
        ];
        $bytes = Pdf::make('pdf.document', ['p' => $p, 'biz' => self::biz($company, $outlet), 'logo' => Pdf::logo($company->invoice_logo), 'cur' => $cur, 'color' => self::COLOR[$d->kind]]);

        return [$bytes, $d->number.'-'.$company->business_name.'.pdf'];
    }

    /** @return array{0:string,1:string} PDF bytes and file name of a sale's e-receipt */
    public static function salePdf(object $sale): array
    {
        $company = self::company($sale->company_id);
        $outlet = DB::table('tbl_outlets')->where('id', $sale->outlet_id)->first();
        $fmt = self::money($company);
        $cur = $company->currency ?: 'UGX';
        $items = DB::table('tbl_sales_details')->where('sales_id', $sale->id)->where('del_status', 'Live')->orderBy('id')->get()
            ->map(fn ($i) => [$i->menu_name.($i->menu_note ? ' ('.$i->menu_note.')' : ''), self::qty($i->qty), $fmt($i->menu_unit_price), $fmt($i->menu_price_with_discount)])->all();
        $customer = $sale->customer_id ? DB::table('tbl_customers')->where('id', $sale->customer_id)->first() : null;
        $method = $sale->payment_method_id ? DB::table('tbl_payment_methods')->where('id', $sale->payment_method_id)->value('name') : null;
        $waiter = $sale->waiter_id ? DB::table('tbl_users')->where('id', $sale->waiter_id)->value('full_name') : null;
        $table = $sale->table_id ? DB::table('tbl_tables')->where('id', $sale->table_id)->value('name') : null;
        $totals = [['Subtotal', $fmt($sale->sub_total)]];
        if ((float) $sale->total_discount_amount) $totals[] = ['Discount', '-'.$fmt($sale->total_discount_amount)];
        if ((float) $sale->vat) $totals[] = [$company->tax_title ?: 'Tax', $fmt($sale->vat)];
        if ((float) $sale->delivery_charge_actual_charge) $totals[] = ['Delivery / service', $fmt($sale->delivery_charge_actual_charge)];
        if ((float) $sale->tips_amount_actual_charge) $totals[] = ['Tips', $fmt($sale->tips_amount_actual_charge)];
        $totals[] = ['TOTAL', $cur.' '.$fmt($sale->total_payable), true];
        if ((float) $sale->paid_amount) $totals[] = ['Paid'.($method ? ' ('.$method.')' : ''), $fmt($sale->paid_amount)];
        if ((float) $sale->given_amount > (float) $sale->paid_amount) $totals[] = ['Change', $fmt($sale->change_amount)];
        $credit = (float) $sale->due_amount > 0;
        if ($credit) {
            if (! (float) $sale->paid_amount) $totals[] = ['Paid', $fmt(0)];
            $totals[] = ['Owed on this receipt', $cur.' '.$fmt($sale->due_amount), true];
            $all = $customer ? self::balance($customer->id, $sale->outlet_id) : 0;
            if ($all > (float) $sale->due_amount + 0.005) $totals[] = ['Total balance', $cur.' '.$fmt($all), true];
        }
        $s = [
            'title' => $credit ? 'CREDIT RECEIPT' : 'RECEIPT', 'credit' => $credit,
            'number' => $sale->sale_no, 'date' => Carbon::parse($sale->date_time ?: $sale->sale_date)->format('j M Y, H:i'),
            'meta' => ['Customer' => $customer && $customer->name !== 'Walk-in Customer' ? $customer->name : null, 'Table' => $table, 'Served by' => $waiter,
                'Type' => (($company->gk_business_type ?? '') === 'retail' ? [3 => 'Delivery'] : [1 => 'Dine in', 2 => 'Take away', 3 => 'Delivery'])[(int) $sale->order_type] ?? null],
            'items' => $items, 'totals' => $totals,
            'footer' => self::footer($company, 'Thank you. Please come again!'),
        ];
        $bytes = Pdf::make('pdf.receipt', ['s' => $s, 'biz' => self::biz($company, $outlet), 'logo' => Pdf::logo($company->invoice_logo), 'platform' => PlatformSetting::read('platform_name')], 'receipt',
            ($credit ? 92 : 75) + 9 * count($items) + 5 * count($totals) + 4 * count(array_filter($s['meta'])) + ($company->invoice_logo ? 18 : 0));

        return [$bytes, 'Receipt-'.$sale->sale_no.'.pdf'];
    }

    /** What a customer owes an outlet: an opening balance, sales on credit and invoices less what they paid later. With $upTo, as it was right after that payment. */
    public static function balance(int $customer, int $outlet, ?object $upTo = null): float
    {
        $when = $upTo ? ($upTo->date ?: $upTo->only_date.' 23:59:59') : null;
        $sales = DB::table('tbl_sales')->where('customer_id', $customer)->where('outlet_id', $outlet)->where('del_status', 'Live')->where('order_status', 3)
            ->when($when, fn ($q) => $q->whereRaw('COALESCE(date_time, sale_date) <= ?', [$when]))->sum('due_amount');
        require_once resource_path('gk/dues.php');
        $sales += DB::table('gk_docs')->whereRaw(gk_invoiced_where($outlet))->where('customer_id', $customer)->when($when, fn ($q) => $q->where('created_at', '<=', $when))->sum('total');
        $sales += DB::table('gk_opening_balances')->whereRaw(gk_opening_where('customer', $outlet))->where('person_id', $customer)->when($when, fn ($q) => $q->where('created_at', '<=', $when))->sum('amount');
        $paid = DB::table('tbl_customer_due_receives')->where('customer_id', $customer)->where('outlet_id', $outlet)->where('del_status', 'Live')
            ->when($upTo, fn ($q) => $q->where(fn ($w) => $w->whereRaw("COALESCE(NULLIF(date, ''), only_date) < ?", [$upTo->date ?: $upTo->only_date])->orWhere(fn ($x) => $x->whereRaw("COALESCE(NULLIF(date, ''), only_date) = ?", [$upTo->date ?: $upTo->only_date])->where('id', '<=', $upTo->id))))->sum('amount');

        return round((float) $sales - (float) $paid, 2);
    }

    /** @return array{0:string,1:string} PDF bytes and file name of the receipt for a payment by a credit customer */
    public static function duePdf(object $p): array
    {
        $company = self::company($p->company_id);
        $outlet = DB::table('tbl_outlets')->where('id', $p->outlet_id)->first();
        $fmt = self::money($company);
        $cur = $company->currency ?: 'UGX';
        $customer = DB::table('tbl_customers')->where('id', $p->customer_id)->first();
        $after = self::balance($p->customer_id, $p->outlet_id, $p);
        $s = [
            'number' => $p->reference_no, 'date' => Carbon::parse($p->only_date ?: $p->date)->format('j M Y'),
            'meta' => ['Received from' => $customer->name ?? null, 'Phone' => $customer->phone ?? null,
                'Paid by' => DB::table('tbl_payment_methods')->where('id', $p->payment_id)->value('name'),
                'Received by' => DB::table('tbl_users')->where('id', $p->user_id)->value('full_name'), 'Note' => $p->note],
            'totals' => [['Balance before', $fmt($after + $p->amount)], ['PAID', $cur.' '.$fmt($p->amount), true],
                $after < 0 ? ['Paid in advance', $cur.' '.$fmt(-$after), true] : ['Balance left', $cur.' '.$fmt($after), true]],
        ];
        $bytes = Pdf::make('pdf.payment', ['s' => $s, 'biz' => self::biz($company, $outlet), 'logo' => Pdf::logo($company->invoice_logo), 'platform' => PlatformSetting::read('platform_name')], 'receipt',
            88 + 4 * count(array_filter($s['meta'])) + ($company->invoice_logo ? 18 : 0));

        return [$bytes, 'Payment-'.$p->reference_no.'.pdf'];
    }

    /** @return array{0:string,1:string} PDF bytes and file name of a hotel guest's bill (room, extras, restaurant) */
    public static function stayPdf(object $b): array
    {
        $company = self::company($b->company_id);
        $outlet = DB::table('tbl_outlets')->where('id', $b->outlet_id)->first();
        $fmt = self::money($company);
        $cur = $company->currency ?: 'UGX';
        $bill = (new Hotel($company, (int) $b->outlet_id))->bill($b);
        $items = $bill['rooms']->map(fn ($r) => [trim(($r->number ? 'Room '.$r->number.', ' : '').$r->type).' (nights)', self::qty($bill['nights']), $fmt($r->rate), $fmt($r->rate * $bill['nights'])])
            ->concat($bill['extras']->map(fn ($e) => [$e->name, self::qty($e->qty), $fmt($e->price), $fmt($e->qty * $e->price)]))
            ->concat($bill['sales']->map(fn ($s) => ['Restaurant and bar, bill '.$s->sale_no.', '.Carbon::parse($s->sale_date)->format('j M'), '1', $fmt($s->due_amount), $fmt($s->due_amount)]))->all();
        $totals = $bill['discount'] ? [['Discount', '-'.$fmt($bill['discount'])]] : [];
        $totals[] = ['Total', $cur.' '.$fmt($bill['total']), true];
        foreach ($bill['payments'] as $p) $totals[] = [($p->amount < 0 ? 'Given back ' : 'Paid ').Carbon::parse($p->pay_date)->format('j M').($p->method ? ' ('.$p->method.')' : ''), $fmt(abs($p->amount))];
        $totals[] = ['Balance', $cur.' '.$fmt($bill['balance']), true];
        $day = fn ($d) => Carbon::parse($d)->format('j M Y');
        $p = ['title' => 'Guest bill', 'number' => $b->ref, 'meta' => ['Date' => $day($b->closed_on ?: today()), 'Arrival' => $day($b->arrival), 'Departure' => $day($b->departure), 'Guests' => $b->adults + $b->children],
            'stamp' => in_array($b->status, ['cancelled', 'no_show'], true) ? 'cancelled' : ($bill['balance'] <= 0 && $bill['total'] > 0 ? 'paid' : null), 'to_label' => 'Guest', 'to' => [$b->guest_name, $b->guest_phone, $b->guest_email, $b->address],
            'items' => $items, 'totals' => $totals, 'notes' => null, 'sign' => null, 'footer' => in_array($company->invoice_footer, [null, '', 'Thank you for dining with us!'], true) ? 'Thank you for staying with us.' : $company->invoice_footer];

        return [Pdf::make('pdf.document', ['p' => $p, 'biz' => self::biz($company, $outlet), 'logo' => Pdf::logo($company->invoice_logo), 'cur' => $cur, 'color' => self::COLOR['invoice']]), 'Bill-'.$b->ref.'.pdf'];
    }

    /** A private link to the PDF, safe to send on WhatsApp: it only opens with its signature, for 180 days. */
    public static function link(string $type, int $id): string
    {
        return URL::temporarySignedRoute('paper.public', now()->addDays(180), ['type' => $type, 'id' => $id]);
    }

    /** Emails the PDF; returns null when sent, or the reason it was not. */
    public static function email(object $company, string $to, string $subject, string $message, string $bytes, string $name): ?string
    {
        $reply = $company->owner_email ?? null;
        $body = '<p>'.nl2br(e($message)).'</p><p style="color:#667">'.e($company->business_name).($company->phone ? ' · '.e($company->phone) : '').'</p>';

        return app(PlatformMailer::class)->send($to, $subject, $body, [[$bytes, $name]], $reply ?: null, $company->business_name);
    }

    /** The business's own closing words; a shop that still has the restaurant ones thanks for shopping, like its till. */
    private static function footer(object $company, string $else): string
    {
        $own = (string) $company->invoice_footer;

        return ($company->gk_business_type === 'retail' ? str_replace('dining with us', 'shopping with us', $own) : $own) ?: $else;
    }
}
