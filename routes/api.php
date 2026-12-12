<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SaddadWebhookController;
use Illuminate\Support\Facades\Route;

// Direct Telegram Bot Webhook for Saddad (no n8n required)
Route::post('telegram/saddad/webhook', SaddadWebhookController::class)
    ->name('telegram.saddad.webhook');
