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
    // "What do you need?": a few questions, then the sign-up page made for that business.
    Route::get('/start', [\App\Http\Controllers\Site\StartController::class, 'show'])->name('start');
    Route::post('/start', [\App\Http\Controllers\Site\StartController::class, 'store'])->middleware('throttle:30,1')->name('start.store');
    Route::get('/start/answer', [\App\Http\Controllers\Site\StartController::class, 'answer'])->name('start.answer');
    Route::post('/start/contact', [\App\Http\Controllers\Site\StartController::class, 'contact'])->middleware('plain')->middleware('throttle:5,10')->name('start.contact');
    // People who need software made for them; the super admin sees the requests.
    Route::get('/custom-software', [\App\Http\Controllers\Site\CustomSoftwareController::class, 'show'])->name('custom');
    Route::post('/custom-software', [\App\Http\Controllers\Site\CustomSoftwareController::class, 'store'])->middleware('plain')->middleware('throttle:5,10')->name('custom.store');
    Route::view('/terms', 'site.terms')->name('terms');
    Route::view('/privacy', 'site.privacy')->name('privacy');
    Route::redirect('/help', '/tutorials');
    Route::get('/signup', 'signup')->name('signup');
    Route::post('/signup', 'store')->middleware('plain')->middleware('throttle:10,1')->name('signup.store');
    Route::get('/welcome', 'welcome')->name('welcome');
    Route::post('/welcome/open', 'open')->name('welcome.open');
    Route::get('/download', 'download')->name('download');
    Route::get('/download/{platform}', 'downloadFile')->whereIn('platform', ['windows', 'android'])->name('download.file');
    Route::get('/download/{platform}/{id}', 'downloadVersion')->whereIn('platform', ['windows', 'android'])->whereNumber('id')->name('download.version');
});

