<?php

declare(strict_types=1);

namespace App\Services\Bootcamp;

use App\Exceptions\BuddyAlreadyActiveException;
use App\Exceptions\WeeklyPeerHelpCapExceededException;
use App\Models\ActiveBuddyMembership;
use App\Models\BootcampEnrollment;
use App\Models\BuddyPair;
use App\Models\PointsLedger;
use App\Services\Security\AuditLoggerService;
use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BuddySystemService
{
    public function __construct(
        private readonly PointsLedgerService $pointsService,
        private readonly AuditLoggerService $auditLogger
    ) {}

    /**
     * Create an atomic buddy pair between two students in the same program run.
     */
    public function createBuddyPair(
        BootcampEnrollment $enrollmentA,
        BootcampEnrollment $enrollmentB,
        ?int $actorUserId = null
    ): BuddyPair {
        if ((int) $enrollmentA->id === (int) $enrollmentB->id) {
            throw new InvalidArgumentException('Cannot form a buddy pair with the same enrollment.');
        }

        if ((int) $enrollmentA->program_run_id !== (int) $enrollmentB->program_run_id) {
            throw new InvalidArgumentException('Both students must belong to the same program run.');
        }

        $lowId = min($enrollmentA->id, $enrollmentB->id);
        $highId = max($enrollmentA->id, $enrollmentB->id);

        return DB::transaction(function () use (
            $enrollmentA,
            $lowId,
            $highId,
            $actorUserId
        ): BuddyPair {
            BootcampEnrollment::whereIn('id', [$lowId, $highId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $activeCount = ActiveBuddyMembership::whereIn('enrollment_id', [$lowId, $highId])->count();
            if ($activeCount > 0) {
                throw new BuddyAlreadyActiveException('One or both students are already members of an active buddy pair.');
            }

            $pair = BuddyPair::create([
                'program_run_id' => $enrollmentA->program_run_id,
                'enrollment_low_id' => $lowId,
                'enrollment_high_id' => $highId,
                'status' => 'active',
                'started_at' => now(),
            ]);

            ActiveBuddyMembership::create([
                'enrollment_id' => $lowId,
                'program_run_id' => $enrollmentA->program_run_id,
                'buddy_pair_id' => $pair->id,
                'member_slot' => 'low',
            ]);

            ActiveBuddyMembership::create([
                'enrollment_id' => $highId,
                'program_run_id' => $enrollmentA->program_run_id,
                'buddy_pair_id' => $pair->id,
                'member_slot' => 'high',
            ]);

            $this->auditLogger->log(
                actorType: $actorUserId !== null ? 'user' : 'system',
                actorId: $actorUserId,
                action: 'buddy_pair.created',
                targetType: 'buddy_pair',
                targetId: $pair->id,
                oldValues: null,
                newValues: ['enrollment_low_id' => $lowId, 'enrollment_high_id' => $highId],
                reason: 'Buddy pair initiated',
            );

            return $pair;
        });
    }

    /**
     * End a buddy pair and dissolve active memberships.
     */
    public function endBuddyPair(BuddyPair $pair, string $reason, ?int $actorUserId = null): BuddyPair
    {
        return DB::transaction(function () use ($pair, $reason, $actorUserId): BuddyPair {
            $lockedPair = BuddyPair::where('id', $pair->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPair->update([
                'status' => 'ended',
                'ended_at' => now(),
                'ended_reason' => $reason,
            ]);

            ActiveBuddyMembership::where('buddy_pair_id', $lockedPair->id)->delete();

            $this->auditLogger->log(
                actorType: $actorUserId !== null ? 'user' : 'system',
                actorId: $actorUserId,
                action: 'buddy_pair.ended',
                targetType: 'buddy_pair',
                targetId: $lockedPair->id,
                oldValues: ['status' => 'active'],
                newValues: ['status' => 'ended', 'ended_reason' => $reason],
                reason: $reason,
            );

            return $lockedPair->fresh();
        });
    }

    /**
     * Award verified peer assistance points with a strict weekly cap of 15 points (3 grants).
     */
    public function awardVerifiedPeerHelpPoints(
        BootcampEnrollment $helperEnrollment,
        int $verifiedByUserId,
        string $helpContextUniqueRef,
        string $note
    ): PointsLedger {
        $helperEnrollment->loadMissing('programRun');
        $run = $helperEnrollment->programRun;

        $tz = new DateTimeZone($run->timezone_name ?: 'Asia/Damascus');
        $refInTz = now()->setTimezone($tz);
        $dayOfWeek = (int) $refInTz->dayOfWeek;
        $startOfLocalWeek = ($dayOfWeek === Carbon::SATURDAY)
            ? $refInTz->copy()->startOfDay()
            : $refInTz->copy()->subDays($dayOfWeek + 1)->startOfDay();
        $endOfLocalWeek = $startOfLocalWeek->copy()->addDays(6)->endOfDay();
        $weekStartUtc = $startOfLocalWeek->copy()->setTimezone('UTC');
        $weekEndUtc = $endOfLocalWeek->copy()->setTimezone('UTC');

        $idempotencyKey = "peer_help:enroll_{$helperEnrollment->id}:{$helpContextUniqueRef}";

        return DB::transaction(function () use (
            $helperEnrollment,
            $verifiedByUserId,
            $idempotencyKey,
            $note,
            $weekStartUtc,
            $weekEndUtc
        ): PointsLedger {
            $lockedEnrollment = BootcampEnrollment::where('id', $helperEnrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 1. Replay idempotency: if this exact key was already granted, return it even if cap reached
            $existing = PointsLedger::where('idempotency_grant_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            // 2. Count grants within the local week under the locked enrollment
            $weeklyGrants = PointsLedger::where('enrollment_id', $lockedEnrollment->id)
                ->where('reason_type', 'peer_help_verified')
                ->whereBetween('effective_at', [$weekStartUtc, $weekEndUtc])
                ->lockForUpdate()
                ->count();

            if ($weeklyGrants >= 3) {
                throw new WeeklyPeerHelpCapExceededException('Weekly peer help points cap of 15 points (3 grants) has been reached.');
            }

            return $this->pointsService->grantPoints(
                enrollment: $lockedEnrollment,
                pointsDelta: 5,
                reasonType: 'peer_help_verified',
                idempotencyGrantKey: $idempotencyKey,
                note: $note,
                actorUserId: $verifiedByUserId
            );
        });
    }
}
