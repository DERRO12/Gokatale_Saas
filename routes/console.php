<?php

use App\Services\BusinessBackup;
use App\Services\BusinessEraser;
use App\Services\Messaging\AutoMessages;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
 * Platform jobs. On the server, run the scheduler every minute from cron:
 *   * * * * * cd /path/to/gokatale && php artisan schedule:run >> /dev/null 2>&1
 */
Artisan::command('gk:subscriptions', function (SubscriptionService $subscriptions) {
    $subscriptions->refreshAll();
    $this->info('Subscription states refreshed.');
})->purpose('Mark trials and subscriptions that ended as expired');

Artisan::command('gk:daily-summary', function (AutoMessages $messages) {
    $this->info($messages->dailySummaries().' daily summaries sent.');
})->purpose('Send each owner the day\'s sales summary');

Artisan::command('gk:reminders', function (AutoMessages $messages) {
    $this->info($messages->reminders().' renewal reminders sent.');
})->purpose('Email and SMS restaurants whose subscription ends soon');

Artisan::command('gk:erase-businesses', function (BusinessEraser $eraser) {
    foreach ($eraser->eraseDue() as $name => $rows) {
        $this->info("$name: $rows records erased.");
    }
})->purpose('Erase the data of deleted businesses whose waiting time is over');

Artisan::command('gk:shrink-tables', function (BusinessEraser $eraser) {
    app(BusinessBackup::class)->dropOldCopies();
    foreach ($eraser->shrink() as $line) {
        $this->info($line);
    }
})->purpose('Give the disk space of erased businesses back to the server');

Schedule::command('gk:erase-businesses')->everyMinute()->withoutOverlapping(120);
Schedule::command('gk:shrink-tables')->dailyAt('03:30');   // after the 02:30 backup
Schedule::command('gk:subscriptions')->hourly();
Schedule::command('gk:reminders')->dailyAt('09:00');
Schedule::command('gk:daily-summary')->dailyAt('21:30');
