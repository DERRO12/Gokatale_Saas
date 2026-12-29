<?php
/**
 * Gokatale: how many pieces of each stocked item an outlet has left. Plain PHP, used by the Laravel pages,
 * the older pages, the web till and the API of the Windows till, so every screen shows the same number.
 *
 * A stocked item (product type 3) has one line in tbl_ingredients (is_direct_food 2, food_id = the item).
 * Nothing stores the quantity: it is counted from purchases, sales, damage, corrections and transfers, with
 * the same formula as Restora's stock page (Inventory_model::getInventory).
 */
if (!function_exists('gk_stock_sql')) {
    /** SELECT food_id, ingredient_id, alert, cost, stock_left for every stocked item of a business in one outlet. */
    function gk_stock_sql(int $company, int $outlet): string
    {
        $live = "del_status='Live'";
        $sum = "SELECT ingredient_id, SUM(quantity_amount) q FROM";
        $parts = [
            "$sum tbl_purchase_ingredients WHERE outlet_id=$outlet AND $live GROUP BY ingredient_id",
            "$sum tbl_production_ingredients WHERE outlet_id=$outlet AND $live AND status=1 GROUP BY ingredient_id",
            "$sum tbl_transfer_ingredients WHERE to_outlet_id=$outlet AND $live AND status=1 AND transfer_type=1 GROUP BY ingredient_id",
            "SELECT ingredient_id, -SUM(quantity_amount) q FROM tbl_transfer_ingredients WHERE from_outlet_id=$outlet AND $live AND status=1 AND transfer_type=1 GROUP BY ingredient_id",
            "$sum tbl_transfer_received_ingredients WHERE to_outlet_id=$outlet AND $live AND status=1 GROUP BY ingredient_id",
            "SELECT ingredient_id, -SUM(quantity_amount) q FROM tbl_transfer_received_ingredients WHERE from_outlet_id=$outlet AND $live AND status=1 GROUP BY ingredient_id",
            // Stocked items are bought and sold in the same unit (conversion rate 1), so these add up directly.
            "SELECT ingredient_id, -SUM(consumption) q FROM tbl_sale_consumptions_of_menus WHERE outlet_id=$outlet AND $live GROUP BY ingredient_id",
            "SELECT ingredient_id, -SUM(consumption) q FROM tbl_sale_consumptions_of_modifiers_of_menus WHERE outlet_id=$outlet AND $live GROUP BY ingredient_id",
            "SELECT ingredient_id, -SUM(waste_amount) q FROM tbl_waste_ingredients WHERE outlet_id=$outlet AND $live GROUP BY ingredient_id",
            "SELECT ingredient_id, SUM(IF(consumption_status='Plus', consumption_amount, -consumption_amount)) q FROM tbl_inventory_adjustment_ingredients
                WHERE outlet_id=$outlet AND $live AND consumption_status IN ('Plus','Minus') GROUP BY ingredient_id",
        ];

        return "SELECT i.food_id, i.id ingredient_id, COALESCE(i.alert_quantity,0) alert, COALESCE(i.purchase_price,0) cost, ROUND(COALESCE(s.q,0),3) stock_left
            FROM tbl_ingredients i LEFT JOIN (SELECT ingredient_id, SUM(q) q FROM (" . implode(' UNION ALL ', $parts) . ") m GROUP BY ingredient_id) s ON s.ingredient_id = i.id
            WHERE i.company_id=$company AND i.is_direct_food=2 AND i.food_id IS NOT NULL AND i.$live";
    }

    /** 12, 3.5 or -2: no trailing zeros. */
    function gk_stock_text($q): string
    {
        $t = rtrim(rtrim(number_format((float) $q, 2, '.', ','), '0'), '.');

        return $t === '-0' || $t === '' ? '0' : $t;
    }
}
