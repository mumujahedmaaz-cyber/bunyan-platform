<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('bunyan:refresh-streaks')->everyMinute()->withoutOverlapping();
Schedule::command('bunyan:saddad-prune')->everyMinute()->withoutOverlapping();

Schedule::command('bunyan:consume-telegram')->everyMinute()
    ->when(fn (): bool => (bool) config('services.telegram.enabled'))
    ->withoutOverlapping(5)->runInBackground();

Schedule::command('bunyan:consume-decision-emails')->everyMinute()
    ->when(fn (): bool => (bool) config('services.resend.verification_consumer_enabled'))
    ->withoutOverlapping(15)->runInBackground();

Schedule::command('bunyan:consume-verification-emails')->everyMinute()
    ->when(fn (): bool => (bool) config('services.resend.verification_consumer_enabled'))
    ->withoutOverlapping(15);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
