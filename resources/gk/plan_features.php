<?php
/**
 * Gokatale: what a subscription plan can include. Shared by Laravel and the legacy app.
 *
 * Every module in the back-office menu can be ticked on or off for a plan, one by one, grouped
 * like the menu (resources/gk/sidenav.php). A module is a Restora module (tbl_access id with
 * parent_id 0); one a plan leaves out is taken out of every user's rights, the owner's too, so
 * its menu items, pages and buttons disappear. Only the POS itself and the user's own account
 * pages are always on. "Windows and phone apps" is a separate switch.
 *
 * A plan stores the keys it includes in tbl_pricing_plans.gk_features as JSON ("m<module id>" and
 * "apps"); NULL means everything, so modules added later reach full plans by themselves.
 */

if (!function_exists('gk_plan_features')) {
    /** Modules always on: the POS and the user's own profile, password, PIN and security question. */
    function gk_plan_core_modules(): array
    {
        return array(73, 298, 300, 330, 302);
    }

    /** Modules with no menu page of their own go with the menu module they belong to. */
    function gk_plan_followers(): array
    {
        return array(
            155 => array(310),               // attendance: check in / out
            358 => array(64, 364, 366, 368, 49), // online and website: self order, online order, reservations, website look
            175 => array(199),               // profit and loss: tips report
            142 => array(191),               // expenses: expense report
            165 => array(177),               // sales by date: the second daily sale report
            161 => array(159),               // daily summary: register report
            6 => array(31, 34, 35),          // restaurant details: settings, printers
            280 => array(275),               // tables: dining areas
        );
    }

    /**
     * Groups of tickable entries, in menu order:
     *   group label => [ key => [label, [module ids]] ]
     */
    function gk_plan_catalog(): array
    {
        if (!function_exists('gk_sidenav_items')) require_once __DIR__ . '/sidenav.php';
        $core = gk_plan_core_modules();
        $follow = gk_plan_followers();
        $seen = array();
        $groups = array();
        foreach (gk_sidenav_items() as $group => $items) {
            foreach ($items as $it) {
                $own = gk_plan_key_module((string) $it[2]);
                $pages = $it[5] ? $it[5] : array(array($it[0], $it[1], $it[2]));
                $count = array();
                foreach ($pages as $k) { $m = gk_plan_key_module((string) $k[2]); $count[$m] = ($count[$m] ?? 0) + 1; }
                foreach ($pages as $k) {
                    $m = gk_plan_key_module((string) $k[2]);
                    if ($m <= 0 || in_array($m, $core, true) || isset($seen[$m])) continue;
                    $seen[$m] = true;
                    $label = ($m === $own && $count[$m] > 1) ? $it[0] : $k[0];
                    $mods = array_merge(array($m), $follow[$m] ?? array());
                    $groups[$it[0]]['m' . $m] = array($label, $mods);
                }
            }
        }
        $groups['Apps']['apps'] = array('Windows and phone apps', array());

        return $groups;
    }

    /** Every entry, flat: key => [label, group, modules]. */
    function gk_plan_features(): array
    {
        static $flat = null;
        if ($flat !== null) return $flat;
        $flat = array();
        foreach (gk_plan_catalog() as $group => $entries) {
            foreach ($entries as $key => $e) $flat[$key] = array($e[0], $group, $e[1]);
        }

        return $flat;
    }

    /** Entries only restaurants use: kitchen and waiter screens, tables, recipes and the like. */
    function gk_plan_restaurant_only(): array
    {
        return array('m98', 'm104', 'm223', 'm325', 'm346', 'm217', 'm207', 'm340', 'm370', 'm362', 'm169', 'm337', 'm280', 'm270');
    }

    /** The keys a plan includes; null (not set) means every one. */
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
        if ($json === null || $json === '') return array();
        $on = gk_plan_feature_keys($json);
        $out = array();
        foreach (gk_plan_features() as $key => $f) {
            if (!in_array($key, $on, true)) $out = array_merge($out, $f[2]);
        }

        return array_values(array_diff(array_unique(array_map('intval', $out)), gk_plan_core_modules()));
    }

    /** The entry a module belongs to, for the "not in your plan" page. */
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
            'short_message_service/' => 321, 'multiplecurrency/' => 55, 'user/' => 291, 'role/' => 285, 'outlet/' => 67,
            'foodmenu/' => 234, 'foodmenucategory/' => 229, 'ingredient/' => 217, 'supplier/' => 244, 'customer/' => 249);
        foreach ($prefix as $p => $m) {
            if (strpos($path . '/', $p) === 0) return $m;
        }

        return 0;
    }
}
