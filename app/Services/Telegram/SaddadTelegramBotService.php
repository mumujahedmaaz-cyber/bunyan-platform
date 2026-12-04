<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Exceptions\InvalidAccessTokenException;
use App\Models\AccessToken;
use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\NotificationDelivery;
use App\Models\ProgramRun;
use App\Models\Student;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Services\Admissions\StudentAccountActivationService;
use App\Services\Automation\ResendEmailProvider;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Security\AccessTokenService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Support\Facades\DB;

class SaddadTelegramBotService
{
    public function __construct(
        private readonly AccessTokenService $tokenService,
        private readonly BootcampStageProgressionService $progressionService,
        private readonly TransactionalOutboxService $outboxService,
        private readonly AuditLoggerService $auditLogger,
        private ?ResendEmailProvider $emailProvider = null,
    ) {}

    /**
     * Link student Telegram account via onboarding single-use token, enroll into Stage 1, and request invite link.
     *
     * @return array{student: Student, application: Application, enrollment: ?BootcampEnrollment}
     */
    public function linkStudentOnboarding(
        #[\SensitiveParameter] string $plainToken,
        int $telegramChatId,
        ?string $telegramUsername = null
    ): array {
        $result = DB::transaction(function () use ($plainToken, $telegramChatId, $telegramUsername): array {
            if ($telegramChatId <= 0) {
                throw new InvalidAccessTokenException('identity_invalid');
            }
            $token = $this->tokenService->consumeToken($plainToken, 'telegram_link_onboarding');

            $app = Application::where('id', $token->application_id)
                ->lockForUpdate()
                ->first();
            if ($app === null) {
                throw new InvalidAccessTokenException('not_found');
            }

            $student = Student::where('id', $app->student_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->isOnboardingEligible($app) || $student->is_bot_blocked
                || ($token->student_id !== null && $token->student_id !== $student->id)) {
                throw new InvalidAccessTokenException('not_eligible');
            }
            if (($student->telegram_chat_id !== null && $student->telegram_chat_id !== $telegramChatId)
                || Student::where('telegram_chat_id', $telegramChatId)->where('id', '!=', $student->id)->exists()) {
                throw new InvalidAccessTokenException('identity_already_linked');
            }

            $student->update([
                'telegram_chat_id' => $telegramChatId,
                'telegram_username_cached' => $telegramUsername,
                'telegram_linked_at' => now(),
            ]);

            $app->loadMissing('programRun');
            $enrollment = BootcampEnrollment::where('application_id', $app->id)->first();
            if ($enrollment === null && $app->programRun?->program_type === 'bootcamp' && $app->programRun?->stages()->exists()) {
                $enrollment = $this->progressionService->enrollAcceptedApplicant($app);
            }

            $this->outboxService->enqueueEvent(
                eventType: 'generate_single_use_group_invite',
                aggregateType: 'application',
                aggregateId: $app->id,
                payload: [
                    'telegram_group_id' => $app->programRun?->telegram_group_id,
                    'telegram_chat_id' => $telegramChatId,
                    'student_id' => $student->id,
                ]
            );

            $this->auditLogger->log(
                actorType: 'student_self',
                actorId: $student->id,
                action: 'telegram.student_onboarded',
                targetType: 'student',
                targetId: $student->id,
                oldValues: null,
                newValues: [
                    'telegram_chat_id' => $telegramChatId,
                    'telegram_username' => $telegramUsername,
                ],
                reason: 'Initial student Telegram onboarding completed',
            );

            return [
                'student' => $student->fresh(),
                'application' => $app->fresh(),
                'enrollment' => $enrollment?->fresh(),
                'cohort_title' => $app->programRun?->cohort_title,
            ];
        });

        // Provision the student's web portal account and email a password-setup link via Laravel Mail
        try {
            app(StudentAccountActivationService::class)
                ->provisionAndSendActivationLink($result['student'], $result['cohort_title']);
        } catch (\Throwable $e) {
            report($e);
        }

        return [
            'student' => $result['student']->fresh(),
            'application' => $result['application'],
            'enrollment' => $result['enrollment'],
        ];
    }

    public function isOnboardingEligible(Application $application): bool
    {
        $application->loadMissing(['programRun', 'enrollment']);

        return $application->status === 'accepted'
            && $application->programRun !== null
            && ! in_array($application->programRun->status, ['cancelled', 'completed', 'draft'], true)
            && ($application->programRun->program_type !== 'bootcamp' || $application->interview_confirmed)
            && ($application->enrollment === null || $application->enrollment->academic_status === 'active');
    }

