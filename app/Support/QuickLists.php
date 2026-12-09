<?php

namespace App\Support;

/**
 * Gokatale: simple lists the owner manages on one page (add, rename, delete in the list itself).
 *
 * table   the legacy table; module the rights module (add-/update-/delete-/view- on tbl_access)
 * scope   'outlet' (belongs to the outlet in use) or 'company'
 * fields  column => [label, type text|number|area, required, default]
 * guard   [SQL that returns a row when the item is still in use (bound: id, company), message]
 */
class QuickLists
{
    public static function all(): array
    {
        return [
            'tables' => [
                'title' => 'Tables', 'one' => 'table', 'table' => 'tbl_tables', 'module' => 280, 'scope' => 'outlet',
                'fields' => ['name' => ['Table name', 'text', true, ''], 'sit_capacity' => ['Seats', 'number', false, 4], 'area' => ['Area', 'area', false, null]],
                'insert' => ['table_type' => 1, 'position' => '', 'description' => '', 'is_setting' => 1],
                'user' => true, 'many' => true, 'with' => 'areas', 'order' => 'id',
                'guard' => ["SELECT 1 FROM tbl_sales WHERE table_id = ? AND company_id = ? AND order_status IN (1,2) AND del_status = 'Live' LIMIT 1", 'This table has an open order. Close the order first.'],
                'help' => 'Tables appear on the POS table picker. Add several at once with the number box.',
            ],
            'areas' => [
                'title' => 'Areas', 'one' => 'area', 'table' => 'tbl_areas', 'module' => 275, 'scope' => 'outlet',
                'fields' => ['area_name' => ['Area name', 'text', true, '']],
                'insert' => ['description' => ''], 'order' => 'id',
                'guard' => ["SELECT 1 FROM tbl_tables WHERE area = ? AND company_id = ? AND del_status = 'Live' LIMIT 1", 'This area still has tables. Move or delete them first.'],
                'help' => 'Areas group your tables, for example Inside, Terrace or VIP.',
            ],
            'tills' => [
                'title' => 'Tills', 'one' => 'till', 'table' => 'tbl_counters', 'module' => 353, 'scope' => 'outlet',
                'fields' => ['name' => ['Till name', 'text', true, ''], 'description' => ['Note', 'text', false, '']],
                'insert' => [], 'user' => true, 'printer' => true, 'order' => 'id',
                'guard' => ["SELECT 1 FROM tbl_register WHERE counter_id = ? AND company_id = ? AND register_status = 1 LIMIT 1", 'This till is open. Close its register first.'],
                'help' => 'Each till is a place where staff take payments. Receipts print from the browser.',
            ],
            'payment-methods' => [
                'title' => 'Payment methods', 'one' => 'payment method', 'table' => 'tbl_payment_methods', 'module' => 260, 'scope' => 'company',
                'fields' => ['name' => ['Name', 'text', true, ''], 'description' => ['Note', 'text', false, '']],
                'insert' => ['order_by' => 0], 'user' => true, 'order' => 'order_by', 'keep_one' => true,
                'help' => 'These show on the payment screen, for example Cash, Mobile Money, Card.',
            ],
            'menu-categories' => [
                'title' => 'Menu categories', 'one' => 'category', 'table' => 'tbl_food_menu_categories', 'module' => 229, 'scope' => 'company',
                'fields' => ['category_name' => ['Category', 'text', true, ''], 'description' => ['Note', 'text', false, '']],
                'insert' => ['order_by' => 0, 'category_image' => ''], 'user' => true, 'order' => 'order_by',
                'guard' => ["SELECT 1 FROM tbl_food_menus WHERE category_id = ? AND company_id = ? AND del_status = 'Live' LIMIT 1", 'This category still has menu items. Move or delete them first.'],
                'help' => 'Categories are the tabs on the POS, for example Food, Drinks, Snacks.',
            ],
            'expense-types' => [
                'title' => 'Expense types', 'one' => 'expense type', 'table' => 'tbl_expense_items', 'module' => 255, 'scope' => 'company',
                'fields' => ['name' => ['Name', 'text', true, ''], 'description' => ['Note', 'text', false, '']],
                'insert' => [], 'user' => true, 'order' => 'id',
                'help' => 'Used when you record an expense, for example Rent, Gas, Transport.',
            ],
            'units' => [
                'title' => 'Units', 'one' => 'unit', 'table' => 'tbl_units', 'module' => 212, 'scope' => 'company',
                'fields' => ['unit_name' => ['Unit', 'text', true, ''], 'description' => ['Note', 'text', false, '']],
                'insert' => [], 'order' => 'id',
                'guard' => ["SELECT 1 FROM tbl_ingredients WHERE (unit_id = ? OR purchase_unit_id = ?) AND company_id = ? AND del_status = 'Live' LIMIT 1", 'Ingredients still use this unit.', 2],
                'help' => 'How you count stock, for example kg, litre, piece.',
            ],
            'ingredient-categories' => [
                'title' => 'Ingredient categories', 'one' => 'category', 'table' => 'tbl_ingredient_categories', 'module' => 207, 'scope' => 'company',
                'fields' => ['category_name' => ['Category', 'text', true, ''], 'description' => ['Note', 'text', false, '']],
                'insert' => [], 'user' => true, 'order' => 'id',
                'guard' => ["SELECT 1 FROM tbl_ingredients WHERE category_id = ? AND company_id = ? AND del_status = 'Live' LIMIT 1", 'Ingredients are still in this category.'],
                'help' => 'Groups for your stock items, for example Meat, Vegetables, Drinks.',
            ],
            'cash-notes' => [
                'title' => 'Cash notes and coins', 'one' => 'note or coin', 'table' => 'tbl_denominations', 'module' => 265, 'scope' => 'company',
                'fields' => ['amount' => ['Amount', 'number', true, ''], 'description' => ['Note', 'text', false, '']],
                'insert' => [], 'order' => 'amount',
                'help' => 'Used to count the cash drawer when closing the register.',
            ],
            'delivery-partners' => [
                'title' => 'Delivery partners', 'one' => 'delivery partner', 'table' => 'tbl_delivery_partners', 'module' => 270, 'scope' => 'company',
                'fields' => ['name' => ['Name', 'text', true, ''], 'description' => ['Note', 'text', false, '']],
                'insert' => ['aggregator_tran_code' => '', 'logo' => ''], 'user' => true, 'order' => 'id',
                'help' => 'For example Glovo, Jumia Food, SafeBoda, or your own riders.',
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
