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
        'apps' => ['title' => 'Connect the Windows till or phone app', 'text' => 'Install the app and log in with your restaurant code. Sales sync even when the internet drops.', 'url' => 'Authentication/userProfile', 'tour' => null, 'manual' => true],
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
        ];
        $out = [];
        foreach (self::STEPS as $key => $s) {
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
