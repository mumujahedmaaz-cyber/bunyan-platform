<?php

declare(strict_types=1);

use App\Http\Controllers\Api\InternalAutomationController;
use App\Http\Controllers\Api\SaddadWebhookController;
use App\Http\Controllers\Api\TelegramBotWebhookController;
use App\Http\Middleware\EnforcePersistentApiIdempotency;
use App\Http\Middleware\VerifyAutomationHmacAndReplay;
use Illuminate\Support\Facades\Route;

Route::post('telegram/saddad/webhook', SaddadWebhookController::class)->name('telegram.saddad.webhook');

Route::prefix('internal/automation')
    ->middleware([
        VerifyAutomationHmacAndReplay::class,
        EnforcePersistentApiIdempotency::class,
    ])
    ->group(function (): void {
        Route::post('outbox/claim', [InternalAutomationController::class, 'claimOutbox'])
            ->name('api.automation.outbox.claim');

        Route::post('outbox/{id}/complete', [InternalAutomationController::class, 'completeOutbox'])
            ->whereNumber('id')
            ->name('api.automation.outbox.complete');

        Route::post('outbox/{id}/fail', [InternalAutomationController::class, 'failOutbox'])
            ->whereNumber('id')
            ->name('api.automation.outbox.fail');

        Route::post('notifications/{id}/status', [InternalAutomationController::class, 'updateNotificationStatus'])
            ->whereNumber('id')
            ->name('api.automation.notifications.status');

        Route::post('telegram/webhook', [TelegramBotWebhookController::class, 'handle'])
            ->name('api.automation.telegram.webhook');
    });
