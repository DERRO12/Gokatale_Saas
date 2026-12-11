<?php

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

Schedule::command('gk:subscriptions')->hourly();
Schedule::command('gk:reminders')->dailyAt('09:00');
Schedule::command('gk:daily-summary')->dailyAt('21:30');
