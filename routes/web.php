<?php

use App\Http\Controllers\Restaurant\SetupController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;

/*
 * Public website. Paths served by Laravel must also be listed in bootstrap/legacy.php;
 * everything else still runs in the Restora app in legacy/.
 */
Route::controller(SiteController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/pricing', 'pricing')->name('pricing');
    Route::get('/signup', 'signup')->name('signup');
    Route::post('/signup', 'store')->middleware('throttle:10,1')->name('signup.store');
    Route::get('/welcome', 'welcome')->name('welcome');
});

/*
 * Restaurant back office pages built in Laravel. They share the back office login (legacy
 * session) and check the same rights as Restora: see App\Http\Middleware\EnsureRestaurantUser.
 */
Route::middleware('restaurant')->prefix('setup')->name('setup.')->controller(SetupController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('steps/{step}', 'tick')->name('tick');
    Route::post('starter', 'starter')->middleware('restaurant.can:add,234')->name('starter');
    Route::middleware('restaurant.can:upload_food_menu,234')->group(function () {
        Route::get('import', 'importForm')->name('import');
        Route::post('import', 'preview')->middleware('throttle:20,1')->name('import.preview');
        Route::post('import/confirm', 'import')->name('import.store');
        Route::get('import/template', 'template')->name('import.template');
    });
});

Route::get('overview', \App\Http\Controllers\Restaurant\DashboardController::class)
    ->middleware(['restaurant', 'restaurant.can:view,1'])->name('dashboard');
