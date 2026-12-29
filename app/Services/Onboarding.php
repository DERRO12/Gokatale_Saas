<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * The getting-started checklist a new restaurant sees. Most steps tick themselves when the
 * restaurant does the thing; the rest the owner ticks by hand. "tour" names the guided tip
 * shown on the page the step opens (public/assets/gokatale/tour.js).
 */
class Onboarding
{
    public const STEPS = [
        'menu' => ['title' => 'Put your products on the menu', 'text' => 'Import your price list, or edit the starter items we added for you.', 'url' => 'setup/import', 'tour' => null, 'manual' => false],
        'prices' => ['title' => 'Check your prices', 'text' => 'Open the menu and change any price that is not right. Click an item, change the price, save.', 'url' => 'FoodMenu/foodMenus', 'tour' => 'prices', 'manual' => true],
        'receipt' => ['title' => 'Put your name and phone on receipts', 'text' => 'Add your address, phone and a thank-you note that print on every receipt.', 'url' => 'Setting/index', 'tour' => 'receipt', 'manual' => true],
        'staff' => ['title' => 'Add your staff', 'text' => 'Give each waiter or cashier their own login and PIN, with only the rights they need.', 'url' => 'User/addEditUser', 'tour' => 'staff', 'manual' => false],
        'sale' => ['title' => 'Make your first sale', 'text' => 'Open the POS, tap items, press Pay. You can delete test sales later.', 'url' => 'POSChecker/posAndWaiterMiddleman', 'tour' => 'sale', 'manual' => false],
        'apps' => ['title' => 'Connect the Windows till or phone app', 'text' => 'Install the app and log in with your business code. Sales sync even when the internet drops.', 'url' => 'download', 'tour' => null, 'manual' => true],
    ];

    /** Shops: products instead of a menu, and receiving stock is a step of its own. */
    public const RETAIL = [
        'menu' => ['title' => 'Put your products in', 'text' => 'Import your price list (name, selling price, buying price), or edit the starter products we added for you.'],
        'prices' => ['title' => 'Check your prices', 'text' => 'Open your products and change any selling or buying price that is not right.'],
        'stock' => ['title' => 'Receive your stock', 'text' => 'Enter what you bought from your supplier, so stock levels and profit are right from day one.', 'url' => 'Purchase/addEditPurchase', 'tour' => null, 'manual' => false],
        'staff' => ['title' => 'Add your staff', 'text' => 'Give each cashier their own login and PIN, with only the rights they need.'],
        'sale' => ['title' => 'Make your first sale', 'text' => 'Open the POS, tap or scan products, press Bill and pay. Stock goes down by itself.'],
        'apps' => ['title' => 'Connect the Windows till or phone app', 'text' => 'Install the app and log in with your business code. Sales sync even when the internet drops.'],
    ];

    /** Steps for businesses that sell online, on the page they share with customers. */
    public const ONLINE = [
        'online' => ['title' => 'Turn on your online order page', 'text' => 'Check the WhatsApp number that gets the orders, then press "Turn on". Your page is live at once.', 'url' => 'whatsapp-orders', 'tour' => null, 'manual' => false],
        'look' => ['title' => 'Add your logo and a cover picture', 'text' => 'Pages with real pictures get more orders. Add a few words about you and your opening hours too.', 'url' => 'whatsapp-orders#look', 'tour' => null, 'manual' => false],
        'share' => ['title' => 'Share your link', 'text' => 'Put it on your WhatsApp status, Facebook and TikTok, and print the QR poster for your counter.', 'url' => 'whatsapp-orders#share', 'tour' => null, 'manual' => true],
        'order' => ['title' => 'Get your first order', 'text' => 'Open your page on your own phone and send a test order, so you see what your customers see.', 'url' => 'whatsapp-orders', 'tour' => null, 'manual' => false],
    ];

