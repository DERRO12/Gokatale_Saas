<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Stock of a shop's items in one outlet: what is left, what it is worth, and moving it in (LPO) or out (invoice). */
class Stock
{
    public function __construct(private int $companyId, private int $outletId)
    {
        require_once resource_path('gk/stock.php');
    }

    /** @return Collection<int, object{food_id:int, ingredient_id:int, alert:float, cost:float, stock_left:float}> by item id */
    public function left(bool $forPos = false): Collection
    {
        $sql = gk_stock_sql($this->companyId, $this->outletId);
        if ($forPos) {   // an item sold in sizes has stock on each size, not on itself
            $sql = "SELECT s.* FROM ($sql) s JOIN tbl_food_menus m ON m.id = s.food_id AND COALESCE(m.is_variation, 0) <> 1";
        }

        return collect(DB::select($sql))->keyBy('food_id');
    }

    /** Items on sale that are counted in stock, with barcode, prices and what is left. */
    public function items(): Collection
    {
        $sql = gk_stock_sql($this->companyId, $this->outletId);

        return collect(DB::select("SELECT m.id, IF(p.id IS NULL, m.name, CONCAT(p.name, ' ', m.name)) name, m.code, m.sale_price price, c.category_name category, s.ingredient_id, s.alert, s.cost, s.stock_left
            FROM ($sql) s JOIN tbl_food_menus m ON m.id = s.food_id AND m.del_status = 'Live'
            LEFT JOIN tbl_food_menus p ON p.id = m.parent_id AND m.parent_id > 0
            LEFT JOIN tbl_food_menu_categories c ON c.id = COALESCE(p.category_id, m.category_id) ORDER BY name"));
    }

    /**
     * Receives goods bought on an LPO: one purchase (Stock received), which adds to stock and to the accounts.
     *
     * @param  list<array{ingredient_id: int, qty: float, price: float}>  $lines
     */
    public function receive(object $doc, int $supplierId, array $lines, float $other, float $paid, int $paymentId, int $userId, ?string $theirInvoice = null): int
    {
        $total = $other + array_sum(array_map(fn ($l) => $l['qty'] * $l['price'], $lines));
        $last = (int) DB::table('tbl_purchase')->where('outlet_id', $this->outletId)->lockForUpdate()->count();
        $id = DB::table('tbl_purchase')->insertGetId([
            'reference_no' => str_pad((string) ($last + 1), 6, '0', STR_PAD_LEFT), 'supplier_id' => $supplierId, 'date' => now()->toDateString(),
            'subtotal' => $total - $other, 'other' => $other, 'grand_total' => $total, 'paid' => $paid, 'due' => max(0, $total - $paid), 'note' => 'Goods received on '.$doc->number,
            'payment_id' => $paymentId, 'user_id' => $userId, 'outlet_id' => $this->outletId, 'gk_doc_id' => $doc->id, 'gk_supplier_invoice' => $theirInvoice,
            'counter_id' => (int) DB::table('tbl_register')->where('outlet_id', $this->outletId)->where('register_status', 1)->orderByRaw('user_id = ? DESC', [$userId])->orderByDesc('id')->value('counter_id'),
            'added_date_time' => now(), 'del_status' => 'Live']);
        foreach ($lines as $l) {
            $ing = DB::table('tbl_ingredients')->where('company_id', $this->companyId)->where('id', $l['ingredient_id'])->first();
            $unit = $l['price'] / ((float) $ing->conversion_rate ?: 1);
            DB::table('tbl_purchase_ingredients')->insert(['ingredient_id' => $ing->id, 'unit_price' => $l['price'], 'quantity_amount' => $l['qty'],
                'total' => $l['qty'] * $l['price'], 'cost_per_unit' => $unit, 'purchase_id' => $id, 'outlet_id' => $this->outletId, 'del_status' => 'Live']);
            // The same prices the purchase page keeps: last price, average of the last three buys, and recipes that use it.
            $avg = DB::table('tbl_purchase_ingredients')->where('outlet_id', $this->outletId)->where('ingredient_id', $ing->id)->where('del_status', 'Live')
                ->orderByDesc('id')->limit(3)->pluck('cost_per_unit')->avg();
            DB::table('tbl_ingredients')->where('id', $ing->id)->update(['purchase_price' => $l['price'], 'consumption_unit_cost' => $unit, 'average_consumption_per_unit' => $avg]);
            DB::table('tbl_food_menus_ingredients')->where('ingredient_id', $ing->id)->where('del_status', 'Live')->update(['cost' => $unit, 'total' => DB::raw('consumption * '.(float) $unit)]);
            if ((int) $ing->is_direct_food === 2 && $ing->food_id) {
                DB::table('tbl_food_menus')->where('company_id', $this->companyId)->where('id', $ing->food_id)->update(['purchase_price' => $l['price'], 'total_cost' => $l['price']]);
            }
        }

        return $id;
    }

    /** Puts back what an invoice had taken out. */
    public function undoInvoice(int $docId): void
    {
        $ids = DB::table('tbl_inventory_adjustment')->where('gk_doc_id', $docId)->where('outlet_id', $this->outletId)->where('del_status', 'Live')->pluck('id');
        DB::table('tbl_inventory_adjustment_ingredients')->whereIn('inventory_adjustment_id', $ids)->update(['del_status' => 'Deleted']);
        DB::table('tbl_inventory_adjustment')->whereIn('id', $ids)->update(['del_status' => 'Deleted']);
    }

    /**
     * Takes an invoice's items out of stock, as one "Minus" stock correction named after the invoice.
     *
     * @param  array<int, float>  $quantities  item id => pieces
     */
    public function takeForInvoice(int $docId, string $number, string $date, array $quantities, int $userId): void
    {
        $lines = $this->left()->only(array_keys($quantities));
        if ($lines->isEmpty()) {
            return;
        }
        $id = DB::table('tbl_inventory_adjustment')->insertGetId(['reference_no' => $number, 'date' => $date, 'note' => 'Sold on invoice '.$number,
            'employee_id' => $userId, 'user_id' => $userId, 'outlet_id' => $this->outletId, 'gk_doc_id' => $docId, 'del_status' => 'Live']);
        DB::table('tbl_inventory_adjustment_ingredients')->insert($lines->map(fn ($s) => ['ingredient_id' => $s->ingredient_id, 'consumption_amount' => $quantities[$s->food_id],
            'consumption_status' => 'Minus', 'inventory_adjustment_id' => $id, 'outlet_id' => $this->outletId, 'del_status' => 'Live'])->values()->all());
    }

    /**
     * What cannot be sold when the shop does not allow selling more than it has.
     *
     * @param  array<int, float>  $quantities
     * @return list<string>
     */
    public function short(array $quantities): array
    {
        $names = DB::table('tbl_food_menus')->where('company_id', $this->companyId)->whereIn('id', array_keys($quantities))->pluck('name', 'id');

        return $this->left()->only(array_keys($quantities))->filter(fn ($s) => $quantities[$s->food_id] > (float) $s->stock_left + 0.0005)
            ->map(fn ($s) => ($names[$s->food_id] ?? 'Item').': '.gk_stock_text(max(0, $s->stock_left)).' left')->values()->all();
    }
}
