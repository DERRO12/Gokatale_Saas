<?php

use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\BusinessDataController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeletedBusinessController;
use App\Http\Controllers\Admin\MessageController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ReleaseController;
use App\Http\Controllers\Admin\RestaurantController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\WebsiteController;
use Illuminate\Support\Facades\Route;

/*
 * Platform admin panel, under /superadmin (see bootstrap/app.php).
 */
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:6,1')->name('login.store');
});

Route::middleware(['auth', 'super-admin'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');

    Route::controller(RestaurantController::class)->prefix('businesses')->name('restaurants.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::controller(DeletedBusinessController::class)->group(function () {
            Route::get('deleted', 'index')->name('deleted');
            Route::get('{company}/delete', 'confirm')->whereNumber('company')->name('delete');
            Route::delete('{company}', 'destroy')->whereNumber('company')->middleware('throttle:10,1')->name('destroy');
            Route::post('{company}/restore', 'restore')->whereNumber('company')->name('restore');
            Route::post('{company}/erase', 'erase')->whereNumber('company')->middleware('throttle:10,1')->name('erase');
        });
        Route::controller(BusinessDataController::class)->group(function () {
            Route::post('import', 'importErased')->middleware('throttle:10,1')->name('data.import-erased');
            Route::prefix('{company}/data')->whereNumber('company')->name('data.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::middleware('throttle:10,1')->group(function () {
                    Route::post('download', 'download')->name('download');
                    Route::post('import', 'import')->name('import');
                    Route::post('reset-sales', 'resetSales')->name('reset-sales');
                    Route::post('empty', 'empty')->name('empty');
                });
            });
        });
        Route::get('{company}', 'show')->name('show');
        Route::post('{company}/payments', 'recordPayment')->name('payments.store');
        Route::post('{company}/extend', 'extend')->name('extend');
        Route::post('{company}/plan', 'changePlan')->name('plan');
        Route::post('bulk', 'bulk')->name('bulk');
        Route::post('{company}/suspend', 'suspend')->name('suspend');
        Route::post('{company}/reactivate', 'reactivate')->name('reactivate');
        Route::post('{company}/owner-password', 'ownerPassword')->name('owner-password');
        Route::post('{company}/impersonate', 'impersonate')->middleware('throttle:20,1')->name('impersonate');
        Route::delete('{company}/devices/{token}', 'disconnectDevice')->name('devices.destroy');
    });

    // The page was called Restaurants before; saved links keep working.
    Route::get('restaurants/{company?}', fn (?string $company = null) => redirect()->route($company ? 'admin.restaurants.show' : 'admin.restaurants.index', $company ? ['company' => $company] : request()->query()))->whereNumber('company');

    Route::get('payments', PaymentController::class)->name('payments');

    Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('plans', [PlanController::class, 'save'])->name('plans.save');

    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('tickets/{ticket}', [TicketController::class, 'reply'])->name('tickets.reply');

    Route::get('releases', [ReleaseController::class, 'index'])->name('releases.index');
    Route::post('releases', [ReleaseController::class, 'store'])->name('releases.store');
    Route::post('releases/github', [ReleaseController::class, 'importFromGithub'])->name('releases.github');
    Route::patch('releases/{release}/rollout', [ReleaseController::class, 'rollout'])->name('releases.rollout');
    Route::delete('releases/{release}', [ReleaseController::class, 'unpublish'])->name('releases.unpublish');
    Route::delete('releases/{release}/delete', [ReleaseController::class, 'delete'])->name('releases.delete');
    Route::delete('releases', [ReleaseController::class, 'deleteOld'])->name('releases.delete-old');

    Route::controller(\App\Http\Controllers\Admin\BlogController::class)->prefix('blog')->name('blog.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('new', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{post}', 'edit')->whereNumber('post')->name('edit');
        Route::post('{post}', 'update')->whereNumber('post')->name('update');
        Route::delete('{post}', 'destroy')->whereNumber('post')->name('destroy');
        Route::post('tell-search-engines', 'pingAll')->name('ping');
    });

    Route::get('leads', \App\Http\Controllers\Admin\LeadController::class)->name('leads.index');
    Route::post('leads/{lead}/contacted', [\App\Http\Controllers\Admin\LeadController::class, 'contacted'])->whereNumber('lead')->name('leads.contacted');

    Route::get('custom-software', [\App\Http\Controllers\Admin\CustomRequestController::class, 'index'])->name('custom.index');
    Route::post('custom-software/{custom}', [\App\Http\Controllers\Admin\CustomRequestController::class, 'update'])->whereNumber('custom')->name('custom.update');

    Route::get('logs', [\App\Http\Controllers\Admin\LogController::class, 'index'])->name('logs.index');

    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::delete('announcements/{announcement}', [AnnouncementController::class, 'hide'])->name('announcements.hide');

    Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
    Route::post('messages', [MessageController::class, 'send'])->middleware('throttle:10,1')->name('messages.send');

    Route::controller(WebsiteController::class)->prefix('website')->name('website.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('brand', 'brand')->name('brand');
        Route::post('video', 'video')->name('video');
        Route::post('slides', 'store')->name('slides.store');
        Route::post('slides/{slide}', 'update')->name('slides.update');
        Route::post('slides/{slide}/{dir}', 'move')->whereIn('dir', ['up', 'down'])->name('slides.move');
        Route::delete('slides/{slide}', 'destroy')->name('slides.destroy');
    });

    Route::get('ai', [\App\Http\Controllers\Admin\AiController::class, 'edit'])->name('ai.edit');
    Route::put('ai', [\App\Http\Controllers\Admin\AiController::class, 'update'])->middleware('throttle:30,1')->name('ai.update');

    Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::post('settings/test-email', [SettingsController::class, 'testEmail'])->name('settings.test-email');
    Route::post('settings/sms-balance', [SettingsController::class, 'smsBalance'])->name('settings.sms-balance');
    Route::post('settings/test-whatsapp', [SettingsController::class, 'testWhatsApp'])->middleware('throttle:10,1')->name('settings.test-whatsapp');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
});
