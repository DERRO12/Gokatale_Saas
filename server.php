<?php

// Development router: `php -S 127.0.0.1:8090 server.php` (production: Nginx or Apache, see README).
// Serves files from public/, then the back office's static files from legacy/, then index.php.
$path = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$public = __DIR__.'/public';
if ($path !== '/' && is_file($public.$path)) {
    return false;
}
$legacyFile = realpath(__DIR__.'/legacy'.$path);
$first = explode('/', ltrim($path, '/'))[0];
$static = (require __DIR__.'/bootstrap/legacy.php')->legacyStatic;
if ($legacyFile && is_file($legacyFile) && in_array($first, $static, true)
    && str_starts_with($legacyFile, realpath(__DIR__.'/legacy')) && !preg_match('/\.php\d?$/i', $legacyFile)) {
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png',
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'json' => 'application/json', 'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav', 'exe' => 'application/octet-stream', 'apk' => 'application/vnd.android.package-archive'];
    $ext = strtolower(pathinfo($legacyFile, PATHINFO_EXTENSION));
    header('Content-Type: '.($types[$ext] ?? (mime_content_type($legacyFile) ?: 'application/octet-stream')));
    header('Content-Length: '.filesize($legacyFile));
    readfile($legacyFile);
    return true;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $public.'/index.php';
require $public.'/index.php';