    /** Hotels whose plan has rooms: these come first. */
    public const HOTEL = [
        'rooms' => ['title' => 'Add your rooms and prices', 'text' => 'Add a room type with its price a night, then type the room numbers, for example 101-110.', 'url' => 'hotel/rooms', 'tour' => null, 'manual' => false],
        'booking' => ['title' => 'Make your first booking', 'text' => 'Pick the dates and a free room, and type the guest\'s name. You can cancel a test booking later.', 'url' => 'hotel/bookings/new', 'tour' => null, 'manual' => false],
    ];

    /** The steps for this business, in order: by kind (shop or food), goal (gk_goal) and what its plan includes. */
    private function plan(object $company): array
    {
        $retail = $company->gk_business_type === 'retail';
        $online = in_array($company->gk_goal, ['online', 'both'], true);
        require_once resource_path('gk/plan_features.php');
        $features = $company->plan_id ? DB::table('tbl_pricing_plans')->where('id', $company->plan_id)->value('gk_features') : null;
        $steps = $company->gk_business_type === 'hotel' && gk_plan_has($features, 'm900') ? self::HOTEL : [];
        foreach (self::STEPS as $key => $s) {
            if ($company->gk_goal === 'online' && ! in_array($key, ['menu', 'prices'], true)) {
                continue;   // only sells online: the till, staff and apps can wait
            }
            if ($key === 'apps' && ! gk_plan_has($features, 'apps')) {
                continue;
            }
            $steps[$key] = $retail ? array_merge($s, self::RETAIL[$key] ?? []) : $s;
            if ($key === 'prices') {
                if ($retail && gk_plan_has($features, 'm106')) {
                    $steps['stock'] = self::RETAIL['stock'];
                }
                if ($online) {
                    $steps += array_diff_key(self::ONLINE, $company->gk_goal === 'both' ? ['order' => 1] : []);
                }
            }
        }

        return $steps;
    }

    /** @return list<array{key: string, title: string, text: string, url: string, tour: ?string, manual: bool, done: bool}> */
    public function steps(int $companyId): array
    {
        $company = DB::table('tbl_companies')->where('id', $companyId)->first(['id', 'plan_id', 'gk_business_type', 'gk_goal', 'gk_shop_logo', 'gk_shop_cover']);
        $outlets = DB::table('tbl_outlets')->where('company_id', $companyId)->where('del_status', 'Live');
        $ticked = DB::table('gk_onboarding_steps')->where('company_id', $companyId)->pluck('step')->flip();
        $detected = [
            'menu' => DB::table('tbl_food_menus')->where('company_id', $companyId)->where('del_status', 'Live')->exists(),
            'staff' => DB::table('tbl_users')->where('company_id', $companyId)->where('del_status', 'Live')->count() > 1,
            'sale' => DB::table('tbl_sales')->where('company_id', $companyId)->exists(),
            'apps' => DB::table('gk_api_tokens')->where('company_id', $companyId)->exists(),
            'stock' => DB::table('tbl_purchase')->whereIn('outlet_id', (clone $outlets)->pluck('id'))->where('del_status', 'Live')->exists(),
            'online' => (clone $outlets)->where('gk_wa_enabled', 1)->exists(),
            'look' => $company->gk_shop_logo || $company->gk_shop_cover,
            'rooms' => DB::table('gk_rooms')->where('company_id', $companyId)->where('del_status', 'Live')->exists(),
            'booking' => DB::table('gk_bookings')->where('company_id', $companyId)->exists(),
            'order' => DB::table('gk_wa_orders')->where('company_id', $companyId)->exists(),
        ];
        $out = [];
        foreach ($this->plan($company) as $key => $s) {
            $out[] = $s + ['key' => $key, 'done' => ($detected[$key] ?? false) || isset($ticked[$key])];
        }

        return $out;
    }

    public function progress(int $companyId): array
    {
        $steps = $this->steps($companyId);

        return ['done' => count(array_filter($steps, fn ($s) => $s['done'])), 'total' => count($steps)];
    }

    public function tick(int $companyId, string $step): void
    {
        if (isset(self::STEPS[$step]) || isset(self::ONLINE[$step])) {
            DB::table('gk_onboarding_steps')->insertOrIgnore(['company_id' => $companyId, 'step' => $step, 'done_at' => now()]);
        }
    }
}
