<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Adds menu categories and items the way Restora's own menu pages store them, including the
 * per-outlet lists and prices the POS reads (tbl_outlets.food_menus / food_menu_prices).
 * Used by the starter menu and the product import.
 */
class MenuWriter
{
    /** @var array<int, array{0: float, 1: float, 2: float}> items added since the last flush, by id */
    private array $pending = [];

    public function __construct(private int $companyId, private int $userId) {}

    public function category(string $name): int
    {
        $name = mb_substr(trim($name) ?: 'General', 0, 50);
        $id = DB::table('tbl_food_menu_categories')->where('company_id', $this->companyId)->where('del_status', 'Live')
            ->whereRaw('LOWER(category_name) = ?', [mb_strtolower($name)])->value('id');

        return (int) ($id ?: DB::table('tbl_food_menu_categories')->insertGetId([
            'category_name' => $name, 'description' => '', 'user_id' => $this->userId,
            'company_id' => $this->companyId, 'order_by' => 0, 'del_status' => 'Live',
        ]));
    }

    /**
     * @param  string  $kind  food, beverage or bar (drives Restora's beverage and bar flags)
     * @return int|null the new item's id, or null when an item with this name is already on the menu
     */
    public function item(int $categoryId, string $name, float $price, string $kind = 'food', ?float $takeAway = null, ?float $delivery = null, ?string $code = null): ?int
    {
        $name = mb_substr(trim($name), 0, 250);
        $exists = DB::table('tbl_food_menus')->where('company_id', $this->companyId)->where('del_status', 'Live')
            ->where('parent_id', 0)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        if ($name === '' || $exists) {
            return null;
        }
        $takeAway ??= $price;
        $delivery ??= $price;
        $id = DB::table('tbl_food_menus')->insertGetId([
            'code' => mb_substr($code ?: $this->nextCode(), 0, 50),
            'name' => $name,
            'alternative_name' => '',
            'category_id' => $categoryId,
            'description' => '',
            'sale_price' => $price,
            'sale_price_take_away' => $takeAway,
            'sale_price_delivery' => $delivery,
            'delivery_price' => '[]',
            'tax_information' => '[]',
            'tax_string' => '',
            'user_id' => $this->userId,
            'company_id' => $this->companyId,
            'veg_item' => 'Veg No',
            'beverage_item' => $kind === 'beverage' ? 'Beverage Yes' : 'Beverage No',
            'bar_item' => $kind === 'bar' ? 'Bar Yes' : 'Bar No',
            'parent_id' => 0,
            'product_type' => 1,
            'total_cost' => 0,
            'loyalty_point' => 0,
            'del_status' => 'Live',
        ]);
        $this->pending[$id] = [$price, $takeAway, $delivery];

        return $id;
    }

    /** Puts the items added so far on every outlet's menu, with their prices. */
    public function flush(): void
    {
        if (! $this->pending) {
            return;
        }
        $outlets = DB::table('tbl_outlets')->where('company_id', $this->companyId)->where('del_status', 'Live')
            ->lockForUpdate()->get(['id', 'food_menus', 'food_menu_prices', 'delivery_price']);
        foreach ($outlets as $o) {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) $o->food_menus))));
            $prices = json_decode((string) $o->food_menu_prices, true) ?: [];
            $delivery = json_decode((string) $o->delivery_price, true) ?: [];
            foreach ($this->pending as $id => [$p, $t, $d]) {
                if (! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
                $prices['tmp'.$id] = "$p||$t||$d";
                $delivery['index_'.$id] ??= '[]';
            }
            DB::table('tbl_outlets')->where('id', $o->id)->update([
                'food_menus' => implode(',', $ids),
                'food_menu_prices' => json_encode($prices),
                'delivery_price' => json_encode($delivery),
            ]);
        }
        $this->pending = [];
    }

    private function nextCode(): string
    {
        static $n = [];
        $n[$this->companyId] ??= (int) DB::table('tbl_food_menus')->where('company_id', $this->companyId)->count();

        return str_pad((string) ++$n[$this->companyId], 3, '0', STR_PAD_LEFT);
    }
}
