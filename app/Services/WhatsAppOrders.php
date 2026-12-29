<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;

/**
 * WhatsApp ordering: a public page per outlet lists its items from the database; the customer
 * picks, types a name and phone, and the order is saved here and sent to the outlet's WhatsApp.
 * Staff see it under Sell → WhatsApp orders and can ring it up on the POS in one tap.
 */
class WhatsAppOrders
{
    /** Uganda-first: 0772 123456 → 256772123456. Other countries: type the full number with its code. */
    public static function phone(?string $raw): string
    {
        $d = preg_replace('/\D/', '', (string) $raw);
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        if (strlen($d) === 10 && $d[0] === '0') $d = '256'.substr($d, 1);
        if (strlen($d) === 9 && in_array($d[0], ['7', '3', '4'], true)) $d = '256'.$d;

        return $d;
    }

    public static function currency(object $company): string
    {
        return $company->currency ?: (PlatformSetting::read('currency') ?: 'UGX');
    }

    public static function money(object $company, float $v): string
    {
        return self::currency($company).' '.number_format($v);
    }

    /** Public address of an outlet's order page. */
    public static function link(object $company, object $outlet): string
    {
        $many = DB::table('tbl_outlets')->where('company_id', $company->id)->where('del_status', 'Live')->count() > 1;

        if (! $many && (require base_path('bootstrap/legacy.php'))->shopPathFree((string) $company->slug)) {
            return url($company->slug);   // short: gokatale.tech/java-corner-coffee
        }

        return url('order/'.$company->slug.($many ? '/'.$outlet->id : ''));
    }

    /** The business's page (all branches), for the QR code and sharing. */
    public static function pageLink(object $company): string
    {
        return (require base_path('bootstrap/legacy.php'))->shopPathFree((string) $company->slug) ? url($company->slug) : url('order/'.$company->slug);
    }

    /** Logo, cover, photos, about, hours and colour of the business's page. */
    public static function look(object $company): array
    {
        $u = fn (?string $p) => $p ? asset('storage/'.$p) : null;
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($company->gk_shop_color ?? '')) ? $company->gk_shop_color : '#0b7a4b';

        return ['logo' => $u($company->gk_shop_logo ?? null), 'cover' => $u($company->gk_shop_cover ?? null),
            'photos' => array_values(array_filter(array_map($u, json_decode((string) ($company->gk_shop_photos ?? ''), true) ?: []))),
            'about' => (string) ($company->gk_shop_about ?? ''), 'hours' => (string) ($company->gk_shop_hours ?? ''), 'color' => $color];
    }

    /**
     * The outlet's items for sale online: [category => [[id, name, price, delivery_price, photo, desc], ...]].
     * Prices are the outlet's take-away and delivery prices; items with variations are left out.
     */
    public static function catalog(object $company, object $outlet): array
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $outlet->food_menus)));
        $q = DB::table('tbl_food_menus as f')->leftJoin('tbl_food_menu_categories as c', 'c.id', '=', 'f.category_id')
            ->where('f.company_id', $company->id)->where('f.del_status', 'Live')
            ->where(fn ($w) => $w->whereNull('f.show_online')->orWhere('f.show_online', '!=', 'No'))
            ->whereNotIn('f.id', DB::table('tbl_food_menus')->where('company_id', $company->id)->where('parent_id', '>', 0)->select('parent_id'))
            ->where(fn ($w) => $w->whereNull('f.parent_id')->orWhere('f.parent_id', 0));
        if ($ids) $q->whereIn('f.id', $ids);
        $prices = json_decode((string) $outlet->food_menu_prices, true) ?: [];
        $out = [];
        foreach ($q->orderBy('c.category_name')->orderBy('f.name')->get(['f.id', 'f.name', 'f.sale_price', 'f.sale_price_take_away', 'f.sale_price_delivery', 'f.photo', 'f.description', 'c.category_name']) as $f) {
            $p = isset($prices['tmp'.$f->id]) ? explode('||', $prices['tmp'.$f->id]) : [];
            $take = (float) ($p[1] ?? 0) ?: ((float) $f->sale_price_take_away ?: (float) $f->sale_price);
            $deliv = (float) ($p[2] ?? 0) ?: ((float) $f->sale_price_delivery ?: $take);
            if ($take <= 0) continue;
            $photo = $f->photo && is_file(base_path('legacy/images/'.$f->photo)) ? url('images/'.$f->photo) : null;
            $dine = (float) ($p[0] ?? 0) ?: ((float) $f->sale_price ?: $take);
            $out[$f->category_name ?: 'Other'][] = ['id' => (int) $f->id, 'name' => $f->name, 'price' => $take, 'dprice' => $deliv, 'tprice' => $dine,
                'photo' => $photo, 'desc' => mb_substr(trim((string) $f->description), 0, 120)];
        }

        return $out;
    }

    /** The text the customer sends to the business. */
    public static function orderText(object $company, object $outlet, object $o): string
    {
        $lines = ["*New order #{$o->id}* for {$outlet->outlet_name}", ''];
        foreach (json_decode($o->items, true) as $it) {
            $lines[] = $it['qty'].' x '.$it['name'].'  '.self::money($company, $it['qty'] * $it['price']);
        }
        $lines[] = '';
        if ((float) $o->delivery_fee > 0) $lines[] = 'Delivery: '.self::money($company, (float) $o->delivery_fee);
        $lines[] = '*Total: '.self::money($company, (float) $o->total).'*';
        $lines[] = match ($o->type) { 'delivery' => 'Deliver to: '.$o->address, 'table' => 'I am at table: '.$o->address, default => 'I will pick it up' };
        $lines[] = 'Name: '.$o->customer_name.'  Phone: +'.$o->customer_phone;
        if ($o->note) $lines[] = 'Note: '.$o->note;

        return implode("\n", $lines);
    }

    /** The staff's reply to the customer for each step. */
    public static function replyText(object $company, object $outlet, object $o, string $status): string
    {
        $hi = 'Hello '.strtok($o->customer_name, ' ').', ';
        $total = self::money($company, (float) $o->total);

        return match ($status) {
            'accepted' => $hi."we have received your order #{$o->id} at {$outlet->outlet_name}. Total: {$total}. We will tell you when it is ready.",
            'ready' => $hi.($o->type === 'table' ? "your order #{$o->id} is ready and coming to your table. Total: {$total}." : ($o->type === 'delivery' ? "your order #{$o->id} is on the way. Please have {$total} ready." : "your order #{$o->id} is ready for pickup at {$outlet->outlet_name}. Total: {$total}.")),
            'done' => $hi."thank you for ordering from {$outlet->outlet_name}! Order again any time: ".self::link($company, $outlet),
            'cancelled' => $hi."sorry, we cannot take order #{$o->id} right now. Please call us or order again later.",
            default => $hi."about your order #{$o->id}: ",
        };
    }

    /** QR code as inline SVG (no network needed). */
    public static function qrSvg(string $text, int $px = 220): string
    {
        require_once base_path('legacy/application/libraries/phpqrcode/phpqrcode.php');
        $m = \QRcode::text($text, false, QR_ECLEVEL_M, 1, 2);
        $n = count($m);
        $path = '';
        foreach ($m as $y => $row) {
            for ($x = 0; $x < $n; $x++) if ($row[$x] === '1') $path .= "M{$x} {$y}h1v1h-1z";
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$n.' '.$n.'" width="'.$px.'" height="'.$px.'" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path d="'.$path.'" fill="#000"/></svg>';
    }
}
