<?php
/*
 * Sign-in safety shared by Laravel (app/) and the older back office (legacy/), so the website, the POS, the Windows
 * and Android apps and Super admin all follow the same rules. Loaded with require_once from both.
 */

/**
 * Passwords. Restora kept unsalted MD5, which can be guessed very fast from a stolen copy of the database. Now:
 *   $2y$...    bcrypt of the password (every new or changed password, and old ones from the owner's next sign-in)
 *   m$$2y$...  bcrypt of the old MD5 (what the migration turned the old ones into)
 *   32 hex     plain MD5, only until the migration has run
 */
function gk_password_hash(string $plain): string
{
    return password_hash($plain, PASSWORD_BCRYPT);
}

function gk_password_verify(string $plain, ?string $stored): bool
{
    $stored = (string) $stored;
    if ($plain === '' || $stored === '') {
        return false;
    }
    // The old "Change password" page stored the HTML form of the password (& as &amp;), so that is tried too.
    foreach (array_unique([$plain, htmlspecialchars($plain)]) as $p) {
        if (str_starts_with($stored, 'm$')) {
            $ok = password_verify(md5($p), substr($stored, 2));
        } elseif (str_starts_with($stored, '$2y$')) {
            $ok = password_verify($p, $stored);
        } else {
            $ok = strlen($stored) === 32 && hash_equals($stored, md5($p));
        }
        if ($ok) {
            return true;
        }
    }

    return false;
}

/** Not for a plain MD5: until the migration has run, the column is too short for the new form. */
function gk_password_is_old(?string $stored): bool
{
    return str_starts_with((string) $stored, 'm$');
}

/** Same work as a real check, for an account that does not exist, so the answer time does not tell which emails are real. */
function gk_password_waste_time(string $plain): void
{
    password_verify($plain, '$2y$10$abcdefghijklmnopqrstuuW0R8bq5rJ1sR7H0u3o3m3l1h4mC0n1W');
}

/** The visitor's address. nginx only listens on this server, behind Cloudflare, which sets this header itself. '' when unknown. */
function gk_client_ip(): string
{
    foreach ([$_SERVER['HTTP_CF_CONNECTING_IP'] ?? '', $_SERVER['REMOTE_ADDR'] ?? ''] as $ip) {
        $ip = trim((string) $ip);
        // Cloudflare's own worker address and this server itself say nothing about who is asking.
        if (filter_var($ip, FILTER_VALIDATE_IP) && ! str_starts_with($ip, '127.') && $ip !== '::1' && ! str_starts_with($ip, '2a06:98c0:')) {
            return $ip;
        }
    }

    return '';
}

/**
 * Stops password and PIN guessing. $db($sql, $values) runs a query and returns its rows (or anything, for a write).
 * The account is "e:<email>" or "b:<business code>" for PINs.
 *   - one place on one account: 10 wrong tries in 15 minutes
 *   - one place on any accounts: 80 wrong tries in 15 minutes (many phones can share one address)
 *   - one account from everywhere: 30 an hour and 100 a day, but a place that signed in to it before is let through,
 *     so a stranger who keeps guessing cannot lock a shop out of its own till.
 */
function gk_login_blocked(callable $db, string $account, string $ip): bool
{
    try {
        $n = fn ($sql, $v) => (int) (((array) (((array) $db($sql, $v))[0] ?? []))['n'] ?? 0);
        $account = gk_login_account($account);
        $lastOk = $n("SELECT COALESCE(MAX(id),0) n FROM gk_login_attempts WHERE account=? AND ip=? AND ok=1", [$account, $ip]);
        if ($n("SELECT COUNT(*) n FROM gk_login_attempts WHERE account=? AND ip=? AND ok=0 AND id>? AND created_at>NOW() - INTERVAL 15 MINUTE", [$account, $ip, $lastOk]) >= 10) {
            return true;
        }
        if ($ip !== '' && $n("SELECT COUNT(*) n FROM gk_login_attempts WHERE ip=? AND ok=0 AND created_at>NOW() - INTERVAL 15 MINUTE", [$ip]) >= 80) {
            return true;
        }
        if ($lastOk && $ip !== '') {
            return false;
        }

        return $n("SELECT COUNT(*) n FROM gk_login_attempts WHERE account=? AND ok=0 AND created_at>NOW() - INTERVAL 1 HOUR", [$account]) >= 30
            || $n("SELECT COUNT(*) n FROM gk_login_attempts WHERE account=? AND ok=0 AND created_at>NOW() - INTERVAL 1 DAY", [$account]) >= 100;
    } catch (\Throwable $e) {
        return false;   // the table is made by the update; sign-in must work before that too
    }
}

function gk_login_note(callable $db, string $account, string $ip, bool $ok): void
{
    try {
        $db('INSERT INTO gk_login_attempts (account, ip, ok, created_at) VALUES (?, ?, ?, NOW())', [gk_login_account($account), $ip, $ok ? 1 : 0]);
        if (random_int(1, 200) === 1) {
            $db('DELETE FROM gk_login_attempts WHERE created_at<NOW() - INTERVAL 60 DAY LIMIT 5000', []);
        }
    } catch (\Throwable $e) {
        // never stop a sign-in because of its record
    }
}

function gk_login_account(string $account): string
{
    return mb_substr(mb_strtolower(trim($account)), 0, 120);
}

const GK_LOGIN_BLOCKED = 'Too many wrong tries. Please wait 15 minutes and try again, or use "Forgot password".';

/**
 * Before any page runs: tells browsers how to protect our pages, and refuses a form or a delete link that another website
 * makes a signed-in person's browser send. The apps sign in with their own key (api/), not with the browser's cookie.
 */
function gk_guard_request(): void
{
    $path = strtolower(trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/'));
    $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'self'");
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header_remove('X-Powered-By');
    if ($https) {
        header('Strict-Transport-Security: max-age=15552000');
    }

    // Called by other systems on purpose: the apps' API, and payment companies.
    if (preg_match('#^(index\.php/)?(api/|payments/yo_callback|payment-success|payment-fail|paymentcontroller/payment(success|error))#', $path)) {
        return;
    }
    $site = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
        // Older pages delete with a plain link. Such a link only counts when it is clicked on our own pages.
        $foreign = $site === 'cross-site' && ! empty($_COOKIE['sess'])
            && preg_match('#^(index\.php/)?[a-z_]+/(delete|remove|reset|cancel|deactivate|activate|change|update|set|sorting|clear|close|op)#', $path);
    } else {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $foreign = $origin !== '' && $origin !== 'null' ? ! gk_own_host($origin) : $site === 'cross-site';
    }
    if ($foreign) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta name="viewport" content="width=device-width"><title>Not allowed</title><p style="font:16px sans-serif;margin:40px">This request came from another website, so it was stopped. <a href="/">Open Gokatale POS</a> and try again.</p>';
        exit;
    }
}

/** The page that sent the request is ours: the same address, or one of the names this server also answers to. */
function gk_own_host(string $origin): bool
{
    $host = fn ($h) => strtolower(preg_replace('/:\d+$/', '', (string) $h));
    $from = $host(parse_url($origin, PHP_URL_HOST));
    $here = $host($_SERVER['HTTP_HOST'] ?? '');

    return $from !== '' && in_array($from, [$here, 'www.'.$here, 'test.'.$here, 'direct.'.$here], true);
}
