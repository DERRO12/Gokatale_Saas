<?php

// Development router: `php -S 127.0.0.1:8090 server.php` (production: Nginx or Apache, see README).
// Serves files from public/, then the back office's static files from legacy/, then index.php.
$path = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

$send = function (string $file): bool {
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png',
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'json' => 'application/json', 'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav', 'csv' => 'text/csv', 'txt' => 'text/plain', 'exe' => 'application/octet-stream',
        'apk' => 'application/vnd.android.package-archive'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: '.($types[$ext] ?? (mime_content_type($file) ?: 'application/octet-stream')));
    header('Content-Length: '.filesize($file));
    readfile($file);

    return true;
};

$isStatic = fn (?string $file, string $root) => $file && is_file($file) && str_starts_with($file, $root) && ! preg_match('/\.php\d?$/i', $file);

$public = realpath(__DIR__.'/public');
if ($path !== '/' && $isStatic($file = realpath($public.$path), $public)) {
    return $send($file);
}
// Uploads (public/storage links to storage/app/public, which realpath() resolves outside public/).
$uploads = realpath(__DIR__.'/storage/app/public');
if (str_starts_with($path, '/storage/') && $uploads && $isStatic($file = realpath($uploads.substr($path, 8)), $uploads)) {
    return $send($file);
}

$legacy = realpath(__DIR__.'/legacy');
$first = explode('/', ltrim($path, '/'))[0];
$static = (require __DIR__.'/bootstrap/legacy.php')->legacyStatic;
if (in_array($first, $static, true) && $isStatic($file = realpath($legacy.$path), $legacy)) {
    return $send($file);
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $public.'/index.php';
require $public.'/index.php';
