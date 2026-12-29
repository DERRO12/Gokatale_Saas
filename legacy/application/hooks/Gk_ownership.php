<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Many businesses share these tables, and Restora's addresses and forms carry plain record numbers. This is the one
 * place that answers "does this record belong to the business of the person who is logged in?". The tenant guard asks it
 * for the numbers in an address or a form before any controller runs, and Common_model asks it again by record.
 */
class Gk_ownership {

    /** Tables that say whose they are through another table: table => array(column, parent table). */
    private static $via = array(
        'tbl_transfer_ingredients' => array('transfer_id', 'tbl_transfer'),
        'tbl_customer_address' => array('customer_id', 'tbl_customers'),
        'tbl_running_orders' => array('user_id', 'tbl_users'),
        'tbl_role_access' => array('role_id', 'tbl_roles'),
        'tbl_user_menu_access' => array('user_id', 'tbl_users'),
    );

    /** Rows of business 1 that every business uses (the first walk-in customer, cash and loyalty points). */
    private static $shared = array('tbl_customers', 'tbl_payment_methods', 'tbl_companies');

    /** The record an address ends with: Controller/method/<number>. */
    private static $segment = array(
        'area' => 'tbl_areas', 'attendance' => 'tbl_attendance', 'counter' => 'tbl_counters', 'customer' => 'tbl_customers',
        'customer_due_receive' => 'tbl_customer_due_receives', 'deliverypartner' => 'tbl_delivery_partners',
        'denomination' => 'tbl_denominations', 'expense' => 'tbl_expenses', 'expenseitems' => 'tbl_expense_items',
        'foodmenu' => 'tbl_food_menus', 'foodmenucategory' => 'tbl_food_menu_categories', 'ingredient' => 'tbl_ingredients',
        'ingredientcategory' => 'tbl_ingredient_categories', 'inventory_adjustment' => 'tbl_inventory_adjustment',
        'kitchen' => 'tbl_kitchens', 'master' => 'tbl_users', 'modifier' => 'tbl_modifiers',
        'multiplecurrency' => 'tbl_multiple_currencies', 'outlet' => 'tbl_outlets', 'paymentmethod' => 'tbl_payment_methods',
        'premadefood' => 'tbl_ingredients', 'printer' => 'tbl_printers', 'production' => 'tbl_production',
        'promotion' => 'tbl_promotions', 'purchase' => 'tbl_purchase', 'register' => 'tbl_register', 'role' => 'tbl_roles',
        'sale' => 'tbl_sales', 'supplier' => 'tbl_suppliers', 'supplierpayment' => 'tbl_supplier_payments',
        'table' => 'tbl_tables', 'transfer' => 'tbl_transfer', 'unit' => 'tbl_units', 'user' => 'tbl_users',
        'waste' => 'tbl_wastes', 'setting' => 'tbl_companies', 'whitelabel' => 'tbl_companies',
        'frontend/addeditexplore' => 'tbl_explores', 'frontend/deleteexplore' => 'tbl_explores',
        'frontend/addeditphoto' => 'tbl_galleries', 'frontend/deletephoto' => 'tbl_galleries', 'frontend/deletecontact' => 'tbl_contacts',
        'frontend/availableonlinefoods' => 'tbl_outlets', 'report/cashierzreport' => 'tbl_register',
        'sale/pos' => 'tbl_users', 'sale/get_all_information_of_a_sale' => '', 'sale/get_all_information_of_a_sale_kitchen' => '',
        'waiter/get_all_information_of_a_sale_waiter_type' => 'tbl_kitchen_sales',
        'kitchen/get_all_information_of_a_sale_kitchen_type' => 'tbl_kitchen_sales',
    );

