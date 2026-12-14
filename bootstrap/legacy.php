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
        require $legacy.'/index.php';
    }
};
