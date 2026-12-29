<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../resources/gk/security.php';
gk_guard_request();

// Pages not yet ported to Laravel are served by the Restora code in /legacy (see bootstrap/legacy.php).
$legacy = require __DIR__.'/../bootstrap/legacy.php';
if ($to = $legacy->movedTo((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))) {
    header('Location: /'.$to, true, 302);
    return;
}
if (! $legacy->ownedByLaravel((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))) {
    $legacy->run(dirname(__DIR__));
    return;
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
