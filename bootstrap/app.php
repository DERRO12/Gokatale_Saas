<?php

use App\Http\Middleware\EnsureRestaurantUser;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\RestaurantCan;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->prefix('superadmin')->name('admin.')
                ->group(base_path('routes/admin.php'));
            // Each business's own page, gokatale.tech/<its-code>: registered last so every other page wins.
            Route::middleware('web')->get('{shop}', [\App\Http\Controllers\Site\OrderController::class, 'shop'])
                ->where('shop', '(?!(?:superadmin|up|livewire)$)[a-z0-9][a-z0-9-]*')->name('shop');
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'super-admin' => EnsureSuperAdmin::class,
            'restaurant' => EnsureRestaurantUser::class,
            'restaurant.can' => RestaurantCan::class,
            'plain' => \App\Http\Middleware\PlainText::class,
        ]);
        // The back office's own session cookie is read as-is (App\Support\LegacySession).
        // Behind Cloudflare Tunnel / a reverse proxy: trust its X-Forwarded-* so URLs are https.
        // Not X-Forwarded-Host: a visitor could send it and get links that point to another website.
        $middleware->trustProxies(at: '*', headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO);
        $middleware->web(append: [\App\Http\Middleware\RememberSource::class, \App\Http\Middleware\LogActivity::class]);
        $middleware->encryptCookies(except: ['sess']);
        $middleware->validateCsrfTokens(except: ['assistant/chat', 'assistant/site']);   // checked in AssistantController instead
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
