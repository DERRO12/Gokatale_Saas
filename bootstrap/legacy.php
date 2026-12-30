<?php

/*
 * Gokatale is moving from Restora (CodeIgniter 3, kept in /legacy) to Laravel screen by screen.
 *
 * Every request enters public/index.php. Paths that Laravel already owns are listed below and go
 * to Laravel. Everything else (the restaurant back office, the POS, the older endpoints) is handed
 * to the CodeIgniter front controller in legacy/index.php, in a process that never loads Laravel,
 * so the two frameworks' global helper functions cannot clash.
 *
 * When a module is ported, add its path here and its routes in routes/web.php or routes/api.php.
 */

return new class
{
    /**
     * Path prefixes served by Laravel. '' is the home page only; a trailing * matches the start of
     * the first path segment (Livewire's endpoints are "livewire-<hash>/...").
     */
    public array $laravel = [
        '',
        'pricing',
        'signup',
        'start',
        'custom-software',
        'terms',
        'privacy',
        'help',
        'reset-password',
        'superadmin',
        'setup',
        'overview',
        'support',
        'upgrade',
        'plan',
        'order',
        'whatsapp-orders',
        'hotel',
        'rooms',
        'accounts',
        'documents',
        'stock',
        'paper',
        'manage',
        'welcome',
        'download',
        'assistant',
        'blog',
        'tutorials',
        'sitemap.xml',
        'robots.txt',
        'indexnow.txt',
        'llms.txt',
        'llms-full.txt',
        'site.webmanifest',
        'restaurant-pos', 'bar-pos', 'cafe-pos', 'fast-food-pos', 'hotel-pos', 'pizzeria-pos', 'fine-dining-pos', 'street-food-pos',
        'supermarket-pos', 'retail-shop-pos', 'bakery-pos', 'pos-software-uganda', 'offline-pos', 'whatsapp-ordering', 'free-restaurant-pos', 'pos-accounting-software',
        'pharmacy-pos', 'hardware-shop-pos', 'boutique-pos', 'electronics-shop-pos', 'cosmetics-shop-pos', 'wholesale-pos', 'sell-online-uganda', 'stock-management-software',
        'up',
        'build',
        'storage',
        'livewire*',
    ];

    /** Static folders that still live in legacy/ (CSS, JS, images, uploads of the back office and POS). */
    public array $legacyStatic = [
        'asset', 'assets', 'images', 'uploads', 'frequent_changing', 'qr_code', 'print_server', 'Twilio', 'op',
    ];

    /**
     * A business's own page lives at /<its-code> (for example /java-corner-coffee). A one-word path in small letters
     * goes to Laravel, unless the old back office uses that word (a controller or a route of its own).
     */
    public function shopPathFree(string $slug): bool
    {
        if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/', $slug)) {
            return false;
        }
        foreach ($this->laravel as $prefix) {
            if ($slug === rtrim($prefix, '*') || (str_ends_with($prefix, '*') && str_starts_with($slug, rtrim($prefix, '*')))) {
                return false;
            }
        }
        if (in_array($slug, array_map('strtolower', $this->legacyStatic), true) || in_array($slug, ['api', 'index', 'index-php', 'favicon', 'legacy', 'vendor', 'admin', 'login', 'logout', 'app', 'apps', 'shop', 'menu', 'help', 'update'], true)) {
            return false;
        }
        static $legacyWords = null;
        if ($legacyWords === null) {
            $legacyWords = [];
            foreach (glob(__DIR__.'/../legacy/application/controllers/*.php') ?: [] as $f) {
                $legacyWords[strtolower(basename($f, '.php'))] = true;
            }
            $routes = @file_get_contents(__DIR__.'/../legacy/application/config/routes.php') ?: '';
            preg_match_all('#\$route\[\'([^\'/(]+)\'\]#', $routes, $m);
            foreach ($m[1] as $w) {
                $legacyWords[strtolower($w)] = true;
            }
        }

        return ! isset($legacyWords[$slug]);
    }

    /**
     * One row for the super admin's Logs: what to record for this request, or null to skip it (files, background
     * calls, the apps' API, polling). Paths are stored without the query string, with long tokens hidden.
     */
    public static function activityRow(string $method, string $path, int $status, array $who): ?array
    {
        $method = strtoupper($method);
        $path = '/'.trim($path, '/');
        $xhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest' || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        if ($method === 'HEAD' || $method === 'OPTIONS') return null;
        // Background calls are skipped, except the ones that change something (a sale, a cancel, a kitchen status...).
        if ($xhr && ($method === 'GET' || ! self::isChange($path))) return null;
        if (preg_match('#^/(api|assistant|livewire|storage|downloads|build|up$|sitemap\.xml|robots\.txt|site\.webmanifest|favicon|asset|assets|images|uploads|frequent_changing|qr_code|print_server)#i', $path)) return null;
        if (preg_match('#/(feed|ping|heartbeat|pulse)$#i', $path) || preg_match('#\.(css|js|png|jpe?g|gif|svg|ico|webp|woff2?|map|txt|xml|json)$#i', $path)) return null;
        if ($method === 'GET' && $status >= 300 && $status < 400) return null;   // a redirect hop, not a page someone saw
        $path = preg_replace('#[A-Za-z0-9_\-]{32,}#', '…', $path);
        $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? (trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]) ?: ($_SERVER['REMOTE_ADDR'] ?? '')));
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($ref !== '' && strtolower((string) parse_url($ref, PHP_URL_HOST)) === $host) $ref = '';   // only outside referrers
        $first = strtolower(explode('/', trim($path, '/'), 2)[0]);
        $area = $first === 'superadmin' ? 'superadmin' : (! empty($who['user_id']) || $first === 'authentication' || $first === 'reset-password' ? 'office' : 'site');

        $what = $method === 'GET' ? null : self::describe($path);
        if ($what !== null && str_starts_with($what, 'Logged in') && empty($who['user_id'])) $what = 'Failed login attempt'.substr($what, 9);

        return [
            'created_at' => date('Y-m-d H:i:s'),
            'kind' => $method === 'GET' ? 'visit' : 'action',
            'area' => $area,
            'method' => substr($method, 0, 8),
            'path' => mb_substr($path, 0, 255),
            'what' => $what === null ? null : mb_substr($what, 0, 150),
            'detail' => $method === 'GET' ? null : self::details($path),
            'status' => $status ?: null,
            'company_id' => $who['company_id'] ?? null,
            'user_id' => $who['user_id'] ?? null,
            'user_name' => isset($who['user_name']) ? mb_substr((string) $who['user_name'], 0, 100) : null,
            'ip' => substr($ip, 0, 45),
            'country' => preg_match('/^[A-Z]{2}$/', (string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')) ? $_SERVER['HTTP_CF_IPCOUNTRY'] : null,
            'agent' => mb_substr($agent, 0, 255),
            'referrer' => $ref !== '' ? mb_substr(preg_replace('/\?.*$/', '', $ref), 0, 255) : null,
            'is_bot' => ($agent === '' || preg_match('/bot|crawl|spider|slurp|curl|wget|python|httpclient|headless|facebookexternalhit|preview|scanner|zgrab|go-http|java\/|okhttp|axios|node-fetch|libwww|semrush|ahrefs|mj12|dataforseo|petal|bytespider/i', $agent)) ? 1 : 0,
        ];
    }
    /** A background (ajax) call that changes something, as opposed to one that only reads or polls. */
    private static function isChange(string $path): bool
    {
        $m = strtolower((string) (explode('/', trim($path, '/'))[1] ?? trim($path, '/')));
        if (preg_match('/^(get|pull|check|search|load|fetch|find|count|show|print|view|export|register_?detail|remove_?(multiple_)?notic|set_?order_?(pulled|invoice_?(pulled|updated))|online_customer_login)/', $m)) return false;

        return (bool) preg_match('/push_online|delete|cancel|remove|void|refund|change_status|cooking_status|close|open|add|save|update|insert|store|create|merge|split|transfer|discount|payment|book|assign|approve|reject|reset|set_as_running|running_order_decline/', $m);
    }

    /** "Deleted expense #12", "Made a sale", "Saved menu items": what a saved form or action did, in plain words. */
    public static function describe(string $path): string
    {
        $special = [
            'sale/push_online' => 'Made a sale (paid)', 'sale/cancel_particular_order_ajax' => 'Cancelled an order', 'sale/deletesale' => 'Deleted a sale',
            'sale/closeregister' => 'Closed the register', 'register/openregister' => 'Opened the register', 'sale/set_as_running_order' => 'Sent an order to the kitchen (running order)',
            'sale/set_as_running_order_decline' => 'Declined an online order', 'sale/change_status_of_a_sale_ajax' => 'Changed the status of a sale',
            'sale/delete_all_information_of_hold_by_ajax' => 'Deleted a held order', 'sale/delete_all_holds_with_information_by_ajax' => 'Deleted all held orders',
            'sale/setorderinvoicedeleted' => 'Deleted an invoice', 'sale/remove_table' => 'Cleared a table', 'sale/resettabledata' => 'Reset table data', 'sale/setmergedelete' => 'Merged orders',
            'kitchen/update_cooking_status_ajax' => 'Kitchen updated cooking status', 'kitchen/update_cooking_status_delivery_take_away_ajax' => 'Kitchen updated cooking status',
            'bar/update_cooking_status_ajax' => 'Bar updated drink status', 'bar/update_cooking_status_delivery_take_away_ajax' => 'Bar updated drink status',
            'waiter/update_cooking_status_ajax' => 'Waiter marked an order served', 'waiter/update_cooking_status_delivery_take_away_ajax' => 'Waiter marked an order served',
            'authentication/logincheck' => 'Logged in (back office)', 'superadmin/login' => 'Logged in (Super admin)', 'superadmin/logout' => 'Logged out (Super admin)',
            'signup' => 'Signed up a new business', 'custom-software' => 'Asked for custom software', 'reset-password' => 'Asked for a password reset code', 'reset-password/code' => 'Changed password with a reset code', 'whatsapp-orders/page' => 'Changed the online order page', 'whatsapp-orders' => 'Changed online order settings', 'assistant/chat' => 'Asked Gokatale AI', 'assistant/site' => 'Asked Gokatale AI on the website',
        ];
        $parts = explode('/', trim($path, '/'));
        $id = '';
        while ($parts && preg_match('/^\d+$|^…$/', (string) end($parts))) { $last = array_pop($parts); if ($id === '' && ctype_digit($last)) $id = ' #'.$last; }
        $key = strtolower(implode('/', array_slice($parts, 0, 2)));
        if (isset($special[$key])) return $special[$key].$id;
        if (isset($special[strtolower(implode('/', $parts))])) return $special[strtolower(implode('/', $parts))].$id;
        $words = function (string $x): string {
            $x = preg_replace('/([a-z])([A-Z])/', '$1 $2', str_replace(['_', '-'], ' ', $x));
            return strtolower(trim(preg_replace('/\s+/', ' ', $x)));
        };
        $method = $parts[1] ?? '';
        $verbs = ['addedit' => 'Added or edited', 'add' => 'Added', 'insert' => 'Added', 'create' => 'Added', 'store' => 'Added', 'save' => 'Saved', 'edit' => 'Edited', 'update' => 'Updated',
            'delete' => 'Deleted', 'remove' => 'Removed', 'destroy' => 'Deleted', 'cancel' => 'Cancelled', 'change' => 'Changed', 'upload' => 'Uploaded', 'import' => 'Imported',
            'assign' => 'Assigned', 'approve' => 'Approved', 'reject' => 'Rejected', 'set' => 'Set', 'reset' => 'Reset', 'send' => 'Sent', 'close' => 'Closed', 'open' => 'Opened'];
        $m = $words($method);
        $first = strtolower(str_replace(['-', '_'], '', $parts[0] ?? ''));
        if ($id === '') foreach ($parts as $x) if (ctype_digit($x)) { $id = ' #'.$x; break; }
        if (preg_match('/^[a-z]/', $parts[0] ?? '') || count($parts) < 2) {
            // Laravel-style paths: /manage/menu-items (PUT), /superadmin/businesses/8/suspend
            $tail = array_values(array_filter(array_slice($parts, $first === 'superadmin' || $first === 'manage' ? 1 : 0), fn ($p) => ! ctype_digit($p)));
            $last = $tail ? $words((string) end($tail)) : 'settings';
            $thing = count($tail) > 1 ? $words($tail[0]).' · '.$last : $last;
            $lv = $verbs + ['suspend' => 'Suspended', 'activate' => 'Activated', 'reactivate' => 'Reactivated', 'extend' => 'Extended', 'impersonate' => 'Opened (support login)', 'publish' => 'Published', 'resend' => 'Re-sent', 'reply' => 'Replied to', 'mark paid' => 'Marked paid', 'logo' => 'Changed logo of', 'page' => 'Changed page of', 'qr' => 'Downloaded QR of'];
            foreach ($lv as $v => $label) if (count($tail) > 1 && ($last === $v || str_starts_with($last, $v.' '))) return ucfirst($label.' '.preg_replace('/(?<=ss)es$|(?<!s)s$/', '', $words(implode(' ', array_slice($tail, 0, -1))))).$id;
            return 'Saved '.$thing.$id;
        }
        foreach ($verbs as $v => $label) {
            if (str_starts_with(str_replace(' ', '', $m), $v)) {
                $obj = trim(preg_replace("/^".implode("\\s*", str_split($v))."\\s*/", "", $m));
                $obj = trim(preg_replace('/^(edit|by ajax)\s*/', '', $obj));
                $obj = trim(preg_replace('/\s*(by )?ajax$/', '', $obj)) ?: $words($parts[0]);
                if ($v === 'addedit') $label = $id === '' ? 'Added' : 'Edited';
                return $label.' '.$obj.$id;
            }
        }

        return ucfirst($words($parts[0]).': '.$m).$id;
    }

    /** The main values of a saved form (names, amounts, notes), without passwords, tokens or card numbers. */
    public static function details(string $path): ?string
    {
        $p = $_POST;
        if (! $p) return null;
        if (stripos($path, 'push_online') !== false && isset($p['orders'])) {
            $o = json_decode((string) $p['orders'], true) ?: [];
            $items = [];
            foreach ((array) ($o['items'] ?? []) as $it) {
                if (is_array($it)) $items[] = trim(($it['item_quantity'] ?? $it['qty'] ?? '').' × '.($it['menu_name'] ?? $it['item_name'] ?? ''), ' ×');
            }
            $bits = array_filter([
                isset($o['sale_no']) ? 'Sale '.$o['sale_no'] : null,
                isset($o['total_payable']) ? 'total '.$o['total_payable'] : null,
                ! empty($o['customer_name']) ? 'customer '.$o['customer_name'] : null,
                ! empty($o['orders_table_text']) ? 'table '.$o['orders_table_text'] : null,
                isset($o['due_amount']) && (float) $o['due_amount'] > 0 ? 'still owed '.$o['due_amount'] : null,
                $items ? 'items: '.implode(', ', array_slice($items, 0, 8)).(count($items) > 8 ? '…' : '') : null,
            ]);

            return $bits ? mb_substr(implode(' · ', $bits), 0, 500) : null;
        }
        $out = [];
        foreach ($p as $k => $v) {
            if (! is_string($k) || preg_match('/pass|token|csrf|secret|pin$|^pin|card|otp|cvv|key|_method|signature|image|photo|logo|file|^submit$|^code$|^otp|hidden|remember/i', $k)) continue;
            if (is_array($v)) { $v = count($v).' rows'; }
            $v = trim(strip_tags((string) $v));
            if ($v === '' || mb_strlen($v) > 120) continue;
            $out[] = str_replace('_', ' ', $k).': '.$v;
            if (count($out) >= 8) break;
        }

        return $out ? mb_substr(implode(' · ', $out), 0, 500) : null;
    }

    /**
     * The insert for a log row, skipped when the same person (IP and browser) already has the same row a moment
     * ago: a reload, a double click, or the till sending the same thing twice. One statement, so it works from
     * both apps' database layers.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public static function activityInsert(array $row): array
    {
        $cols = array_keys($row);
        $wait = $row['kind'] === 'visit' ? 60 : 5;
        $sql = 'INSERT INTO gk_activity ('.implode(', ', $cols).') SELECT '.implode(', ', array_fill(0, count($cols), '?'))
            .' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM gk_activity WHERE ip <=> ? AND created_at > ? AND method = ? AND path = ? AND agent <=> ? AND user_id <=> ? AND detail <=> ? LIMIT 1)';

        return [$sql, array_merge(array_values($row), [$row['ip'], date('Y-m-d H:i:s', time() - $wait), $row['method'], $row['path'], $row['agent'], $row['user_id'], $row['detail']])];
    }

    public function ownedByLaravel(string $path): bool
    {
        $path = trim($path, '/');
        $first = explode('/', $path, 2)[0];
        if ($path === $first && $this->shopPathFree($path)) {
            return true;
        }
        foreach ($this->laravel as $prefix) {
            $match = match (true) {
                $prefix === '' => $path === '',
                str_ends_with($prefix, '*') => str_starts_with($first, rtrim($prefix, '*')),
                default => $path === $prefix || str_starts_with($path, $prefix.'/'),
            };
            if ($match) {
                return true;
            }
        }

        return false;
    }

    /** Loads DB_* and APP_URL from .env for the legacy app, which does not boot Laravel. */
    public function loadEnv(string $base): void
    {
        $file = $base.'/.env';
        if (! is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if ($line[0] === '#' || ! str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode('=', $line, 2));
            if (! preg_match('/^(DB_|APP_URL$|APP_ENV$|GK_)/', $k) || getenv($k) !== false) {
                continue;
            }
            $v = trim($v, "\"'");
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }

    /** Runs the CodeIgniter app for this request. */
    /** Old list and add/edit pages that now live on one page (see App\Support\QuickLists). */
    public array $moved = [
        'table/tables' => 'manage/tables', 'table/tablelayoutsetting' => 'manage/tables', 'table/addedittable' => 'manage/tables', 'area/areas' => 'manage/tables', 'area/addeditarea' => 'manage/tables',
        'counter/counters' => 'manage/tills', 'counter/addeditcounter' => 'manage/tills',
        'paymentmethod/paymentmethods' => 'manage/payment-methods', 'paymentmethod/addeditpaymentmethod' => 'manage/payment-methods',
        'foodmenucategory/foodmenucategories' => 'manage/menu-categories', 'foodmenucategory/addeditfoodmenucategory' => 'manage/menu-categories',
        'expenseitems/expenseitems' => 'manage/expense-types', 'expenseitems/addeditexpenseitem' => 'manage/expense-types',
        'unit/units' => 'manage/units', 'unit/addeditunit' => 'manage/units',
        'ingredientcategory/ingredientcategories' => 'manage/ingredient-categories', 'ingredientcategory/addeditingredientcategory' => 'manage/ingredient-categories',
        'denomination/denominations' => 'manage/cash-notes', 'denomination/addeditdenomination' => 'manage/cash-notes',
        'deliverypartner/deliverypartners' => 'manage/delivery-partners', 'deliverypartner/addeditdeliverypartner' => 'manage/delivery-partners',
        'supplier/suppliers' => 'manage/suppliers', 'supplier/addeditsupplier' => 'manage/suppliers',
    ];

    /** The one-page list that replaced an old page, if any (GET only). */
    public function movedTo(string $path): ?string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return null;
        }
        $parts = explode('/', strtolower(trim($path, '/')));
        $key = ($parts[0] ?? '').'/'.($parts[1] ?? '');

        return $this->moved[$key] ?? null;
    }

    public function run(string $base): void
    {
        $this->loadEnv($base);
        $legacy = $base.'/legacy';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['PHP_SELF'] = '/index.php';
        $_SERVER['SCRIPT_FILENAME'] = $legacy.'/index.php';
        chdir($legacy);
        register_shutdown_function(static function (): void {
            try {
                if (! function_exists('get_instance') || ! ($ci = get_instance()) || ! isset($ci->db)) return;
                $who = ['user_id' => $_SESSION['user_id'] ?? null, 'user_name' => $_SESSION['full_name'] ?? null, 'company_id' => $_SESSION['company_id'] ?? null];
                $row = self::activityRow((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), (int) http_response_code(), $who);
                if ($row) { $ci->db->db_debug = false; [$q, $b] = self::activityInsert($row); $ci->db->query($q, $b); }
            } catch (\Throwable $e) {
                // logging must never break a page
            }
        });
        require $legacy.'/index.php';
    }
};
