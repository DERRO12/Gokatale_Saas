<?php
/**
 * Gokatale: the one back-office sidebar, drawn the same way by the Laravel pages and the
 * CodeIgniter (legacy) pages. Plain PHP so both can include it.
 *
 * gk_sidenav_render([
 *   'name' => restaurant name, 'outlet' => outlet name, 'user' => user name, 'role' => role label,
 *   'admin' => bool, 'can' => callable(string "function-module"): bool, 'url' => callable(path): string,
 *   'path' => current path (no leading slash), 'support' => bool,
 * ])
 */
if (!function_exists('gk_sidenav_items')) {
    function gk_sidenav_items(): array
    {
        // [label, path, access, icon path, match prefixes, children [label, path, access]]
        return [
            'Sell' => [
                ['Dashboard', 'overview', 'view-1', 'M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z', ['overview', 'dashboard'], []],
                ['POS', 'POSChecker/posAndWaiterMiddleman', 'pos_1-73', 'M4 4h16v12H4zM8 20h8M12 16v4', ['poschecker'], []],
                ['Sales', 'Sale/sales', 'view-123', 'M3 3v18h18M7 15l4-4 3 3 5-6', ['sale', 'customer_due_receive'], [
                    ['All sales', 'Sale/sales', 'view-123'], ['Customer payments', 'Customer_due_receive/customerDueReceives', 'view-151'], ['Promotions', 'Promotion/promotions', 'view-118'],
                ]],
                ['Customers', 'customer/customers', 'view-249', 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8z', ['customer'], [
                    ['All customers', 'customer/customers', 'view-249'], ['Add customer', 'customer/addEditCustomer', 'add-249'], ['Import customers', 'customer/uploadCustomer', 'upload_customer-249'],
                ]],
            ],
            'Kitchen & stock' => [
                ['Menu', 'foodMenu/foodMenus', 'view-234', 'M4 6h16M4 12h16M4 18h10', ['foodmenu', 'foodmenucategory', 'modifier', 'premadefood'], [
                    ['Items', 'foodMenu/foodMenus', 'view-234'], ['Add item', 'foodMenu/addEditFoodMenu', 'add-234'], ['Categories', 'foodMenuCategory/foodMenuCategories', 'view-229'], ['Modifiers', 'modifier/modifiers', 'view-223'],
                ]],
                ['Stock', 'Inventory/index', 'view-129', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8', ['inventory', 'inventory_adjustment', 'waste', 'ingredient', 'ingredientcategory', 'unit', 'transfer', 'production'], [
                    ['Stock levels', 'Inventory/index', 'view-129'], ['Low stock alerts', 'Inventory/getInventoryAlertList', 'view-173'], ['Ingredients', 'ingredient/ingredients', 'view-217'], ['Adjustments', 'Inventory_adjustment/inventoryAdjustments', 'view-131'], ['Waste', 'Waste/wastes', 'view-137'], ['Transfers', 'Transfer/transfers', 'view-112'],
                ]],
                ['Purchases', 'Purchase/purchases', 'view-106', 'M6 6h15l-2 9H8zM6 6L5 3H2m6 18a1 1 0 100-2 1 1 0 000 2zm10 0a1 1 0 100-2 1 1 0 000 2z', ['purchase', 'supplier', 'supplierpayment'], [
                    ['Purchases', 'Purchase/purchases', 'view-106'], ['New purchase', 'Purchase/addEditPurchase', 'add-106'], ['Suppliers', 'supplier/suppliers', 'view-244'], ['Supplier payments', 'SupplierPayment/supplierPayments', 'view-147'],
                ]],
                ['Expenses', 'Expense/expenses', 'view-142', 'M12 1v22M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6', ['expense', 'expenseitems'], [
                    ['Expenses', 'Expense/expenses', 'view-142'], ['Add expense', 'Expense/addEditExpense', 'add-142'], ['Expense types', 'expenseItems/expenseItems', 'view-255'],
                ]],
            ],
            'Manage' => [
                ['Reports', 'Report/dailySummaryReport', 'view-161', 'M9 17v-6m4 6V7m4 10v-3M4 4h16v16H4z', ['report'], [
                    ['Daily summary', 'Report/dailySummaryReport', 'view-161'], ['Sales by date', 'Report/saleReportByDate', 'view-165'], ['Item sales', 'Report/foodMenuSales', 'view-163'], ['Profit and loss', 'Report/profitLossReport', 'view-175'], ['Z report', 'Report/zReport', 'view-314'], ['Stock report', 'Report/inventoryReport', 'view-171'], ['Tax report', 'Report/vatReport', 'view-195'],
                ]],
                ['Staff', 'User/users', 'view-291', 'M17 21v-2a4 4 0 00-3-3.87M9 11a4 4 0 100-8 4 4 0 000 8zm14 10v-2a4 4 0 00-3-3.87', ['user', 'role', 'attendance'], [
                    ['Staff', 'User/users', 'view-291'], ['Roles and rights', 'Role/roles', 'view-285'], ['Attendance', 'Attendance/attendances', 'view-155'],
                ]],
                ['Settings', 'setting/index', 'update-6', 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z', ['setting', 'outlet', 'kitchen', 'counter', 'table', 'paymentmethod', 'whitelabel', 'printer', 'area', 'denomination', 'deliverypartner', 'multiplecurrency', 'frontend', 'short_message_service'], [
                    ['Restaurant settings', 'setting/index', 'update-6'], ['Outlets', 'Outlet/outlets', 'view-67'], ['Kitchens', 'Kitchen/kitchens', 'view-98'], ['Tills', 'counter/counters', 'view-353'], ['Tables', 'table/tables', 'view-280'], ['Payment methods', 'paymentMethod/paymentMethods', 'view-260'], ['Tax', 'setting/tax', 'update_tax-52'], ['Delivery partners', 'DeliveryPartner/deliveryPartners', 'view-270'],
                ]],
            ],
        ];
    }

    function gk_sidenav_render(array $c): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $url = $c['url'];
        $can = fn ($k) => !empty($c['admin']) || ($c['can'])($k);
        $seg = strtolower(explode('/', trim((string) $c['path'], '/'))[0] ?? '');
        $path = strtolower(trim((string) $c['path'], '/'));
        $name = trim((string) ($c['name'] ?? '')) ?: 'Gokatale POS';
        $initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper($name[0]);
        $icon = fn ($d, $cls = '') => '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"/></svg>';
        $chev = 'M9 18l6-6-6-6';

        $h = '<aside class="gk-sidenav" id="gk-sidenav" data-pulse="' . $e($url('overview/pulse')) . '">';
        $h .= '<div class="gk-sn-head"><a class="gk-sidenav-brand" href="' . $e($url('overview')) . '" title="' . $e($name) . '"><span class="gk-logo-mark">' . $e($initial) . '</span><span class="gk-sn-names"><b>' . $e($name) . '</b>';
        if (!empty($c['outlet']) && strcasecmp(trim($c['outlet']), $name) !== 0) $h .= '<small>' . $e($c['outlet']) . '</small>';
        $h .= '</span></a><button type="button" class="gk-sn-collapse" title="Collapse menu" aria-label="Collapse menu">' . $icon('M15 18l-6-6 6-6') . '</button></div>';
        $h .= '<div class="gk-sn-today" hidden><span><i class="gk-sn-dot"></i>Today</span><b data-gk-pulse="today">…</b></div>';
        $h .= '<button type="button" class="gk-sn-search" data-gk-search><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg><span>Find a page…</span><kbd>Ctrl K</kbd></button>';
        $h .= '<nav>';
        foreach (gk_sidenav_items() as $group => $items) {
            $rows = '';
            foreach ($items as [$label, $href, $key, $d, $match, $kids]) {
                if (!$can($key)) continue;
                $kids = array_values(array_filter($kids, fn ($k) => $can($k[2])));
                $on = in_array($seg, $match, true);
                $badge = $label === 'POS' ? '<em class="gk-sn-badge" data-gk-pulse="open" hidden title="Open orders"></em>' : '';
                $rows .= '<div class="gk-sn-item' . ($on ? ' open' : '') . '">';
                $rows .= '<a href="' . $e($url($href)) . '" class="gk-sn-link' . ($on ? ' on' : '') . '" data-label="' . $e($label) . '">' . $icon($d) . '<span>' . $e($label) . '</span>' . $badge . '</a>';
                if (count($kids) > 1) {
                    $rows .= '<button type="button" class="gk-sn-more" aria-label="Show ' . $e($label) . ' pages">' . $icon($chev) . '</button><div class="gk-sn-kids">';
                    foreach ($kids as [$kl, $kh]) {
                        $rows .= '<a href="' . $e($url($kh)) . '"' . (strtolower($kh) === $path ? ' class="on"' : '') . ' data-group="' . $e($label) . '">' . $e($kl) . '</a>';
                    }
                    $rows .= '</div>';
                }
                $rows .= '</div>';
            }
            if ($rows !== '') $h .= '<div class="gk-sn-group"><p>' . $e($group) . '</p>' . $rows . '</div>';
        }
        $h .= '</nav><div class="gk-sidenav-foot">';
        if (!empty($c['admin'])) $h .= '<a href="' . $e($url('setup')) . '" class="gk-sn-link' . ($seg === 'setup' ? ' on' : '') . '" data-label="Getting started">' . $icon('M9 11l3 3L22 4M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11') . '<span>Getting started</span></a>';
        $h .= '<a href="' . $e($url('Dashboard/dashboard?classic=1#all')) . '" class="gk-sn-link" id="gk-more-toggle" data-label="All features">' . $icon('M4 6h16M4 12h16M4 18h16') . '<span>All features</span></a>';
        $h .= '<div class="gk-sn-user"><span class="gk-sn-avatar">' . $e(function_exists('mb_substr') ? mb_strtoupper(mb_substr((string) ($c['user'] ?? '?'), 0, 1)) : '?') . '</span><span class="gk-sn-names"><b>' . $e($c['user'] ?? '') . '</b><small>' . $e($c['role'] ?? '') . '</small></span>';
        $h .= '<a href="' . $e($url('Authentication/logOut')) . '" class="gk-sn-out" title="Log out" aria-label="Log out">' . $icon('M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9') . '</a></div>';
        $h .= '</div></aside><div class="gk-more-scrim" id="gk-more-scrim"></div>';
        $h .= '<div class="gk-find" id="gk-find" hidden><div class="gk-find-box"><input type="search" placeholder="Type to find a page, e.g. tables, tax, z report" autocomplete="off"><ul></ul><p class="gk-find-hint">↑ ↓ to move · Enter to open · Esc to close</p></div></div>';
        return $h;
    }
}
