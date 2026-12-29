<?php

namespace App\Providers;

use App\Auth\LegacyUserProvider;
use App\View\Composers\PlatformComposer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        require_once resource_path('gk/security.php');
        //
    }

    public function boot(): void
    {
        Auth::provider('legacy', fn ($app, array $config) => new LegacyUserProvider($app['hash'], $config['model']));

        View::composer(['layouts.*', 'site.*', 'admin.*'], PlatformComposer::class);
    }
}