// Lesson videos: a list and one page per video (config/gokatale_tutorials.php).
Route::get('tutorials', [\App\Http\Controllers\Site\TutorialController::class, 'index'])->name('tutorials.index');
Route::get('tutorials/{slug}', [\App\Http\Controllers\Site\TutorialController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('tutorials.show');

// Search engines: a landing page per kind of business (config/gokatale_seo.php), the sitemap and robots.txt.
Route::controller(\App\Http\Controllers\Site\SeoController::class)->group(function () {
    Route::get('sitemap.xml', 'sitemap')->name('sitemap');
    Route::get('indexnow.txt', 'indexnow')->name('indexnow');
    Route::get('llms.txt', 'llms')->name('llms');
    Route::get('llms-full.txt', 'llmsFull')->name('llms.full');
    Route::get('robots.txt', 'robots')->name('robots');
    Route::get('site.webmanifest', 'manifest')->name('manifest');
    foreach (array_keys(config('gokatale_seo.pages')) as $slug) {
        Route::get($slug, 'businessPage')->defaults('slug', $slug)->name('seo.'.$slug);
    }
});

/*
 * Restaurant back office pages built in Laravel. They share the back office login (legacy
 * session) and check the same rights as Restora: see App\Http\Middleware\EnsureRestaurantUser.
 */
Route::middleware('restaurant')->prefix('setup')->name('setup.')->controller(SetupController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('steps/{step}', 'tick')->name('tick');
    Route::post('business', 'business')->name('business');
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

// Live figures for the sidebar: open orders and today's takings for the outlet in use.
Route::get('overview/pulse', function () {
    $t = app(\App\Support\Tenant::class);
    $outlets = $t->outletId ? [$t->outletId] : ($t->outletIds() ?: [0]);
    $q = fn () => \Illuminate\Support\Facades\DB::table('tbl_sales')->where('company_id', $t->company->id)
        ->whereIn('outlet_id', $outlets)->where('del_status', 'Live');
    $open = \App\Services\DashboardStats::openOrders($t->company->id, $outlets)->count();
    $today = (float) $q()->where('order_status', 3)->where('sale_date', now()->toDateString())->sum('total_payable')
        + \App\Services\DashboardStats::invoices($t->company->id, $outlets)->where('d.doc_date', now()->toDateString())->sum('d.total');
    $canSeeMoney = $t->can('view', 1);

    return response()->json([
        'open' => $open,
        'wa' => \Illuminate\Support\Facades\DB::table('gk_wa_orders')->where('company_id', $t->company->id)->whereIn('outlet_id', $outlets)->where('status', 'new')->count(),
        'rooms' => $t->isHotel() ? \Illuminate\Support\Facades\DB::table('gk_bookings')->where('company_id', $t->company->id)->whereIn('outlet_id', $outlets)->where('status', 'request')->count() : 0,
        'today' => $canSeeMoney ? ($t->company->currency ?: 'UGX').' '.number_format($today) : null,
    ])->header('Cache-Control', 'no-store');
})->middleware('restaurant')->name('dashboard.pulse');

// One-page lists: add, rename and delete tables, tills, categories and the like in place.
Route::middleware('restaurant')->prefix('support')->name('support.')->controller(\App\Http\Controllers\Restaurant\SupportController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
    Route::get('{ticket}', 'show')->whereNumber('ticket')->name('show');
    Route::post('{ticket}', 'reply')->whereNumber('ticket')->middleware('throttle:20,1')->name('reply');
});

Route::middleware('restaurant')->prefix('manage')->name('manage.')->controller(\App\Http\Controllers\Restaurant\QuickListController::class)->group(function () {
    Route::get('/', 'hub')->name('hub');
    Route::get('{list}', 'index')->name('index');
    Route::post('{list}', 'store')->name('store');
    Route::put('{list}/{id}', 'update')->whereNumber('id')->name('update');
    Route::delete('{list}/{id}', 'destroy')->whereNumber('id')->name('destroy');
});

// A feature the restaurant's plan does not include: what it is and which plans have it.
Route::middleware('restaurant')->get('upgrade', [\App\Http\Controllers\Restaurant\UpgradeController::class, 'show'])->name('upgrade');

// The owner's plan: status, usage, modules, other plans, how to pay, payments.
Route::middleware('restaurant')->controller(\App\Http\Controllers\Restaurant\MyPlanController::class)->group(function () {
    Route::get('plan', 'show')->name('plan.show');
    Route::post('plan/request', 'request')->middleware('throttle:10,1')->name('plan.request');
});

// WhatsApp ordering: public order page per business/outlet, and the staff page.
Route::controller(\App\Http\Controllers\Site\OrderController::class)->group(function () {
    Route::get('order/{slug}/{outlet?}', 'show')->where(['slug' => '[a-z0-9-]+', 'outlet' => '[0-9]+'])->name('order.show');
    Route::post('order/{slug}/{outlet?}', 'store')->where(['slug' => '[a-z0-9-]+', 'outlet' => '[0-9]+'])->middleware(['plain', 'throttle:8,1'])->name('order.store');
});
Route::middleware('restaurant')->prefix('whatsapp-orders')->name('wa.')->controller(\App\Http\Controllers\Restaurant\WhatsAppOrdersController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('settings', 'settings')->name('settings');
    Route::get('feed', 'feed')->name('feed');
    Route::get('poster', 'poster')->name('poster');
    Route::get('qr', 'qr')->name('qr');
    Route::post('page', 'page')->name('page');
    Route::post('{order}/status', 'status')->whereNumber('order')->middleware('throttle:60,1')->name('status');
});

// The owner switches the end-of-day summary on or off.
Route::middleware('restaurant')->post('overview/daily-summary', function () {
    $t = app(\App\Support\Tenant::class);
    abort_unless($t->user->isAdmin(), 403);
    $t->company->forceFill(['gk_daily_summary' => (int) $t->company->gk_daily_summary === 1 ? 0 : 1])->save();

    return back();
})->name('dashboard.summary');

// Manage → Accounts: books, typed entries, reports and Excel downloads.
Route::middleware('restaurant')->prefix('accounts')->name('accounts.')->controller(\App\Http\Controllers\Restaurant\AccountsController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('chart', 'chart')->name('chart');
    Route::post('chart', 'saveAccount')->name('account.save');
    Route::get('journal', 'journal')->name('journal');
    Route::get('ledger', 'ledger')->name('ledger');
    Route::get('cash-book', 'cashbook')->name('cashbook');
    Route::get('trial-balance', 'trial')->name('trial');
    Route::get('profit-and-loss', 'pnl')->name('pnl');
    Route::get('balance-sheet', 'balance')->name('balance');
    Route::get('cash-flow', 'cashflow')->name('cashflow');
    Route::get('staff-performance', 'staff')->name('staff');
    Route::get('excel', 'exports')->name('exports');
    Route::get('new/{kind}', 'create')->name('create');
    Route::post('new/{kind}', 'store')->middleware('throttle:60,1')->name('store');
    Route::post('entry/{id}/delete', 'destroy')->whereNumber('id')->name('destroy');
});

