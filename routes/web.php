<?php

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
