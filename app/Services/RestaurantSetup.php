<?php

namespace App\Services;

use App\Support\BusinessKind;
use Illuminate\Support\Facades\DB;

/**
 * Ready-to-sell defaults for a new restaurant: guesses the kind of business from its name when
 * the owner does not say, then adds a starter menu, a kitchen (and bar) for order tickets, a
 * dining area with tables for sit-down places, and a till counter.
 */
class RestaurantSetup
{
    public static function types(): array
    {
        return collect(config('gokatale.business_types'))->map(fn ($t) => $t['label'])->all();
    }

    /** Picks a business type from words in the name; a restaurant when nothing matches. */
    public static function detectType(string $businessName): string
    {
        return BusinessKind::guess($businessName) ?? 'restaurant';
    }

    public static function country(string $country): array
    {
        $all = config('gokatale.countries');

        return $all[$country] ?? $all['Other'];
    }

    /** @return array{items: int, tables: int} */
    public function apply(int $companyId, int $outletId, int $userId, string $type, string $country, bool $withMenu = true): array
    {
        $kit = config("gokatale.business_types.$type") ?? config('gokatale.business_types.restaurant');
        $this->roles($companyId, BusinessKind::isRetail($type));
        $money = self::country($country);
        $items = 0;
        $foodCats = [];
        $drinkCats = [];

        if ($withMenu) {
            $menu = new MenuWriter($companyId, $userId);
            foreach ($kit['menu'] as $category => $rows) {
                $catId = $menu->category($category);
                $isDrinks = collect($rows)->every(fn ($r) => in_array($r[2] ?? 'food', ['beverage', 'bar'], true));
                $isDrinks ? $drinkCats[] = $catId : $foodCats[] = $catId;
                foreach ($rows as $r) {
                    $items += (! empty($kit['retail'])
                        ? $menu->product($catId, $r[0], $this->price($r[1], $money), $this->cost($r[2] ?? 0, $money))
                        : $menu->item($catId, $r[0], $this->price($r[1], $money), $r[2] ?? 'food')) ? 1 : 0;
                }
            }
            $menu->flush();
        }

        // Shops bill at the till: no kitchen tickets, the POS opens on a direct sale.
        if (! empty($kit['retail'])) {
            $this->tillCounter($companyId, $outletId, $userId);
            DB::table('tbl_companies')->where('id', $companyId)->update(['default_order_type' => 2, 'print_kot_when_placing_order' => 'No']);

            return ['items' => $items, 'tables' => 0, 'kitchen' => 0];
        }

        // Order tickets: food categories go to the kitchen, drinks to the bar when there is one.
        $hasBar = $type === 'bar' || ($drinkCats && $kit['dine_in']);
        $kitchen = $this->kitchen($companyId, $outletId, 'Kitchen', $hasBar ? $foodCats : array_merge($foodCats, $drinkCats));
        if ($hasBar) {
            $this->kitchen($companyId, $outletId, 'Bar', $drinkCats);
        }

        $tables = 0;
        if ($kit['dine_in'] && ! DB::table('tbl_areas')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')->exists()) {
            $area = DB::table('tbl_areas')->insertGetId(['outlet_id' => $outletId, 'area_name' => 'Main area', 'description' => '',
                'company_id' => $companyId, 'del_status' => 'Live']);
            for ($i = 1; $i <= $kit['tables']; $i++) {
                DB::table('tbl_tables')->insert(['area' => $area, 'table_type' => 1, 'name' => "Table $i", 'sit_capacity' => '4',
                    'position' => '', 'description' => '', 'user_id' => $userId, 'outlet_id' => $outletId, 'company_id' => $companyId,
                    'del_status' => 'Live', 'is_setting' => 1]);
                $tables++;
            }
        }

        $this->tillCounter($companyId, $outletId, $userId);

        // Counter-service businesses open the POS on Take away; sit-down places on Dine in.
        DB::table('tbl_companies')->where('id', $companyId)->update(['default_order_type' => $kit['dine_in'] ? 1 : 2]);

        return ['items' => $items, 'tables' => $tables, 'kitchen' => $kitchen];
    }

    /**
     * Turns a business into another kind (picked wrongly at sign-up, or the business changed). Items, sales and
     * staff stay; only what the back office and POS show changes. Food businesses get a kitchen for their tickets.
     */
    public function switchKind(object $company, int $outletId, int $userId, string $kind): void
    {
        $retail = BusinessKind::isRetail($kind);
        DB::table('tbl_companies')->where('id', $company->id)->update(['gk_business_type' => BusinessKind::type($kind), 'gk_business_kind' => $kind]);
        // An outlet with a type of its own would keep the old screens, so the outlet in use follows the change.
        DB::table('tbl_outlets')->where('id', $outletId)->where('company_id', $company->id)
            ->update(['gk_business_type' => null, 'has_kitchen' => $retail ? 'No' : 'Yes']);
        $this->apply($company->id, $outletId, $userId, $kind, (string) $company->country ?: 'Uganda', false);
        if (! $retail) {
            DB::table('tbl_companies')->where('id', $company->id)->update(['print_kot_when_placing_order' => 'Yes']);
            $cats = DB::table('tbl_food_menu_categories')->where('company_id', $company->id)->where('del_status', 'Live')->pluck('id');
            $routed = DB::table('tbl_kitchen_categories')->where('outlet_id', $outletId)->where('del_status', 'Live')->pluck('cat_id');
            $this->kitchen($company->id, $outletId, 'Kitchen', $cats->diff($routed)->all());
        }
    }

