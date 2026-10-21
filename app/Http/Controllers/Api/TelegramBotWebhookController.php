<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\WeeklyPeerHelpCapExceededException;
use App\Http\Controllers\Controller;
use App\Models\BootcampEnrollment;
use App\Models\SessionAttendance;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\User;
use App\Services\Bootcamp\BuddySystemService;
use App\Services\Bootcamp\DailyLogAndStreakService;
use App\Services\Bootcamp\TaskSubmissionReviewService;
use App\Services\Knowledge\KnowledgeBaseService;
use App\Services\Telegram\SaddadTelegramBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramBotWebhookController extends Controller
{
    public function __construct(
        private readonly SaddadTelegramBotService $botService,
        private readonly KnowledgeBaseService $kbService,
        private readonly TaskSubmissionReviewService $reviewService,
        private readonly DailyLogAndStreakService $streakService,
        private readonly BuddySystemService $buddyService,
    ) {}

    /**
     * Handle multi-purpose automation webhook requests from Telegram Bot / n8n workflow.
     */
    public function handle(Request $request): JsonResponse
    {
        $action = (string) $request->input('action', 'home_payload');

        return match ($action) {
            'home_payload' => $this->handleHomePayload($request),
            'link_onboarding' => $this->handleLinkOnboarding($request),
            'initiate_relink' => $this->handleInitiateRelink($request),
            'complete_relink' => $this->handleCompleteRelink($request),
            'search_kb' => $this->handleSearchKb($request),
            'submit_task' => $this->handleSubmitTask($request),
            'submit_daily_log' => $this->handleSubmitDailyLog($request),
            'record_session_attendance' => $this->handleRecordSessionAttendance($request),
            'award_peer_help' => $this->handleAwardPeerHelp($request),
            'capture_kb' => $this->handleCaptureKb($request),
            default => response()->json(['error' => "Unknown webhook action: {$action}"], 422),
        };
    }

    private function handleHomePayload(Request $request): JsonResponse
    {
        $chatId = (int) $request->input('telegram_chat_id');
        $payload = $this->botService->buildHomePayloadForChatId($chatId);

        return response()->json([
            'status' => 'success',
            'data' => $payload,
        ]);
    }

    private function handleLinkOnboarding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plain_token' => ['required', 'string'],
            'telegram_chat_id' => ['required', 'integer'],
            'telegram_username' => ['nullable', 'string', 'max:100'],
        ]);

        $result = $this->botService->linkStudentOnboarding(
            plainToken: $validated['plain_token'],
            telegramChatId: (int) $validated['telegram_chat_id'],
            telegramUsername: $validated['telegram_username'] ?? null
        );

        return response()->json([
            'status' => 'success',
            'student_id' => $result['student']->id,
            'application_id' => $result['application']->id,
            'enrollment_id' => $result['enrollment']?->id,
        ]);
    }

    private function handleInitiateRelink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer'],
        ]);

        $student = Student::findOrFail((int) $validated['student_id']);
        $result = $this->botService->initiateTelegramRelink($student);

        return response()->json([
            'status' => 'success',
            'token_id' => $result['token']->id,
        ]);
    }

    private function handleCompleteRelink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plain_token' => ['required', 'string'],
            'new_telegram_chat_id' => ['required', 'integer'],
            'new_telegram_username' => ['nullable', 'string', 'max:100'],
        ]);

        $student = $this->botService->completeTelegramRelink(
            plainToken: $validated['plain_token'],
            newTelegramChatId: (int) $validated['new_telegram_chat_id'],
            newTelegramUsername: $validated['new_telegram_username'] ?? null
        );

        return response()->json([
            'status' => 'success',
            'student_id' => $student->id,
            'new_telegram_chat_id' => $student->telegram_chat_id,
        ]);
    }

    private function handleSearchKb(Request $request): JsonResponse
    {
        $query = (string) $request->input('query', '');
        $includeEnrolled = (bool) $request->input('include_enrolled_scope', false);
        $programId = $request->input('program_id') ? (int) $request->input('program_id') : null;

        $results = $this->kbService->searchPublished(
            query: $query,
            includeEnrolledScope: $includeEnrolled,
            programId: $programId
        );

        return response()->json([
            'status' => 'success',
            'results' => $results,
        ]);
    }

    private function handleSubmitTask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_chat_id' => ['required', 'integer'],
            'task_id' => ['required', 'integer'],
            'github_repo_url' => ['required', 'url', 'max:500'],
            'commit_sha' => ['nullable', 'string', 'max:64'],
            'explanation_text' => ['nullable', 'string', 'max:5000'],
            'explanation_voice_file_id' => ['nullable', 'string', 'max:255'],
        ]);

        $chatId = (int) $validated['telegram_chat_id'];
        $student = Student::where('telegram_chat_id', $chatId)->first();
        if (! $student) {
            return response()->json(['error' => 'حساب تيليجرام غير مربوط بطالب مسجل.'], 403);
        }

        /** @var StageTask $task */
        $task = StageTask::findOrFail((int) $validated['task_id']);

        /** @var BootcampEnrollment|null $enrollment */
        $enrollment = BootcampEnrollment::where('program_run_id', $task->program_run_id)
            ->whereHas('application', fn ($q) => $q->where('student_id', $student->id))
            ->first();

        if (! $enrollment) {
            return response()->json(['error' => 'الطالب غير مسجل في الدفعة التابعة لهذه المهمة.'], 403);
        }

        try {
            $submission = $this->reviewService->submitTaskSolution(
                enrollment: $enrollment,
                task: $task,
                githubRepoUrl: $validated['github_repo_url'],
                commitSha: $validated['commit_sha'] ?? null,
                explanationText: $validated['explanation_text'] ?? null,
                explanationVoiceFileId: $validated['explanation_voice_file_id'] ?? null,
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'submission_id' => $submission->id,
            'version_number' => $submission->version_number,
            'submission_status' => $submission->status,
        ]);
    }

    private function handleSubmitDailyLog(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_chat_id' => ['required', 'integer'],
            'hours_studied' => ['required', 'numeric', 'min:0.1', 'max:24'],
            'summary' => ['required', 'string', 'max:2000'],
            'has_blocker' => ['nullable', 'boolean'],
            'blocker_details' => ['nullable', 'string', 'max:2000'],
            'program_run_id' => ['nullable', 'integer'],
        ]);

        $chatId = (int) $validated['telegram_chat_id'];
        $student = Student::where('telegram_chat_id', $chatId)->first();
        if (! $student) {
            return response()->json(['error' => 'حساب تيليجرام غير مربوط بطالب مسجل.'], 403);
        }

        $query = BootcampEnrollment::whereHas('application', fn ($q) => $q->where('student_id', $student->id))
            ->whereIn('academic_status', ['active', 'at_risk']);

        if (! empty($validated['program_run_id'])) {
            $query->where('program_run_id', (int) $validated['program_run_id']);
        }

        /** @var BootcampEnrollment|null $enrollment */
        $enrollment = $query->latest('id')->first();
        if (! $enrollment) {
            return response()->json(['error' => 'لا يوجد قيد تدريبي نشط لهذا الطالب.'], 403);
        }

        try {
            $log = $this->streakService->submitDailyLog(
                enrollment: $enrollment,
                hoursStudied: (float) $validated['hours_studied'],
                summary: $validated['summary'],
                hasBlocker: (bool) ($validated['has_blocker'] ?? false),
                blockerDetails: $validated['blocker_details'] ?? null,
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $enrollment->refresh();

        return response()->json([
            'status' => 'success',
            'daily_log_id' => $log->id,
            'log_date' => $log->log_date,
            'current_streak_days' => $enrollment->current_streak_days,
            'longest_streak_days' => $enrollment->longest_streak_days,
        ]);
    }

    private function handleRecordSessionAttendance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_chat_id' => ['required', 'integer'],
            'session_id' => ['required', 'integer'],
            'status' => ['nullable', 'string', 'in:unverified,present_live,excused_completed_summary,absent'],
            'evidence_source' => ['nullable', 'string', 'in:none,bot_checkin,moderator_manual,summary_submission'],
            'enrollment_id' => ['nullable', 'integer'],
        ]);

        $chatId = (int) $validated['telegram_chat_id'];
        /** @var StageSession $session */
        $session = StageSession::findOrFail((int) $validated['session_id']);

        // Check if caller is a student doing bot checkin
        $student = Student::where('telegram_chat_id', $chatId)->first();
        if ($student) {
            $enrollment = BootcampEnrollment::where('program_run_id', $session->program_run_id)
                ->whereHas('application', fn ($q) => $q->where('student_id', $student->id))
                ->first();

            if (! $enrollment) {
                return response()->json(['error' => 'الطالب غير مسجل في دفعة هذه الجلسة.'], 403);
            }

            $att = SessionAttendance::updateOrCreate(
                [
                    'session_id' => $session->id,
                    'enrollment_id' => $enrollment->id,
                ],
                [
                    'program_run_id' => $session->program_run_id,
                    'meeting_link_opened_at' => now(),
                    'status' => 'present_live',
                    'evidence_source' => 'bot_checkin',
                    'verified_at' => now(),
                ]
            );

            return response()->json([
                'status' => 'success',
                'attendance_id' => $att->id,
                'session_attendance_status' => $att->status,
            ]);
        }

        // Otherwise check if caller is staff moderator
        $staffUser = User::where('telegram_chat_id', $chatId)->where('is_active', true)->whereNull('deactivated_at')->first();
        if (! $staffUser || ! in_array($staffUser->role, ['mentor', 'tech_assistant', 'super_admin', 'program_manager'], true)) {
            return response()->json(['error' => 'غير مصرح لك بتسجيل حضور الجلسات.'], 403);
        }

        if (empty($validated['enrollment_id'])) {
            return response()->json(['error' => 'رقم القيد مطلوب لتسجيل حضور المشرف.'], 422);
        }

        $enrollment = BootcampEnrollment::findOrFail((int) $validated['enrollment_id']);
        if ((int) $enrollment->program_run_id !== (int) $session->program_run_id) {
            return response()->json(['error' => 'الطالب لا ينتمي إلى دفعة هذه الجلسة.'], 422);
        }

        $att = SessionAttendance::updateOrCreate(
            [
                'session_id' => $session->id,
                'enrollment_id' => $enrollment->id,
            ],
            [
                'program_run_id' => $session->program_run_id,
                'status' => $validated['status'] ?? 'present_live',
                'evidence_source' => $validated['evidence_source'] ?? 'moderator_manual',
                'verified_by' => $staffUser->id,
                'verified_at' => now(),
            ]
        );

        return response()->json([
            'status' => 'success',
            'attendance_id' => $att->id,
            'session_attendance_status' => $att->status,
        ]);
    }

    private function handleAwardPeerHelp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_chat_id' => ['required', 'integer'],
            'enrollment_id' => ['required', 'integer'],
            'help_context_unique_ref' => ['required', 'string', 'max:100'],
            'note' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $chatId = (int) $validated['telegram_chat_id'];
        $staffUser = User::where('telegram_chat_id', $chatId)->where('is_active', true)->whereNull('deactivated_at')->first();
        if (! $staffUser || ! in_array($staffUser->role, ['mentor', 'tech_assistant', 'super_admin'], true)) {
            return response()->json(['error' => 'غير مصرح لك بمنح نقاط مساعدة الأقران.'], 403);
        }

        /** @var BootcampEnrollment $enrollment */
        $enrollment = BootcampEnrollment::findOrFail((int) $validated['enrollment_id']);

        try {
            $ledger = $this->buddyService->awardVerifiedPeerHelpPoints(
                helperEnrollment: $enrollment,
                verifiedByUserId: $staffUser->id,
                helpContextUniqueRef: $validated['help_context_unique_ref'],
                note: $validated['note'],
            );
        } catch (\DomainException|WeeklyPeerHelpCapExceededException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'ledger_id' => $ledger->id,
            'points_delta' => $ledger->points_delta,
        ]);
    }

    private function handleCaptureKb(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_chat_id' => ['required', 'integer'],
            'question_or_title' => ['required', 'string', 'max:255'],
            'answer_markdown' => ['required', 'string', 'max:10000'],
            'program_id' => ['nullable', 'integer'],
            'program_run_id' => ['nullable', 'integer'],
            'source_reference_url' => ['nullable', 'url', 'max:500'],
        ]);

        $chatId = (int) $validated['telegram_chat_id'];
        $staffUser = User::where('telegram_chat_id', $chatId)->where('is_active', true)->whereNull('deactivated_at')->first();
        if (! $staffUser || ! in_array($staffUser->role, ['mentor', 'documentation', 'tech_assistant', 'super_admin'], true)) {
            return response()->json(['error' => 'غير مصرح لك بتوثيق وتغذية قاعدة المعرفة.'], 403);
        }

        $item = $this->kbService->captureDraftFromTelegram(
            documentedByUserId: $staffUser->id,
            questionOrTitle: $validated['question_or_title'],
            answerMarkdown: $validated['answer_markdown'],
            programId: ! empty($validated['program_id']) ? (int) $validated['program_id'] : null,
            programRunId: ! empty($validated['program_run_id']) ? (int) $validated['program_run_id'] : null,
            sourceUrl: $validated['source_reference_url'] ?? null,
        );

        return response()->json([
            'status' => 'success',
            'item_id' => $item->id,
            'title' => $item->question_or_title,
            'status_name' => $item->status,
        ]);
    }
}