    public function authorizedGroupApplication(int $telegramUserId, int $groupId): ?Application
    {
        $applications = Application::with(['programRun', 'enrollment'])
            ->whereHas('student', fn ($query) => $query->where('telegram_chat_id', $telegramUserId)->where('is_bot_blocked', false))
            ->whereHas('programRun', fn ($query) => $query->where('telegram_group_id', $groupId))
            ->where('status', 'accepted')->orderByDesc('id')->get();

        return $applications->first(fn (Application $application): bool => $this->isOnboardingEligible($application));
    }

    /**
     * Initiate secure Telegram account relink by revoking active tokens and emailing a fresh 30-min token.
     *
     * @return array{plain_token: string, token: AccessToken}
     */
    public function initiateTelegramRelink(Student $student, ?int $requestedByUserId = null): array
    {
        $result = DB::transaction(function () use ($student, $requestedByUserId): array {
            AccessToken::where('student_id', $student->id)
                ->whereIn('purpose', ['telegram_relink', 'telegram_link_onboarding'])
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $tokenData = $this->tokenService->issueToken(
                purpose: 'telegram_relink',
                expiresAt: now()->addMinutes(30),
                studentId: $student->id,
                maxUses: 1
            );

            $plainToken = $tokenData['plain_token'];
            $tokenModel = $tokenData['model'];

            $outboxEvent = $this->outboxService->enqueueEvent(
                eventType: 'send_telegram_relink_email',
                aggregateType: 'student',
                aggregateId: $student->id,
                payload: [
                    'student_id' => $student->id,
                    'email' => $student->email,
                    'plain_token' => $plainToken,
                ]
            );

            $delivery = NotificationDelivery::create([
                'idempotency_key' => "tg_relink:student_{$student->id}:tok_{$tokenModel->id}",
                'outbox_event_id' => $outboxEvent->id,
                'student_id' => $student->id,
                'channel' => 'email',
                'recipient_address' => $student->email,
                'message_type' => 'email_verification',
                'status' => 'queued',
            ]);

            $this->auditLogger->log(
                actorType: $requestedByUserId !== null ? 'user' : 'student_self',
                actorId: $requestedByUserId ?? $student->id,
                action: 'telegram.relink_initiated',
                targetType: 'student',
                targetId: $student->id,
                oldValues: null,
                newValues: ['token_id' => $tokenModel->id],
                reason: 'Requested Telegram account relinking token',
            );

            return [
                'plain_token' => $plainToken,
                'token' => $tokenModel,
                'delivery' => $delivery,
                'outbox' => $outboxEvent,
            ];
        });

        $botUsername = (string) config('services.telegram.bot_username');
        $botUrl = preg_match('/\A[A-Za-z0-9_]{5,32}\z/', $botUsername)
            ? 'https://t.me/'.$botUsername.'?start='.$result['plain_token']
            : null;

        $html = view('emails.telegram-relink', [
            'studentName' => $student->full_name,
            'plainToken' => $result['plain_token'],
            'botUrl' => $botUrl,
        ])->render();

        ($this->emailProvider ??= new ResendEmailProvider)->deliverNow(
            to: $student->email,
            subject: 'رمز إعادة ربط حساب تيليجرام | بُنيان',
            html: $html,
            idempotencyKey: $result['delivery']->idempotency_key,
            delivery: $result['delivery'],
            outbox: $result['outbox'],
        );

        return [
            'plain_token' => $result['plain_token'],
            'token' => $result['token'],
        ];
    }

