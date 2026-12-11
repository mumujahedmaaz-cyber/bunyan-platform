<?php

declare(strict_types=1);

namespace App\Services\Admissions;

use App\Exceptions\ApplicationAlreadyFinalizedException;
use App\Exceptions\InvalidAccessTokenException;
use App\Exceptions\VerificationRateLimitException;
use App\Models\Application;
use App\Models\ApplicationDraft;
use App\Models\NotificationDelivery;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Student;
use App\Services\Automation\ResendEmailProvider;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Security\AccessTokenService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SafeApplicationService
{
    public function __construct(
        private AccessTokenService $accessTokenService,
        private TransactionalOutboxService $outboxService,
        private AuditLoggerService $auditLogger,
        private ?ResendEmailProvider $emailProvider = null,
    ) {}

    /**
     * Validate submitted answers against the form schema, rejecting unknown keys and enforcing required fields.
     *
     * @param  array<string, mixed>  $answers
     *
     * @throws ValidationException
     */
    /**
     * Validate submitted answers against the form schema, rejecting unknown keys, enforcing required fields,
     * coercing form-encoded strings for numeric types, and bounding input sizes.
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed> Normalized answers
     *
     * @throws ValidationException
     */
    public function validateAnswersAgainstSchema(ProgramFormVersion $formVersion, array $answers): array
    {
        $schema = $formVersion->schema_snapshot_json;
        $questions = $schema['questions'] ?? [];

        // Build a map of valid question UIDs to their definitions.
        $questionMap = [];
        foreach ($questions as $question) {
            $questionMap[$question['question_uid']] = $question;
        }

        $errors = [];
        $normalized = [];

        // Reject keys not in the schema (prevent JSON injection/pollution).
        foreach (array_keys($answers) as $key) {
            if (! isset($questionMap[$key])) {
                $errors[$key] = ["Unknown question key: {$key}"];
            }
        }

        // Validate required fields, sizes, and types.
        foreach ($questionMap as $uid => $question) {
            $value = $answers[$uid] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $isRequired = $question['required'] ?? false;

            if ($isRequired && ($value === null || $value === '' || $value === [])) {
                $errors[$uid][] = "The field {$uid} is required.";

                continue;
            }

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $type = $question['type'] ?? 'short_text';

            switch ($type) {
                case 'short_text':
                    if (! is_string($value)) {
                        $errors[$uid][] = "The field {$uid} must be a string.";
                    } elseif (mb_strlen($value) > 255) {
                        $errors[$uid][] = "The field {$uid} may not be greater than 255 characters.";
                    } else {
                        $normalized[$uid] = trim($value);
                    }
                    break;

                case 'long_text':
                    if (! is_string($value)) {
                        $errors[$uid][] = "The field {$uid} must be a string.";
                    } elseif (mb_strlen($value) > 5000) {
                        $errors[$uid][] = "The field {$uid} may not be greater than 5000 characters.";
                    } else {
                        $normalized[$uid] = trim($value);
                    }
                    break;

                case 'url':
                    $scheme = is_string($value) ? strtolower((string) parse_url($value, PHP_URL_SCHEME)) : '';
                    if (! is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false || ! in_array($scheme, ['http', 'https'], true)) {
                        $errors[$uid][] = "The field {$uid} must be a valid URL.";
                    } elseif (mb_strlen($value) > 500) {
                        $errors[$uid][] = "The field {$uid} may not be greater than 500 characters.";
                    } else {
                        $normalized[$uid] = trim($value);
                    }
                    break;

                case 'number':
                    if (! is_numeric($value)) {
                        $errors[$uid][] = "The field {$uid} must be a number.";
                    } else {
                        $normalized[$uid] = is_float($value + 0) ? (float) $value : (int) $value;
                    }
                    break;

                case 'single_select':
                    if (! is_string($value) || ! isset($question['options']) || ! in_array($value, $question['options'], true)) {
                        $errors[$uid][] = "The field {$uid} must be one of the allowed options.";
                    } else {
                        $normalized[$uid] = $value;
                    }
                    break;

                case 'multi_select':
                    if (! is_array($value) || ! array_is_list($value) || count($value) > 50 || count(array_filter($value, 'is_string')) !== count($value) || ! isset($question['options']) || ! empty(array_diff($value, $question['options']))) {
                        $errors[$uid][] = "The field {$uid} must contain only allowed options.";
                    } else {
                        $normalized[$uid] = array_values($value);
                    }
                    break;

                case 'rating_1_5':
                    if ((! is_int($value) && (! is_string($value) || ! preg_match('/^[1-5]$/D', $value))) || (int) $value < 1 || (int) $value > 5) {
                        $errors[$uid][] = "The field {$uid} must be an integer rating between 1 and 5.";
                    } else {
                        $normalized[$uid] = (int) $value;
                    }
                    break;

                default:
                    $normalized[$uid] = $value;
                    break;
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    /**
     * Submit a draft application with anti-spam rate limiting and email verification.
     *
     * @param  array<string, mixed>  $applicantData  Must contain 'email', 'full_name', etc.
     * @param  array<string, mixed>  $answers
     * @return array{draft: ApplicationDraft, plain_verification_token: string}
     *
     * @throws VerificationRateLimitException
     */
    public function submitDraft(
        ProgramRun $programRun,
        array $applicantData,
        array $answers,
        ?string $trafficSource = null,
        ?string $submitterIp = null,
    ): array {
        // Verify program run is open for registration.
        if ($programRun->status !== 'registration_open') {
            throw ValidationException::withMessages(['registration' => 'التسجيل غير متاح لهذه الدفعة حالياً.']);
        }

        if ($programRun->active_form_version_id === null) {
            throw ValidationException::withMessages(['registration' => 'نموذج التسجيل غير متاح حالياً. يرجى المحاولة لاحقاً.']);
        }

        $programRun->loadMissing('activeFormVersion');
        $activeForm = $programRun->activeFormVersion
            ?? ProgramFormVersion::findOrFail($programRun->active_form_version_id);

        // Validate and normalize submitted answers against the active form version schema
        $normalizedAnswers = $this->validateAnswersAgainstSchema($activeForm, $answers);

        $now = now();

        if ($programRun->registration_starts_at !== null && $now->lt($programRun->registration_starts_at)) {
            throw ValidationException::withMessages(['registration' => 'لم يبدأ التسجيل بعد. يرجى العودة في موعد فتح التسجيل.']);
        }

        if ($programRun->registration_ends_at !== null && $now->gt($programRun->registration_ends_at)) {
            throw ValidationException::withMessages(['registration' => 'انتهت فترة التسجيل لهذه الدفعة.']);
        }

        $emailNorm = strtolower(trim($applicantData['email']));

        // Anti-Spam / Rate Limit Check.
        $oneHourAgo = now()->subHour();
        $recentDrafts = ApplicationDraft::where('program_run_id', $programRun->id)
            ->where('submitted_email_normalized', $emailNorm)
            ->where('created_at', '>=', $oneHourAgo)
            ->get();

        $totalVerificationsSent = $recentDrafts->sum('verification_send_count');
        if ($totalVerificationsSent >= 3) {
            throw new VerificationRateLimitException;
        }

        $oneMinuteAgo = now()->subMinute();
        $recentlySent = $recentDrafts->contains(function (ApplicationDraft $draft) use ($oneMinuteAgo): bool {
            return $draft->last_verification_sent_at !== null
                && $draft->last_verification_sent_at->gte($oneMinuteAgo);
        });

        if ($recentlySent) {
            throw new VerificationRateLimitException;
        }

        // Inside transaction: create draft, issue token, create tracking records, then email via Laravel Mail.
        $result = DB::transaction(function () use ($programRun, $applicantData, $normalizedAnswers, $trafficSource, $submitterIp): array {
            $draft = ApplicationDraft::create([
                'program_run_id' => $programRun->id,
                'form_version_id' => $programRun->active_form_version_id,
                'submitted_email' => $applicantData['email'],
                'applicant_snapshot_json' => $applicantData,
                'answers_json' => $normalizedAnswers,
                'traffic_source' => $trafficSource,
                'status' => 'pending_verification',
                'verification_send_count' => 1,
                'last_verification_sent_at' => now(),
                'expires_at' => now()->addHours(24),
                'submitter_ip' => $submitterIp,
            ]);

            return $this->prepareVerification($draft);
        });

        $this->sendVerification($result);

        return [
            'draft' => $result['draft'],
            'plain_verification_token' => $result['plain_verification_token'],
        ];
    }

    public function resendVerification(ApplicationDraft $draft): void
    {
        $result = DB::transaction(function () use ($draft): ?array {
            $draft = ApplicationDraft::lockForUpdate()->findOrFail($draft->id);
            if ($draft->status !== 'pending_verification'
                || $draft->created_at->lt(now()->subDays(30))
                || $draft->last_verification_sent_at?->gt(now()->subMinute())) {
                return null;
            }

            $draft->update([
                'verification_send_count' => $draft->verification_send_count + 1,
                'last_verification_sent_at' => now(),
                'expires_at' => now()->addDay(),
            ]);

            return $this->prepareVerification($draft);
        });

        if ($result !== null) {
            $this->sendVerification($result);
        }
    }

    private function prepareVerification(ApplicationDraft $draft): array
    {
        $token = $this->accessTokenService->issueToken(
            purpose: 'draft_email_verification',
            expiresAt: $draft->expires_at,
            draftId: $draft->id,
        );
        $url = rtrim((string) config('app.url'), '/').route(
            'public.applications.verify', ['token' => $token['plain_token']], absolute: false,
        );
        $outbox = $this->outboxService->enqueueEvent(
            eventType: 'send_verification_email',
            aggregateType: 'application_draft',
            aggregateId: $draft->id,
            payload: [
                'draft_id' => $draft->id,
                'email' => $draft->submitted_email,
                'plain_token' => $token['plain_token'],
                'verification_url' => $url,
            ],
        );
        $delivery = NotificationDelivery::create([
            'idempotency_key' => "draft_verify:{$draft->id}:{$draft->verification_send_count}",
            'outbox_event_id' => $outbox->id,
            'draft_id' => $draft->id,
            'channel' => 'email',
            'recipient_address' => $draft->submitted_email,
            'message_type' => 'email_verification',
            'status' => 'queued',
        ]);

        return [
            'draft' => $draft,
            'plain_verification_token' => $token['plain_token'],
            'verification_url' => $url,
            'expires_at' => $draft->expires_at->utc()->format('Y-m-d H:i').' UTC',
            'delivery' => $delivery,
            'outbox' => $outbox,
        ];
    }

    private function sendVerification(array $result): void
    {
        // The scheduled consumer must own the first attempt as well as retries.
        if (config('services.resend.verification_consumer_enabled')) {
            return;
        }

        $html = view('emails.verify-registration', [
            'verificationUrl' => $result['verification_url'],
            'expiresAt' => $result['expires_at'],
        ])->render();

        ($this->emailProvider ??= new ResendEmailProvider)->deliverNow(
            to: $result['draft']->submitted_email,
            subject: 'تأكيد بريدك الإلكتروني | بُنيان',
            html: $html,
            idempotencyKey: $result['delivery']->idempotency_key,
            delivery: $result['delivery'],
            outbox: $result['outbox'],
        );
    }

    /**
     * Verify a draft via its email token and commit it to an Application with full
     * concurrency protection (lockForUpdate, duplicate-key catch, profile poisoning guard).
     *
     * @throws InvalidAccessTokenException
     * @throws ApplicationAlreadyFinalizedException
     */
    public function verifyDraftAndCommit(string $plainToken): Application
    {
        return DB::transaction(function () use ($plainToken): Application {
            // Consume the single-use verification token.
            $accessToken = $this->accessTokenService->consumeToken($plainToken, 'draft_email_verification');

            // Lock the draft.
            /** @var ApplicationDraft $draft */
            $draft = ApplicationDraft::where('id', $accessToken->draft_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($draft->status !== 'pending_verification') {
                throw new InvalidAccessTokenException('superseded', 'Draft is not pending verification.');
            }

            if (! $draft->expires_at->isFuture()) {
                throw new InvalidAccessTokenException('expired', 'Draft has expired.');
            }

            $programRun = ProgramRun::findOrFail($draft->program_run_id);

            // Concurrency-safe first-time student resolution.
            $student = $this->resolveOrCreateStudent($draft);

            // Single verified application per run resolution.
            /** @var Application|null $existingApp */
            $existingApp = Application::where('program_run_id', $draft->program_run_id)
                ->where('student_id', $student->id)
                ->lockForUpdate()
                ->first();

            if ($existingApp === null) {
                $app = Application::create([
                    'student_id' => $student->id,
                    'program_run_id' => $draft->program_run_id,
                    'form_version_id' => $draft->form_version_id,
                    'applicant_snapshot_json' => $draft->applicant_snapshot_json,
                    'answers_json' => $draft->answers_json,
                    'email_verified_at' => now(),
                    'status' => 'under_review',
                    'traffic_source' => $draft->traffic_source,
                ]);

                $this->auditLogger->log(
                    actorType: 'student_self',
                    actorId: $student->id,
                    action: 'application.submitted_and_verified',
                    targetType: 'application',
                    targetId: $app->id,
                );

                $appReceivedOutbox = $this->outboxService->enqueueEvent(
                    eventType: 'send_application_received_notification',
                    aggregateType: 'application',
                    aggregateId: $app->id,
                    payload: ['application_id' => $app->id],
                );

                NotificationDelivery::create([
                    'idempotency_key' => "app_received:{$app->id}",
                    'outbox_event_id' => $appReceivedOutbox->id,
                    'student_id' => $student->id,
                    'application_id' => $app->id,
                    'channel' => 'email',
                    'recipient_address' => $draft->submitted_email,
                    'message_type' => 'application_received',
                    'status' => 'queued',
                ]);
            } elseif ($existingApp->status === 'under_review' && $programRun->status === 'registration_open') {
                $oldValues = [
                    'form_version_id' => $existingApp->form_version_id,
                    'applicant_snapshot_json' => $existingApp->applicant_snapshot_json,
                    'answers_json' => $existingApp->answers_json,
                ];

                $existingApp->update([
                    'form_version_id' => $draft->form_version_id,
                    'applicant_snapshot_json' => $draft->applicant_snapshot_json,
                    'answers_json' => $draft->answers_json,
                ]);

                $this->auditLogger->log(
                    actorType: 'student_self',
                    actorId: $student->id,
                    action: 'application.updated_via_verified_draft',
                    targetType: 'application',
                    targetId: $existingApp->id,
                    oldValues: $oldValues,
                    newValues: [
                        'form_version_id' => $draft->form_version_id,
                        'applicant_snapshot_json' => $draft->applicant_snapshot_json,
                        'answers_json' => $draft->answers_json,
                    ],
                );

                $app = $existingApp;
            } else {
                throw new ApplicationAlreadyFinalizedException;
            }

            // Update current draft status.
            $draft->update([
                'status' => 'converted_to_application',
                'converted_application_id' => $app->id,
            ]);

            // Supersede all other pending drafts for the same email + run.
            ApplicationDraft::where('program_run_id', $draft->program_run_id)
                ->where('submitted_email_normalized', $draft->submitted_email_normalized)
                ->where('status', 'pending_verification')
                ->where('id', '!=', $draft->id)
                ->update(['status' => 'superseded']);

            return $app;
        });
    }

    /**
     * Concurrency-safe student resolution with duplicate-key catch.
     */
    private function resolveOrCreateStudent(ApplicationDraft $draft): Student
    {
        /** @var Student|null $student */
        $student = Student::where('email_normalized', $draft->submitted_email_normalized)
            ->lockForUpdate()
            ->first();

        if ($student === null) {
            try {
                $applicantData = $draft->applicant_snapshot_json;

                $student = Student::create([
                    'full_name' => $applicantData['full_name'] ?? '',
                    'email' => $draft->submitted_email,
                    'email_verified_at' => now(),
                    'phone' => $applicantData['phone'] ?? null,
                ]);

                // Refresh to get the generated email_normalized column.
                $student->refresh();
            } catch (QueryException $e) {
                // Duplicate key from a concurrent transaction — re-fetch with lock.
                if (in_array($e->errorInfo[1] ?? null, [1062, 23000], true)) {
                    $student = Student::where('email_normalized', $draft->submitted_email_normalized)
                        ->lockForUpdate()
                        ->firstOrFail();
                } else {
                    throw $e;
                }
            }
        } else {
            // Profile Poisoning Protection: Do NOT overwrite full_name or phone.
            if ($student->email_verified_at === null) {
                $student->email_verified_at = now();
                $student->save();
            }
        }

        return $student;
    }
}