    private function tillCounter(int $companyId, int $outletId, int $userId): void
    {
        if (! DB::table('tbl_counters')->where('company_id', $companyId)->where('del_status', 'Live')->exists()) {
            $printer = $this->defaultPrinter($companyId, $outletId);
            DB::table('tbl_counters')->insert(['name' => 'Main till', 'outlet_id' => (string) $outletId, 'invoice_printer_id' => $printer, 'bill_printer_id' => $printer,
                'description' => '', 'added_date' => now()->toDateString(), 'user_id' => $userId, 'company_id' => $companyId, 'del_status' => 'Live']);
        }
    }

    /** The outlet's receipt printer: prints through the browser, 80mm, so any till printer works. */
    /** The template roles every business starts with: Admin, Manager, Cashier, Accountant, and Waiter and Kitchen for restaurants. */
    public function roles(int $companyId, bool $retail = false): void
    {
        require_once resource_path('gk/role_templates.php');
        foreach (gk_role_template_rows(DB::table('tbl_access')->get(['id', 'parent_id', 'function_name'])) as $role => $rows) {
            if ($retail && in_array($role, gk_role_restaurant_only(), true)) {
                continue;
            }
            if (DB::table('tbl_roles')->where('company_id', $companyId)->where('role_name', $role)->where('del_status', 'Live')->exists()) {
                continue;
            }
            $roleId = DB::table('tbl_roles')->insertGetId(['role_name' => $role, 'company_id' => $companyId, 'del_status' => 'Live']);
            DB::table('tbl_role_access')->insert(array_map(fn ($r) => ['role_id' => $roleId, 'access_parent_id' => $r[0], 'access_child_id' => $r[1], 'del_status' => 'Live'], $rows));
        }
    }

    public function defaultPrinter(int $companyId, int $outletId): int
    {
        return (int) (DB::table('tbl_printers')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')->orderBy('id')->value('id')
            ?: DB::table('tbl_printers')->insertGetId(['title' => 'Receipt printer (browser)', 'path' => '', 'type' => '', 'profile_' => '',
                'printer_ip_address' => '', 'printer_port' => '', 'ipvfour_address' => '', 'company_id' => $companyId, 'outlet_id' => $outletId,
                'printing_choice' => 'web_browser_popup', 'print_format' => '80mm', 'inv_qr_code_enable_status' => 'Disable',
                'open_cash_drawer_when_printing_invoice' => 'No', 'del_status' => 'Live']));
    }

    /** Sends new categories' order tickets to the kitchen, or drinks to the bar when there is one. */
    public function routeCategories(int $companyId, int $outletId, array $foodCats, array $drinkCats): void
    {
        $hasBar = DB::table('tbl_kitchens')->where('company_id', $companyId)->where('outlet_id', $outletId)
            ->where('name', 'Bar')->where('del_status', 'Live')->exists();
        $this->kitchen($companyId, $outletId, 'Kitchen', $hasBar ? $foodCats : array_merge($foodCats, $drinkCats));
        if ($hasBar && $drinkCats) {
            $this->kitchen($companyId, $outletId, 'Bar', $drinkCats);
        }
    }

    private function kitchen(int $companyId, int $outletId, string $name, array $categoryIds): int
    {
        $id = DB::table('tbl_kitchens')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('name', $name)->where('del_status', 'Live')->value('id')
            ?: DB::table('tbl_kitchens')->insertGetId(['name' => $name, 'printer_id' => null, 'print_server_url' => '',
                'company_id' => $companyId, 'del_status' => 'Live', 'outlet_id' => $outletId]);
        foreach ($categoryIds as $cat) {
            if (! DB::table('tbl_kitchen_categories')->where('kitchen_id', $id)->where('cat_id', $cat)->where('del_status', 'Live')->exists()) {
                DB::table('tbl_kitchen_categories')->insert(['kitchen_id' => $id, 'cat_id' => $cat, 'via_printer' => 0,
                    'del_status' => 'Live', 'outlet_id' => $outletId]);
            }
        }

        return (int) $id;
    }

    /** Buying prices round more finely than selling prices, so profit per item stays close to real. */
    private function cost(float $ugx, array $money): float
    {
        $step = max($money['round_to'] / 5, 0.01);

        return round($ugx * $money['price_factor'] / $step) * $step;
    }

    private function price(float $ugx, array $money): float
    {
        $p = $ugx * $money['price_factor'];
        $step = $money['round_to'];

        return max($step, round($p / $step) * $step);
    }
}
