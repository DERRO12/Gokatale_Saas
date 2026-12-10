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
        'apps' => ['title' => 'Connect the Windows till or phone app', 'text' => 'Install the app and log in with your restaurant code. Sales sync even when the internet drops.', 'url' => 'download', 'tour' => null, 'manual' => true],
    ];

    /** Shops: products instead of a menu, and receiving stock is a step of its own. */
    public const RETAIL = [
        'menu' => ['title' => 'Put your products in', 'text' => 'Import your price list (name, selling price, buying price), or edit the starter products we added for you.'],
        'prices' => ['title' => 'Check your prices', 'text' => 'Open your products and change any selling or buying price that is not right.'],
        'stock' => ['title' => 'Receive your stock', 'text' => 'Enter what you bought from your supplier, so stock levels and profit are right from day one.', 'url' => 'Purchase/addEditPurchase', 'tour' => null, 'manual' => false],
        'staff' => ['title' => 'Add your staff', 'text' => 'Give each cashier their own login and PIN, with only the rights they need.'],
        'sale' => ['title' => 'Make your first sale', 'text' => 'Open the POS, tap or scan products, press Bill and pay. Stock goes down by itself.'],
        'apps' => ['title' => 'Connect the Windows till or phone app', 'text' => 'Install the app and log in with your shop code. Sales sync even when the internet drops.'],
    ];

    /** @return list<array{key: string, title: string, text: string, url: string, tour: ?string, manual: bool, done: bool}> */
    public function steps(int $companyId): array
    {
        $ticked = DB::table('gk_onboarding_steps')->where('company_id', $companyId)->pluck('step')->flip();
        $detected = [
            'menu' => DB::table('tbl_food_menus')->where('company_id', $companyId)->where('del_status', 'Live')->exists(),
            'staff' => DB::table('tbl_users')->where('company_id', $companyId)->where('del_status', 'Live')->count() > 1,
            'sale' => DB::table('tbl_sales')->where('company_id', $companyId)->exists(),
            'apps' => DB::table('gk_api_tokens')->where('company_id', $companyId)->exists(),
            'stock' => DB::table('tbl_purchase')->whereIn('outlet_id', DB::table('tbl_outlets')->where('company_id', $companyId)->pluck('id'))->where('del_status', 'Live')->exists(),
        ];
        $steps = self::STEPS;
        if (DB::table('tbl_companies')->where('id', $companyId)->value('gk_business_type') === 'retail') {
            $steps = [];
            foreach (self::STEPS as $key => $s) {
                $steps[$key] = array_merge($s, self::RETAIL[$key] ?? []);
                if ($key === 'prices') {
                    $steps['stock'] = self::RETAIL['stock'];
                }
            }
        }
        $out = [];
        foreach ($steps as $key => $s) {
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
        if (isset(self::STEPS[$step])) {
            DB::table('gk_onboarding_steps')->insertOrIgnore(['company_id' => $companyId, 'step' => $step, 'done_at' => now()]);
        }
    }
}
