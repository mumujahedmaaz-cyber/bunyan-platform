<?php

declare(strict_types=1);

namespace App\Services\Credentials;

use App\Exceptions\DuplicateReviewException;
use App\Exceptions\IneligibleReviewerException;
use App\Exceptions\InvalidAccessTokenException;
use App\Exceptions\UnverifiedAttendanceException;
use App\Exceptions\UnverifiedGraduationException;
use App\Models\AccessToken;
use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\Certificate;
use App\Models\NotificationDelivery;
use App\Models\Review;
use App\Models\Student;
use App\Services\Automation\ResendEmailProvider;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Security\AccessTokenService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class CertificateAndReviewService
{
    public function __construct(
        private AuditLoggerService $auditLogger,
        private TransactionalOutboxService $outboxService,
        private AccessTokenService $tokenService,
        private ?ResendEmailProvider $emailProvider = null,
    ) {}

    /**
     * Issue a verified workshop attendance certificate.
     * Enforces that attendance was confirmed present.
     */
    public function issueWorkshopCertificate(Application $app, int $issuedByUserId): Certificate
    {
        $app->loadMissing(['programRun', 'student']);

        if ($app->programRun?->program_type !== 'workshop') {
            throw new InvalidArgumentException('Certificate can only be issued for workshop program runs.');
        }

        if ($app->attendance_status !== 'confirmed_present') {
            throw new UnverifiedAttendanceException('Attendance must be confirmed present before issuing a certificate.');
        }

        $result = DB::transaction(function () use ($app, $issuedByUserId): array {
            /** @var Application $lockedApp */
            $lockedApp = Application::where('id', $app->id)->lockForUpdate()->firstOrFail();

            if ($lockedApp->attendance_status !== 'confirmed_present') {
                throw new UnverifiedAttendanceException('Attendance must be confirmed present before issuing a certificate.');
            }

            $existingCertificate = Certificate::where('program_run_id', $lockedApp->program_run_id)
                ->where('student_id', $lockedApp->student_id)
                ->where('certificate_type', 'workshop_attendance')
                ->where('status', 'active')->first();

            if ($existingCertificate) {
                return ['certificate' => $existingCertificate, 'tracking' => null];
            }

            $verificationCode = 'BUN-WS-'.strtoupper(bin2hex(random_bytes(6)));
            $recipientName = $lockedApp->student?->full_name
                ?? ($lockedApp->applicant_snapshot_json['full_name'] ?? 'Workshop Participant');

            $certificate = Certificate::create([
                'verification_code' => $verificationCode,
                'program_run_id' => $lockedApp->program_run_id,
                'student_id' => $lockedApp->student_id,
                'application_id' => $lockedApp->id,
                'enrollment_id' => null, // Workshop certificates require null enrollment_id per CHECK constraint
                'certificate_type' => 'workshop_attendance',
                'status' => 'active',
                'recipient_name_on_certificate' => $recipientName,
                'final_project_github_url' => null,
                'is_project_url_public' => false,
                'issued_by' => $issuedByUserId,
                'issued_at' => now(),
            ]);

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $issuedByUserId,
                action: 'certificate.issued',
                targetType: 'certificate',
                targetId: $certificate->id,
                newValues: [
                    'verification_code' => $verificationCode,
                    'certificate_type' => 'workshop_attendance',
                    'student_id' => $lockedApp->student_id,
                    'program_run_id' => $lockedApp->program_run_id,
                ],
            );

            $recipientEmail = $lockedApp->student?->email
                ?? ($lockedApp->applicant_snapshot_json['email'] ?? null);

            $tracking = $this->createCertificateTrackingRecords(
                certificate: $certificate,
                recipientEmail: $recipientEmail,
                programTitle: $lockedApp->programRun?->cohort_title ?? '',
            );

            return ['certificate' => $certificate->refresh(), 'tracking' => $tracking];
        });

        $this->sendCertificateEmail($result['certificate'], $result['tracking']);

        return $result['certificate'];
    }

    /**
     * Issue a verified bootcamp completion certificate for a graduated student.
     */
    public function issueBootcampCertificate(
        BootcampEnrollment $enrollment,
        int $issuedByUserId,
        ?string $finalProjectGithubUrl = null,
        bool $isProjectUrlPublic = false
    ): Certificate {
        $enrollment->loadMissing(['programRun', 'application.student']);

        if ($enrollment->programRun?->program_type !== 'bootcamp') {
            throw new InvalidArgumentException('Certificate can only be issued for bootcamp program runs.');
        }

        if ($enrollment->academic_status !== 'completed_graduated') {
            throw new UnverifiedGraduationException('Cannot issue a bootcamp completion certificate before the student completes and graduates.');
        }

        $result = DB::transaction(function () use (
            $enrollment,
            $issuedByUserId,
            $finalProjectGithubUrl,
            $isProjectUrlPublic
        ): array {
            /** @var BootcampEnrollment $lockedEnrollment */
            $lockedEnrollment = BootcampEnrollment::where('id', $enrollment->id)->lockForUpdate()->firstOrFail();

            if ($lockedEnrollment->academic_status !== 'completed_graduated') {
                throw new UnverifiedGraduationException('Cannot issue a bootcamp completion certificate before the student completes and graduates.');
            }

            $app = $lockedEnrollment->application;
            $student = $app?->student;

            $verificationCode = 'BUN-BC-'.strtoupper(bin2hex(random_bytes(6)));
            $recipientName = $student?->full_name
                ?? ($app?->applicant_snapshot_json['full_name'] ?? 'Bootcamp Graduate');

            $certificate = Certificate::create([
                'verification_code' => $verificationCode,
                'program_run_id' => $lockedEnrollment->program_run_id,
                'student_id' => $student?->id ?? $app->student_id,
                'application_id' => $lockedEnrollment->application_id,
                'enrollment_id' => $lockedEnrollment->id,
                'certificate_type' => 'bootcamp_completion',
                'status' => 'active',
                'recipient_name_on_certificate' => $recipientName,
                'final_project_github_url' => $finalProjectGithubUrl,
                'is_project_url_public' => $isProjectUrlPublic,
                'issued_by' => $issuedByUserId,
                'issued_at' => now(),
            ]);

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $issuedByUserId,
                action: 'certificate.bootcamp_issued',
                targetType: 'certificate',
                targetId: $certificate->id,
                newValues: [
                    'verification_code' => $verificationCode,
                    'certificate_type' => 'bootcamp_completion',
                    'student_id' => $certificate->student_id,
                    'program_run_id' => $certificate->program_run_id,
                    'enrollment_id' => $certificate->enrollment_id,
                ],
            );

            $recipientEmail = $student?->email
                ?? ($app?->applicant_snapshot_json['email'] ?? null);

            $tracking = $this->createCertificateTrackingRecords(
                certificate: $certificate,
                recipientEmail: $recipientEmail,
                programTitle: $enrollment->programRun?->cohort_title ?? '',
            );

            return ['certificate' => $certificate->refresh(), 'tracking' => $tracking];
        });

        $this->sendCertificateEmail($result['certificate'], $result['tracking']);

        return $result['certificate'];
    }

    /**
     * Revoke an issued certificate with a recorded reason.
     */
    public function revokeCertificate(Certificate $cert, int $revokedByUserId, string $reason): Certificate
    {
        return DB::transaction(function () use ($cert, $revokedByUserId, $reason): Certificate {
            /** @var Certificate $lockedCert */
            $lockedCert = Certificate::where('id', $cert->id)->lockForUpdate()->firstOrFail();

            $oldValues = [
                'status' => $lockedCert->status,
                'revoked_by' => $lockedCert->revoked_by,
                'revoked_at' => $lockedCert->revoked_at?->toISOString(),
                'revocation_reason' => $lockedCert->revocation_reason,
            ];

            $lockedCert->status = 'revoked';
            $lockedCert->revoked_by = $revokedByUserId;
            $lockedCert->revoked_at = now();
            $lockedCert->revocation_reason = $reason;
            $lockedCert->save();

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $revokedByUserId,
                action: 'certificate.revoked',
                targetType: 'certificate',
                targetId: $lockedCert->id,
                oldValues: $oldValues,
                newValues: [
                    'status' => 'revoked',
                    'revoked_by' => $revokedByUserId,
                    'revoked_at' => $lockedCert->revoked_at?->toISOString(),
                    'revocation_reason' => $reason,
                ],
                reason: $reason,
            );

            return $lockedCert->refresh();
        });
    }

    /**
     * Reissue a revoked certificate with a new verification code.
     */
    public function reissueCertificate(
        Certificate $revokedCert,
        int $issuedByUserId,
        ?string $correctedRecipientName = null,
    ): Certificate {
        if ($revokedCert->status !== 'revoked') {
            throw new LogicException('Cannot reissue a certificate that is not revoked.');
        }

        return DB::transaction(function () use ($revokedCert, $issuedByUserId, $correctedRecipientName): Certificate {
            /** @var Certificate $lockedRevoked */
            $lockedRevoked = Certificate::where('id', $revokedCert->id)->lockForUpdate()->firstOrFail();

            if ($lockedRevoked->status !== 'revoked') {
                throw new LogicException('Cannot reissue a certificate that is not revoked.');
            }

            $prefix = $lockedRevoked->certificate_type === 'bootcamp_completion' ? 'BUN-BC-' : 'BUN-WS-';
            $verificationCode = $prefix.strtoupper(bin2hex(random_bytes(6)));

            $newCert = Certificate::create([
                'verification_code' => $verificationCode,
                'program_run_id' => $lockedRevoked->program_run_id,
                'student_id' => $lockedRevoked->student_id,
                'application_id' => $lockedRevoked->application_id,
                'enrollment_id' => $lockedRevoked->enrollment_id,
                'certificate_type' => $lockedRevoked->certificate_type,
                'status' => 'active',
                'recipient_name_on_certificate' => $correctedRecipientName ?? $lockedRevoked->recipient_name_on_certificate,
                'final_project_github_url' => $lockedRevoked->final_project_github_url,
                'is_project_url_public' => false,
                'issued_by' => $issuedByUserId,
                'issued_at' => now(),
                'replaces_certificate_id' => $lockedRevoked->id,
            ]);

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $issuedByUserId,
                action: 'certificate.reissued',
                targetType: 'certificate',
                targetId: $newCert->id,
                newValues: [
                    'verification_code' => $verificationCode,
                    'replaces_certificate_id' => $lockedRevoked->id,
                ],
            );

            return $newCert->refresh();
        });
    }

    /**
     * Get safe public verification payload for public display.
     * Never exposes student private info, internal revocation reasons, or internal IDs.
     *
     * @return array<string, mixed>
     */
    public function getPublicVerificationPayload(string $verificationCode): array
    {
        /** @var Certificate $cert */
        $cert = Certificate::with(['programRun.program'])
            ->where('verification_code', $verificationCode)
            ->firstOrFail();

        $payload = [
            'status' => $cert->status,
            'verification_code' => $cert->verification_code,
            'recipient_name_on_certificate' => $cert->recipient_name_on_certificate,
            'certificate_type' => $cert->certificate_type,
            'program_title' => $cert->programRun?->program?->title ?? '',
            'cohort_title' => $cert->programRun?->cohort_title ?? '',
            'issued_at' => $cert->issued_at?->toISOString() ?? (string) $cert->issued_at,
            'revoked_at' => $cert->status === 'revoked' ? ($cert->revoked_at?->toISOString() ?? (string) $cert->revoked_at) : null,
        ];

        if ($cert->is_project_url_public && $cert->status === 'active') {
            $payload['final_project_github_url'] = $cert->final_project_github_url;
        } else {
            $payload['final_project_github_url'] = null;
        }

        return $payload;
    }

    /**
     * Request a purpose-bound review token sent to the student's verified email.
     *
     * @return array{plain_token: string, model: AccessToken}
     *
     * @throws IneligibleReviewerException
     * @throws DuplicateReviewException
     */
    public function requestReviewToken(string $email, ?int $programRunId = null): array
    {
        $result = DB::transaction(fn (): array => $this->createReviewTokenDelivery($email, $programRunId));

        $reviewUrl = rtrim((string) config('app.url'), '/').route('public.home', [], absolute: false).'#reviews';
        $html = view('emails.review-invitation', [
            'studentName' => $result['student_name'],
            'reviewToken' => $result['plain_token'],
            'reviewUrl' => $reviewUrl,
        ])->render();

        ($this->emailProvider ??= new ResendEmailProvider)->deliverNow(
            to: $result['email'],
            subject: 'دعوة لإرسال تقييمك الموثق | بُنيان',
            html: $html,
            idempotencyKey: $result['delivery']->idempotency_key,
            delivery: $result['delivery'],
            outbox: $result['outbox'],
        );

        return [
            'plain_token' => $result['plain_token'],
            'model' => $result['model'],
        ];
    }

    /** @return array{plain_token: string, model: AccessToken, student_name: string, email: string, delivery: NotificationDelivery, outbox: \App\Models\AutomationOutbox} */
    private function createReviewTokenDelivery(string $email, ?int $programRunId): array
    {
        $emailNorm = strtolower(trim($email));
        /** @var Student|null $student */
        $student = Student::where('email_normalized', $emailNorm)->first();
        if (! $student) {
            throw new IneligibleReviewerException('No student found with this email.');
        }

        $linkedAppId = null;
        if ($programRunId !== null) {
            /** @var Application|null $app */
            $app = Application::with('programRun')
                ->where('student_id', $student->id)
                ->where('program_run_id', $programRunId)
                ->first();

            if (! $app) {
                throw new IneligibleReviewerException('No application found for this program run.');
            }

            $run = $app->programRun;
            if ($run?->program_type === 'workshop') {
                if ($app->attendance_status !== 'confirmed_present') {
                    throw new IneligibleReviewerException('Attendance not confirmed for this workshop.');
                }
            } elseif ($run?->program_type === 'bootcamp') {
                $hasCert = Certificate::where('student_id', $student->id)
                    ->where('program_run_id', $programRunId)
                    ->where('certificate_type', 'bootcamp_completion')
                    ->where('status', 'active')
                    ->exists();

                if (! $hasCert) {
                    throw new IneligibleReviewerException('Student is not a verified graduate of this bootcamp.');
                }
            } else {
                throw new IneligibleReviewerException('Invalid program run type.');
            }

            $linkedAppId = $app->id;
            $targetKey = 'run:'.$programRunId;
        } else {
            /** @var Certificate|null $bootcampCert */
            $bootcampCert = Certificate::where('student_id', $student->id)
                ->where('certificate_type', 'bootcamp_completion')
                ->where('status', 'active')
                ->first();

            if ($bootcampCert) {
                $linkedAppId = $bootcampCert->application_id;
            } else {
                /** @var Application|null $attendedApp */
                $attendedApp = Application::where('student_id', $student->id)
                    ->where('attendance_status', 'confirmed_present')
                    ->first();

                if ($attendedApp) {
                    $linkedAppId = $attendedApp->id;
                } else {
                    throw new IneligibleReviewerException('No verified attendance or completion found to qualify for an organization review.');
                }
            }
            $targetKey = 'general_organization';
        }

        $alreadyReviewed = Review::where('student_id', $student->id)
            ->where('review_target_key', $targetKey)
            ->exists();

        if ($alreadyReviewed) {
            throw new DuplicateReviewException('Reviewer has already submitted a review for this target.');
        }

        $tokenData = $this->tokenService->issueToken(
            purpose: 'student_verified_review',
            expiresAt: now()->addHours(24),
            studentId: $student->id,
            applicationId: $linkedAppId,
            maxUses: 1,
        );

        $outboxEvent = $this->outboxService->enqueueEvent(
            eventType: 'send_review_invitation_email',
            aggregateType: 'student',
            aggregateId: $student->id,
            payload: [
                'student_id' => $student->id,
                'email' => $student->email,
                'program_run_id' => $programRunId,
                'review_token' => $tokenData['plain_token'],
            ],
        );

        $delivery = NotificationDelivery::create([
            'idempotency_key' => "review_token:student_{$student->id}:tok_{$tokenData['model']->id}",
            'student_id' => $student->id,
            'channel' => 'email',
            'recipient_address' => $student->email,
            'message_type' => 'post_event_survey',
            'status' => 'queued',
            'outbox_event_id' => $outboxEvent->id,
        ]);

        return [
            ...$tokenData,
            'student_name' => $student->full_name,
            'email' => $student->email,
            'delivery' => $delivery,
            'outbox' => $outboxEvent,
        ];
    }

    /**
     * @return ?array{delivery: NotificationDelivery, outbox: \App\Models\AutomationOutbox, email: string, program_title: string}
     */
    private function createCertificateTrackingRecords(Certificate $certificate, ?string $recipientEmail, string $programTitle): ?array
    {
        if (! $recipientEmail) {
            return null;
        }

        $delivery = NotificationDelivery::create([
            'idempotency_key' => "certificate_issued:cert_{$certificate->id}",
            'student_id' => $certificate->student_id,
            'application_id' => $certificate->application_id,
            'channel' => 'email',
            'recipient_address' => $recipientEmail,
            'message_type' => 'certificate_issued',
            'status' => 'queued',
        ]);

        $outbox = $this->outboxService->enqueueEvent(
            eventType: 'certificate_issued',
            aggregateType: 'certificate',
            aggregateId: $certificate->id,
            payload: [
                'delivery_id' => $delivery->id,
                'verification_code' => $certificate->verification_code,
            ],
        );

        $delivery->update(['outbox_event_id' => $outbox->id]);

        return [
            'delivery' => $delivery,
            'outbox' => $outbox,
            'email' => $recipientEmail,
            'program_title' => $programTitle,
        ];
    }

    /** @param ?array{delivery: NotificationDelivery, outbox: \App\Models\AutomationOutbox, email: string, program_title: string} $tracking */
    private function sendCertificateEmail(Certificate $certificate, ?array $tracking): void
    {
        if ($tracking === null) {
            return;
        }

        $verifyUrl = rtrim((string) config('app.url'), '/').route('public.certificates.verify', ['verificationCode' => $certificate->verification_code], absolute: false);
        $html = view('emails.certificate-issued', [
            'recipientName' => $certificate->recipient_name_on_certificate,
            'programTitle' => $tracking['program_title'],
            'verificationCode' => $certificate->verification_code,
            'verifyUrl' => $verifyUrl,
        ])->render();

        ($this->emailProvider ??= new ResendEmailProvider)->deliverNow(
            to: $tracking['email'],
            subject: 'إصدار شهادتك المعتمدة | بُنيان',
            html: $html,
            idempotencyKey: $tracking['delivery']->idempotency_key,
            delivery: $tracking['delivery'],
            outbox: $tracking['outbox'],
        );
    }

    /**
     * Submit a verified review authenticated strictly via single-use purpose-bound token.
     *
     * @throws InvalidAccessTokenException
     * @throws IneligibleReviewerException
     * @throws DuplicateReviewException
     */
    public function submitVerifiedReview(
        string $plainToken,
        ?int $programRunId,
        int $rating,
        string $comment,
    ): Review {
        return DB::transaction(fn (): Review => $this->createVerifiedReview($plainToken, $programRunId, $rating, $comment));
    }

    private function createVerifiedReview(string $plainToken, ?int $programRunId, int $rating, string $comment): Review
    {
        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('Rating must be between 1 and 5.');
        }

        // Consume single-use token atomically (enforces expiration, purpose, and single-use)
        $accessToken = $this->tokenService->consumeToken($plainToken, 'student_verified_review');

        if (! $accessToken->student_id) {
            throw new InvalidAccessTokenException('Review token is not bound to a student identity.');
        }

        /** @var Student $student */
        $student = Student::findOrFail($accessToken->student_id);

        return DB::transaction(function () use ($student, $accessToken, $programRunId, $rating, $comment): Review {
            $targetRunId = $programRunId;
            $linkedAppId = $accessToken->application_id;

            if ($targetRunId !== null) {
                $targetKey = 'run:'.$targetRunId;
                /** @var Application|null $app */
                $app = Application::with('programRun')
                    ->where('student_id', $student->id)
                    ->where('program_run_id', $targetRunId)
                    ->first();

                if (! $app) {
                    throw new IneligibleReviewerException('No application found for this program run.');
                }

                $linkedAppId = $app->id;
                $run = $app->programRun;
                if ($run?->program_type === 'workshop') {
                    if ($app->attendance_status !== 'confirmed_present') {
                        throw new IneligibleReviewerException('Attendance not confirmed for this workshop.');
                    }
                    $badgeType = 'workshop_attendee';
                } elseif ($run?->program_type === 'bootcamp') {
                    $hasCert = Certificate::where('student_id', $student->id)
                        ->where('program_run_id', $targetRunId)
                        ->where('certificate_type', 'bootcamp_completion')
                        ->where('status', 'active')
                        ->exists();

                    if (! $hasCert) {
                        throw new IneligibleReviewerException('Student is not a verified graduate of this bootcamp.');
                    }
                    $badgeType = 'bootcamp_graduate';
                } else {
                    throw new IneligibleReviewerException('Invalid program run type.');
                }
            } else {
                $targetKey = 'general_organization';
                /** @var Certificate|null $bootcampCert */
                $bootcampCert = Certificate::where('student_id', $student->id)
                    ->where('certificate_type', 'bootcamp_completion')
                    ->where('status', 'active')
                    ->first();

                if ($bootcampCert) {
                    $badgeType = 'bootcamp_graduate';
                    $linkedAppId = $bootcampCert->application_id;
                } else {
                    /** @var Application|null $attendedApp */
                    $attendedApp = Application::where('student_id', $student->id)
                        ->where('attendance_status', 'confirmed_present')
                        ->first();

                    if ($attendedApp) {
                        $badgeType = 'workshop_attendee';
                        $linkedAppId = $attendedApp->id;
                    } else {
                        throw new IneligibleReviewerException('No verified attendance or completion found to qualify for an organization review.');
                    }
                }
            }

            // Check duplicate under row lock
            $existing = Review::where('student_id', $student->id)
                ->where('review_target_key', $targetKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw new DuplicateReviewException('Reviewer has already submitted a review for this target.');
            }

            try {
                return Review::create([
                    'student_id' => $student->id,
                    'application_id' => $linkedAppId,
                    'program_run_id' => $targetRunId,
                    'verified_badge_type' => $badgeType,
                    'rating' => $rating,
                    'comment' => $comment,
                    'moderation_status' => 'pending',
                    'is_featured_on_home' => false,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                throw new DuplicateReviewException('Reviewer has already submitted a review for this target.');
            }
        });
    }
}
