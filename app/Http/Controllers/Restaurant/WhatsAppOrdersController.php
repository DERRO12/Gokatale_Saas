<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppOrders as WA;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Sell → WhatsApp orders: turn it on with a number, share the link, and handle the orders. */
class WhatsAppOrdersController extends Controller
{
    private function outlet(Tenant $t, ?int $id = null): object
    {
        $ids = $t->outletIds();
        $id = $id ?: ($t->outletId ?: ($ids[0] ?? 0));
        abort_unless(in_array($id, $ids, true) || $t->user->isAdmin(), 403);
        $o = DB::table('tbl_outlets')->where('company_id', $t->company->id)->where('id', $id)->where('del_status', 'Live')->first();
        abort_unless($o, 404);

        return $o;
    }

    private function canSell(Tenant $t): bool
    {
        return $t->can('pos_1', 73);
    }

    private function canSetUp(Tenant $t): bool
    {
        return $t->user->isAdmin() || $t->can('all_setting', 358);
    }

    public function index(Request $request, Tenant $t): View
    {
        abort_unless($this->canSell($t) || $this->canSetUp($t), 403, 'Your role does not allow this. Ask the owner to give you access.');
        $o = $this->outlet($t, $request->integer('outlet') ?: null);
        $status = $request->query('status', 'open');
        $q = DB::table('gk_wa_orders')->where('outlet_id', $o->id);
        $q = match ($status) {
            'open' => $q->whereIn('status', ['new', 'accepted', 'ready']),
            'all' => $q,
            default => $q->where('status', $status),
        };
        $link = WA::link($t->company, $o);

        return view('restaurant.whatsapp', [
            'outlet' => $o, 'company' => $t->company, 'status' => $status, 'link' => $link,
            'orders' => $q->orderByDesc('id')->limit(100)->get(),
            'counts' => DB::table('gk_wa_orders')->where('outlet_id', $o->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'qr' => WA::qrSvg($link), 'look' => WA::look(DB::table('tbl_companies')->find($t->company->id)), 'auto' => app(\App\Services\Messaging\TwilioWhatsApp::class)->configured(), 'canSetUp' => $this->canSetUp($t), 'canSell' => $this->canSell($t),
            'items' => array_sum(array_map('count', WA::catalog($t->company, $o))),
            'outlets' => DB::table('tbl_outlets')->where('company_id', $t->company->id)->where('del_status', 'Live')->whereIn('id', $t->outletIds())->get(['id', 'outlet_name']),
        ]);
    }

    public function settings(Request $request, Tenant $t): RedirectResponse
    {
        abort_unless($this->canSetUp($t), 403);
        $o = $this->outlet($t, $request->integer('outlet_id') ?: null);
        $d = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'number' => [Rule::requiredIf($request->boolean('enabled')), 'nullable', 'string', 'max:30', 'regex:/^[+\d\s()-]{9,}$/'],
            'delivery' => ['nullable', 'boolean'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['number.required' => 'Type the WhatsApp number that should receive the orders.', 'number.regex' => 'Type a full phone number, for example 0772 123456.']);
        DB::table('tbl_outlets')->where('id', $o->id)->update([
            'gk_wa_enabled' => $request->boolean('enabled') ? 1 : 0,
            'gk_wa_number' => $d['number'] ?? null,
            'gk_wa_delivery' => $request->boolean('delivery') ? 1 : 0,
            'gk_wa_delivery_fee' => (float) ($d['delivery_fee'] ?? 0),
            'gk_wa_note' => $d['note'] ?? null,
        ]);

        return redirect()->route('wa.index', ['outlet' => $o->id])->with('ok', $request->boolean('enabled')
            ? 'WhatsApp ordering is on. Share your link below with your customers.' : 'WhatsApp ordering is off. Your link now shows that ordering is closed.');
    }

    /** Moves an order along and answers with the WhatsApp message for the customer. */
    public function status(Request $request, Tenant $t, int $order): JsonResponse
    {
        abort_unless($this->canSell($t), 403);
        $d = $request->validate(['status' => ['required', Rule::in(['accepted', 'ready', 'done', 'cancelled'])]]);
        $o = DB::table('gk_wa_orders')->where('company_id', $t->company->id)->whereIn('outlet_id', $t->outletIds())->where('id', $order)->first();
        abort_unless($o, 404);
        DB::table('gk_wa_orders')->where('id', $o->id)->update(['status' => $d['status'], 'updated_at' => now()]);
        $outlet = DB::table('tbl_outlets')->find($o->outlet_id);

        $text = WA::replyText($t->company, $outlet, $o, $d['status']);
        $sent = null;
        $tw = app(\App\Services\Messaging\TwilioWhatsApp::class);
        if ($tw->configured() && $request->boolean('auto')) {
            $res = $tw->send($o->customer_phone, $text);
            $sent = $res['ok'];
        }

        return response()->json(['ok' => true, 'sent' => $sent, 'whatsapp' => 'https://wa.me/'.$o->customer_phone.'?text='.rawurlencode($text)]);
    }

    /** New orders count and newest id, for the menu badge and the page's sound. */
    public function feed(Tenant $t): JsonResponse
    {
        $q = DB::table('gk_wa_orders')->where('company_id', $t->company->id)->whereIn('outlet_id', $t->outletIds() ?: [0])->where('status', 'new');

        return response()->json(['new' => $q->count(), 'last' => (int) $q->max('id')])->header('Cache-Control', 'no-store');
    }

    /** The look of the business's page: logo, cover picture, up to 6 photos, about, hours and colour. */
    public function page(Request $request, Tenant $t): RedirectResponse
    {
        abort_unless($this->canSetUp($t), 403);
        $img = ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];
        $d = $request->validate([
            'about' => ['nullable', 'string', 'max:500'],
            'hours' => ['nullable', 'string', 'max:190'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => array_merge(['nullable'], $img),
            'cover' => array_merge(['nullable'], $img),
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => $img,
            'remove' => ['nullable', 'array'],
            'remove.*' => ['string', 'max:255'],
        ], ['*.max' => 'Pictures must be under 4 MB.', 'photos.max' => 'You can add up to 6 photos.', 'color.regex' => 'Pick a colour.']);
        $c = DB::table('tbl_companies')->find($t->company->id);
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        $dir = 'shop/'.$c->id;
        $remove = $d['remove'] ?? [];
        $set = ['gk_shop_about' => $d['about'] ?? null, 'gk_shop_hours' => $d['hours'] ?? null, 'gk_shop_color' => $d['color'] ?? null];
        foreach (['logo', 'cover'] as $k) {
            $old = $c->{'gk_shop_'.$k};
            if ($request->hasFile($k) || ($old && in_array($old, $remove, true))) {
                if ($old) $disk->delete($old);
                $set['gk_shop_'.$k] = $request->hasFile($k) ? $request->file($k)->store($dir, 'public') : null;
            }
        }
        $photos = array_values(array_filter(json_decode((string) $c->gk_shop_photos, true) ?: [], function ($p) use ($remove, $disk) {
            if (in_array($p, $remove, true)) { $disk->delete($p); return false; }
            return true;
        }));
        foreach ($request->file('photos', []) as $file) {
            if (count($photos) >= 6) break;
            $photos[] = $file->store($dir, 'public');
        }
        $set['gk_shop_photos'] = $photos ? json_encode($photos) : null;
        DB::table('tbl_companies')->where('id', $c->id)->update($set);

        return redirect()->route('wa.index', ['outlet' => $request->integer('outlet_id') ?: null])->with('ok', 'Your page is updated. Open it to see how customers see it.');
    }

    /** The QR code of the business's page, to download as a picture (PNG) or for printing (SVG). */
    public function qr(Request $request, Tenant $t)
    {
        $o = $this->outlet($t, $request->integer('outlet') ?: null);
        $link = WA::link($t->company, $o);
        $name = \Illuminate\Support\Str::slug($t->company->business_name ?: 'my-business').'-qr';
        if ($request->query('as') === 'svg') {
            return response(WA::qrSvg($link, 1000), 200, ['Content-Type' => 'image/svg+xml', 'Content-Disposition' => 'attachment; filename="'.$name.'.svg"']);
        }
        require_once base_path('legacy/application/libraries/phpqrcode/phpqrcode.php');
        ob_start();
        \QRcode::png($link, false, QR_ECLEVEL_M, 24, 2);
        $png = ob_get_clean();

        return response($png, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="'.$name.'.png"']);
    }

    /** A poster to print: name, QR code and the link. */
    public function poster(Request $request, Tenant $t): View
    {
        $o = $this->outlet($t, $request->integer('outlet') ?: null);
        $link = WA::link($t->company, $o);

        return view('restaurant.whatsapp-poster', ['outlet' => $o, 'company' => $t->company, 'link' => $link, 'look' => WA::look(DB::table('tbl_companies')->find($t->company->id)), 'qr' => WA::qrSvg($link, 420)]);
    }
}