// Guests in the house, for the till: any staff member who sells may put a bill on a room.
Route::get('hotel/in-house', [\App\Http\Controllers\Restaurant\HotelController::class, 'inHouse'])->middleware('restaurant')->name('hotel.in-house');

// Hotels: rooms, bookings, check-in and check-out, and the guest's bill.
Route::middleware('restaurant')->prefix('hotel')->name('hotel.')->controller(\App\Http\Controllers\Restaurant\HotelController::class)->group(function () {
    Route::middleware('restaurant.can:view,900')->group(function () {
        Route::get('/', 'desk')->name('desk');
        Route::get('calendar', 'calendar')->name('calendar');
        Route::get('bookings', 'bookings')->name('bookings');
        Route::get('bookings/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('bookings/{id}/pdf', 'pdf')->whereNumber('id')->name('pdf');
        Route::get('rooms', 'rooms')->name('rooms');
        Route::get('report', 'report')->name('report');
    });
    Route::middleware('restaurant.can:add,900')->group(function () {
        Route::get('bookings/new', 'create')->name('create');
        Route::post('bookings', 'store')->middleware('throttle:60,1')->name('store');
    });
    Route::middleware('restaurant.can:update,900')->group(function () {
        Route::get('bookings/{id}/edit', 'edit')->whereNumber('id')->name('edit');
        Route::post('bookings/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('bookings/{id}/do/{action}', 'act')->whereNumber('id')->whereIn('action', ['confirm', 'in', 'out', 'cancelled', 'no_show', 'undo'])->name('act');
        Route::post('bookings/{id}/pay', 'pay')->whereNumber('id')->name('pay');
        Route::post('bookings/{id}/extra', 'extra')->whereNumber('id')->name('extra');
        Route::post('bookings/{id}/discount', 'discount')->whereNumber('id')->name('discount');
        Route::post('rooms/{id}/state', 'state')->whereNumber('id')->name('state');
    });
    // Prices, rooms and money given back: the owner and managers (the delete right).
    Route::middleware('restaurant.can:delete,900')->group(function () {
        Route::post('settings', 'settings')->name('settings');
        Route::post('types', 'saveType')->name('types.save');
        Route::post('rooms', 'addRooms')->name('rooms.add');
        Route::post('rooms/{id}', 'updateRoom')->whereNumber('id')->name('rooms.update');
        Route::post('bookings/{id}/refund', 'refund')->whereNumber('id')->name('refund');
        Route::post('bookings/{id}/extra/{extra}/delete', 'removeExtra')->whereNumber('id')->whereNumber('extra')->name('extra.delete');
        Route::post('types/{id}/delete', 'deleteType')->whereNumber('id')->name('types.delete');
        Route::post('rooms/{id}/delete', 'deleteRoom')->whereNumber('id')->name('rooms.delete');
    });
});
// A hotel's public page to ask for a room: gokatale.tech/rooms/<its-code>.
Route::controller(\App\Http\Controllers\Site\RoomsController::class)->group(function () {
    Route::get('rooms/{slug}', 'show')->where('slug', '[a-z0-9-]+')->name('rooms.public');
    Route::post('rooms/{slug}', 'store')->where('slug', '[a-z0-9-]+')->middleware(['plain', 'throttle:6,10'])->name('rooms.request');
});

// Shops: stock left and its value, the numbers on the POS items, and the zero-stock rule.
Route::middleware('restaurant')->prefix('stock')->name('stock.')->controller(\App\Http\Controllers\Restaurant\StockController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('left', 'left')->name('left');
    Route::post('rule', 'rule')->name('rule');
});

// Sales → Quotations and Invoices.
Route::middleware('restaurant')->prefix('documents')->name('docs.')->controller(\App\Http\Controllers\Restaurant\DocumentsController::class)->group(function () {
    Route::get('{plural}', 'index')->whereIn('plural', ['quotes', 'invoices', 'lpos'])->name('index');
    Route::get('{plural}/new', 'create')->whereIn('plural', ['quotes', 'invoices', 'lpos'])->name('create');
    Route::post('{plural}', 'store')->whereIn('plural', ['quotes', 'invoices', 'lpos'])->middleware('throttle:60,1')->name('store');
    Route::get('{id}/pdf', 'pdf')->whereNumber('id')->name('pdf');
    Route::post('{id}/email', 'email')->whereNumber('id')->middleware('throttle:20,1')->name('email');
    Route::get('{id}', 'show')->whereNumber('id')->name('show');
    Route::get('{id}/edit', 'edit')->whereNumber('id')->name('edit');
    Route::post('{id}', 'update')->whereNumber('id')->name('update');
    Route::post('{id}/convert', 'convert')->whereNumber('id')->name('convert');
    Route::post('{id}/status', 'setStatus')->whereNumber('id')->name('status');
    Route::post('{id}/receive', 'receive')->whereNumber('id')->name('receive');
    Route::post('{id}/pay', 'pay')->whereNumber('id')->name('pay');
    Route::post('{id}/payment/{payment}/delete', 'unpay')->whereNumber('id')->whereNumber('payment')->name('unpay');
    Route::post('{id}/delete', 'destroy')->whereNumber('id')->name('destroy');
});

// E-receipts: any sale as a PDF, by email or as a WhatsApp link
Route::middleware('restaurant')->prefix('documents/receipts')->name('receipts.')->controller(\App\Http\Controllers\Restaurant\ReceiptsController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{id}/pdf', 'pdf')->whereNumber('id')->name('pdf');
    Route::post('{id}/email', 'email')->whereNumber('id')->middleware('throttle:20,1')->name('email');
    Route::get('payments', 'payments')->name('payments');
    Route::get('payments/{id}/pdf', 'paymentPdf')->whereNumber('id')->name('payments.pdf');
    Route::post('payments/{id}/email', 'paymentEmail')->whereNumber('id')->middleware('throttle:20,1')->name('payments.email');
});
// The private PDF link sent to customers and suppliers on WhatsApp (signed, no login)
Route::get('paper/{type}/{id}', [\App\Http\Controllers\Site\PaperController::class, 'show'])->whereIn('type', ['doc', 'sale', 'stay', 'due'])->whereNumber('id')
    ->middleware(['signed', 'throttle:60,1'])->name('paper.public');

