<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ConsumeTelegramOutbox;
use App\Models\AutomationOutbox;
use App\Services\Telegram\SaddadTelegramIntegration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class SaddadWebhookController extends Controller
{
    public function __invoke(Request $request, SaddadTelegramIntegration $integration): JsonResponse
    {
        $secret = (string) config('services.telegram.webhook_secret');
        abort_unless(config('services.telegram.enabled') && $secret !== '' && config('services.telegram.bot_token'), 503);
        abort_unless(hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);
        abort_if(strlen($request->getContent()) > 32768, 413);
        $update = $integration->normalizeUpdate($request->json()->all());
        if ($update === null) {
            return response()->json(['ok' => true]);
        }
        $eventId = SaddadTelegramIntegration::eventId('update:'.$update['update_id']);
        if (AutomationOutbox::where('event_id', $eventId)->exists()) {
            return response()->json(['ok' => true]);
        }
        $key = 'saddad:inbound:'.$update['user_id'];
        $isAiText = $update['kind'] === 'message' && (preg_match('/\A\/ask(?:@[A-Za-z0-9_]+)?(?:\s|\z)/i', $update['text'])
            || (config('saddad.ai_enabled') && ! str_starts_with($update['text'], '/')));
        if ($isAiText) {
            try {
                $cache = Cache::store('database');
                $lock = $cache->lock('saddad:inbound-gate', 5);
                if (! $lock->get()) {
                    return response()->json(['ok' => true]);
                }
                try {
                    $bucket = 'saddad:inbound-ai:'.intdiv(now()->timestamp, 60);
                    if ((int) $cache->get($bucket, 0) >= 30
                        || AutomationOutbox::where('event_type', SaddadTelegramIntegration::UPDATE)->whereIn('status', ['pending', 'processing'])->count() >= 30) {
                        return response()->json(['ok' => true]);
                    }
                    if (RateLimiter::tooManyAttempts($key, 30)) {
                        return response()->json(['ok' => true]);
                    }
                    RateLimiter::hit($key, 60);
                    $cache->put($bucket, (int) $cache->get($bucket, 0) + 1, 120);
                    $event = $integration->receive($update);
                } finally {
                    $lock->release();
                }
            } catch (\Throwable) {
                return response()->json(['ok' => true]);
            }
        } else {
            if (RateLimiter::tooManyAttempts($key, 30)) {
                return response()->json(['ok' => true]);
            }
            RateLimiter::hit($key, 60);
        }
        $event ??= $integration->receive($update);
        if ($event->wasRecentlyCreated && config('queue.default') !== 'sync') {
            try {
                ConsumeTelegramOutbox::dispatch()->afterCommit();
            } catch (\Throwable) {
                Log::warning('Saddad queue wakeup unavailable; scheduled outbox recovery remains active.');
            }
        }

        return response()->json(['ok' => true]);
    }
}