    /** Record numbers in forms and AJAX calls, by field name. */
    private static $field = array(
        'outlet_id' => 'tbl_outlets', 'hidden_outlet_id' => 'tbl_outlets', 'to_outlet_id' => 'tbl_outlets', 'from_outlet_id' => 'tbl_outlets',
        'company_id' => 'tbl_companies', 'user_id' => 'tbl_users', 'employee_id' => 'tbl_users', 'waiter_id' => 'tbl_users',
        'delivery_order_user_id' => 'tbl_users', 'dine_in_order_user_id' => 'tbl_users', 'take_away_order_user_id' => 'tbl_users',
        'customer_id' => 'tbl_customers', 'supplier_id' => 'tbl_suppliers', 'role_id' => 'tbl_roles', 'counter_id' => 'tbl_counters',
        'printer_id' => 'tbl_printers', 'invoice_printer_id' => 'tbl_printers', 'bill_printer_id' => 'tbl_printers',
        'kitchen_id' => 'tbl_kitchens', 'table_id' => 'tbl_tables', 'area_id' => 'tbl_areas', 'hold_id' => 'tbl_holds',
        'food_menu_id' => 'tbl_food_menus', 'buy_food_menu_id' => 'tbl_food_menus', 'get_food_menu_id' => 'tbl_food_menus',
        'expense_item_id' => 'tbl_expense_items', 'orders_table_id' => 'tbl_orders_table', 'purchase_id' => 'tbl_purchase',
        'sale_id' => 'tbl_sales', 'sale_id_old_sale_id' => 'tbl_sales', 'ingredient_id' => 'tbl_ingredients',
        'customer_delivery_address_modal_id' => 'tbl_customer_address', 'sales_details_id' => 'tbl_kitchen_sales_details',
        'selected_sales_detail_ids' => 'tbl_kitchen_sales_details', 'sale_details_id' => 'tbl_kitchen_sales_details',
        'payment_method_id' => 'tbl_payment_methods',
        // The same field name means another table in some places.
        'kitchen/sale_id' => 'tbl_kitchen_sales', 'waiter/sale_id' => 'tbl_kitchen_sales',
        'kitchen/previous_id' => 'tbl_kitchen_sales_details:previous_id', 'waiter/previous_id' => 'tbl_kitchen_sales_details:previous_id',
        'kitchen/notification_id' => 'tbl_notification_bar_kitchen_panel', 'kitchen/notifications' => 'tbl_notification_bar_kitchen_panel',
        'waiter/notification_id' => 'tbl_notifications', 'waiter/notifications' => 'tbl_notifications',
        'sale/notification_id' => 'tbl_notifications', 'sale/notifications' => 'tbl_notifications',
        'sale/setorderpulled/sale_id' => 'tbl_kitchen_sales', 'sale/setorderinvoicepulled/sale_id' => 'tbl_kitchen_sales',
        'sale/setorderinvoiceupdated/sale_id' => 'tbl_kitchen_sales',
        'sale/setorderinvoicedeleted/sale_id' => 'tbl_kitchen_sales', 'sale/removepulleddata/id' => 'tbl_running_orders',
        'authentication/changereservation/id' => 'tbl_reservations', 'authentication/removereservation/id' => 'tbl_reservations',
        'authentication/sale_id' => '',
        'authentication/cats' => 'tbl_food_menu_categories', 'authentication/payments' => 'tbl_payment_methods',
    );

    private static $cols = array();

    /** false when the record exists and belongs to another business. $read also lets the shared rows of business 1 through. */
    public static function owns($table, $id, $read = false, $key = 'id') {
        $CI =& get_instance();
        if (!isset($CI->session)) return true;
        $cid = (int) $CI->session->userdata('company_id');
        if (!$cid || !$CI->session->userdata('user_id') || !is_scalar($id) || !ctype_digit((string) $id) || !(int) $id) return true;
        $db = $CI->db;
        if (!isset(self::$cols[$table])) {
            $q = $db->query('SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN ("company_id","outlet_id")', array($table));
            self::$cols[$table] = $q ? array_column($q->result_array(), 'c') : array();
        }
        $cols = self::$cols[$table];
        $via = isset(self::$via[$table]) ? self::$via[$table] : null;
        if ($table === 'tbl_companies') $owner = (int) $id;
        elseif (!$cols && !$via) return true;
        else {
            // A raw query: this can be asked while a controller is half way through building its own.
            $q = $db->query('SELECT ' . ($via ? '`' . $via[0] . '`' : '`' . implode('`,`', $cols) . '`') . ' FROM `' . $table . '` WHERE `' . $key . '` = ? LIMIT 1', array((int) $id));
            $row = $q ? $q->row_array() : null;
            if (!$row) return true;
            if ($via) return self::owns($via[1], $row[$via[0]], $read);
            $owner = isset($row['company_id']) ? (int) $row['company_id'] : 0;
            if (!$owner && !empty($row['outlet_id'])) {
                $q = $db->query('SELECT company_id FROM tbl_outlets WHERE id = ?', array((int) $row['outlet_id']));
                $o = $q ? $q->row() : null;
                $owner = $o ? (int) $o->company_id : 0;
            }
        }
        return !$owner || $owner === $cid || ($read && $owner === 1 && in_array($table, self::$shared, true));
    }

    /** Checks every record number of this request. Returns the table of the first record that is not theirs, or ''. */
    public static function foreign($CI) {
        $c = strtolower((string) $CI->uri->rsegment(1));
        $m = strtolower((string) $CI->uri->rsegment(2));
        $table = isset(self::$segment["$c/$m"]) ? self::$segment["$c/$m"] : (isset(self::$segment[$c]) ? self::$segment[$c] : '');
        if ($table && !self::owns($table, $CI->uri->rsegment(3))) return $table;
        if ($c === 'sale' && $m === 'pos') {
            if (!self::owns('tbl_outlets', $CI->uri->rsegment(4))) return 'tbl_outlets';
            if (!self::owns('tbl_sales', $CI->uri->rsegment(5))) return 'tbl_sales';
        }
        if ($c === 'report' && $m === 'printdailysummaryreport' && !self::owns('tbl_outlets', $CI->uri->rsegment(4))) return 'tbl_outlets';
        foreach (array($_GET, $_POST) as $in) {
            foreach ($in as $name => $value) {
                $n = strtolower((string) $name);
                $t = '';
                foreach (array("$c/$m/$n", "$c/$n", $n) as $k) {
                    if (isset(self::$field[$k])) { $t = self::$field[$k]; break; }
                }
                if (!$t) continue;
                list($t, $key) = array_pad(explode(':', $t), 2, 'id');
                $ids = is_array($value) ? $value : explode(',', trim((string) $value, " \"'"));
                foreach ($ids as $id) {
                    if (is_scalar($id) && !self::owns($t, trim((string) $id), true, $key)) return $t;
                }
            }
        }
        return '';
    }
}
