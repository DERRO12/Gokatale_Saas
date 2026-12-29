<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppOrders as WA;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Public WhatsApp order page: gokatale.tech/order/{business} or /order/{business}/{outlet}. */
class OrderController extends Controller
{
    private function find(string $slug, ?int $outletId): array
    {
        $company = DB::table('tbl_companies')->where('slug', $slug)->where('del_status', 'Live')->first();
        abort_unless($company && (int) $company->id !== 1, 404);
        $q = DB::table('tbl_outlets')->where('company_id', $company->id)->where('del_status', 'Live')->where('gk_wa_enabled', 1);
        $outlets = $q->orderBy('id')->get();
        $outlet = $outletId ? $outlets->firstWhere('id', $outletId) : ($outlets->count() === 1 ? $outlets->first() : null);

        return [$company, $outlets, $outlet];
    }

    /** gokatale.tech/<business>: the same page as /order/<business>. */
    public function shop(string $shop): View
    {
        abort_unless((require base_path('bootstrap/legacy.php'))->shopPathFree($shop), 404);

        return $this->show($shop);
    }

    public function show(string $slug, ?int $outlet = null): View
    {
        [$company, $outlets, $o] = $this->find($slug, $outlet);
        $look = WA::look($company);
        $base = ['look' => $look, 'pageLink' => WA::pageLink($company), 'branches' => DB::table('tbl_outlets')->where('company_id', $company->id)->where('del_status', 'Live')->orderBy('id')->get(['id', 'outlet_name', 'address', 'phone', 'gk_wa_number'])];
        $open = (int) $company->is_active === 1 && $company->is_block_all_user !== 'Yes';
        if (! $o) {
            abort_if($outlet !== null, 404);   // a branch that is not taking orders
            if ($outlets->isEmpty()) $open = false;

            return view('site.order', $base + ['company' => $company, 'outlets' => $outlets, 'outlet' => null, 'open' => $open]);
        }

        return view('site.order', $base + [
            'company' => $company, 'outlets' => $outlets, 'outlet' => $o, 'open' => $open,
            'table' => $this->table($o, request()->integer('table')), 'catalog' => WA::catalog($company, $o), 'currency' => WA::currency($company),
        ]);
    }

    /** The table whose QR code was scanned (order page?table=<id>), when it is one of this outlet's. */
    private function table(object $outlet, int $id): ?object
    {
        return $id ? DB::table('tbl_tables')->where('id', $id)->where('outlet_id', $outlet->id)->where('del_status', 'Live')->first(['id', 'name']) : null;
    }

    public function store(Request $request, string $slug, ?int $outlet = null): JsonResponse
    {
        [$company, , $o] = $this->find($slug, $outlet ?: ($request->integer('outlet_id') ?: null));
        abort_unless($o && (int) $company->is_active === 1, 404);
        $table = $this->table($o, $request->integer('table'));
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[+\d\s()-]{9,}$/'],
            'type' => ['required', Rule::in(array_merge(['pickup'], $o->gk_wa_delivery ? ['delivery'] : [], $table ? ['table'] : []))],
            'address' => ['required_if:type,delivery', 'nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
        ], ['phone.regex' => 'Please type a full phone number.', 'items.required' => 'Please pick at least one item.']);

        if ($d['type'] === 'table') $d['address'] = $table->name;

        // Prices always come from the database, never from the page.
        $byId = [];
        foreach (WA::catalog($company, $o) as $rows) foreach ($rows as $r) $byId[$r['id']] = $r;
        $items = [];
        $sub = 0;
        foreach ($d['items'] as $it) {
            $r = $byId[(int) $it['id']] ?? null;
            if (! $r) continue;
            $price = $r[['delivery' => 'dprice', 'table' => 'tprice'][$d['type']] ?? 'price'];
            $items[] = ['id' => $r['id'], 'name' => $r['name'], 'qty' => (int) $it['qty'], 'price' => $price];
            $sub += $price * (int) $it['qty'];
        }
        if (! $items) {
            return response()->json(['message' => 'Those items are no longer available. Please refresh the page.'], 422);
        }
        $fee = $d['type'] === 'delivery' ? (float) $o->gk_wa_delivery_fee : 0;
        $phone = WA::phone($d['phone']);
        $id = DB::transaction(function () use ($company, $o, $d, $items, $sub, $fee, $phone, $request) {
            $cust = DB::table('tbl_customers')->where('company_id', $company->id)->where('del_status', 'Live')
                ->where(fn ($w) => $w->where('phone', $phone)->orWhere('phone', $d['phone'])->orWhere('phone', '0'.substr($phone, 3)))->value('id');
            if (! $cust) {
                $cust = DB::table('tbl_customers')->insertGetId(['name' => $d['name'], 'phone' => str_starts_with($phone, '256') ? '0'.substr($phone, 3) : $phone,
                    'address' => $d['type'] === 'table' ? '' : ($d['address'] ?? ''), 'company_id' => $company->id, 'user_id' => DB::table('tbl_users')->where('company_id', $company->id)->orderBy('id')->value('id'),
                    'del_status' => 'Live', 'added_date' => now()->toDateString()]);
            }

            return DB::table('gk_wa_orders')->insertGetId(['company_id' => $company->id, 'outlet_id' => $o->id, 'customer_id' => $cust,
                'customer_name' => $d['name'], 'customer_phone' => $phone, 'type' => $d['type'], 'address' => $d['address'] ?? null,
                'note' => $d['note'] ?? null, 'items' => json_encode($items), 'subtotal' => $sub, 'delivery_fee' => $fee, 'total' => $sub + $fee,
                'status' => 'new', 'ip' => $request->ip(), 'created_at' => now()]);
        });
        $order = DB::table('gk_wa_orders')->find($id);
        $wa = app(\App\Services\Messaging\TwilioWhatsApp::class);
        if ($wa->configured()) {   // also tell the business at once, even before the customer taps Send
            $to = WA::phone($o->gk_wa_number ?: $o->phone);
            $text = WA::orderText($company, $o, $order)."\n\nOpen: ".url('whatsapp-orders?outlet='.$o->id);
            dispatch(fn () => $wa->send($to, $text))->afterResponse();
        }

        return response()->json(['ok' => true, 'id' => $id, 'total' => WA::money($company, (float) $order->total),
            'whatsapp' => 'https://wa.me/'.WA::phone($o->gk_wa_number ?: $o->phone).'?text='.rawurlencode(WA::orderText($company, $o, $order))]);
    }
}
