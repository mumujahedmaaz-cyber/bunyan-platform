<?php

declare(strict_types=1);

namespace App\Services\Bootcamp;

use App\Models\ActiveBuddyMembership;
use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\BuddyPair;
use App\Models\EnrollmentShieldLog;
use App\Models\EnrollmentStageProgress;
use App\Models\SessionAttendance;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\TaskSubmission;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BootcampStageProgressionService
{
    public function __construct(
        private readonly TransactionalOutboxService $outboxService,
        private readonly AuditLoggerService $auditLogger
    ) {}

    /**
     * Onboard an accepted bootcamp applicant into Stage 1, initialize shields, and record progress.
     */
    public function enrollAcceptedApplicant(
        Application $app,
        ?int $assignedMentorId = null,
        ?int $actorUserId = null
    ): BootcampEnrollment {
        $app->loadMissing('programRun');

        if ($app->status !== 'accepted') {
            throw new InvalidArgumentException('Only accepted applications can be enrolled.');
        }

        if ($app->programRun?->program_type !== 'bootcamp') {
            throw new InvalidArgumentException('Only bootcamp program runs support bootcamp enrollment.');
        }

        $stage1 = BootcampStage::where('program_run_id', $app->program_run_id)
            ->orderBy('stage_number')
            ->firstOrFail();

        return DB::transaction(function () use ($app, $stage1, $assignedMentorId, $actorUserId): BootcampEnrollment {
            $existing = BootcampEnrollment::where('application_id', $app->id)->first();
            if ($existing !== null) {
                return $existing;
            }

            $enrollment = BootcampEnrollment::create([
                'program_run_id' => $app->program_run_id,
                'application_id' => $app->id,
                'current_stage_id' => $stage1->id,
                'academic_status' => 'active',
                'shields_remaining_in_stage' => (int) $stage1->shield_refill_quota,
                'assigned_mentor_id' => $assignedMentorId,
            ]);

            EnrollmentStageProgress::create([
                'program_run_id' => $app->program_run_id,
                'enrollment_id' => $enrollment->id,
                'stage_id' => $stage1->id,
                'status' => 'in_progress',
                'entered_at' => now(),
            ]);

            if ((int) $stage1->shield_refill_quota > 0) {
                EnrollmentShieldLog::create([
                    'program_run_id' => $app->program_run_id,
                    'enrollment_id' => $enrollment->id,
                    'stage_id' => $stage1->id,
                    'action_type' => 'stage_start_refill',
                    'shields_delta' => (int) $stage1->shield_refill_quota,
                    'reason' => 'Initial Stage 1 shield allocation',
                    'approved_by' => $actorUserId,
                ]);
            }

            return $enrollment;
        });
    }

    /**
     * Check stage completion eligibility based on mandatory projects and session attendances.
     *
     * @return array{
     *     eligible: bool,
     *     projects_passed: bool,
     *     sessions_satisfied: bool,
     *     missing_tasks: list<int>,
     *     missing_sessions: list<int>
     * }
     */
    public function checkStageEligibility(BootcampEnrollment $enrollment, BootcampStage $stage): array
    {
        $mandatoryTasks = StageTask::where('stage_id', $stage->id)
            ->where('is_mandatory_stage_project', true)
            ->get();

        $missingTasks = [];
        foreach ($mandatoryTasks as $task) {
            $passed = TaskSubmission::where('task_id', $task->id)
                ->where('enrollment_id', $enrollment->id)
                ->whereIn('status', ['approved', 'approved_distinction'])
                ->exists();

            if (! $passed) {
                $missingTasks[] = (int) $task->id;
            }
        }
        $allProjectsApproved = count($missingTasks) === 0;

        $sessions = StageSession::where('stage_id', $stage->id)->get();
        $missingSessions = [];
        foreach ($sessions as $session) {
            $attended = SessionAttendance::where('session_id', $session->id)
                ->where('enrollment_id', $enrollment->id)
                ->whereIn('status', ['present_live', 'excused_completed_summary'])
                ->exists();

            if (! $attended) {
                $missingSessions[] = (int) $session->id;
            }
        }
        $allSessionsSatisfied = count($missingSessions) === 0;

        return [
            'eligible' => ($allProjectsApproved && $allSessionsSatisfied),
            'projects_passed' => $allProjectsApproved,
            'sessions_satisfied' => $allSessionsSatisfied,
            'missing_tasks' => $missingTasks,
            'missing_sessions' => $missingSessions,
        ];
    }

    /**
     * Batch check stage eligibility across multiple enrollments in constant query count O(1).
     *
     * @param  iterable<BootcampEnrollment>  $enrollments
     * @return array<int, array{eligible: bool, projects_passed: bool, sessions_satisfied: bool, missing_tasks: list<int>, missing_sessions: list<int>}>
     */
    public function batchCheckStageEligibility(iterable $enrollments): array
    {
        $enrollmentList = is_array($enrollments) ? $enrollments : iterator_to_array($enrollments);
        if (empty($enrollmentList)) {
            return [];
        }

        $stageIds = [];
        $enrollmentIds = [];
        foreach ($enrollmentList as $enr) {
            $enrollmentIds[] = (int) $enr->id;
            if ($enr->current_stage_id) {
                $stageIds[(int) $enr->current_stage_id] = true;
            }
        }
        $uniqueStageIds = array_keys($stageIds);

        if (empty($uniqueStageIds) || empty($enrollmentIds)) {
            $result = [];
            foreach ($enrollmentList as $enr) {
                $result[$enr->id] = [
                    'eligible' => false,
                    'projects_passed' => false,
                    'sessions_satisfied' => false,
                    'missing_tasks' => [],
                    'missing_sessions' => [],
                ];
            }

            return $result;
        }

        // 1. Mandatory tasks by stage
        $mandatoryTasks = StageTask::whereIn('stage_id', $uniqueStageIds)
            ->where('is_mandatory_stage_project', true)
            ->get();
        $tasksByStage = [];
        foreach ($mandatoryTasks as $t) {
            $tasksByStage[(int) $t->stage_id][] = (int) $t->id;
        }

        // 2. Sessions by stage
        $sessions = StageSession::whereIn('stage_id', $uniqueStageIds)->get();
        $sessionsByStage = [];
        foreach ($sessions as $s) {
            $sessionsByStage[(int) $s->stage_id][] = (int) $s->id;
        }

        // 3. Approved task submissions for all these enrollments
        $approvedSubmissions = TaskSubmission::whereIn('enrollment_id', $enrollmentIds)
            ->whereIn('status', ['approved', 'approved_distinction'])
            ->select('enrollment_id', 'task_id')
            ->get();
        $approvedLookup = [];
        foreach ($approvedSubmissions as $sub) {
            $approvedLookup[(int) $sub->enrollment_id][(int) $sub->task_id] = true;
        }

        // 4. Attended sessions for all these enrollments
        $attendances = SessionAttendance::whereIn('enrollment_id', $enrollmentIds)
            ->whereIn('status', ['present_live', 'excused_completed_summary'])
            ->select('enrollment_id', 'session_id')
            ->get();
        $attendedLookup = [];
        foreach ($attendances as $att) {
            $attendedLookup[(int) $att->enrollment_id][(int) $att->session_id] = true;
        }

        // 5. Evaluate in-memory in constant time per enrollment
        $results = [];
        foreach ($enrollmentList as $enr) {
            $stageId = (int) $enr->current_stage_id;
            $missingTasks = [];
            $requiredTasks = $tasksByStage[$stageId] ?? [];
            foreach ($requiredTasks as $taskId) {
                if (! isset($approvedLookup[$enr->id][$taskId])) {
                    $missingTasks[] = $taskId;
                }
            }
            $allProjectsApproved = count($missingTasks) === 0;

            $missingSessions = [];
            $requiredSessions = $sessionsByStage[$stageId] ?? [];
            foreach ($requiredSessions as $sessionId) {
                if (! isset($attendedLookup[$enr->id][$sessionId])) {
                    $missingSessions[] = $sessionId;
                }
            }
            $allSessionsSatisfied = count($missingSessions) === 0;

            $results[$enr->id] = [
                'eligible' => ($allProjectsApproved && $allSessionsSatisfied),
                'projects_passed' => $allProjectsApproved,
                'sessions_satisfied' => $allSessionsSatisfied,
                'missing_tasks' => $missingTasks,
                'missing_sessions' => $missingSessions,
            ];
        }

        return $results;
    }

    /**
     * Transition an enrollment through stage filters (promoted, waived, or eliminated with buddy pair dissolution).
     */
    public function transitionEnrollmentStage(
        BootcampEnrollment $enrollment,
        BootcampStage $currentStage,
        string $decision,
        int $decidedByUserId,
        string $reason
    ): BootcampEnrollment {
        if (! in_array($decision, ['passed', 'waived_with_plan', 'failed_eliminated'], true)) {
            throw new InvalidArgumentException("Invalid stage progression decision: {$decision}");
        }

        return DB::transaction(function () use (
            $enrollment,
            $currentStage,
            $decision,
            $decidedByUserId,
            $reason
        ): BootcampEnrollment {
            $lockedEnrollment = BootcampEnrollment::where('id', $enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedEnrollment->program_run_id !== $currentStage->program_run_id) {
                throw new \DomainException('تعارض في بيانات الدفعة: المرحلة الحالية لا تنتمي إلى دفعة الطالب.');
            }

            if ($lockedEnrollment->current_stage_id !== $currentStage->id) {
                throw new \DomainException('المرحلة المحددة لا تطابق المرحلة الحالية النشطة للطالب.');
            }

            if ($decision === 'passed') {
                $eligibility = $this->checkStageEligibility($lockedEnrollment, $currentStage);
                if (! $eligibility['eligible']) {
                    throw new \DomainException(
                        'لا يمكن ترقية الطالب بقرار (اجتياز) لعدم استيفاء متطلبات المرحلة. المهام أو الجلسات الإلزامية غير مكتملة.'
                    );
                }
            }

            if ($decision === 'waived_with_plan' && mb_strlen(trim($reason)) < 5) {
                throw new \DomainException('يتطلب قرار الاستثناء مع خطة كتابة خطة أو سبب واضح لا يقل عن 5 أحرف.');
            }

            $currentProgress = EnrollmentStageProgress::where('enrollment_id', $lockedEnrollment->id)
                ->where('stage_id', $currentStage->id)
                ->where('status', 'in_progress')
                ->lockForUpdate()
                ->firstOrFail();

            $currentProgress->update([
                'status' => $decision,
                'decided_at' => now(),
                'decided_by' => $decidedByUserId,
                'decision_reason' => $reason,
            ]);

            if ($decision === 'failed_eliminated') {
                $lockedEnrollment->update([
                    'academic_status' => 'eliminated',
                    'eliminated_at' => now(),
                ]);

                // Disband active buddy pair and release buddy from active membership
                $membership = ActiveBuddyMembership::where('enrollment_id', $lockedEnrollment->id)->first();
                if ($membership !== null) {
                    $pair = BuddyPair::where('id', $membership->buddy_pair_id)
                        ->lockForUpdate()
                        ->first();

                    if ($pair !== null && $pair->status === 'active') {
                        $pair->update([
                            'status' => 'ended',
                            'ended_at' => now(),
                            'ended_reason' => 'Member eliminated at stage filter',
                        ]);
                        ActiveBuddyMembership::where('buddy_pair_id', $pair->id)->delete();
                    }
                }

                $lockedEnrollment->loadMissing(['application.student', 'programRun']);
                $this->outboxService->enqueueEvent(
                    eventType: 'bootcamp_student_eliminated',
                    aggregateType: 'bootcamp_enrollment',
                    aggregateId: $lockedEnrollment->id,
                    payload: [
                        'enrollment_id' => $lockedEnrollment->id,
                        'program_run_id' => $lockedEnrollment->program_run_id,
                        'telegram_group_id' => $lockedEnrollment->programRun?->telegram_group_id,
                        'telegram_chat_id' => $lockedEnrollment->application?->student?->telegram_chat_id,
                        'reason' => $reason,
                    ]
                );
            } elseif (in_array($decision, ['passed', 'waived_with_plan'], true)) {
                $nextStage = BootcampStage::where('program_run_id', $lockedEnrollment->program_run_id)
                    ->where('stage_number', '>', $currentStage->stage_number)
                    ->orderBy('stage_number')
                    ->first();

                if ($nextStage !== null) {
                    EnrollmentStageProgress::create([
                        'program_run_id' => $lockedEnrollment->program_run_id,
                        'enrollment_id' => $lockedEnrollment->id,
                        'stage_id' => $nextStage->id,
                        'status' => 'in_progress',
                        'entered_at' => now(),
                    ]);

                    $refill = (int) $nextStage->shield_refill_quota;
                    $lockedEnrollment->update([
                        'current_stage_id' => $nextStage->id,
                        'shields_remaining_in_stage' => $refill,
                        'academic_status' => 'active',
                    ]);

                    if ($refill > 0) {
                        EnrollmentShieldLog::create([
                            'program_run_id' => $lockedEnrollment->program_run_id,
                            'enrollment_id' => $lockedEnrollment->id,
                            'stage_id' => $nextStage->id,
                            'action_type' => 'stage_start_refill',
                            'shields_delta' => $refill,
                            'approved_by' => $decidedByUserId,
                            'reason' => "Stage {$nextStage->stage_number} shield refill",
                        ]);
                    }

                    $this->outboxService->enqueueEvent(
                        eventType: 'bootcamp_student_promoted_stage',
                        aggregateType: 'bootcamp_enrollment',
                        aggregateId: $lockedEnrollment->id,
                        payload: [
                            'enrollment_id' => $lockedEnrollment->id,
                            'stage_id' => $nextStage->id,
                            'stage_number' => $nextStage->stage_number,
                        ]
                    );
                } else {
                    // Final stage completed: graduated!
                    $lockedEnrollment->update([
                        'academic_status' => 'completed_graduated',
                        'graduated_at' => now(),
                    ]);
                }
            }

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $decidedByUserId,
                action: 'bootcamp.stage_transitioned',
                targetType: 'bootcamp_enrollment',
                targetId: $lockedEnrollment->id,
                oldValues: [
                    'current_stage_id' => $currentStage->id,
                    'progress_status' => 'in_progress',
                ],
                newValues: [
                    'decision' => $decision,
                    'current_stage_id' => $lockedEnrollment->current_stage_id,
                    'academic_status' => $lockedEnrollment->academic_status,
                ],
                reason: $reason,
            );

            return $lockedEnrollment->fresh();
        });
    }
}
