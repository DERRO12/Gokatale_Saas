<?php
/**
 * Gokatale: the features a subscription plan can include or leave out. Shared by Laravel and the
 * legacy app (like sidenav.php). Each feature is a set of Restora modules (tbl_access ids where
 * parent_id = 0); a module a plan does not include is taken out of every user's rights, the
 * owner's too, so its menu items, pages and buttons disappear. The POS, sales, menu, customers,
 * staff, settings and the daily reports are in every plan.
 *
 * A plan stores the keys it includes in tbl_pricing_plans.gk_features as JSON; NULL means all.
 */

if (!function_exists('gk_plan_features')) {
    function gk_plan_features(): array
    {
        return array(
            'kitchen' => array('Kitchen and waiter screens', 'Orders show on kitchen and bar screens; waiters take orders on a phone.', array(98, 104, 362)),
            'tables' => array('Tables and dining areas', 'Dine-in orders by table, table plan and table QR codes.', array(275, 280)),
            'modifiers' => array('Modifiers (extras)', 'Add-ons like extra cheese or no onions, with their own prices.', array(223)),
            'stock' => array('Stock and ingredients', 'Stock levels, low-stock alerts, recipes, corrections, waste, transfers and production.', array(129, 131, 137, 112, 207, 212, 217, 169, 171, 173, 193, 307, 346, 325, 340, 337)),
            'purchases' => array('Purchases and suppliers', 'Receive stock from suppliers, supplier balances and payments.', array(106, 244, 147, 181, 183, 189)),
            'expenses' => array('Expenses', 'Record rent, salaries and other costs, with an expense report.', array(142, 255, 191)),
            'credit' => array('Customer credit', 'Sell now and let regular customers pay later, with statements.', array(151, 185, 187)),
            'promotions' => array('Promotions and loyalty points', 'Discounts, happy hours and loyalty points for customers.', array(118, 203, 205)),
            'attendance' => array('Staff attendance', 'Check in and check out, with an attendance report.', array(155, 179, 310)),
            'reports' => array('Profit and advanced reports', 'Profit and loss, item analysis, tax, sales by category, tips and the activity log.', array(175, 163, 167, 197, 195, 199, 201, 332, 370)),
            'online' => array('Online orders and website', 'Own ordering website, online and self orders, reservations.', array(358, 64, 364, 366, 368)),
            'messages' => array('SMS messages', 'Send SMS to customers.', array(321)),
            'delivery' => array('Delivery partners and other currencies', 'Delivery companies with their own prices, and taking other currencies.', array(270, 55)),
            'apps' => array('Windows and phone apps', 'Sell from the Windows till and the Android app, even offline.', array()),
        );
    }

    /** The feature keys a plan includes; null (not set) means every feature. */
    function gk_plan_feature_keys($json): array
    {
        $all = array_keys(gk_plan_features());
        if ($json === null || $json === '') return $all;
        $keys = json_decode((string) $json, true);

        return is_array($keys) ? array_values(array_intersect($all, $keys)) : $all;
    }

    function gk_plan_has($json, string $feature): bool
    {
        return in_array($feature, gk_plan_feature_keys($json), true);
    }

    /** Module ids the plan leaves out. */
    function gk_plan_blocked_modules($json): array
    {
        $on = gk_plan_feature_keys($json);
        $out = array();
        foreach (gk_plan_features() as $key => $f) {
            if (!in_array($key, $on, true)) $out = array_merge($out, $f[2]);
        }

        return array_values(array_unique(array_map('intval', $out)));
    }

    /** The feature a module belongs to, for the "not in your plan" page. */
    function gk_plan_feature_of_module(int $module): ?string
    {
        foreach (gk_plan_features() as $key => $f) {
            if (in_array($module, $f[2], true)) return $key;
        }

        return null;
    }

    /** Module id from a rights key like "view-129"; 0 when there is none. */
    function gk_plan_key_module(string $key): int
    {
        $p = strrpos($key, '-');

        return $p === false ? 0 : (int) substr($key, $p + 1);
    }

    /**
     * The module a back-office path belongs to, read from the sidebar's links, so a page left out
     * of the plan cannot be opened by typing its address. 0 when the path is not a menu page.
     */
    function gk_plan_path_module(string $path): int
    {
        if (!function_exists('gk_sidenav_items')) require_once __DIR__ . '/sidenav.php';
        $path = strtolower(trim($path, '/'));
        if ($path === '') return 0;
        // The longest menu link the path starts with wins ("manage/tables" over "manage").
        $best = ''; $module = 0;
        foreach (gk_sidenav_items() as $items) {
            foreach ($items as $it) {
                foreach (array_merge(array(array($it[0], $it[1], $it[2])), $it[5]) as $k) {
                    $p = strtolower(trim($k[1], '/'));
                    if ($p !== '' && strlen($p) > strlen($best) && ($path === $p || strpos($path, $p . '/') === 0)) {
                        $best = $p; $module = gk_plan_key_module((string) $k[2]);
                    }
                }
            }
        }
        if ($module) return $module;
        // Controllers whose pages are not all in the menu.
        $prefix = array('kitchen/' => 98, 'waiter/' => 104, 'purchase/' => 106, 'supplierpayment/' => 147, 'expense/' => 142,
            'waste/' => 137, 'transfer/' => 112, 'inventory_adjustment/' => 131, 'production/' => 340, 'premadefood/' => 325,
            'promotion/' => 118, 'attendance/' => 155, 'customer_due_receive/' => 151, 'modifier/' => 223, 'frontend/' => 358,
            'short_message_service/' => 321, 'multiplecurrency/' => 55);
        foreach ($prefix as $p => $m) {
            if (strpos($path . '/', $p) === 0) return $m;
        }

        return 0;
    }
}