    /**
     * Complete Telegram relink, kick old account from groups via outbox, and update student records.
     */
    public function completeTelegramRelink(
        string $plainToken,
        int $newTelegramChatId,
        ?string $newTelegramUsername = null
    ): Student {
        return DB::transaction(function () use ($plainToken, $newTelegramChatId, $newTelegramUsername): Student {
            $token = $this->tokenService->consumeToken($plainToken, 'telegram_relink');

            $student = Student::where('id', $token->student_id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldChatId = $student->telegram_chat_id;

            $student->update([
                'telegram_chat_id' => $newTelegramChatId,
                'telegram_username_cached' => $newTelegramUsername,
                'telegram_linked_at' => now(),
            ]);

            if ($oldChatId !== null && $oldChatId !== $newTelegramChatId) {
                $groupIds = ProgramRun::whereHas('applications', function ($q) use ($student): void {
                    $q->where('student_id', $student->id);
                })
                    ->whereNotNull('telegram_group_id')
                    ->pluck('telegram_group_id')
                    ->toArray();

                $this->outboxService->enqueueEvent(
                    eventType: 'kick_old_telegram_account_from_groups',
                    aggregateType: 'student',
                    aggregateId: $student->id,
                    payload: [
                        'old_telegram_chat_id' => $oldChatId,
                        'new_telegram_chat_id' => $newTelegramChatId,
                        'telegram_group_ids' => $groupIds,
                    ]
                );
            }

            $this->auditLogger->log(
                actorType: 'student_self',
                actorId: $student->id,
                action: 'telegram.account_relinked',
                targetType: 'student',
                targetId: $student->id,
                oldValues: ['telegram_chat_id' => $oldChatId],
                newValues: [
                    'telegram_chat_id' => $newTelegramChatId,
                    'telegram_username' => $newTelegramUsername,
                ],
                reason: 'Telegram account relinking successfully completed',
            );

            return $student->fresh();
        });
    }

    /**
     * Build rich, role-aware payload for a Telegram chat (visitor, student, or staff).
     *
     * @return array<string, mixed>
     */
    public function buildHomePayloadForChatId(int $telegramChatId): array
    {
        $openRuns = ProgramRun::with('program')
            ->where('status', 'registration_open')
            ->get()
            ->map(function ($run): array {
                return [
                    'run_code' => $run->run_code,
                    'program_title' => $run->program?->title ?? '',
                    'cohort_title' => $run->cohort_title,
                    'program_type' => $run->program_type,
                    'registration_url' => route('public.runs.show', [
                        'programSlug' => $run->program?->slug ?? 'program',
                        'runCode' => $run->run_code,
                    ]).'?ref=telegram_bot',
                ];
            });

        $recordedWorkshops = ProgramRun::with('program')
            ->where('program_type', 'workshop')
            ->where('status', 'completed')
            ->where(function ($q): void {
                $q->whereNotNull('recorded_video_url')
                    ->orWhereNotNull('telegram_channel_post_url');
            })
            ->get()
            ->map(function ($run): array {
                return [
                    'title' => $run->program?->title ?? $run->cohort_title,
                    'recorded_video_url' => $run->recorded_video_url,
                    'telegram_channel_post_url' => $run->telegram_channel_post_url,
                ];
            });

        $payload = [
            'public_explorer' => [
                'open_runs' => $openRuns->toArray(),
                'recorded_workshops' => $recordedWorkshops->toArray(),
                'about_bunyan' => [
                    'commitment_expectation' => 'الالتزام التام بساعات العمل اليومية وتوثيق الإنجاز.',
                    'staged_filtering_rules' => 'تصفية مرحلية عادلة ومبنية على إنجاز المشاريع الإلزامية والحضور.',
                    'educational_promise' => 'بناء خبرة برمجية عملية ونوعية توازي متطلبات سوق العمل العالمي.',
                ],
            ],
        ];

        // Check if student
        $enrollment = BootcampEnrollment::whereHas('application.student', function ($q) use ($telegramChatId): void {
            $q->where('telegram_chat_id', $telegramChatId);
        })
            ->with(['currentStage', 'programRun.program'])
            ->orderByDesc('id')
            ->first();

        if ($enrollment !== null) {
            $payload['student_dashboard'] = [
                'enrollment_id' => $enrollment->id,
                'stage_number' => $enrollment->currentStage?->stage_number ?? 1,
                'stage_title' => $enrollment->currentStage?->title ?? '',
                'cached_total_points' => (int) $enrollment->cached_total_points,
                'current_streak_days' => (int) $enrollment->current_streak_days,
                'shields_remaining_in_stage' => (int) $enrollment->shields_remaining_in_stage,
                'academic_status' => $enrollment->academic_status,
                'leave_status' => $enrollment->leave_status,
                'program_title' => $enrollment->programRun?->program?->title ?? '',
                'cohort_title' => $enrollment->programRun?->cohort_title ?? '',
            ];
        }

        // Check if mentor or super admin
        $user = User::where('telegram_chat_id', $telegramChatId)
            ->where('is_active', true)
            ->first();

        if ($user !== null && $user->isAdmin()) {
            $payload['mentor_queue_count'] = TaskSubmission::where('status', 'pending_review')->count();
        }

        return $payload;
    }
}
