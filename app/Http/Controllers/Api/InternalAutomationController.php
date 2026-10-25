<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationDelivery;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Telegram\SaddadTelegramIntegration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InternalAutomationController extends Controller
{
    public function __construct(
        private TransactionalOutboxService $outboxService,
    ) {}

    /**
     * Claim a batch of outbox events for asynchronous processing.
     */
    public function claimOutbox(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'worker_id' => 'required|string',
            'limit' => 'sometimes|integer|min:1|max:100',
            'lease_seconds' => 'sometimes|integer|min:10|max:3600',
        ]);

        $workerId = $validated['worker_id'];
        $limit = (int) ($validated['limit'] ?? 20);
        $leaseSeconds = (int) ($validated['lease_seconds'] ?? 300);

        $excludedTypes = [SaddadTelegramIntegration::UPDATE, SaddadTelegramIntegration::CALL];
        if (config('services.telegram.enabled')) {
            $excludedTypes[] = SaddadTelegramIntegration::INVITE;
        }
        if (config('services.resend.verification_consumer_enabled')) {
            $excludedTypes = array_merge($excludedTypes, ['send_verification_email', 'dispatch_decision_batch', 'send_decision_email']);
        }
        $events = $this->outboxService->claimBatch($workerId, $limit, $leaseSeconds, excludedEventTypes: $excludedTypes);

        return response()->json([
            'claimed_count' => $events->count(),
            'events' => $events,
        ]);
    }

    /**
     * Mark an outbox event as completed using its active lease token.
     */
    public function completeOutbox(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'lease_token' => 'required|string',
        ]);

        $this->outboxService->completeEvent($id, $validated['lease_token']);

        return response()->json([
            'status' => 'completed',
            'event_id' => $id,
        ]);
    }

    /**
     * Record failure of an outbox event, scheduling retry or marking failed.
     */
    public function failOutbox(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'lease_token' => 'required|string',
            'error_message' => 'required|string',
        ]);

        $this->outboxService->failEvent($id, $validated['lease_token'], $validated['error_message']);

        return response()->json([
            'status' => 'failed_recorded',
            'event_id' => $id,
        ]);
    }

    /**
     * Update notification delivery status from webhook or provider callback.
     */
    public function updateNotificationStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:accepted_by_provider,delivered,bounced,failed_retryable,failed_permanent,ambiguous_needs_review',
            'provider_name' => 'sometimes|nullable|string|max:50',
            'provider_message_id' => 'sometimes|nullable|string|max:255',
            'last_error' => 'sometimes|nullable|string',
        ]);

        $delivery = DB::transaction(function () use ($id, $validated): NotificationDelivery {
            /** @var NotificationDelivery $lockedDelivery */
            $lockedDelivery = NotificationDelivery::where('id', $id)->lockForUpdate()->firstOrFail();

            $status = $validated['status'];
            if ($lockedDelivery->outboxEvent?->event_type === 'send_decision_email') {
                abort_unless($lockedDelivery->provider_message_id !== null
                    && ($validated['provider_message_id'] ?? null) === $lockedDelivery->provider_message_id
                    && ($validated['provider_name'] ?? null) === 'resend'
                    && in_array($status, ['delivered', 'bounced', 'failed_permanent'], true), 422);
                if ($lockedDelivery->status === $status || in_array($lockedDelivery->status, ['bounced', 'failed_permanent'], true)
                    || ($lockedDelivery->status === 'delivered' && $status !== 'bounced')) {
                    return $lockedDelivery;
                }
                $lockedDelivery->update([
                    'status' => $status,
                    'delivered_at' => $status === 'delivered' ? now() : $lockedDelivery->delivered_at,
                    'last_error' => match ($status) {
                        'bounced' => 'email_provider_bounced',
                        'failed_permanent' => 'email_provider_delivery_failed',
                        default => null,
                    },
                ]);

                return $lockedDelivery->refresh();
            }
            $lockedDelivery->status = $status;
            $lockedDelivery->attempts_count++;
            $lockedDelivery->last_attempt_at = now();

            if (array_key_exists('provider_name', $validated)) {
                $lockedDelivery->provider_name = $validated['provider_name'];
            }
            if (array_key_exists('provider_message_id', $validated)) {
                $lockedDelivery->provider_message_id = $validated['provider_message_id'];
            }
            if (array_key_exists('last_error', $validated)) {
                $lockedDelivery->last_error = $validated['last_error'];
            }

            if ($status === 'accepted_by_provider' && $lockedDelivery->provider_accepted_at === null) {
                $lockedDelivery->provider_accepted_at = now();
            } elseif ($status === 'delivered' && $lockedDelivery->delivered_at === null) {
                $lockedDelivery->delivered_at = now();
            }

            $lockedDelivery->save();

            return $lockedDelivery->refresh();
        });

        return response()->json([
            'status' => 'updated',
            'delivery' => $delivery,
        ]);
    }
}
