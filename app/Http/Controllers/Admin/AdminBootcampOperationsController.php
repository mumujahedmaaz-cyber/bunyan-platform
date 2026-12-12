<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\WeeklyPeerHelpCapExceededException;
use App\Http\Controllers\Controller;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\BuddyPair;
use App\Models\DailyLog;
use App\Models\EnrollmentShieldLog;
use App\Models\EnrollmentStageProgress;
use App\Models\KnowledgeBaseItem;
use App\Models\PointsLedger;
use App\Models\ProgramRun;
use App\Models\SessionAttendance;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\TaskSubmission;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Bootcamp\BuddySystemService;
use App\Services\Bootcamp\DailyLogAndStreakService;
use App\Services\Bootcamp\PointsLedgerService;
use App\Services\Bootcamp\TaskSubmissionReviewService;
use App\Services\Credentials\CertificateAndReviewService;
use App\Services\Knowledge\KnowledgeBaseService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AdminBootcampOperationsController extends Controller
{
    public function __construct(
        private readonly PointsLedgerService $pointsService,
        private readonly TaskSubmissionReviewService $reviewService,
        private readonly BootcampStageProgressionService $progressionService,
        private readonly DailyLogAndStreakService $streakService,
        private readonly BuddySystemService $buddyService,
        private readonly CertificateAndReviewService $certificateService,
        private readonly KnowledgeBaseService $kbService,
    ) {}

    /**
     * Display the comprehensive Bootcamp Operations Workspace.
     */
    public function workspace(ProgramRun $run): View
    {
        if ($run->program_type !== 'bootcamp') {
            abort(404, 'Bootcamp workspace is only available for bootcamp cohorts.');
        }

        $run->load(['program', 'stages.tasks', 'stages.sessions']);

        $enrollments = BootcampEnrollment::where('program_run_id', $run->id)
            ->with(['application.student', 'currentStage'])
            ->get();

        $enrollmentEligibilities = $this->progressionService->batchCheckStageEligibility($enrollments);

        $leaderboard = $this->pointsService->getWeeklyLeaderboard($run, now(), 10);

        $pendingSubmissions = TaskSubmission::where('program_run_id', $run->id)
            ->where('status', 'pending_review')
            ->with(['enrollment.application.student', 'task'])
            ->latest()
            ->paginate(15, ['*'], 'submissions_page');

        $openBlockers = DailyLog::where('program_run_id', $run->id)
            ->where('has_blocker', true)
            ->whereIn('blocker_status', ['open', 'in_progress'])
            ->with(['enrollment.application.student'])
            ->latest()
            ->paginate(15, ['*'], 'blockers_page');

        $activeBuddyPairs = BuddyPair::where('program_run_id', $run->id)
            ->where('status', 'active')
            ->with(['lowEnrollment.application.student', 'highEnrollment.application.student'])
            ->get();

        $kbDrafts = KnowledgeBaseItem::where('status', 'draft_from_telegram')
            ->where(function ($q) use ($run): void {
                $q->whereNull('program_run_id')
                    ->orWhere('program_run_id', $run->id);
            })
            ->with('owner')
            ->latest()
            ->get();

        return view('admin.bootcamp.workspace', [
            'run' => $run,
            'enrollments' => $enrollments,
            'enrollmentEligibilities' => $enrollmentEligibilities,
            'leaderboard' => $leaderboard,
            'pendingSubmissions' => $pendingSubmissions,
            'openBlockers' => $openBlockers,
            'activeBuddyPairs' => $activeBuddyPairs,
            'kbDrafts' => $kbDrafts,
        ]);
    }

    public function createStage(Request $request, ProgramRun $run): RedirectResponse
    {
        $validated = $request->validate([
            'stage_number' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'shield_refill_quota' => ['required', 'integer', 'min:0', 'max:10'],
            'is_published' => ['boolean'],
        ]);

        BootcampStage::create([
            'program_run_id' => $run->id,
            'stage_number' => $validated['stage_number'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'starts_at' => $validated['starts_at'],
            'ends_at' => $validated['ends_at'],
            'shield_refill_quota' => $validated['shield_refill_quota'],
            'is_published' => (bool) ($validated['is_published'] ?? true),
        ]);

        return back()->with('status', 'تم إنشاء المرحلة بنجاح.');
    }

    public function createTask(Request $request, BootcampStage $stage): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string'],
            'acceptance_criteria' => ['required', 'string'],
            'is_mandatory_stage_project' => ['boolean'],
            'base_points_reward' => ['required', 'integer', 'min:0'],
            'improvement_points_reward' => ['required', 'integer', 'min:0'],
            'deadline_at' => ['required', 'date'],
        ]);

        StageTask::create([
            'program_run_id' => $stage->program_run_id,
            'stage_id' => $stage->id,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'acceptance_criteria' => $validated['acceptance_criteria'],
            'is_mandatory_stage_project' => (bool) ($validated['is_mandatory_stage_project'] ?? false),
            'base_points_reward' => $validated['base_points_reward'],
            'improvement_points_reward' => $validated['improvement_points_reward'],
            'deadline_at' => $validated['deadline_at'],
        ]);

        return back()->with('status', 'تمت إضافة المهمة بنجاح.');
    }

    public function createSession(Request $request, BootcampStage $stage): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'scheduled_at' => ['required', 'date'],
            'meeting_url' => ['nullable', 'url:http,https', 'max:500'],
            'recording_or_summary_url' => ['nullable', 'url:http,https', 'max:500'],
        ]);

        StageSession::create([
            'program_run_id' => $stage->program_run_id,
            'stage_id' => $stage->id,
            'title' => $validated['title'],
            'scheduled_at' => $validated['scheduled_at'],
            'meeting_url' => $validated['meeting_url'] ?? null,
            'recording_or_summary_url' => $validated['recording_or_summary_url'] ?? null,
        ]);

        return back()->with('status', 'تمت جدولة الجلسة بنجاح.');
    }

    public function destroyStage(BootcampStage $stage, AuditLoggerService $auditLogger): RedirectResponse
    {
        if ($stage->enrollments()->exists()) {
            return back()->withErrors([
                'delete_error' => 'لا يمكن حذف هذه المرحلة لوجود طلاب مسجلين عليها حالياً. يرجى نقل الطلاب إلى مرحلة أخرى أولاً.',
            ]);
        }

        $title = $stage->title;

        DB::transaction(function () use ($stage, $auditLogger, $title): void {
            $taskIds = $stage->tasks()->pluck('id');
            $sessionIds = $stage->sessions()->pluck('id');

            if ($taskIds->isNotEmpty()) {
                PointsLedger::whereIn('task_id', $taskIds)->update(['task_id' => null, 'submission_id' => null]);
                TaskSubmission::whereIn('task_id', $taskIds)->delete();
            }

            if ($sessionIds->isNotEmpty()) {
                SessionAttendance::whereIn('session_id', $sessionIds)->delete();
            }

            EnrollmentShieldLog::where('stage_id', $stage->id)->delete();
            EnrollmentStageProgress::where('stage_id', $stage->id)->delete();
            StageTask::where('stage_id', $stage->id)->delete();
            StageSession::where('stage_id', $stage->id)->delete();

            $auditLogger->log(
                actorType: 'user',
                actorId: (int) auth()->id(),
                action: 'bootcamp_stage.deleted',
                targetType: 'bootcamp_stage',
                targetId: $stage->id,
                oldValues: ['title' => $title, 'stage_number' => $stage->stage_number],
                reason: 'Deleted bootcamp stage without enrolled students',
            );

            $stage->delete();
        });

        return back()->with('status', "تم حذف المرحلة «{$title}» بنجاح.");
    }

    public function destroyTask(StageTask $task, AuditLoggerService $auditLogger): RedirectResponse
    {
        $title = $task->title;

        DB::transaction(function () use ($task, $auditLogger, $title): void {
            PointsLedger::where('task_id', $task->id)->update(['task_id' => null, 'submission_id' => null]);
            TaskSubmission::where('task_id', $task->id)->delete();

            $auditLogger->log(
                actorType: 'user',
                actorId: (int) auth()->id(),
                action: 'stage_task.deleted',
                targetType: 'stage_task',
                targetId: $task->id,
                oldValues: ['title' => $title, 'stage_id' => $task->stage_id],
                reason: 'Deleted stage task',
            );

            $task->delete();
        });

        return back()->with('status', "تم حذف المهمة «{$title}» بنجاح.");
    }

    public function destroySession(StageSession $session, AuditLoggerService $auditLogger): RedirectResponse
    {
        $title = $session->title;

        DB::transaction(function () use ($session, $auditLogger, $title): void {
            SessionAttendance::where('session_id', $session->id)->delete();

            $auditLogger->log(
                actorType: 'user',
                actorId: (int) auth()->id(),
                action: 'stage_session.deleted',
                targetType: 'stage_session',
                targetId: $session->id,
                oldValues: ['title' => $title, 'stage_id' => $session->stage_id],
                reason: 'Deleted stage session',
            );

            $session->delete();
        });

        return back()->with('status', "تم حذف الجلسة «{$title}» بنجاح.");
    }

    public function transitionStage(Request $request, BootcampEnrollment $enrollment): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:passed,waived_with_plan,failed_eliminated'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        if ($validated['decision'] === 'waived_with_plan') {
            Gate::authorize('grant-stage-waiver');
        }

        if (! $enrollment->currentStage) {
            return back()->withErrors(['decision' => 'لا توجد مرحلة حالية نشطة لهذا الطالب للترقية أو الاستبعاد منها.']);
        }

        try {
            $this->progressionService->transitionEnrollmentStage(
                enrollment: $enrollment,
                currentStage: $enrollment->currentStage,
                decision: $validated['decision'],
                decidedByUserId: (int) auth()->id(),
                reason: $validated['reason']
            );
        } catch (\DomainException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return back()->with('status', 'تم تطبيق القرار المرحلي وتحديث حالة الطالب بنجاح.');
    }

    public function reviewSubmission(Request $request, TaskSubmission $submission): RedirectResponse
    {
        $validated = $request->validate([
            'decision_status' => ['required', 'in:approved,approved_distinction,changes_requested'],
            'feedback_text' => ['nullable', 'string'],
            'feedback_voice_telegram_file_id' => ['nullable', 'string'],
        ]);

        $this->reviewService->reviewSubmission(
            submission: $submission,
            reviewerUserId: (int) auth()->id(),
            decisionStatus: $validated['decision_status'],
            feedbackText: $validated['feedback_text'] ?? null,
            feedbackVoiceFileId: $validated['feedback_voice_telegram_file_id'] ?? null
        );

        return back()->with('status', 'تم تسجيل مراجعة المهمة واحتساب النقاط بنجاح.');
    }

    public function reversePoints(Request $request, BootcampEnrollment $enrollment, PointsLedger $ledger): RedirectResponse
    {
        if ($ledger->enrollment_id !== $enrollment->id) {
            abort(404, 'Ledger entry does not belong to the specified enrollment.');
        }

        $validated = $request->validate([
            'justification' => ['required', 'string', 'max:500'],
        ]);

        $this->pointsService->reverseLedgerEntry(
            originalEntry: $ledger,
            actorUserId: (int) auth()->id(),
            justification: $validated['justification']
        );

        return back()->with('status', 'تم عكس قيد النقاط بنجاح.');
    }

    public function grantShieldOrLeave(Request $request, BootcampEnrollment $enrollment): RedirectResponse
    {
        $validated = $request->validate([
            'action_type' => ['required', 'in:shield_consumed,exam_leave_granted,admin_manual_grant'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->streakService->consumeShieldOrGrantLeave(
            enrollment: $enrollment,
            actionType: $validated['action_type'],
            startDate: $validated['start_date'],
            endDate: $validated['end_date'],
            reason: $validated['reason'],
            approvedByUserId: (int) auth()->id()
        );

        return back()->with('status', 'تم تسجيل الإجازة / استخدام الدرع بنجاح.');
    }

    public function backfillLog(Request $request, BootcampEnrollment $enrollment): RedirectResponse
    {
        $validated = $request->validate([
            'log_date' => ['required', 'date'],
            'hours_studied' => ['required', 'numeric', 'min:0.25', 'max:24'],
            'summary' => ['required', 'string'],
        ]);

        $this->streakService->backfillLateDailyLog(
            enrollment: $enrollment,
            logDate: $validated['log_date'],
            hoursStudied: (float) $validated['hours_studied'],
            summary: $validated['summary'],
            approvedByFollowUpId: (int) auth()->id()
        );

        return back()->with('status', 'تم اعتماد توثيق الإنجاز المتأخر وتحديث مسار التتابع بنجاح.');
    }

    public function resolveBlocker(Request $request, DailyLog $dailyLog, AuditLoggerService $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'blocker_status' => ['sometimes', 'in:open,in_progress,resolved'],
        ]);

        $newStatus = $validated['blocker_status'] ?? 'resolved';
        $oldStatus = $dailyLog->blocker_status;

        $dailyLog->update(['blocker_status' => $newStatus]);

        $auditLogger->log(
            actorType: 'user',
            actorId: (int) auth()->id(),
            action: 'daily_log.blocker_updated',
            targetType: 'daily_log',
            targetId: $dailyLog->id,
            oldValues: ['blocker_status' => $oldStatus],
            newValues: ['blocker_status' => $newStatus],
            reason: 'Updated daily log blocker status from bootcamp workspace',
        );

        return back()->with('status', 'تم تحديث حالة العائق اليومي بنجاح.');
    }

    public function createBuddyPair(Request $request, ProgramRun $run): RedirectResponse
    {
        $validated = $request->validate([
            'enrollment_a_id' => ['required', 'integer'],
            'enrollment_b_id' => ['required', 'integer', 'different:enrollment_a_id'],
        ]);

        $enrollmentA = BootcampEnrollment::where('program_run_id', $run->id)->findOrFail($validated['enrollment_a_id']);
        $enrollmentB = BootcampEnrollment::where('program_run_id', $run->id)->findOrFail($validated['enrollment_b_id']);

        $this->buddyService->createBuddyPair(
            enrollmentA: $enrollmentA,
            enrollmentB: $enrollmentB,
            actorUserId: (int) auth()->id()
        );

        return back()->with('status', 'تم إنشاء ثنائية الرفيقين وتفعيل العضوية بنجاح.');
    }

    public function endBuddyPair(Request $request, BuddyPair $pair): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $this->buddyService->endBuddyPair(
            pair: $pair,
            reason: $validated['reason'],
            actorUserId: (int) auth()->id()
        );

        return back()->with('status', 'تم إنهاء ثنائية الرفيقين وإتاحة إعادة التدوير.');
    }

    public function issueBootcampCertificate(Request $request, BootcampEnrollment $enrollment): RedirectResponse
    {
        $validated = $request->validate([
            'final_project_github_url' => ['nullable', 'url:http,https', 'max:500'],
            'is_project_url_public' => ['boolean'],
        ]);

        $cert = $this->certificateService->issueBootcampCertificate(
            enrollment: $enrollment,
            issuedByUserId: (int) auth()->id(),
            finalProjectGithubUrl: $validated['final_project_github_url'] ?? null,
            isProjectUrlPublic: (bool) ($validated['is_project_url_public'] ?? false)
        );

        return back()->with('status', "تم إصدار شهادة إتمام المعسكر بنجاح برقم تحقق: {$cert->verification_code}");
    }

    public function approveKnowledgeBaseItem(Request $request, KnowledgeBaseItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'visibility_scope' => ['required', 'in:public_bot_and_web,enrolled_students_only,internal_staff_only'],
        ]);

        $this->kbService->approveAndPublish(
            item: $item,
            approverUserId: (int) auth()->id(),
            visibilityScope: $validated['visibility_scope']
        );

        return back()->with('status', 'تم اعتماد المقال وتحديث نطاق النشر بنجاح.');
    }

    public function recordSessionAttendance(Request $request, StageSession $session): RedirectResponse
    {
        $validated = $request->validate([
            'enrollment_id' => ['required', 'integer', 'exists:bootcamp_enrollments,id'],
            'status' => ['required', 'string', 'in:unverified,present_live,excused_completed_summary,absent'],
            'evidence_source' => ['required', 'string', 'in:none,bot_checkin,moderator_manual,summary_submission'],
        ]);

        $enrollment = BootcampEnrollment::findOrFail((int) $validated['enrollment_id']);

        if ((int) $enrollment->program_run_id !== (int) $session->program_run_id) {
            abort(422, 'الطالب لا ينتمي إلى دفعة هذه الجلسة.');
        }

        SessionAttendance::updateOrCreate(
            [
                'session_id' => $session->id,
                'enrollment_id' => $enrollment->id,
            ],
            [
                'program_run_id' => $session->program_run_id,
                'status' => $validated['status'],
                'evidence_source' => $validated['evidence_source'],
                'verified_by' => (int) auth()->id(),
                'verified_at' => now(),
            ]
        );

        return back()->with('status', 'تم تسجيل وتحديث حضور الجلسة بنجاح.');
    }

    public function awardPeerHelp(Request $request, BootcampEnrollment $enrollment): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:255'],
            'help_context_unique_ref' => ['nullable', 'string', 'max:100'],
        ]);

        $ref = ! empty($validated['help_context_unique_ref'])
            ? (string) $validated['help_context_unique_ref']
            : 'manual_admin_'.auth()->id().'_'.now()->timestamp;

        try {
            $ledger = $this->buddyService->awardVerifiedPeerHelpPoints(
                helperEnrollment: $enrollment,
                verifiedByUserId: (int) auth()->id(),
                helpContextUniqueRef: $ref,
                note: $validated['note'],
            );
        } catch (\DomainException|WeeklyPeerHelpCapExceededException $e) {
            return back()->withErrors(['peer_help' => $e->getMessage()]);
        }

        return back()->with('status', "تم منح نقاط مساعدة الأقران بنجاح (+{$ledger->points_delta} نقطة).");
    }
}