// Gokatale AI (button on every back-office page)
Route::middleware('restaurant')->prefix('assistant')->name('assistant.')->controller(\App\Http\Controllers\Restaurant\AssistantController::class)->group(function () {
    Route::post('chat', 'chat')->middleware('throttle:30,1')->name('chat');
    Route::get('status', 'status')->name('status');
});
Route::prefix('assistant')->name('assistant.')->controller(\App\Http\Controllers\Restaurant\AssistantController::class)->group(function () {
    Route::post('site', 'site')->middleware('throttle:12,1')->name('site');
    Route::get('site', 'siteStatus')->name('site.status');
});

// Blog
Route::get('blog', [\App\Http\Controllers\Site\BlogController::class, 'index'])->name('blog.index');
Route::get('blog/{slug}', [\App\Http\Controllers\Site\BlogController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('blog.show');

// "Forgot password?" for back-office users: a code by email/SMS, then a new password.
Route::controller(\App\Http\Controllers\Site\PasswordResetController::class)->prefix('reset-password')->group(function () {
    Route::get('/', 'form')->name('password.request');
    Route::post('/', 'send')->middleware('throttle:5,10')->name('password.email');
    Route::get('/code', 'codeForm')->name('password.code');
    Route::post('/code', 'reset')->middleware('throttle:10,10')->name('password.update');
});
