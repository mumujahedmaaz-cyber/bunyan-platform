<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\InvalidAccessTokenException;
use App\Exceptions\OutboxLeaseLostException;
use App\Models\Application;
use App\Models\ApplicationDraft;
use App\Models\AuditLog;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Student;
use App\Models\User;
use App\Services\Admissions\SafeApplicationService;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Security\AccessTokenService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoreDomainServicesSecurityTest extends TestCase
{
    use RefreshDatabase;

    private AccessTokenService $tokenService;

    private TransactionalOutboxService $outboxService;

    private AuditLoggerService $auditLogger;

    private SafeApplicationService $appService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tokenService = app(AccessTokenService::class);
        $this->outboxService = app(TransactionalOutboxService::class);
        $this->auditLogger = app(AuditLoggerService::class);
        $this->appService = app(SafeApplicationService::class);
    }

    // ──────────────────────────────────────────────────────────────────
    // Test 1: Anti-Email-Squatting & Profile Poisoning
    // ──────────────────────────────────────────────────────────────────

    public function test_anti_email_squatting_and_profile_poisoning_protection(): void
    {
        // Setup: existing student with a known identity.
        $student = Student::create([
            'full_name' => 'Ali Real',
            'email' => 'ali@example.com',
            'email_verified_at' => now()->subDay(),
        ]);
        $student->refresh(); // Get generated email_normalized

        // Setup: open program run with a form version.
        [$programRun, $formVersion] = $this->createOpenProgramRun();

        // Step 1: Attacker submits a draft for ali@example.com with fake name.
        $attackerResult = $this->appService->submitDraft(
            programRun: $programRun,
            applicantData: [
                'email' => 'ali@example.com',
                'full_name' => 'Hacked Name',
            ],
            answers: ['q1' => 'Attacker answer'],
        );
        $attackerDraft = $attackerResult['draft'];
        // Attacker does NOT verify their token.

        // Advance time past the 60-second verification send cooldown.
        $this->travel(70)->seconds();

        // Step 2: Real owner submits their own draft and verifies.
        $realResult = $this->appService->submitDraft(
            programRun: $programRun,
            applicantData: [
                'email' => 'ali@example.com',
                'full_name' => 'Ali Real',
            ],
            answers: ['q1' => 'Real answer'],
        );
        $realToken = $realResult['plain_verification_token'];

        $app = $this->appService->verifyDraftAndCommit($realToken);

        // Assert: Real owner's draft converts to a verified application.
        $this->assertInstanceOf(Application::class, $app);
        $this->assertEquals('under_review', $app->status);
        $this->assertEquals($student->id, $app->student_id);

        // Assert: Attacker's draft becomes superseded.
        $attackerDraft->refresh();
        $this->assertEquals('superseded', $attackerDraft->status);

        // Assert: Student's full_name remains 'Ali Real' (not poisoned).
        $student->refresh();
        $this->assertEquals('Ali Real', $student->full_name);

        // Assert: Only one application exists for this student + run.
        $this->assertEquals(
            1,
            Application::where('program_run_id', $programRun->id)
                ->where('student_id', $student->id)
                ->count()
        );
    }

    // ──────────────────────────────────────────────────────────────────
    // Test 2: Single-Use Token Replay Rejection
    // ──────────────────────────────────────────────────────────────────

    public function test_single_use_token_replay_rejection_for_draft_email_verification(): void
    {
        // Create a real draft to satisfy FK constraints.
        [$programRun] = $this->createOpenProgramRun();

        $draft = ApplicationDraft::create([
            'program_run_id' => $programRun->id,
            'form_version_id' => $programRun->active_form_version_id,
            'submitted_email' => 'test@example.com',
            'applicant_snapshot_json' => ['email' => 'test@example.com', 'full_name' => 'Test'],
            'answers_json' => ['q1' => 'answer'],
            'status' => 'pending_verification',
            'verification_send_count' => 1,
            'expires_at' => now()->addHours(24),
        ]);

        $tokenData = $this->tokenService->issueToken(
            purpose: 'draft_email_verification',
            expiresAt: now()->addHour(),
            draftId: $draft->id,
        );

        // First consumption succeeds.
        $consumed = $this->tokenService->consumeToken($tokenData['plain_token'], 'draft_email_verification');
        $this->assertEquals(1, $consumed->uses_count);

        // Second consumption throws.
        $this->expectException(InvalidAccessTokenException::class);
        $this->tokenService->consumeToken($tokenData['plain_token'], 'draft_email_verification');
    }

    public function test_single_use_token_replay_rejection_for_telegram_link_onboarding(): void
    {
        // Create a real student to satisfy FK constraints.
        $student = Student::create([
            'full_name' => 'Token Test',
            'email' => 'tokentest@example.com',
        ]);

        $tokenData = $this->tokenService->issueToken(
            purpose: 'telegram_link_onboarding',
            expiresAt: now()->addHour(),
            studentId: $student->id,
        );

        // First consumption succeeds.
        $consumed = $this->tokenService->consumeToken($tokenData['plain_token'], 'telegram_link_onboarding');
        $this->assertEquals(1, $consumed->uses_count);

        // Second consumption throws.
        $this->expectException(InvalidAccessTokenException::class);
        $this->tokenService->consumeToken($tokenData['plain_token'], 'telegram_link_onboarding');
    }

    // ──────────────────────────────────────────────────────────────────
    // Test 3: Zombie Worker Outbox Lease Protection
    // ──────────────────────────────────────────────────────────────────

    public function test_zombie_worker_outbox_lease_protection(): void
    {
        // Create an outbox event.
        $event = $this->outboxService->enqueueEvent(
            eventType: 'test_event',
            aggregateType: 'test',
            aggregateId: 1,
            payload: ['data' => 'test'],
        );
        $this->assertEquals('pending', $event->status);

        // Worker A claims the event with an immediately expired lease.
        $workerAClaimed = $this->outboxService->claimBatch('worker-A', 1, -10);
        $this->assertCount(1, $workerAClaimed);
        $workerALeaseToken = $workerAClaimed->first()->lease_token;

        // Worker B claims the (now expired) event and gets a new lease token.
        $workerBClaimed = $this->outboxService->claimBatch('worker-B', 1, 300);
        $this->assertCount(1, $workerBClaimed);
        $workerBLeaseToken = $workerBClaimed->first()->lease_token;

        // The lease tokens must be different.
        $this->assertNotEquals($workerALeaseToken, $workerBLeaseToken);

        // Worker A tries to complete with its stale lease token -> exception.
        $this->expectException(OutboxLeaseLostException::class);
        $this->outboxService->completeEvent($event->id, $workerALeaseToken);
    }

    public function test_zombie_worker_valid_lease_holder_can_complete(): void
    {
        // Create an outbox event.
        $event = $this->outboxService->enqueueEvent(
            eventType: 'test_event',
            aggregateType: 'test',
            aggregateId: 1,
            payload: ['data' => 'test'],
        );

        // Worker A claims with an immediately expired lease.
        $workerAClaimed = $this->outboxService->claimBatch('worker-A', 1, -10);
        $workerALeaseToken = $workerAClaimed->first()->lease_token;

        // Worker B reclaims the expired event.
        $workerBClaimed = $this->outboxService->claimBatch('worker-B', 1, 300);
        $workerBLeaseToken = $workerBClaimed->first()->lease_token;

        // Worker B completes successfully with its valid lease token.
        $this->outboxService->completeEvent($event->id, $workerBLeaseToken);

        $event->refresh();
        $this->assertEquals('completed', $event->status);
        $this->assertNull($event->lease_token);
        $this->assertNotNull($event->processed_at);
    }

    public function test_outbox_claim_only_leases_requested_event_types(): void
    {
        $this->freezeTime();
        $telegram = $this->outboxService->enqueueEvent('publish_weekly_leaderboard_to_telegram', 'test', 1, []);
        $drive = $this->outboxService->enqueueEvent('provision_drive_folders', 'test', 1, []);
        $email = $this->outboxService->enqueueEvent('send_verification_email', 'test', 1, []);

        $claimed = $this->outboxService->claimBatch('email-worker', limit: 1, eventTypes: ['send_verification_email']);

        $this->assertSame([$email->id], $claimed->pluck('id')->all());
        $email->refresh();
        $this->assertSame('processing', $email->status);
        $this->assertNotNull($email->lease_token);
        $this->assertSame(1, $email->attempts);

        foreach ([$telegram, $drive] as $event) {
            $event->refresh();
            $this->assertSame('pending', $event->status);
            $this->assertNull($event->lease_token);
            $this->assertSame(0, $event->attempts);
        }
    }

    public function test_outbox_event_type_filter_limits_exhausted_lease_cleanup(): void
    {
        $this->freezeTime();
        $email = $this->outboxService->enqueueEvent('send_verification_email', 'test', 1, []);
        $telegram = $this->outboxService->enqueueEvent('publish_weekly_leaderboard_to_telegram', 'test', 1, []);
        $drive = $this->outboxService->enqueueEvent('provision_drive_folders', 'test', 1, []);

        foreach ([$email, $telegram, $drive] as $event) {
            $event->update(['attempts' => 4]);
        }
        $this->outboxService->claimBatch('crashed-worker', leaseSeconds: 10);
        $telegramBefore = $telegram->refresh()->getRawOriginal();
        $driveBefore = $drive->refresh()->getRawOriginal();
        $this->travel(11)->seconds();

        $claimed = $this->outboxService->claimBatch('email-worker', eventTypes: ['send_verification_email']);

        $this->assertCount(0, $claimed);
        $email->refresh();
        $this->assertSame('failed_permanent', $email->status);
        $this->assertNull($email->lease_token);
        $this->assertNull($email->lease_expires_at);
        $this->assertSame(5, $email->attempts);
        $this->assertStringContainsString('exhausted', $email->last_error);
        $this->assertSame($telegramBefore, $telegram->refresh()->getRawOriginal());
        $this->assertSame($driveBefore, $drive->refresh()->getRawOriginal());

        $this->assertCount(0, $this->outboxService->claimBatch('all-events-worker'));
        foreach ([$telegram, $drive] as $event) {
            $event->refresh();
            $this->assertSame('failed_permanent', $event->status);
            $this->assertNull($event->lease_token);
            $this->assertNull($event->lease_expires_at);
            $this->assertSame(5, $event->attempts);
        }
    }

    public function test_outbox_claim_without_event_types_leases_all_event_types(): void
    {
        $this->freezeTime();
        $email = $this->outboxService->enqueueEvent('send_verification_email', 'test', 1, []);
        $telegram = $this->outboxService->enqueueEvent('publish_weekly_leaderboard_to_telegram', 'test', 1, []);
        $drive = $this->outboxService->enqueueEvent('provision_drive_folders', 'test', 1, []);

        $claimed = $this->outboxService->claimBatch('all-events-worker');

        $this->assertEqualsCanonicalizing([$email->id, $telegram->id, $drive->id], $claimed->pluck('id')->all());
        foreach ([$email, $telegram, $drive] as $event) {
            $event->refresh();
            $this->assertSame('processing', $event->status);
            $this->assertNotNull($event->lease_token);
            $this->assertSame(1, $event->attempts);
        }
    }

    // ──────────────────────────────────────────────────────────────────
    // Test 4: AuditLog Immutability
    // ──────────────────────────────────────────────────────────────────

    public function test_audit_log_cannot_be_updated(): void
    {
        $log = $this->auditLogger->log(
            actorType: 'user',
            actorId: 1,
            action: 'test.action',
            targetType: 'test',
            targetId: 1,
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Audit logs are immutable and cannot be updated or deleted.');
        $log->update(['action' => 'modified']);
    }

    public function test_audit_log_cannot_be_deleted(): void
    {
        $log = $this->auditLogger->log(
            actorType: 'user',
            actorId: 1,
            action: 'test.action',
            targetType: 'test',
            targetId: 1,
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Audit logs are immutable and cannot be updated or deleted.');
        $log->delete();
    }

    // ──────────────────────────────────────────────────────────────────
    // Additional Coverage: AuditLoggerService sensitive key scrubbing
    // ──────────────────────────────────────────────────────────────────

    public function test_audit_logger_scrubs_sensitive_keys(): void
    {
        $log = $this->auditLogger->log(
            actorType: 'system_automation',
            actorId: null,
            action: 'token.issued',
            targetType: 'access_token',
            targetId: 1,
            oldValues: ['password' => 'secret123', 'name' => 'Test'],
            newValues: ['token' => 'abc', 'token_hash' => 'xyz', 'secret' => 'key', 'status' => 'active'],
        );

        $this->assertEquals('***REDACTED***', $log->old_values_json['password']);
        $this->assertEquals('Test', $log->old_values_json['name']);
        $this->assertEquals('***REDACTED***', $log->new_values_json['token']);
        $this->assertEquals('***REDACTED***', $log->new_values_json['token_hash']);
        $this->assertEquals('***REDACTED***', $log->new_values_json['secret']);
        $this->assertEquals('active', $log->new_values_json['status']);
    }

    // ──────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────

    /**
     * Create an open program run with a valid form version for testing.
     *
     * @return array{0: ProgramRun, 1: ProgramFormVersion}
     */
    private function createOpenProgramRun(): array
    {
        $user = User::create([
            'name' => 'Admin User',
            'email' => 'admin-'.uniqid().'@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'test-program-'.uniqid(),
            'title' => 'Test Program',
            'short_description' => 'A test program.',
            'full_content' => 'Full description of the test program.',
            'created_by' => $user->id,
        ]);

        $programRun = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-001',
            'cohort_title' => 'Test Cohort',
            'status' => 'registration_open',
            'registration_starts_at' => now()->subDay(),
            'registration_ends_at' => now()->addDays(30),
        ]);

        $formVersion = ProgramFormVersion::create([
            'program_run_id' => $programRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => [
                'questions' => [
                    [
                        'question_uid' => 'q1',
                        'type' => 'short_text',
                        'required' => false,
                    ],
                ],
            ],
            'created_by' => $user->id,
        ]);

        $programRun->update(['active_form_version_id' => $formVersion->id]);
        $programRun->refresh();

        return [$programRun, $formVersion];
    }
}
