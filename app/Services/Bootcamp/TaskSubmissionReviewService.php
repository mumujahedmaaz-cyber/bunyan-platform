<?php

declare(strict_types=1);

namespace App\Services\Bootcamp;

use App\Models\BootcampEnrollment;
use App\Models\PointsLedger;
use App\Models\StageTask;
use App\Models\TaskSubmission;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TaskSubmissionReviewService
{
    public function __construct(
        private readonly PointsLedgerService $pointsService,
        private readonly TransactionalOutboxService $outboxService,
        private readonly AuditLoggerService $auditLogger
    ) {}

    /**
     * Submit a student's solution to a task with automatic versioning and in-place updates for pending reviews.
     */
    public function submitTaskSolution(
        BootcampEnrollment $enrollment,
        StageTask $task,
        string $githubRepoUrl,
        ?string $commitSha = null,
        ?string $explanationText = null,
        ?string $explanationVoiceFileId = null
    ): TaskSubmission {
        if ((int) $enrollment->program_run_id !== (int) $task->program_run_id) {
            throw new InvalidArgumentException('Task does not belong to the enrollment program run.');
        }

        if (! in_array($enrollment->academic_status, ['active', 'at_risk'], true)) {
            throw new InvalidArgumentException('Enrollment must be active or at-risk to submit tasks.');
        }

        $cleanText = trim((string) $explanationText);
        $cleanVoice = trim((string) $explanationVoiceFileId);
        if ($cleanText === '' && $cleanVoice === '') {
            throw new InvalidArgumentException('An explanation text or voice recording is required.');
        }

        return DB::transaction(function () use (
            $enrollment,
            $task,
            $githubRepoUrl,
            $commitSha,
            $cleanText,
            $cleanVoice
        ): TaskSubmission {
            $lockedEnrollment = BootcampEnrollment::where('id', $enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $pending = TaskSubmission::where('task_id', $task->id)
                ->where('enrollment_id', $lockedEnrollment->id)
                ->where('status', 'pending_review')
                ->lockForUpdate()
                ->first();

            if ($pending !== null) {
                $pending->update([
                    'github_repo_url' => $githubRepoUrl,
                    'commit_sha' => $commitSha,
                    'explanation_text' => $cleanText !== '' ? $cleanText : null,
                    'explanation_voice_telegram_file_id' => $cleanVoice !== '' ? $cleanVoice : null,
                    'submitted_at' => now(),
                ]);
                $submission = $pending;
            } else {
                $maxVer = (int) TaskSubmission::where('task_id', $task->id)
                    ->where('enrollment_id', $lockedEnrollment->id)
                    ->max('version_number');
                $nextVersion = $maxVer + 1;

                $submission = TaskSubmission::create([
                    'program_run_id' => $lockedEnrollment->program_run_id,
                    'task_id' => $task->id,
                    'enrollment_id' => $lockedEnrollment->id,
                    'version_number' => $nextVersion,
                    'github_repo_url' => $githubRepoUrl,
                    'commit_sha' => $commitSha,
                    'explanation_text' => $cleanText !== '' ? $cleanText : null,
                    'explanation_voice_telegram_file_id' => $cleanVoice !== '' ? $cleanVoice : null,
                    'status' => 'pending_review',
                    'submitted_at' => now(),
                ]);
            }

            $this->outboxService->enqueueEvent(
                eventType: 'notify_mentor_submission_ready',
                aggregateType: 'task_submission',
                aggregateId: $submission->id,
                payload: [
                    'task_id' => $task->id,
                    'enrollment_id' => $lockedEnrollment->id,
                    'mentor_id' => $lockedEnrollment->assigned_mentor_id,
                    'version_number' => $submission->version_number,
                    'github_repo_url' => $submission->github_repo_url,
                ]
            );

            return $submission;
        });
    }

    /**
     * Review a task submission, grant base and improvement points idempotently, and record audit logs.
     *
     * @return array{submission: TaskSubmission, ledger_entries: list<PointsLedger>}
     */
    public function reviewSubmission(
        TaskSubmission $submission,
        int $reviewerUserId,
        string $decisionStatus,
        ?string $feedbackText = null,
        ?string $feedbackVoiceFileId = null
    ): array {
        if (! in_array($decisionStatus, ['approved', 'approved_distinction', 'changes_requested'], true)) {
            throw new InvalidArgumentException("Invalid decision status: {$decisionStatus}");
        }

        $cleanFeedbackText = trim((string) $feedbackText);
        $cleanFeedbackVoice = trim((string) $feedbackVoiceFileId);
        if ($decisionStatus === 'changes_requested' && $cleanFeedbackText === '' && $cleanFeedbackVoice === '') {
            throw new InvalidArgumentException('Feedback text or voice recording is required when requesting changes.');
        }

        return DB::transaction(function () use (
            $submission,
            $reviewerUserId,
            $decisionStatus,
            $cleanFeedbackText,
            $cleanFeedbackVoice
        ): array {
            $lockedSubmission = TaskSubmission::where('id', $submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedEnrollment = BootcampEnrollment::where('id', $lockedSubmission->enrollment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $task = StageTask::where('id', $lockedSubmission->task_id)->firstOrFail();

            $oldStatus = $lockedSubmission->status;
            $lockedSubmission->update([
                'status' => $decisionStatus,
                'reviewer_id' => $reviewerUserId,
                'reviewer_feedback_text' => $cleanFeedbackText !== '' ? $cleanFeedbackText : null,
                'reviewer_feedback_voice_telegram_file_id' => $cleanFeedbackVoice !== '' ? $cleanFeedbackVoice : null,
                'reviewed_at' => now(),
            ]);

            $grantedEntries = [];

            if (in_array($decisionStatus, ['approved', 'approved_distinction'], true)) {
                // 1. Base Task / Stage Project Reward (Once per task per enrollment)
                $baseReason = $task->is_mandatory_stage_project ? 'stage_project_approved' : 'task_base_approved';
                $baseKey = "{$baseReason}:enroll_{$lockedEnrollment->id}:task_{$task->id}";

                if ((int) $task->base_points_reward > 0) {
                    $grantedEntries[] = $this->pointsService->grantPoints(
                        enrollment: $lockedEnrollment,
                        pointsDelta: (int) $task->base_points_reward,
                        reasonType: $baseReason,
                        idempotencyGrantKey: $baseKey,
                        note: "Task {$task->id} base reward",
                        actorUserId: $reviewerUserId,
                        taskId: $task->id,
                        submissionId: $lockedSubmission->id,
                        effectiveAt: $lockedSubmission->reviewed_at,
                    );
                }

                // 2. Improvement Reward (Once per task per enrollment, only if a prior version had changes_requested)
                $hadChangesRequested = TaskSubmission::where('task_id', $task->id)
                    ->where('enrollment_id', $lockedEnrollment->id)
                    ->where('version_number', '<', $lockedSubmission->version_number)
                    ->where('status', 'changes_requested')
                    ->exists();

                if ($hadChangesRequested && (int) $task->improvement_points_reward > 0) {
                    $impKey = "task_improvement_approved:enroll_{$lockedEnrollment->id}:task_{$task->id}";
                    $grantedEntries[] = $this->pointsService->grantPoints(
                        enrollment: $lockedEnrollment,
                        pointsDelta: (int) $task->improvement_points_reward,
                        reasonType: 'task_improvement_approved',
                        idempotencyGrantKey: $impKey,
                        note: "Task {$task->id} improvement reward",
                        actorUserId: $reviewerUserId,
                        taskId: $task->id,
                        submissionId: $lockedSubmission->id,
                        effectiveAt: $lockedSubmission->reviewed_at,
                    );
                }
            }

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $reviewerUserId,
                action: 'task_submission.reviewed',
                targetType: 'task_submission',
                targetId: $lockedSubmission->id,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => $decisionStatus,
                    'reviewer_id' => $reviewerUserId,
                    'granted_entries_count' => count($grantedEntries),
                ],
                reason: $cleanFeedbackText !== '' ? $cleanFeedbackText : null,
            );

            $this->outboxService->enqueueEvent(
                eventType: 'notify_student_submission_reviewed',
                aggregateType: 'task_submission',
                aggregateId: $lockedSubmission->id,
                payload: [
                    'task_id' => $task->id,
                    'enrollment_id' => $lockedEnrollment->id,
                    'decision_status' => $decisionStatus,
                    'reviewer_id' => $reviewerUserId,
                ]
            );

            return [
                'submission' => $lockedSubmission,
                'ledger_entries' => $grantedEntries,
            ];
        });
    }
}
