<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Exceptions\TelegramApiException;
use App\Models\AutomationOutbox;
use App\Services\Automation\TransactionalOutboxService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TelegramOutboxConsumer
{
    public function __construct(
        private readonly TransactionalOutboxService $outbox,
        private readonly SaddadTelegramIntegration $integration,
        private readonly TelegramBotApi $api,
    ) {}

    public function consume(int $limit = 20): int
    {
        if (! config('services.telegram.enabled')) {
            return 0;
        }
        $deadline = microtime(true) + 25;
        $worker = 'saddad:'.Str::uuid();
        $count = 0;
        while ($count < min(100, max(1, $limit)) && microtime(true) < $deadline) {
            $event = $this->outbox->claimBatch($worker, 1, 120, SaddadTelegramIntegration::EVENT_TYPES)->first();
            if ($event === null) {
                break;
            }
            $this->process($event);
            $count++;
        }

        return $count;
    }

    public function process(AutomationOutbox $claimed): void
    {
        if (! config('services.telegram.enabled')) {
            return;
        }
        try {
            $prepared = DB::transaction(function () use ($claimed): ?array {
                $event = $this->ownedEvent($claimed);
                if ($event === null) {
                    return null;
                }
                if ($event->event_type === SaddadTelegramIntegration::UPDATE) {
                    $this->integration->handleUpdate($event);
                    $event->update(['payload_json' => ['handled' => true]]);
                    $this->outbox->completeEvent($event->id, $event->lease_token);

                    return null;
                }
                if ($event->event_type === SaddadTelegramIntegration::INVITE) {
                    $this->integration->prepareInvite($event);
                    $this->outbox->completeEvent($event->id, $event->lease_token);

                    return null;
                }
                $payload = $this->integration->callPayload($event);
                if ($payload === []) {
                    $this->stop($event, 'telegram_authorization_changed');

                    return null;
                }
                if ($payload['attempt_started'] ?? false) {
                    $this->stop($event, 'telegram_outcome_unknown');

                    return null;
                }
                if (! $event->lease_expires_at->gt(now()->addSeconds(15))) {
                    return null;
                }
                $event->update(['payload_json' => array_replace($payload, ['attempt_started' => true])]);

                return $payload;
            });
            if ($prepared === null) {
                return;
            }
            try {
                $result = $this->api->call($prepared['method'], $prepared['parameters']);
                $failure = null;
            } catch (TelegramApiException $exception) {
                $result = null;
                $failure = $exception;
            }
            DB::transaction(function () use ($claimed, $result, $failure): void {
                $event = $this->ownedEvent($claimed);
                if ($event === null) {
                    return;
                }
                if ($failure === null) {
                    $this->integration->recordResult($event, $result);
                    $this->outbox->completeEvent($event->id, $event->lease_token);
                    Log::info('Saddad Telegram operation completed.', ['outbox_id' => $event->id, 'operation' => $event->payload_json['method']]);

                    return;
                }
                if ($failure->ambiguous || ! $failure->retryable || $event->attempts >= $event->max_attempts) {
                    $this->integration->recordFailure($event);
                    $this->stop($event, $failure->getMessage(), $failure->providerCode);

                    return;
                }
                $event->update(['payload_json' => array_replace($event->payload_json, ['attempt_started' => false])]);
                $this->outbox->failEvent($event->id, $event->lease_token, 'telegram_transient_failure');
                if ($failure->retryAfter > 0) {
                    AutomationOutbox::whereKey($event->id)->where('status', 'pending')
                        ->where('available_at', '<', now()->addSeconds($failure->retryAfter))
                        ->update(['available_at' => now()->addSeconds($failure->retryAfter)]);
                }
                Log::warning('Saddad Telegram operation will retry.', ['outbox_id' => $event->id, 'provider_code' => $failure->providerCode]);
            });
        } catch (Throwable) {
            DB::transaction(function () use ($claimed): void {
                $event = $this->ownedEvent($claimed);
                if ($event === null) {
                    return;
                }
                if ($event->event_type === SaddadTelegramIntegration::CALL && ($event->payload_json['attempt_started'] ?? false)) {
                    $this->stop($event, 'telegram_outcome_unknown');
                } else {
                    $this->outbox->failEvent($event->id, $event->lease_token, 'telegram_processing_failed');
                    Log::error('Saddad Telegram processing failed.', ['outbox_id' => $event->id]);
                }
            });
        }
    }

    private function ownedEvent(AutomationOutbox $claimed): ?AutomationOutbox
    {
        return AutomationOutbox::whereKey($claimed->id)->whereIn('event_type', SaddadTelegramIntegration::EVENT_TYPES)
            ->where('status', 'processing')->whereNotNull('lease_token')->where('lease_token', $claimed->lease_token)
            ->where('lease_expires_at', '>', now())->lockForUpdate()->first();
    }

    private function stop(AutomationOutbox $event, string $reason, int $providerCode = 0): void
    {
        $event->update(['status' => 'failed_permanent', 'last_error' => $reason, 'lease_token' => null, 'lease_expires_at' => null]);
        Log::error('Saddad Telegram operation requires attention.', ['outbox_id' => $event->id, 'reason' => $reason, 'provider_code' => $providerCode]);
    }
}
