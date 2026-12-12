<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Exceptions\OutboxLeaseLostException;
use App\Models\AutomationOutbox;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionalOutboxService
{
    /**
     * Enqueue a new event into the outbox for asynchronous processing.
     *
     * @param  array<string, mixed>  $payload
     */
    public function enqueueEvent(
        string $eventType,
        string $aggregateType,
        int $aggregateId,
        array $payload,
    ): AutomationOutbox {
        return AutomationOutbox::create([
            'event_id' => Str::uuid()->toString(),
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'payload_json' => $payload,
            'status' => 'pending',
            'available_at' => now(),
            'attempts' => 0,
            'max_attempts' => 5,
        ]);
    }

    /**
     * Claim a batch of outbox events for processing with SKIP LOCKED to avoid contention.
     * Enforces retry limits on expired leases to prevent poison events from infinite loops.
     *
     * @return Collection<int, AutomationOutbox>
     */
    public function claimBatch(
        string $workerId,
        int $limit = 20,
        int $leaseSeconds = 300,
        ?array $eventTypes = null,
        array $excludedEventTypes = [],
    ): Collection {
        return DB::transaction(function () use ($workerId, $limit, $leaseSeconds, $eventTypes, $excludedEventTypes): Collection {
            // 1. Permanently fail expired leases that have exhausted max_attempts
            $exhaustedEvents = AutomationOutbox::where('status', 'processing')
                ->whereNotIn('event_type', $excludedEventTypes)
                ->where('lease_expires_at', '<=', now())
                ->whereColumn('attempts', '>=', 'max_attempts')
                ->when(
                    $eventTypes !== null,
                    fn ($query) => $query->whereIn('event_type', $eventTypes)
                )
                ->when(DB::getDriverName() === 'mysql', fn ($q) => $q->lock('FOR UPDATE SKIP LOCKED'))
                ->get();

            foreach ($exhaustedEvents as $exhausted) {
                $exhausted->update([
                    'status' => 'failed_permanent',
                    'last_error' => 'Lease expired and maximum retry attempts exhausted without worker completion',
                    'lease_token' => null,
                    'lease_expires_at' => null,
                ]);
            }

            // 2. Claim pending events or unexhausted expired leases
            /** @var Collection<int, AutomationOutbox> $events */
            $events = AutomationOutbox::where(function ($query): void {
                $query->where(function ($q): void {
                    $q->where('status', 'pending')
                        ->where('available_at', '<=', now());
                })->orWhere(function ($q): void {
                    $q->where('status', 'processing')
                        ->where('lease_expires_at', '<=', now())
                        ->whereColumn('attempts', '<', 'max_attempts');
                });
            })
                ->when(
                    $eventTypes !== null,
                    fn ($query) => $query->whereIn('event_type', $eventTypes)
                )
                ->whereNotIn('event_type', $excludedEventTypes)
                ->orderBy('available_at', 'asc')
                ->limit($limit)
                ->when(DB::getDriverName() === 'mysql', fn ($q) => $q->lock('FOR UPDATE SKIP LOCKED'))
                ->get();

            foreach ($events as $event) {
                $leaseToken = Str::uuid()->toString();

                $event->update([
                    'status' => 'processing',
                    'locked_at' => now(),
                    'locked_by' => $workerId,
                    'lease_token' => $leaseToken,
                    'lease_expires_at' => now()->addSeconds($leaseSeconds),
                    'attempts' => $event->attempts + 1,
                ]);
            }

            return $events;
        });
    }

    /**
     * Operator retry for an exhausted or failed outbox event.
     */
    public function retryEvent(int $outboxId): AutomationOutbox
    {
        return DB::transaction(function () use ($outboxId): AutomationOutbox {
            /** @var AutomationOutbox $event */
            $event = AutomationOutbox::where('id', $outboxId)->lockForUpdate()->firstOrFail();

            if ($event->status !== 'failed_permanent') {
                throw new \DomainException('Only permanently failed events may be manually retried.');
            }

            $event->update([
                'status' => 'pending',
                'available_at' => now(),
                'attempts' => 0,
                'lease_token' => null,
                'lease_expires_at' => null,
                'locked_at' => null,
                'locked_by' => null,
            ]);

            return $event->fresh();
        });
    }

    /**
     * Mark an outbox event as completed, verifying lease ownership atomically.
     *
     * @throws OutboxLeaseLostException
     */
    public function completeEvent(int $outboxId, string $leaseToken): void
    {
        $affected = AutomationOutbox::where('id', $outboxId)
            ->where('status', 'processing')
            ->where('lease_token', $leaseToken)
            ->update([
                'status' => 'completed',
                'processed_at' => now(),
                'lease_token' => null,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            throw new OutboxLeaseLostException;
        }
    }

    /**
     * Mark an outbox event as failed with exponential backoff or permanent failure.
     *
     * @throws OutboxLeaseLostException
     */
    public function failEvent(int $outboxId, string $leaseToken, string $errorMessage): void
    {
        DB::transaction(function () use ($outboxId, $leaseToken, $errorMessage): void {
            /** @var AutomationOutbox|null $event */
            $event = AutomationOutbox::where('id', $outboxId)
                ->where('status', 'processing')
                ->where('lease_token', $leaseToken)
                ->lockForUpdate()
                ->first();

            if ($event === null) {
                throw new OutboxLeaseLostException;
            }

            if ($event->attempts >= $event->max_attempts) {
                $event->update([
                    'status' => 'failed_permanent',
                    'last_error' => $errorMessage,
                    'lease_token' => null,
                    'lease_expires_at' => null,
                ]);
            } else {
                $backoffSeconds = min(3600, (int) pow(2, $event->attempts) * 30);

                $event->update([
                    'status' => 'pending',
                    'available_at' => now()->addSeconds($backoffSeconds),
                    'last_error' => $errorMessage,
                    'lease_token' => null,
                    'lease_expires_at' => null,
                ]);
            }
        });
    }
}
