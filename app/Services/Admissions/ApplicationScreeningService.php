<?php

declare(strict_types=1);

namespace App\Services\Admissions;

use App\Models\Application;
use App\Models\NotificationDelivery;
use App\Models\ProgramRun;
use App\Services\Automation\ResendEmailProvider;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Security\AccessTokenService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ApplicationScreeningService
{
    private const ALLOWED_STATUSES = [
        'under_review',
        'accepted',
        'waitlisted',
        'rejected',
        'withdrawn',
    ];

    public function __construct(
        private AuditLoggerService $auditLogger,
        private AccessTokenService $tokenService,
        private TransactionalOutboxService $outboxService,
        private ?ResendEmailProvider $emailProvider = null,
    ) {}

    /**
     * Record a screening decision for an individual application.
     */
    public function recordDecision(
        Application $app,
        string $newStatus,
        int $reviewerUserId,
        ?string $reason = null,
        ?bool $interviewConfirmed = null,
    ): Application {
        if (! in_array($newStatus, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid application status: {$newStatus}");
        }

        return DB::transaction(function () use ($app, $newStatus, $reviewerUserId, $reason, $interviewConfirmed): Application {
            /** @var Application $lockedApp */
            $lockedApp = Application::where('id', $app->id)->lockForUpdate()->firstOrFail();

            $oldValues = [
                'status' => $lockedApp->status,
                'interview_confirmed' => $lockedApp->interview_confirmed,
                'reviewed_by' => $lockedApp->reviewed_by,
                'reviewed_at' => $lockedApp->reviewed_at?->toISOString(),
                'decision_reason' => $lockedApp->decision_reason,
            ];

            if ($interviewConfirmed !== null) {
                $lockedApp->interview_confirmed = $interviewConfirmed;
            }

            $lockedApp->status = $newStatus;
            $lockedApp->reviewed_by = $reviewerUserId;
            $lockedApp->reviewed_at = now();
            $lockedApp->decision_reason = $reason;
            $lockedApp->save();

            $newValues = [
                'status' => $lockedApp->status,
                'interview_confirmed' => $lockedApp->interview_confirmed,
                'reviewed_by' => $lockedApp->reviewed_by,
                'reviewed_at' => $lockedApp->reviewed_at?->toISOString(),
                'decision_reason' => $lockedApp->decision_reason,
            ];

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $reviewerUserId,
                action: 'application.decision_recorded',
                targetType: 'application',
                targetId: $lockedApp->id,
                oldValues: $oldValues,
                newValues: $newValues,
                reason: $reason,
            );

            return $lockedApp->refresh();
        });
    }

    /**
     * Bulk reject all remaining under_review applications for a program run.
     * Leaves accepted, waitlisted, rejected, and withdrawn untouched.
     */
    public function bulkRejectRemainingUnderReview(
        int $programRunId,
        int $reviewerUserId,
        string $defaultReason = 'Capacity reached / bulk screening completion',
    ): int {
        return DB::transaction(function () use ($programRunId, $reviewerUserId, $defaultReason): int {
            $underReviewApps = Application::where('program_run_id', $programRunId)
                ->where('status', 'under_review')
                ->lockForUpdate()
                ->get();

            $count = $underReviewApps->count();
            if ($count === 0) {
                return 0;
            }

            $appIds = $underReviewApps->pluck('id')->all();

            Application::whereIn('id', $appIds)->update([
                'status' => 'rejected',
                'reviewed_by' => $reviewerUserId,
                'reviewed_at' => now(),
                'decision_reason' => $defaultReason,
                'updated_at' => now(),
            ]);

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $reviewerUserId,
                action: 'program_run.bulk_rejected_under_review',
                targetType: 'program_run',
                targetId: $programRunId,
                oldValues: ['status' => 'under_review'],
                newValues: [
                    'status' => 'rejected',
                    'count' => $count,
                    'application_ids' => $appIds,
                    'decision_reason' => $defaultReason,
                ],
                reason: $defaultReason,
            );

            return $count;
        });
    }

    /**
     * Dispatch decision email notifications idempotently for decided applications
     * and deliver them immediately via Laravel Mail.
     *
     * @return array{queued_count: int, outbox_event_id: ?int}
     */
    public function dispatchPendingDecisionNotifications(
        int $programRunId,
        int $triggeredByUserId,
        bool $requireInterviewForBootcamp = true,
        ?array $applicationIds = null,
    ): array {
        $batch = DB::transaction(function () use ($programRunId, $triggeredByUserId, $requireInterviewForBootcamp, $applicationIds): array {
            /** @var ProgramRun $programRun */
            $programRun = ProgramRun::where('id', $programRunId)->lockForUpdate()->firstOrFail();

            $decidedApps = Application::with(['student'])
                ->where('program_run_id', $programRunId)
                ->whereIn('status', ['accepted', 'waitlisted', 'rejected'])
                ->when($applicationIds !== null, fn ($query) => $query->whereIn('id', $applicationIds))
                ->lockForUpdate()
                ->get();

            $queuedDeliveries = [];
            $actionLinks = [];
            $mailItems = [];

            foreach ($decidedApps as $app) {
                // If bootcamp run and accepted, require interview confirmation before final acceptance notification.
                if ($programRun->program_type === 'bootcamp' && $app->status === 'accepted') {
                    if ($requireInterviewForBootcamp && ! $app->interview_confirmed) {
                        continue;
                    }
                }

                $messageType = match ($app->status) {
                    'accepted' => 'decision_accepted',
                    'waitlisted' => 'decision_waitlisted',
                    'rejected' => 'decision_rejected',
                };

                $idempotencyKey = "decision_email:run_{$programRunId}:app_{$app->id}:{$messageType}";

                $alreadyQueued = NotificationDelivery::where('idempotency_key', $idempotencyKey)->exists();
                if ($alreadyQueued) {
                    continue;
                }

                $tokenData = null;
                if ($messageType === 'decision_accepted') {
                    if ($programRun->program_type === 'workshop') {
                        $expiresAt = $programRun->ends_at ?? now()->addDays(7);
                        $tokenData = $this->tokenService->issueToken(
                            purpose: 'workshop_meeting_entry',
                            expiresAt: $expiresAt,
                            studentId: $app->student_id,
                            applicationId: $app->id,
                            maxUses: null,
                        );
                    } elseif ($programRun->program_type === 'bootcamp') {
                        $expiresAt = now()->addHours(48);
                        $tokenData = $this->tokenService->issueToken(
                            purpose: 'telegram_link_onboarding',
                            expiresAt: $expiresAt,
                            studentId: $app->student_id,
                            applicationId: $app->id,
                            maxUses: 1,
                        );
                    }
                }

                if ($tokenData !== null) {
                    $actionLinks[$app->id] = [
                        'token' => $tokenData['plain_token'],
                        'purpose' => $tokenData['model']->purpose,
                    ];
                }

                $recipientAddress = $app->student?->email
                    ?? ($app->applicant_snapshot_json['email'] ?? null);

                $delivery = NotificationDelivery::create([
                    'idempotency_key' => $idempotencyKey,
                    'student_id' => $app->student_id,
                    'application_id' => $app->id,
                    'channel' => 'email',
                    'recipient_address' => $recipientAddress ?? '',
                    'message_type' => $messageType,
                    'status' => 'queued',
                ]);

                $queuedDeliveries[] = $delivery;
                $mailItems[] = [
                    'delivery' => $delivery,
                    'status' => $app->status,
                    'token' => $tokenData['plain_token'] ?? null,
                    'token_expires_at' => $tokenData['model']->expires_at ?? null,
                ];
            }

            if (empty($queuedDeliveries)) {
                return [
                    'queued_count' => 0,
                    'outbox_event_id' => null,
                    'outbox_event' => null,
                    'program_run' => $programRun,
                    'items' => [],
                ];
            }

            $deliveryIds = array_map(fn (NotificationDelivery $d) => $d->id, $queuedDeliveries);

            $outboxEvent = $this->outboxService->enqueueEvent(
                eventType: 'dispatch_decision_batch',
                aggregateType: 'program_run',
                aggregateId: $programRunId,
                payload: [
                    'delivery_ids' => $deliveryIds,
                    'action_links' => $actionLinks,
                    'triggered_by_user_id' => $triggeredByUserId,
                ],
            );

            NotificationDelivery::whereIn('id', $deliveryIds)->update([
                'outbox_event_id' => $outboxEvent->id,
                'updated_at' => now(),
            ]);

            return [
                'queued_count' => count($queuedDeliveries),
                'outbox_event_id' => $outboxEvent->id,
                'outbox_event' => $outboxEvent,
                'program_run' => $programRun,
                'items' => $mailItems,
            ];
        });

        if ($batch['items'] !== [] && ! config('services.resend.verification_consumer_enabled')) {
            $provider = $this->emailProvider ??= new ResendEmailProvider;
            $programRun = $batch['program_run'];
            $title = $programRun->cohort_title;
            $botUsername = (string) config('services.telegram.bot_username');
            $allSent = true;

            foreach ($batch['items'] as $item) {
                $decision = match ($item['status']) {
                    'accepted' => 'يسعدنا إبلاغك بقبول طلبك.',
                    'rejected' => 'نعتذر عن عدم قبول طلبك في هذه الدفعة. نشكرك على اهتمامك ونتمنى لك التوفيق في الفرص القادمة.',
                    'waitlisted' => 'تم إدراج طلبك في قائمة الانتظار. سنبلغك عند توفر مقعد.',
                };

                $url = null;
                $onboardingToken = null;
                $expiresAt = $item['token_expires_at']?->utc()->format('Y-m-d H:i').' UTC';

                if ($item['status'] === 'accepted' && is_string($item['token'])) {
                    if ($programRun->program_type === 'workshop') {
                        $url = rtrim((string) config('app.url'), '/').route('public.workshops.attend', ['token' => $item['token']], absolute: false);
                    } else {
                        $onboardingToken = $item['token'];
                        if (preg_match('/\A[A-Za-z0-9_]{5,32}\z/', $botUsername)) {
                            $url = 'https://t.me/'.$botUsername.'?start='.$onboardingToken;
                        }
                    }
                } else {
                    $expiresAt = null;
                }

                $html = view('emails.admission-decision', compact('title', 'decision', 'url', 'onboardingToken', 'expiresAt'))->render();
                $sent = $provider->deliverNow(
                    to: $item['delivery']->recipient_address,
                    subject: 'نتيجة طلبك | '.$title,
                    html: $html,
                    idempotencyKey: $item['delivery']->idempotency_key,
                    delivery: $item['delivery'],
                );

                if (! $sent) {
                    $allSent = false;
                }
            }

            if ($allSent && $batch['outbox_event'] !== null) {
                $batch['outbox_event']->update([
                    'status' => 'completed',
                    'processed_at' => now(),
                    'last_error' => null,
                    'lease_token' => null,
                    'lease_expires_at' => null,
                ]);
            }
        }

        return [
            'queued_count' => $batch['queued_count'],
            'outbox_event_id' => $batch['outbox_event_id'],
        ];
    }
}
