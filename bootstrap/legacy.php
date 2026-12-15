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
        'superadmin',
        'setup',
        'overview',
        'support',
        'upgrade',
        'plan',
        'order',
        'whatsapp-orders',
        'accounts',
        'documents',
        'manage',
        'welcome',
        'download',
        'assistant',
        'blog',
        'sitemap.xml',
        'robots.txt',
        'site.webmanifest',
        'restaurant-pos', 'bar-pos', 'cafe-pos', 'fast-food-pos', 'hotel-pos', 'pizzeria-pos', 'fine-dining-pos', 'street-food-pos',
        'supermarket-pos', 'retail-shop-pos', 'bakery-pos', 'pos-software-uganda', 'offline-pos', 'whatsapp-ordering', 'free-restaurant-pos', 'pos-accounting-software',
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
        if (in_array($slug, array_map('strtolower', $this->legacyStatic), true) || in_array($slug, ['api', 'index', 'index-php', 'favicon', 'legacy', 'vendor', 'admin', 'login', 'logout', 'app', 'apps', 'shop', 'menu', 'help'], true)) {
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
        if ($xhr || $method === 'HEAD' || $method === 'OPTIONS') return null;
        if (preg_match('#^/(api|assistant|livewire|storage|downloads|build|up$|sitemap\.xml|robots\.txt|site\.webmanifest|favicon|asset|assets|images|uploads|frequent_changing|qr_code|print_server)#i', $path)) return null;
        if (preg_match('#/(feed|ping|heartbeat|pulse)$#i', $path) || preg_match('#\.(css|js|png|jpe?g|gif|svg|ico|webp|woff2?|map|txt|xml|json)$#i', $path)) return null;
        $path = preg_replace('#[A-Za-z0-9_\-]{32,}#', '…', $path);
        $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? (trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]) ?: ($_SERVER['REMOTE_ADDR'] ?? '')));
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($ref !== '' && strtolower((string) parse_url($ref, PHP_URL_HOST)) === $host) $ref = '';   // only outside referrers
        $first = strtolower(explode('/', trim($path, '/'), 2)[0]);
        $area = $first === 'superadmin' ? 'superadmin' : (! empty($who['user_id']) ? 'office' : 'site');

        return [
            'created_at' => date('Y-m-d H:i:s'),
            'kind' => $method === 'GET' ? 'visit' : 'action',
            'area' => $area,
            'method' => substr($method, 0, 8),
            'path' => mb_substr($path, 0, 255),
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
                if ($row) { $ci->db->db_debug = false; $ci->db->insert('gk_activity', $row); }
            } catch (\Throwable $e) {
                // logging must never break a page
            }
        });
        require $legacy.'/index.php';
    }
};
