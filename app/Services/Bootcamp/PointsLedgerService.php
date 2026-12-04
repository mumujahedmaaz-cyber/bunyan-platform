<?php

declare(strict_types=1);

namespace App\Services\Bootcamp;

use App\Exceptions\LedgerEntryAlreadyReversedException;
use App\Models\BootcampEnrollment;
use App\Models\PointsLedger;
use App\Models\ProgramRun;
use App\Services\Security\AuditLoggerService;
use Carbon\Carbon;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PointsLedgerService
{
    public function __construct(
        private readonly AuditLoggerService $auditLogger
    ) {}

    /**
     * Grant points to an enrollment with append-only ledger accounting, locking, and idempotency protection.
     */
    public function grantPoints(
        BootcampEnrollment $enrollment,
        int $pointsDelta,
        string $reasonType,
        string $idempotencyGrantKey,
        string $note,
        ?int $actorUserId = null,
        ?int $taskId = null,
        ?int $submissionId = null,
        ?DateTimeInterface $effectiveAt = null
    ): PointsLedger {
        return DB::transaction(function () use (
            $enrollment,
            $pointsDelta,
            $reasonType,
            $idempotencyGrantKey,
            $note,
            $actorUserId,
            $taskId,
            $submissionId,
            $effectiveAt
        ): PointsLedger {
            $lockedEnrollment = BootcampEnrollment::where('id', $enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = PointsLedger::where('idempotency_grant_key', $idempotencyGrantKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ((int) $existing->enrollment_id === (int) $lockedEnrollment->id) {
                    return $existing;
                }

                throw new InvalidArgumentException('Idempotency key collision across enrollments');
            }

            $entry = PointsLedger::create([
                'program_run_id' => $lockedEnrollment->program_run_id,
                'enrollment_id' => $lockedEnrollment->id,
                'points_delta' => $pointsDelta,
                'reason_type' => $reasonType,
                'task_id' => $taskId,
                'submission_id' => $submissionId,
                'note_or_justification' => $note,
                'actor_user_id' => $actorUserId,
                'effective_at' => $effectiveAt ?? now(),
                'idempotency_grant_key' => $idempotencyGrantKey,
            ]);

            $exactSum = (int) PointsLedger::where('enrollment_id', $lockedEnrollment->id)->sum('points_delta');
            $lockedEnrollment->update(['cached_total_points' => $exactSum]);
            $enrollment->cached_total_points = $exactSum;

            $this->auditLogger->log(
                actorType: $actorUserId !== null ? 'user' : 'system',
                actorId: $actorUserId,
                action: 'points.granted',
                targetType: 'bootcamp_enrollment',
                targetId: $lockedEnrollment->id,
                oldValues: null,
                newValues: [
                    'ledger_id' => $entry->id,
                    'points_delta' => $pointsDelta,
                    'reason_type' => $reasonType,
                    'cached_total_points' => $exactSum,
                    'idempotency_grant_key' => $idempotencyGrantKey,
                ],
                reason: $note,
            );

            return $entry;
        });
    }

    /**
     * Reverse a previous ledger entry with append-only accounting and idempotency protection.
     */
    public function reverseLedgerEntry(
        PointsLedger $originalEntry,
        int $actorUserId,
        string $justification,
        ?DateTimeInterface $currentWeekStartUtc = null
    ): PointsLedger {
        return DB::transaction(function () use (
            $originalEntry,
            $actorUserId,
            $justification,
            $currentWeekStartUtc
        ): PointsLedger {
            $lockedEnrollment = BootcampEnrollment::where('id', $originalEntry->enrollment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOriginal = PointsLedger::where('id', $originalEntry->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOriginal->reverses_ledger_id !== null) {
                throw new LedgerEntryAlreadyReversedException('Cannot reverse a reversal entry.');
            }

            $alreadyReversed = PointsLedger::where('reverses_ledger_id', $lockedOriginal->id)->exists();
            if ($alreadyReversed) {
                throw new LedgerEntryAlreadyReversedException('This ledger entry has already been reversed.');
            }

            if ($currentWeekStartUtc !== null && $lockedOriginal->effective_at < $currentWeekStartUtc) {
                $effectiveAt = now();
            } else {
                $effectiveAt = $lockedOriginal->effective_at;
            }

            $reversal = PointsLedger::create([
                'program_run_id' => $lockedOriginal->program_run_id,
                'enrollment_id' => $lockedOriginal->enrollment_id,
                'idempotency_grant_key' => "reversal:ledger_{$lockedOriginal->id}",
                'points_delta' => -1 * $lockedOriginal->points_delta,
                'reason_type' => 'manual_reversal_or_adjustment',
                'reverses_ledger_id' => $lockedOriginal->id,
                'note_or_justification' => $justification,
                'actor_user_id' => $actorUserId,
                'effective_at' => $effectiveAt,
            ]);

            $exactSum = (int) PointsLedger::where('enrollment_id', $lockedEnrollment->id)->sum('points_delta');
            $lockedEnrollment->update(['cached_total_points' => $exactSum]);
            $lockedEnrollment->refresh();

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $actorUserId,
                action: 'points.reversed',
                targetType: 'bootcamp_enrollment',
                targetId: $lockedEnrollment->id,
                oldValues: [
                    'reversed_ledger_id' => $lockedOriginal->id,
                    'points_delta' => $lockedOriginal->points_delta,
                ],
                newValues: [
                    'reversal_ledger_id' => $reversal->id,
                    'cached_total_points' => $exactSum,
                ],
                reason: $justification,
            );

            return $reversal;
        });
    }

    /**
     * Compute timezone-aware weekly leaderboard based on effective points in the cohort week window.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getWeeklyLeaderboard(
        ProgramRun $run,
        ?DateTimeInterface $referenceTimeUtc = null,
        int $limit = 5
    ): Collection {
        $tzName = $run->timezone_name ?: 'Asia/Damascus';
        $tz = new DateTimeZone($tzName);

        $refUtc = $referenceTimeUtc ? Carbon::instance($referenceTimeUtc) : now();
        $refInTz = $refUtc->copy()->setTimezone($tz);

        $dayOfWeek = (int) $refInTz->dayOfWeek; // 0 (Sun) .. 6 (Sat)
        if ($dayOfWeek === Carbon::SATURDAY) {
            $startOfLocalWeek = $refInTz->copy()->startOfDay();
        } else {
            $daysSinceSaturday = $dayOfWeek + 1;
            $startOfLocalWeek = $refInTz->copy()->subDays($daysSinceSaturday)->startOfDay();
        }

        $endOfLocalWeek = $startOfLocalWeek->copy()->addDays(6)->endOfDay();

        $weekStartUtc = $startOfLocalWeek->copy()->setTimezone('UTC');
        $weekEndUtc = $endOfLocalWeek->copy()->setTimezone('UTC');

        $enrollments = BootcampEnrollment::query()
            ->where('bootcamp_enrollments.program_run_id', $run->id)
            ->whereIn('bootcamp_enrollments.academic_status', ['active', 'at_risk'])
            ->with(['application.student:id,full_name'])
            ->select('bootcamp_enrollments.*')
            ->selectSub(function ($query) use ($run, $weekStartUtc, $weekEndUtc): void {
                $query->from('points_ledger')
                    ->whereColumn('points_ledger.enrollment_id', 'bootcamp_enrollments.id')
                    ->where('points_ledger.program_run_id', $run->id)
                    ->whereBetween('points_ledger.effective_at', [$weekStartUtc, $weekEndUtc])
                    ->selectRaw('COALESCE(SUM(points_delta), 0)');
            }, 'weekly_points')
            ->orderByDesc('weekly_points')
            ->orderByDesc('current_streak_days')
            ->orderByDesc('cached_total_points')
            ->orderBy('bootcamp_enrollments.id')
            ->limit($limit)
            ->get();

        return $enrollments->map(function ($enrollment) use ($weekStartUtc, $weekEndUtc): array {
            return [
                'enrollment_id' => $enrollment->id,
                'student_id' => $enrollment->application?->student?->id,
                'student_name' => $enrollment->application?->student?->full_name ?? 'طالب',
                'weekly_points' => (int) $enrollment->weekly_points,
                'current_streak_days' => (int) $enrollment->current_streak_days,
                'cached_total_points' => (int) $enrollment->cached_total_points,
                'academic_status' => $enrollment->academic_status,
                'week_start_utc' => $weekStartUtc->toIso8601String(),
                'week_end_utc' => $weekEndUtc->toIso8601String(),
            ];
        });
    }
}
