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
        // Every page of the back office lives here, in plain words, so there is one menu only.
        $gear = 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z';
        return [
            'Sell' => [
                ['Dashboard', 'overview', 'view-1', 'M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z', ['overview', 'dashboard'], []],
                ['Rooms', 'hotel', 'view-900', 'M3 18V6M3 14h18v4M21 14v-2a3 3 0 00-3-3h-7v5M7 11a2 2 0 100-4 2 2 0 000 4z', ['hotel'], [
                    ['Front desk', 'hotel', 'view-900'], ['Room calendar', 'hotel/calendar', 'view-900'], ['Bookings and guests', 'hotel/bookings', 'view-900'], ['New booking', 'hotel/bookings/new', 'add-900'],
                    ['Rooms and prices', 'hotel/rooms', 'view-900'], ['Hotel report', 'hotel/report', 'view-900'],
                ]],
                ['POS', 'POSChecker/posAndWaiterMiddleman', 'pos_1-73', 'M4 4h16v12H4zM8 20h8M12 16v4', ['poschecker'], []],
                ['Online orders', 'whatsapp-orders', 'pos_1-73', 'M21 11.5a8.4 8.4 0 01-12.6 7.3L3 20l1.3-5.1A8.4 8.4 0 1121 11.5z', ['whatsapp-orders'], []],
                ['Kitchen screens', 'Kitchen/kitchens', 'view-98', 'M3 11h18M5 11V7a7 7 0 0114 0v4M4 11l1 9h14l1-9', ['waiter'], [
                    ['Kitchen and bar screens', 'Kitchen/kitchens', 'view-98'], ['Waiter screen', 'Waiter/panel', 'view-104'],
                ]],
                ['Sales', 'Sale/sales', 'view-123', 'M3 3v18h18M7 15l4-4 3 3 5-6', ['sale', 'customer_due_receive', 'promotion', 'documents'], [
                    ['All sales', 'Sale/sales', 'view-123'], ['Customer payments', 'Customer_due_receive/customerDueReceives', 'view-151'], ['Take a customer payment', 'Customer_due_receive/addCustomerDueReceive', 'add-151'], ['E-receipts (PDF, email, WhatsApp)', 'documents/receipts', 'view-123'], ['Quotations', 'documents/quotes', 'view-920'], ['Invoices', 'documents/invoices', 'view-920'], ['Promotions and discounts', 'Promotion/promotions', 'view-118'],
                ]],
                ['Customers', 'manage/customers', 'view-249', 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8z', ['customer'], [
                    ['All customers', 'manage/customers', 'view-249'], ['Birthdays and discounts', 'customer/customers', 'view-249'], ['Import customers', 'customer/uploadCustomer', 'upload_customer-249'],
                ]],
            ],
            'Menu & stock' => [
                ['Menu', 'manage/menu-items', 'view-234', 'M4 6h16M4 12h16M4 18h10', ['foodmenu', 'foodmenucategory', 'modifier', 'premadefood'], [
                    ['Items and prices', 'manage/menu-items', 'view-234'], ['Categories', 'manage/menu-categories', 'view-229'], ['Item details (photos, recipes)', 'foodMenu/foodMenus', 'view-234'], ['Barcode labels', 'foodMenu/foodMenuBarcode', 'view-234'], ['Modifiers (extras)', 'modifier/modifiers', 'view-223'], ['Pre-made food', 'PreMadeFood/preMadeFoods', 'view-325'],
                ]],
                ['Stock', 'Inventory/index', 'view-129', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8', ['stock', 'inventory', 'inventory_adjustment', 'waste', 'ingredient', 'ingredientcategory', 'unit', 'transfer', 'production'], [
                    ['Stock and value', 'stock', 'view-129'], ['Stock levels', 'Inventory/index', 'view-129'], ['Running low', 'Inventory/getInventoryAlertList', 'view-173'], ['Stock by menu item', 'Inventory/inventoryFoodMenu', 'view-346'], ['Ingredients', 'manage/ingredients', 'view-217'], ['Ingredient categories', 'manage/ingredient-categories', 'view-207'], ['Units', 'manage/units', 'view-212'], ['Stock corrections', 'Inventory_adjustment/inventoryAdjustments', 'view-131'], ['Waste', 'Waste/wastes', 'view-137'], ['Transfers between outlets', 'Transfer/transfers', 'view-112'], ['Production', 'Production/productions', 'view-340'],
                ]],
                ['Purchases', 'Purchase/purchases', 'view-106', 'M6 6h15l-2 9H8zM6 6L5 3H2m6 18a1 1 0 100-2 1 1 0 000 2zm10 0a1 1 0 100-2 1 1 0 000 2z', ['purchase', 'supplier', 'supplierpayment'], [
                    ['Purchases', 'Purchase/purchases', 'view-106'], ['New purchase', 'Purchase/addEditPurchase', 'add-106'], ['Purchase orders (LPO)', 'documents/lpos', 'view-910'], ['Suppliers', 'manage/suppliers', 'view-244'], ['Pay a supplier', 'SupplierPayment/addSupplierPayment', 'add-147'], ['Supplier payments', 'SupplierPayment/supplierPayments', 'view-147'],
                ]],
                ['Expenses', 'Expense/expenses', 'view-142', 'M12 1v22M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6', ['expense', 'expenseitems'], [
                    ['Expenses', 'Expense/expenses', 'view-142'], ['Add expense', 'Expense/addEditExpense', 'add-142'], ['Expense types', 'manage/expense-types', 'view-255'],
                ]],
            ],
            'Manage' => [
                ['Quick edit', 'manage', 'view-234', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z', [], []],
                ['Reports', 'Report/dailySummaryReport', 'view-161', 'M9 17v-6m4 6V7m4 10v-3M4 4h16v16H4z', ['report'], [
                    ['Daily summary', 'Report/dailySummaryReport', 'view-161'], ['Z report (end of day)', 'Report/zReport', 'view-314'], ['Sales by date', 'Report/saleReportByDate', 'view-165'], ['Sales in detail', 'Report/detailedSaleReport', 'view-167'], ['Best-selling items', 'Report/foodMenuSales', 'view-163'], ['Sales by category', 'Report/foodMenuSaleByCategories', 'view-197'], ['Item analysis', 'Report/productAnalysisReport', 'view-332'], ['Profit and loss', 'Report/profitLossReport', 'view-175'], ['Staff performance', 'accounts/staff-performance', 'view-175'], ['Tax', 'Report/vatReport', 'view-195'], ['Service and delivery charges', 'Report/serviceDeliveryChargeReport', 'view-370'], ['Kitchen speed', 'Report/kitchenPerformanceReport', 'view-362'],
                    ['Stock', 'Report/inventoryReport', 'view-171'], ['Running low', 'Report/getInventoryAlertList', 'view-173'], ['Ingredients used', 'Report/consumptionReport', 'view-169'], ['Waste', 'Report/wasteReport', 'view-193'], ['Transfers', 'Report/transferReport', 'view-307'], ['Production', 'Report/productionReport', 'view-337'],
                    ['Purchases', 'Report/purchaseReportByDate', 'view-189'], ['Supplier balances', 'Report/supplierDueReport', 'view-183'], ['Supplier statement', 'Report/supplierLedgerReport', 'view-181'], ['Customer balances', 'Report/customerDueReport', 'view-185'], ['Customer statement', 'Report/customerLedgerReport', 'view-187'], ['Loyalty points', 'Report/availableLoyaltyPointReport', 'view-205'], ['Loyalty points used', 'Report/usageLoyaltyPointReport', 'view-203'], ['Attendance', 'Report/attendanceReport', 'view-179'], ['Activity log', 'Report/auditLogReport', 'view-201'],
                ]],
                ['Accounts', 'accounts', 'view-175', 'M3 6h18v12H3zM3 10h18M7 15h4', ['accounts'], [
                    ['Overview and money', 'accounts', 'view-175'], ['Cash book', 'accounts/cash-book', 'view-175'], ['Journal', 'accounts/journal', 'view-175'], ['Account statement', 'accounts/ledger', 'view-175'],
                    ['Profit and loss', 'accounts/profit-and-loss', 'view-175'], ['Balance sheet', 'accounts/balance-sheet', 'view-175'], ['Cash flow', 'accounts/cash-flow', 'view-175'], ['Trial balance', 'accounts/trial-balance', 'view-175'],
                    ['Chart of accounts', 'accounts/chart', 'view-175'], ['Excel downloads', 'accounts/excel', 'view-175'],
                ]],
                ['Staff', 'User/users', 'view-291', 'M17 21v-2a4 4 0 00-3-3.87M9 11a4 4 0 100-8 4 4 0 000 8zm14 10v-2a4 4 0 00-3-3.87', ['user', 'role', 'attendance'], [
                    ['Staff', 'User/users', 'view-291'], ['Add staff', 'User/addEditUser', 'add-291'], ['Roles and rights', 'Role/roles', 'view-285'], ['Add a role', 'Role/addEditRole', 'add-285'], ['Attendance', 'Attendance/attendances', 'view-155'],
                ]],
                ['Settings', 'setting/index', 'update-6', $gear, ['setting', 'outlet', 'kitchen', 'counter', 'table', 'paymentmethod', 'whitelabel', 'printer', 'area', 'denomination', 'deliverypartner', 'multiplecurrency'], [
                    ['Business settings', 'setting/index', 'update-6'], ['Outlets', 'Outlet/outlets', 'view-67'], ['Kitchens', 'Kitchen/kitchens', 'view-98'], ['Tills', 'manage/tills', 'view-353'], ['Printers', 'Printer/printers', 'view-35'], ['Tables and areas', 'manage/tables', 'view-280'], ['Payment methods', 'manage/payment-methods', 'view-260'], ['Cash notes and coins', 'manage/cash-notes', 'view-265'], ['Tax', 'setting/tax', 'update_tax-52'], ['Other currencies', 'MultipleCurrency/MultipleCurrencies', 'view-55'], ['Delivery partners', 'manage/delivery-partners', 'view-270'],
                ]],
                ['Online and messages', 'setting/onlineOrderEnableDisable', 'all_setting-358', 'M12 2a10 10 0 100 20 10 10 0 000-20zM2 12h20M12 2a15 15 0 010 20M12 2a15 15 0 000 20', ['frontend', 'short_message_service'], [
                    ['Online orders on or off', 'setting/onlineOrderEnableDisable', 'all_setting-358'], ['Who receives online orders', 'setting/orderReceivingUserOnlineOrder', 'all_setting-358'], ['Self ordering on or off', 'setting/selfOrderEnableDisable', 'all_setting-358'], ['Who receives self orders', 'setting/orderReceivingUserSelfOrder', 'all_setting-358'], ['Table QR codes', 'setting/tableQrcodeGenerator', 'all_setting-358'], ['Items sold online', 'Frontend/availableOnlineFoods', 'all_setting-358'], ['Website look', 'Frontend/websiteWhiteLabel', 'all_setting-358'], ['Website banner', 'Frontend/bannerSection', 'all_setting-358'], ['Website photos', 'Frontend/photos', 'all_setting-358'], ['About us', 'Frontend/aboutUsContent', 'all_setting-358'], ['Map location', 'Frontend/googleMap', 'all_setting-358'], ['Social media links', 'Frontend/socialMedia', 'all_setting-358'], ['Online payments', 'Frontend/paymentSetting', 'all_setting-358'], ['Website messages', 'Frontend/contactList', 'all_setting-358'], ['SMS', 'Short_message_service/smsService', 'view-321'], ['Email', 'Frontend/emailSetting', 'all_setting-358'], ['WhatsApp', 'Frontend/whatsappSetting', 'all_setting-358'],
                ]],
                ['My account', 'Authentication/changeProfile', 'update-298', 'M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2M12 11a4 4 0 100-8 4 4 0 000 8z', ['authentication'], [
                    ['My profile', 'Authentication/changeProfile', 'update-298'], ['My plan and billing', 'plan', 'owner'], ['Change password', 'Authentication/changePassword', 'update-300'], ['Change PIN', 'Authentication/changePin', 'update-330'], ['Security question', 'Authentication/securityQuestion', 'update-302'], ['Get the apps (Windows, Android)', 'download', 'update-298'],
                ]],
                ['Help and support', 'support', '', 'M12 22a10 10 0 100-20 10 10 0 000 20zM9.1 9a3 3 0 015.8 1c0 2-3 3-3 3M12 17h.01', ['support'], []],
            ],
        ];
    }

    /** Pages that only restaurants and hotels use: not in a shop's menu, and an old link to one opens the dashboard. */
    function gk_retail_hidden(): array
    {
        return ['Kitchen/kitchens', 'Waiter/panel', 'modifier/modifiers', 'PreMadeFood/preMadeFoods', 'Inventory/inventoryFoodMenu',
            'manage/ingredients', 'manage/ingredient-categories', 'Production/productions', 'Report/serviceDeliveryChargeReport',
            'Report/kitchenPerformanceReport', 'Report/consumptionReport', 'Report/productionReport', 'manage/tables',
            'manage/delivery-partners', 'setting/selfOrderEnableDisable', 'setting/orderReceivingUserSelfOrder', 'setting/tableQrcodeGenerator',
            // The older restaurant website: shops use their own order page (Online orders) instead.
            'setting/onlineOrderEnableDisable', 'setting/orderReceivingUserOnlineOrder', 'Frontend/websiteWhiteLabel', 'Frontend/bannerSection',
            'Frontend/photos', 'Frontend/aboutUsContent', 'Frontend/googleMap', 'Frontend/socialMedia', 'Frontend/paymentSetting', 'Frontend/contactList',
            // Pages the menu never listed, reached from old links.
            'setting/reservationEnableDisable', 'setting/orderReceivingUserReservation', 'Frontend/exploreMenuSection', 'Frontend/commonMenuPage',
            'foodMenu/assignFoodMenuModifier', 'foodMenu/uploadFoodMenuIngredients', 'Report/tipsReport', 'DeliveryPartner', 'PreMadeFood', 'Production',
            'Kitchen', 'Waiter', 'modifier', 'Table', 'Area', 'hotel'];
    }

    function gk_retail_hides(string $path): bool
    {
        $path = strtolower(trim($path, '/')) . '/';
        foreach (gk_retail_hidden() as $p) if (strncmp($path, strtolower($p) . '/', strlen($p) + 1) === 0) return true;

        return false;
    }

    /**
     * Retail shops and supermarkets: the same pages, without the restaurant-only ones (kitchen,
     * tables, recipes, waiters), and named the shop way (products, stock in).
     */
    function gk_sidenav_retail(array $groups): array
    {
        $hide = gk_retail_hidden();
        $rename = ['Menu' => 'Items', 'Items and prices' => 'Items and prices', 'Item details (photos, recipes)' => 'Item details (photos, barcodes)',
            'Purchases' => 'Stock in', 'New purchase' => 'Receive stock (new purchase)', 'Stock corrections' => 'Stock in / out corrections',
            'Waste' => 'Damaged or expired'];
        $out = [];
        foreach ($groups as $group => $items) {
            $rows = [];
            foreach ($items as $it) {
                if ($it[0] === 'Kitchen screens') continue;
                $it[5] = array_values(array_filter(array_map(function ($k) use ($rename) { $k[0] = $rename[$k[0]] ?? $k[0]; return $k; }, $it[5]),
                    fn ($k) => !in_array($k[1], $hide, true)));
                // The Stock in group keeps its own list page first.
                if ($it[0] === 'Purchases' && isset($it[5][0])) $it[5][0][0] = 'Stock received';
                if ($it[0] === 'Stock') { $it[1] = 'stock'; $it[5] = array_values(array_filter($it[5], fn ($k) => $k[1] !== 'Inventory/index')); }
                if ($it[0] === 'Online and messages') $it[1] = $it[5][0][1] ?? $it[1];   // its own link is one of the hidden pages
                $it[0] = $rename[$it[0]] ?? $it[0];
                $rows[] = $it;
            }
            $out[$group === 'Menu & stock' ? 'Items & stock' : $group] = $rows;
        }

        return $out;
    }

    /** Counter-service food places with no tables set up: no table pages in the menu. */
    function gk_sidenav_no_tables(array $groups): array
    {
        foreach ($groups as &$items) {
            foreach ($items as &$it) $it[5] = array_values(array_filter($it[5], fn ($k) => !in_array($k[1], ['manage/tables', 'setting/tableQrcodeGenerator'], true)));
        }

        return $groups;
    }

    /**
     * The menu for this business: shops without restaurant pages, takeaways without tables, and Online orders
     * first when the business mainly sells online. Rooms are only for hotels. $c: 'retail', 'no_tables', 'goal', 'hotel'.
     */
    function gk_sidenav_groups(array $c): array
    {
        $groups = gk_sidenav_items();
        if (!empty($c['retail'])) $groups = gk_sidenav_retail($groups);
        elseif (!empty($c['no_tables'])) $groups = gk_sidenav_no_tables($groups);
        if (empty($c['retail'])) {   // the shop's stock page counts whole items; kitchens count ingredients
            foreach ($groups as &$items) foreach ($items as &$it) $it[5] = array_values(array_filter($it[5], fn ($k) => $k[1] !== 'stock'));
            unset($items, $it);
        }
        if (empty($c['hotel'])) $groups['Sell'] = array_values(array_filter($groups['Sell'], fn ($i) => $i[0] !== 'Rooms'));
        if (($c['goal'] ?? '') === 'online') {
            usort($groups['Sell'], fn ($a, $b) => ($b[0] === 'Online orders') <=> ($a[0] === 'Online orders'));
        }

        return $groups;
    }

    /** Business kinds that serve at a counter (config/gokatale.php, dine_in false). */
    function gk_counter_service($kind): bool
    {
        return in_array((string) $kind, ['fast_food', 'street_food', 'bakery'], true);
    }

    function gk_sidenav_render(array $c): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $url = $c['url'];
        $can = fn ($k) => $k === '' || !empty($c['admin']) || ($c['can'])($k);
        $seg = strtolower(explode('/', trim((string) $c['path'], '/'))[0] ?? '');
        $path = strtolower(trim((string) $c['path'], '/'));
        $name = trim((string) ($c['name'] ?? '')) ?: 'Gokatale POS';
        $initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper($name[0]);
        $icon = fn ($d, $cls = '') => '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"/></svg>';
        $chev = 'M9 18l6-6-6-6';

        require_once __DIR__ . '/page_help.php';
        $help = gk_page_help($path, !empty($c['retail']));
        $h = '<aside class="gk-sidenav" id="gk-sidenav"' . (!empty($c['retail']) ? ' data-retail="1"' : '') . ($help ? ' data-help="' . $e(json_encode($help, JSON_UNESCAPED_UNICODE)) . '"' : '') . ' data-pulse="' . $e($url('overview/pulse')) . '" data-welcome-mark="' . $e($url('Authentication/welcomeSeen')) . '"'
            . (!empty($c['admin']) ? ' data-welcome-setup="' . $e($url('setup')) . '"' : '')
            . (!empty($c['welcome']) ? ' data-welcome="1"' : '') . (!empty($c['welcome_video']) ? ' data-welcome-video="' . $e($c['welcome_video']) . '"' : '') . (!empty($c['assistant']) ? ' data-assistant="' . $e($c['assistant']) . '"' : '') . ' data-welcome-user="' . $e($c['user'] ?? '') . '">';
        $h .= '<div class="gk-sn-head"><a class="gk-sidenav-brand" href="' . $e($url($can('view-1') ? 'overview' : ($can('pos_1-73') ? 'POSChecker/posAndWaiterMiddleman' : 'Authentication/userProfile'))) . '" title="' . $e($name) . '"><span class="gk-logo-mark">' . $e($initial) . '</span><span class="gk-sn-names"><b>' . $e($name) . '</b>';
        if (!empty($c['outlet']) && strcasecmp(trim($c['outlet']), $name) !== 0) $h .= '<small>' . $e($c['outlet']) . '</small>';
        $h .= '</span></a><button type="button" class="gk-sn-collapse" title="Collapse menu" aria-label="Collapse menu">' . $icon('M15 18l-6-6 6-6') . '</button></div>';
        $h .= '<div class="gk-sn-today" hidden><span><i class="gk-sn-dot"></i>Today</span><b data-gk-pulse="today">…</b></div>';
        $h .= '<button type="button" class="gk-sn-search" data-gk-search><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg><span>Find a page…</span><kbd>Ctrl K</kbd></button>';
        $h .= '<nav>';
        $blockedMods = array_map('intval', (array) ($c['blocked'] ?? array()));
        $canInner = $can;
        $can = function ($k) use ($canInner, $blockedMods) {
            $p = strrpos((string) $k, '-');
            if ($blockedMods && $p !== false && in_array((int) substr($k, $p + 1), $blockedMods, true)) return false;
            return $canInner($k);
        };
        foreach (gk_sidenav_groups($c) as $group => $items) {
            $rows = '';
            foreach ($items as [$label, $href, $key, $d, $match, $kids]) {
                $kids = array_values(array_filter($kids, fn ($k) => $can($k[2]) && !(!empty($c['no_apps']) && $k[1] === 'download')));
                if (!$can($key)) {   // a role with one page of a group, such as Invoices without All sales, still gets that page
                    if (!$kids) continue;
                    $href = $kids[0][1];
                    if (count($kids) === 1) $label = $kids[0][0];
                }
                $lpo = strpos($path, 'documents/lpos') === 0;   // LPOs sit under Stock in, the other documents under Sales
                $on = (in_array($seg, $match, true) && !$lpo) || ($lpo && in_array('purchase', $match, true)) || strtolower($href) === $path || (bool) array_filter($kids, fn ($k) => strtolower($k[1]) === $path);
                $badge = $label === 'Help and support' && !empty($c['support_new']) ? '<em class="gk-sn-badge" title="New replies from support">' . (int) $c['support_new'] . '</em>' : ($label === 'POS' ? '<em class="gk-sn-badge" data-gk-pulse="open" hidden title="Open orders"></em>' : ($label === 'Online orders' ? '<em class="gk-sn-badge" data-gk-pulse="wa" hidden title="New online orders"></em>' : ($label === 'Rooms' ? '<em class="gk-sn-badge" data-gk-pulse="rooms" hidden title="New room requests"></em>' : '')));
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
        $h .= '<button type="button" class="gk-sn-link gk-sn-tour" data-gk-welcome-replay data-label="Show me around">' . $icon('M12 22a10 10 0 100-20 10 10 0 000 20zM9.1 9a3 3 0 015.8 1c0 2-3 3-3 3M12 17h.01') . '<span>Show me around</span></button>';
        $h .= '<div class="gk-sn-user"><span class="gk-sn-avatar">' . $e(function_exists('mb_substr') ? mb_strtoupper(mb_substr((string) ($c['user'] ?? '?'), 0, 1)) : '?') . '</span><span class="gk-sn-names"><b>' . $e($c['user'] ?? '') . '</b><small>' . $e($c['role'] ?? '') . '</small></span>';
        $h .= '<a href="' . $e($url('Authentication/logOut')) . '" class="gk-sn-out" title="Log out" aria-label="Log out">' . $icon('M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9') . '</a></div>';
        $h .= '</div></aside><div class="gk-more-scrim" id="gk-more-scrim"></div>';
        $h .= '<div class="gk-find" id="gk-find" hidden><div class="gk-find-box"><input type="search" placeholder="Type to find a page, e.g. ' . (!empty($c['retail']) ? 'invoices, stock' : 'tables, tax') . ', z report" autocomplete="off"><ul></ul><p class="gk-find-hint">↑ ↓ to move · Enter to open · Esc to close</p></div></div>';
        return $h;
    }

    /**
     * The top bar above every back-office page (both apps): menu button, page title,
     * Open POS, and the account menu (profile, password, check in, language, log out).
     * Same $c as gk_sidenav_render, plus 'title', 'languages' (list) and 'language'.
     */
    /** Short plan text for the owner's top bar, e.g. "Starter · trial, 9 days left"; warn when it needs paying. */
    function gk_plan_chip(?string $planName, array $state): array
    {
        $s = $state['status'] ?? '';
        $d = $state['days_left'] ?? null;
        if ($s === 'platform' || $s === '') return array('', false);
        $name = $planName ?: 'Plan';
        if ($s === 'trial') return array($name . ' · trial, ' . (int) $d . ' ' . ((int) $d === 1 ? 'day' : 'days') . ' left', $d !== null && $d <= 3);
        if ($s === 'grace') return array($name . ' · payment overdue', true);
        if ($s === 'active' && $d !== null && $d <= 7) return array($name . ' · renew in ' . (int) $d . ' ' . ((int) $d === 1 ? 'day' : 'days'), true);

        return array($name, false);
    }

    function gk_topbar_render(array $c): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $url = $c['url'];
        $blockedMods = array_map('intval', (array) ($c['blocked'] ?? array()));
        $can = function ($k) use ($c, $blockedMods) {
            if ($k === '') return true;
            $p = strrpos($k, '-');
            if ($blockedMods && $p !== false && in_array((int) substr($k, $p + 1), $blockedMods, true)) return false;
            return !empty($c['admin']) || ($c['can'])($k);
        };
        $user = (string) ($c['user'] ?? '');
        $ini = function_exists('mb_substr') ? mb_strtoupper(mb_substr($user, 0, 1)) : strtoupper(substr($user, 0, 1));
        $h = '<header class="gk-topbar" id="gk-topbar">';
        $h .= '<button class="gk-tb-burger" type="button" aria-label="Menu" data-gk-burger>&#9776;</button>';
        $h .= '<div class="gk-tb-title" id="gk-tb-title">' . $e($c['title'] ?? '') . '</div><div class="gk-tb-right">';
        if (!empty($c['admin']) && !empty($c['plan_chip'])) $h .= '<a href="' . $e($url('plan')) . '" class="gk-tb-plan' . (!empty($c['plan_warn']) ? ' warn' : '') . '" title="My plan and billing">' . $e($c['plan_chip']) . '</a>';
        if ($can('pos_1-73')) $h .= '<a href="' . $e($url('POSChecker/posAndWaiterMiddleman')) . '" class="gk-tb-pos">Open POS</a>';

        $h .= '<div class="gk-tb-acct"><button type="button" class="gk-tb-me" aria-haspopup="true" aria-expanded="false"><span class="gk-tb-avatar">' . $e($ini ?: '?') . '</span><span class="gk-tb-names"><b>' . $e($user) . '</b><small>' . $e($c['role'] ?? '') . '</small></span></button><div class="gk-tb-menu" hidden>';
        $links = [
            ['update-298', 'Authentication/changeProfile', 'My profile'],
            ['owner', 'plan', 'My plan and billing'],
            ['update-300', 'Authentication/changePassword', 'Change password'],
            ['view-310', 'authentication/checkInOut', 'Check in / check out'],
            ['pos_21-73', 'Register/registerDetails', 'Register details'],
            ['update-298', 'download', 'Get the apps'],
            ['', 'support', 'Help and support'],
        ];
        foreach ($links as [$k, $p, $l]) if ($can($k) && !($p === 'download' && !empty($c['no_apps']))) $h .= '<a href="' . $e($url($p)) . '">' . $e($l) . '</a>';
        if (!empty($c['languages']) && count($c['languages']) > 1) {
            $h .= '<div class="gk-tb-langs"><small>Language</small>';
            foreach ($c['languages'] as $l) $h .= '<a href="' . $e($url('Authentication/setlanguage/' . $l)) . '"' . ($l === ($c['language'] ?? '') ? ' class="on"' : '') . '>' . $e(ucfirst($l)) . '</a>';
            $h .= '</div>';
        }
        $h .= '<a href="' . $e($url('Authentication/logOut')) . '" class="gk-tb-out">Log out</a></div></div></div></header>';
        $h .= '<script>(function(){var t=document.getElementById("gk-topbar");if(!t)return;var b=t.querySelector(".gk-tb-me"),m=t.querySelector(".gk-tb-menu");'
            . 'b.onclick=function(e){e.stopPropagation();m.hidden=!m.hidden;b.setAttribute("aria-expanded",!m.hidden)};document.addEventListener("click",function(e){if(!m.contains(e.target)){m.hidden=true;b.setAttribute("aria-expanded","false")}});'
            . 'document.addEventListener("keydown",function(e){if(e.key==="Escape")m.hidden=true});'
            . 't.querySelector("[data-gk-burger]").onclick=function(){var s=document.getElementById("gk-sidenav");if(!s)return;if(window.innerWidth<=860){s.classList.toggle("open");document.body.classList.toggle("gk-nav-open",s.classList.contains("open"))}else{var c=s.querySelector(".gk-sn-collapse");c&&c.click()}};'
            . 'var ti=document.getElementById("gk-tb-title");if(!ti.textContent.trim()){var a=document.querySelector("#gk-sidenav .gk-sn-kids a.on")||document.querySelector("#gk-sidenav .gk-sn-link.on");if(a)ti.textContent=a.textContent.trim()}})();</script>';
        return $h;
    }
}
