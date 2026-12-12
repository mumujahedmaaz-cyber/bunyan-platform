<?php

declare(strict_types=1);

namespace App\Services\Bootcamp;

use App\Exceptions\InsufficientShieldsException;
use App\Models\BootcampEnrollment;
use App\Models\DailyLog;
use App\Models\EnrollmentShieldLog;
use App\Models\ProgramRun;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Security\AuditLoggerService;
use Carbon\Carbon;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DailyLogAndStreakService
{
    public function __construct(
        private readonly TransactionalOutboxService $outboxService,
        private readonly AuditLoggerService $auditLogger
    ) {}

    /**
     * Resolve the calendar study date for a given timestamp adjusted by cohort timezone and cutoff hour.
     */
    public function resolveStudyDate(ProgramRun $run, ?DateTimeInterface $utcTimestamp = null): string
    {
        $tz = new DateTimeZone($run->timezone_name ?: 'Asia/Damascus');
        $local = Carbon::instance($utcTimestamp ?? now())->setTimezone($tz);

        $cutoff = (int) $run->study_day_cutoff_hour;
        if ($cutoff > 0) {
            $local->subHours($cutoff);
        }

        return $local->format('Y-m-d');
    }

    /**
     * Submit or update a daily study log, report blockers, and deterministically recalculate streak.
     */
    public function submitDailyLog(
        BootcampEnrollment $enrollment,
        float $hoursStudied,
        string $summary,
        bool $hasBlocker = false,
        ?string $blockerDetails = null,
        ?DateTimeInterface $submittedAtUtc = null
    ): DailyLog {
        if (! in_array($enrollment->academic_status, ['active', 'at_risk'], true)) {
            throw new InvalidArgumentException('Enrollment must be active or at-risk to submit daily logs.');
        }

        $enrollment->loadMissing('programRun');
        $studyDate = $this->resolveStudyDate($enrollment->programRun, $submittedAtUtc);

        return DB::transaction(function () use (
            $enrollment,
            $hoursStudied,
            $summary,
            $hasBlocker,
            $blockerDetails,
            $studyDate
        ): DailyLog {
            $lockedEnrollment = BootcampEnrollment::where('id', $enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $dailyLog = DailyLog::where('enrollment_id', $lockedEnrollment->id)
                ->whereDate('log_date', $studyDate)
                ->lockForUpdate()
                ->first();

            if ($dailyLog !== null) {
                $dailyLog->update([
                    'hours_studied' => $hoursStudied,
                    'accomplishment_summary' => $summary,
                    'has_blocker' => $hasBlocker,
                    'blocker_details' => $hasBlocker ? $blockerDetails : null,
                    'blocker_status' => $hasBlocker ? 'open' : 'none',
                ]);
            } else {
                $dailyLog = DailyLog::create([
                    'program_run_id' => $lockedEnrollment->program_run_id,
                    'enrollment_id' => $lockedEnrollment->id,
                    'log_date' => $studyDate,
                    'hours_studied' => $hoursStudied,
                    'accomplishment_summary' => $summary,
                    'has_blocker' => $hasBlocker,
                    'blocker_details' => $hasBlocker ? $blockerDetails : null,
                    'blocker_status' => $hasBlocker ? 'open' : 'none',
                    'is_late_backfill' => false,
                ]);
            }

            if ($hasBlocker) {
                $this->outboxService->enqueueEvent(
                    eventType: 'student_blocker_reported',
                    aggregateType: 'daily_log',
                    aggregateId: $dailyLog->id,
                    payload: [
                        'enrollment_id' => $lockedEnrollment->id,
                        'study_date' => $studyDate,
                        'blocker_details' => $blockerDetails,
                    ]
                );
            }

            $this->recalculateStreak($lockedEnrollment, $studyDate);

            return $dailyLog;
        });
    }

    /**
     * Consume a shield or grant approved leave and bridge the study streak across covered dates.
     */
    public function consumeShieldOrGrantLeave(
        BootcampEnrollment $enrollment,
        string $actionType,
        string $startDate,
        string $endDate,
        string $reason,
        ?int $approvedByUserId = null
    ): EnrollmentShieldLog {
        if (! in_array($actionType, ['shield_consumed', 'exam_leave_granted', 'admin_manual_grant'], true)) {
            throw new InvalidArgumentException("Invalid shield action type: {$actionType}");
        }

        return DB::transaction(function () use (
            $enrollment,
            $actionType,
            $startDate,
            $endDate,
            $reason,
            $approvedByUserId
        ): EnrollmentShieldLog {
            $lockedEnrollment = BootcampEnrollment::where('id', $enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($actionType === 'shield_consumed') {
                if ((int) $lockedEnrollment->shields_remaining_in_stage < 1) {
                    throw new InsufficientShieldsException('Enrollment has no remaining shields in this stage.');
                }
                $lockedEnrollment->shields_remaining_in_stage -= 1;
                $lockedEnrollment->leave_status = 'shield_active';
                $lockedEnrollment->shield_or_leave_until_date = $endDate;
                $lockedEnrollment->save();
                $delta = -1;
            } elseif ($actionType === 'exam_leave_granted') {
                $lockedEnrollment->leave_status = 'approved_exam_leave';
                $lockedEnrollment->shield_or_leave_until_date = $endDate;
                $lockedEnrollment->save();
                $delta = 0;
            } else {
                // admin_manual_grant: atomically credit the usable balance
                $lockedEnrollment->shields_remaining_in_stage += 1;
                $lockedEnrollment->save();
                $delta = 1;
            }

            $shieldLog = EnrollmentShieldLog::create([
                'program_run_id' => $lockedEnrollment->program_run_id,
                'enrollment_id' => $lockedEnrollment->id,
                'stage_id' => $lockedEnrollment->current_stage_id,
                'action_type' => $actionType,
                'covered_start_date' => $startDate,
                'covered_end_date' => $endDate,
                'shields_delta' => $delta,
                'reason' => $reason,
                'approved_by' => $approvedByUserId,
            ]);

            $this->recalculateStreak($lockedEnrollment);

            $this->auditLogger->log(
                actorType: $approvedByUserId !== null ? 'user' : 'system',
                actorId: $approvedByUserId,
                action: 'shield.consumed_or_leave_granted',
                targetType: 'bootcamp_enrollment',
                targetId: $lockedEnrollment->id,
                oldValues: ['leave_status' => $enrollment->leave_status, 'shields_remaining' => $enrollment->shields_remaining_in_stage],
                newValues: ['action_type' => $actionType, 'shields_delta' => $delta, 'shields_remaining' => $lockedEnrollment->shields_remaining_in_stage],
                reason: $reason,
            );

            return $shieldLog;
        });
    }

    /**
     * Backfill a late daily log approved by a follow-up officer and deterministically recalculate streak.
     */
    public function backfillLateDailyLog(
        BootcampEnrollment $enrollment,
        string $logDate,
        float $hoursStudied,
        string $summary,
        int $approvedByFollowUpId
    ): DailyLog {
        return DB::transaction(function () use (
            $enrollment,
            $logDate,
            $hoursStudied,
            $summary,
            $approvedByFollowUpId
        ): DailyLog {
            $lockedEnrollment = BootcampEnrollment::where('id', $enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $dailyLog = DailyLog::where('enrollment_id', $lockedEnrollment->id)
                ->whereDate('log_date', $logDate)
                ->lockForUpdate()
                ->first();

            if ($dailyLog !== null) {
                $dailyLog->update([
                    'hours_studied' => $hoursStudied,
                    'accomplishment_summary' => $summary,
                    'is_late_backfill' => true,
                    'approved_by_follow_up_id' => $approvedByFollowUpId,
                ]);
            } else {
                $dailyLog = DailyLog::create([
                    'program_run_id' => $lockedEnrollment->program_run_id,
                    'enrollment_id' => $lockedEnrollment->id,
                    'log_date' => $logDate,
                    'hours_studied' => $hoursStudied,
                    'accomplishment_summary' => $summary,
                    'is_late_backfill' => true,
                    'approved_by_follow_up_id' => $approvedByFollowUpId,
                ]);
            }

            $this->recalculateStreak($lockedEnrollment);

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $approvedByFollowUpId,
                action: 'daily_log.late_backfill_approved',
                targetType: 'daily_log',
                targetId: $dailyLog->id,
                oldValues: null,
                newValues: ['log_date' => $logDate, 'hours_studied' => $hoursStudied],
                reason: 'Approved late daily log backfill',
            );

            return $dailyLog;
        });
    }

    /**
     * Deterministically recalculate current and longest streaks from logged dates, shield bridges, and cutoff date.
     */
    public function recalculateStreak(BootcampEnrollment $enrollment, ?string $referenceDate = null): BootcampEnrollment
    {
        $enrollment->loadMissing('programRun');
        $run = $enrollment->programRun;

        // 1. Resolve current reference study date (cohort timezone & cutoff)
        $currentStudyDate = $referenceDate
            ?? ($run ? $this->resolveStudyDate($run) : now()->format('Y-m-d'));

        $rawLogs = DailyLog::where('enrollment_id', $enrollment->id)
            ->whereDate('log_date', '<=', $currentStudyDate)
            ->orderBy('log_date')
            ->pluck('log_date')
            ->map(fn ($d): string => Carbon::parse($d)->format('Y-m-d'))
            ->toArray();

        $loggedDates = array_values(array_unique($rawLogs));
        sort($loggedDates);

        // 2. Only actual consumed shields and approved leaves bridge study days (not manual grants)
        $shieldRows = EnrollmentShieldLog::where('enrollment_id', $enrollment->id)
            ->whereIn('action_type', ['shield_consumed', 'exam_leave_granted'])
            ->whereNotNull('covered_start_date')
            ->whereNotNull('covered_end_date')
            ->get();

        $shieldDates = [];
        foreach ($shieldRows as $sRow) {
            $sStart = Carbon::parse($sRow->covered_start_date);
            $sEnd = Carbon::parse($sRow->covered_end_date);
            // Cap bridge dates to currentStudyDate so future leave does not inflate current state
            if ($sStart->gt(Carbon::parse($currentStudyDate))) {
                continue;
            }
            $cappedEnd = $sEnd->gt(Carbon::parse($currentStudyDate)) ? Carbon::parse($currentStudyDate) : $sEnd;
            for ($c = $sStart->copy(); $c->lte($cappedEnd); $c->addDay()) {
                $shieldDates[$c->format('Y-m-d')] = true;
            }
        }

        if (empty($loggedDates)) {
            $enrollment->update([
                'current_streak_days' => 0,
                'longest_streak_days' => (int) $enrollment->longest_streak_days,
                'last_counted_study_date' => null,
            ]);

            return $enrollment;
        }

        $minDate = Carbon::parse(min($loggedDates));
        $refDateObj = Carbon::parse($currentStudyDate);

        $runningStreak = 0;
        $maxHistoricalStreak = (int) $enrollment->longest_streak_days;
        $loggedSet = array_flip($loggedDates);
        // Do not penalize an unfinished study day.
        if (
            ! isset($loggedSet[$currentStudyDate])
            && ! isset($shieldDates[$currentStudyDate])
        ) {
            $refDateObj->subDay();
        }

        for ($cursor = $minDate->copy(); $cursor->lte($refDateObj); $cursor->addDay()) {
            $curStr = $cursor->format('Y-m-d');
            if (isset($loggedSet[$curStr])) {
                $runningStreak++;
                $maxHistoricalStreak = max($maxHistoricalStreak, $runningStreak);
            } elseif (isset($shieldDates[$curStr])) {
                // Freezes/bridges the running streak (does not increment and does not reset to 0)
            } else {
                $runningStreak = 0;
            }
        }

        $lastCounted = end($loggedDates) ?: null;

        $enrollment->update([
            'current_streak_days' => $runningStreak,
            'longest_streak_days' => $maxHistoricalStreak,
            'last_counted_study_date' => $lastCounted,
        ]);

        return $enrollment;
    }
}
