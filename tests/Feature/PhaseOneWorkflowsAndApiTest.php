<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\IneligibleReviewerException;
use App\Exceptions\UnverifiedAttendanceException;
use App\Models\ApiIdempotencyKey;
use App\Models\Application;
use App\Models\Certificate;
use App\Models\NotificationDelivery;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Models\Student;
use App\Models\User;
use App\Services\Admissions\ApplicationScreeningService;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Credentials\CertificateAndReviewService;
use App\Services\Programs\WorkshopAttendanceService;
use App\Services\Security\AccessTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PhaseOneWorkflowsAndApiTest extends TestCase
{
    use RefreshDatabase;

    private User $reviewer;

    private Program $workshopProgram;

    private ProgramRun $workshopRun;

    private ProgramFormVersion $workshopForm;

    private ApplicationScreeningService $screeningService;

    private WorkshopAttendanceService $attendanceService;

    private CertificateAndReviewService $certReviewService;

    private AccessTokenService $tokenService;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.automation.client_id' => 'n8n_test_client',
            'services.automation.token' => 'test-service-token-xyz',
            'services.automation.hmac_secret' => 'test-hmac-secret-12345',
            'services.automation.timestamp_tolerance_seconds' => 300,
        ]);

        $this->reviewer = User::create([
            'name' => 'Reviewer Admin',
            'email' => 'reviewer-'.uniqid().'@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->workshopProgram = Program::create([
            'type' => 'workshop',
            'slug' => 'workshop-'.uniqid(),
            'title' => 'Intro to AI Workshop',
            'short_description' => 'A hands-on workshop.',
            'full_content' => 'Full workshop content.',
            'created_by' => $this->reviewer->id,
        ]);

        $this->workshopRun = ProgramRun::create([
            'program_id' => $this->workshopProgram->id,
            'program_type' => 'workshop',
            'run_code' => 'WS-'.uniqid(),
            'cohort_title' => 'Cohort 2026-A',
            'status' => 'ongoing',
            'live_meeting_url' => 'https://meet.example.com/workshop-live',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(7),
        ]);

        $this->workshopForm = ProgramFormVersion::create([
            'program_run_id' => $this->workshopRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->reviewer->id,
        ]);

        $this->workshopRun->update(['active_form_version_id' => $this->workshopForm->id]);

        $this->screeningService = app(ApplicationScreeningService::class);
        $this->attendanceService = app(WorkshopAttendanceService::class);
        $this->certReviewService = app(CertificateAndReviewService::class);
        $this->tokenService = app(AccessTokenService::class);
    }

    /**
     * Test 1: Bulk Reject & Waitlist Promotion Idempotency.
     */
    public function test_bulk_reject_and_waitlist_promotion_idempotency(): void
    {
        // Create 4 verified applications: A (accepted), B (waitlisted), C (under_review), D (under_review)
        $studentA = Student::create(['full_name' => 'Student A', 'email' => 'a@example.com']);
        $studentB = Student::create(['full_name' => 'Student B', 'email' => 'b@example.com']);
        $studentC = Student::create(['full_name' => 'Student C', 'email' => 'c@example.com']);
        $studentD = Student::create(['full_name' => 'Student D', 'email' => 'd@example.com']);

        $appA = $this->createTestApplication($this->workshopRun, $studentA, 'accepted');
        $appB = $this->createTestApplication($this->workshopRun, $studentB, 'waitlisted');
        $appC = $this->createTestApplication($this->workshopRun, $studentC, 'under_review');
        $appD = $this->createTestApplication($this->workshopRun, $studentD, 'under_review');

        // Step 1: Bulk reject remaining under_review applications.
        $rejectedCount = $this->screeningService->bulkRejectRemainingUnderReview(
            programRunId: $this->workshopRun->id,
            reviewerUserId: $this->reviewer->id,
        );

        $this->assertEquals(2, $rejectedCount);

        $appA->refresh();
        $appB->refresh();
        $appC->refresh();
        $appD->refresh();

        $this->assertEquals('accepted', $appA->status);
        $this->assertEquals('waitlisted', $appB->status);
        $this->assertEquals('rejected', $appC->status);
        $this->assertEquals('rejected', $appD->status);

        // Step 2: Dispatch pending decision notifications -> 4 deliveries queued.
        $dispatchResult = $this->screeningService->dispatchPendingDecisionNotifications(
            programRunId: $this->workshopRun->id,
            triggeredByUserId: $this->reviewer->id,
        );

        $this->assertEquals(4, $dispatchResult['queued_count']);
        $this->assertNotNull($dispatchResult['outbox_event_id']);
        $this->assertEquals(4, NotificationDelivery::count());

        // Running it a second time queues 0 duplicates (idempotency).
        $dispatchResult2 = $this->screeningService->dispatchPendingDecisionNotifications(
            programRunId: $this->workshopRun->id,
            triggeredByUserId: $this->reviewer->id,
        );
        $this->assertEquals(0, $dispatchResult2['queued_count']);
        $this->assertNull($dispatchResult2['outbox_event_id']);
        $this->assertEquals(4, NotificationDelivery::count());

        // Step 3: Promote B from waitlisted to accepted.
        $this->screeningService->recordDecision(
            app: $appB,
            newStatus: 'accepted',
            reviewerUserId: $this->reviewer->id,
            reason: 'Promoted from waitlist',
        );
        $appB->refresh();
        $this->assertEquals('accepted', $appB->status);

        // Dispatch notifications again -> B gets 1 new decision_accepted delivery, A, C, D get 0 duplicates!
        $dispatchResult3 = $this->screeningService->dispatchPendingDecisionNotifications(
            programRunId: $this->workshopRun->id,
            triggeredByUserId: $this->reviewer->id,
        );
        $this->assertEquals(1, $dispatchResult3['queued_count']);
        $this->assertNotNull($dispatchResult3['outbox_event_id']);
        $this->assertEquals(5, NotificationDelivery::count());

        // Verify B has both waitlisted and accepted notification deliveries
        $bDeliveries = NotificationDelivery::where('application_id', $appB->id)->pluck('message_type')->all();
        $this->assertContains('decision_waitlisted', $bDeliveries);
        $this->assertContains('decision_accepted', $bDeliveries);
    }

    /**
     * Test 2: Opening Link vs Confirmed Attendance & Certificate Guard.
     */
    public function test_opening_link_vs_confirmed_attendance_and_certificate_guard(): void
    {
        $student = Student::create(['full_name' => 'Workshop Student', 'email' => 'ws@example.com']);
        $app = $this->createTestApplication($this->workshopRun, $student, 'accepted');

        // Issue meeting entry token
        $tokenData = $this->tokenService->issueToken(
            purpose: 'workshop_meeting_entry',
            expiresAt: now()->addDays(2),
            studentId: $student->id,
            applicationId: $app->id,
        );

        // Opening workshop meeting link via openMeetingLink() records meeting_link_opened_at and increments count.
        $openResult = $this->attendanceService->openMeetingLink($tokenData['plain_token']);
        $this->assertEquals('https://meet.example.com/workshop-live', $openResult['redirect_url']);
        $this->assertNotNull($openResult['application']->meeting_link_opened_at);
        $this->assertEquals(1, $openResult['application']->meeting_link_open_count);

        // CRITICAL: attendance_status must remain 'unverified'
        $app->refresh();
        $this->assertEquals('unverified', $app->attendance_status);

        // Attempting issueWorkshopCertificate() immediately must throw UnverifiedAttendanceException.
        $this->expectException(UnverifiedAttendanceException::class);
        $this->certReviewService->issueWorkshopCertificate($app, $this->reviewer->id);
    }

    /**
     * Test 2b: Confirm Attendance, Issue, Revoke, Reissue & Public Verification Payload.
     */
    public function test_confirmed_attendance_certificate_issuance_revocation_and_public_payload(): void
    {
        $student = Student::create(['full_name' => 'Alice Verified', 'email' => 'alice@example.com']);
        $app = $this->createTestApplication($this->workshopRun, $student, 'accepted');

        // Confirm attendance
        $this->attendanceService->confirmAttendance(
            app: $app,
            evidenceSource: 'live_check_in_code',
            confirmedByUserId: $this->reviewer->id,
        );
        $app->refresh();
        $this->assertEquals('confirmed_present', $app->attendance_status);
        $this->assertEquals('live_check_in_code', $app->attendance_evidence_source);

        // Now certificate issuance succeeds!
        $cert = $this->certReviewService->issueWorkshopCertificate($app, $this->reviewer->id);
        $duplicate = $this->certReviewService->issueWorkshopCertificate($app, $this->reviewer->id);
        $this->assertSame($cert->id, $duplicate->id);
        $this->assertInstanceOf(Certificate::class, $cert);
        $this->assertEquals('active', $cert->status);
        $this->assertEquals('workshop_attendance', $cert->certificate_type);
        $this->assertStringStartsWith('BUN-WS-', $cert->verification_code);

        // Public verification payload while active
        $activePayload = $this->certReviewService->getPublicVerificationPayload($cert->verification_code);
        $this->assertEquals('active', $activePayload['status']);
        $this->assertEquals('Alice Verified', $activePayload['recipient_name_on_certificate']);
        $this->assertEquals('Intro to AI Workshop', $activePayload['program_title']);
        $this->assertEquals('Cohort 2026-A', $activePayload['cohort_title']);
        $this->assertNull($activePayload['revoked_at']);
        $this->assertArrayNotHasKey('email', $activePayload);

        // Revoke certificate
        $revokedCert = $this->certReviewService->revokeCertificate(
            cert: $cert,
            revokedByUserId: $this->reviewer->id,
            reason: 'Administrative correction',
        );
        $this->assertEquals('revoked', $revokedCert->status);

        // Public verification payload while revoked: hides final_project_github_url and private data, includes revoked_at
        $revokedPayload = $this->certReviewService->getPublicVerificationPayload($cert->verification_code);
        $this->assertEquals('revoked', $revokedPayload['status']);
        $this->assertNotNull($revokedPayload['revoked_at']);
        $this->assertNull($revokedPayload['final_project_github_url']);
        $this->assertArrayNotHasKey('revocation_reason', $revokedPayload);
        $this->assertArrayNotHasKey('revoked_by', $revokedPayload);

        // Reissue certificate
        $reissuedCert = $this->certReviewService->reissueCertificate(
            revokedCert: $revokedCert,
            issuedByUserId: $this->reviewer->id,
            correctedRecipientName: 'Alice V. Verified',
        );
        $this->assertEquals('active', $reissuedCert->status);
        $this->assertEquals('Alice V. Verified', $reissuedCert->recipient_name_on_certificate);
        $this->assertEquals($revokedCert->id, $reissuedCert->replaces_certificate_id);
    }

    /**
     * Test 2c: Verified Review Submission Eligibility.
     */
    public function test_verified_review_eligibility_enforcement(): void
    {
        $student = Student::create(['full_name' => 'Charlie Student', 'email' => 'charlie@example.com']);
        $app = $this->createTestApplication($this->workshopRun, $student, 'accepted');

        // Charlie is merely 'accepted' but not attended -> review token request throws IneligibleReviewerException
        $this->expectException(IneligibleReviewerException::class);
        $this->certReviewService->requestReviewToken(
            email: 'charlie@example.com',
            programRunId: $this->workshopRun->id,
        );
    }

    /**
     * Test 2d: Verified Review Submission for Attended Student.
     */
    public function test_verified_review_success_for_confirmed_attendee(): void
    {
        $student = Student::create(['full_name' => 'David Attended', 'email' => 'david@example.com']);
        $app = $this->createTestApplication($this->workshopRun, $student, 'accepted');

        $this->attendanceService->confirmAttendance(
            app: $app,
            evidenceSource: 'platform_duration_log',
            confirmedByUserId: $this->reviewer->id,
        );

        $tokenData = $this->certReviewService->requestReviewToken(
            email: 'david@example.com',
            programRunId: $this->workshopRun->id,
        );

        $review = $this->certReviewService->submitVerifiedReview(
            plainToken: $tokenData['plain_token'],
            programRunId: $this->workshopRun->id,
            rating: 5,
            comment: 'Excellent hands-on material!',
        );

        $this->assertInstanceOf(Review::class, $review);
        $this->assertEquals('workshop_attendee', $review->verified_badge_type);
        $this->assertEquals(5, $review->rating);
        $this->assertEquals('pending', $review->moderation_status);

        // Also test general organization review (programRunId = null)
        $orgTokenData = $this->certReviewService->requestReviewToken(
            email: 'david@example.com',
            programRunId: null,
        );

        $orgReview = $this->certReviewService->submitVerifiedReview(
            plainToken: $orgTokenData['plain_token'],
            programRunId: null,
            rating: 4,
            comment: 'Bunyan platform is wonderful.',
        );

        $this->assertInstanceOf(Review::class, $orgReview);
        $this->assertEquals('workshop_attendee', $orgReview->verified_badge_type);
        $this->assertNull($orgReview->program_run_id);
    }

    /**
     * Test 3: Automation API HMAC, Nonce Replay & Persistent Idempotency Test.
     */
    public function test_automation_api_hmac_nonce_replay_and_persistent_idempotency(): void
    {
        $student = Student::create(['full_name' => 'Eve Student', 'email' => 'eve@example.com']);
        $app = $this->createTestApplication($this->workshopRun, $student, 'accepted');

        $delivery = NotificationDelivery::create([
            'idempotency_key' => 'notif_eve_'.uniqid(),
            'student_id' => $student->id,
            'application_id' => $app->id,
            'channel' => 'email',
            'recipient_address' => 'eve@example.com',
            'message_type' => 'decision_accepted',
            'status' => 'queued',
            'attempts_count' => 0,
        ]);

        $url = "/api/internal/automation/notifications/{$delivery->id}/status";
        $path = "api/internal/automation/notifications/{$delivery->id}/status";
        $secret = 'test-hmac-secret-12345';
        $token = 'test-service-token-xyz';
        $clientId = 'n8n_test_client';

        $bodyData = [
            'status' => 'accepted_by_provider',
            'provider_name' => 'postmark',
            'provider_message_id' => 'pm_abc_123',
        ];
        $body = json_encode($bodyData);

        // Step 1: Valid signed request with Idempotency-Key: K-100 succeeds (200).
        $timestamp = (string) time();
        $nonce1 = bin2hex(random_bytes(16));
        $sig1 = hash_hmac('sha256', "v2.{$clientId}.{$timestamp}.{$nonce1}.K-100.POST.{$path}.{$body}", $secret);

        $response1 = $this->call(
            method: 'POST',
            uri: $url,
            parameters: [],
            cookies: [],
            files: [],
            server: [
                'HTTP_AUTHORIZATION' => "Bearer {$token}",
                'HTTP_X_CLIENT_ID' => $clientId,
                'HTTP_X_SIGNATURE_VERSION' => 'v2',
                'HTTP_X_REQUEST_TIMESTAMP' => $timestamp,
                'HTTP_X_REQUEST_NONCE' => $nonce1,
                'HTTP_X_SIGNATURE' => $sig1,
                'HTTP_IDEMPOTENCY_KEY' => 'K-100',
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $body,
        );

        $response1->assertStatus(200);
        $response1->assertJson(['status' => 'updated']);

        $delivery->refresh();
        $this->assertEquals(1, $delivery->attempts_count);
        $this->assertEquals('accepted_by_provider', $delivery->status);
        $this->assertEquals('postmark', $delivery->provider_name);

        // Step 2: Re-sending the exact same Nonce fails (401 Nonce Replayed).
        Cache::flush();
        $responseReplayNonce = $this->call(
            method: 'POST',
            uri: $url,
            parameters: [],
            cookies: [],
            files: [],
            server: [
                'HTTP_AUTHORIZATION' => "Bearer {$token}",
                'HTTP_X_CLIENT_ID' => $clientId,
                'HTTP_X_SIGNATURE_VERSION' => 'v2',
                'HTTP_X_REQUEST_TIMESTAMP' => $timestamp,
                'HTTP_X_REQUEST_NONCE' => $nonce1,
                'HTTP_X_SIGNATURE' => $sig1,
                'HTTP_IDEMPOTENCY_KEY' => 'K-100',
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $body,
        );

        $responseReplayNonce->assertStatus(401);
        $responseReplayNonce->assertJson(['error' => 'Unauthorized: Nonce Replayed']);

        // Step 3: Re-sending with fresh Nonce & timestamp, same Idempotency-Key: K-100, and identical body
        // returns 200 with header X-Idempotent-Replay: true without incrementing attempts_count!
        $timestamp2 = (string) time();
        $nonce2 = bin2hex(random_bytes(16));
        $sig2 = hash_hmac('sha256', "v2.{$clientId}.{$timestamp2}.{$nonce2}.K-100.POST.{$path}.{$body}", $secret);

        $responseIdempotent = $this->call(
            method: 'POST',
            uri: $url,
            parameters: [],
            cookies: [],
            files: [],
            server: [
                'HTTP_AUTHORIZATION' => "Bearer {$token}",
                'HTTP_X_CLIENT_ID' => $clientId,
                'HTTP_X_SIGNATURE_VERSION' => 'v2',
                'HTTP_X_REQUEST_TIMESTAMP' => $timestamp2,
                'HTTP_X_REQUEST_NONCE' => $nonce2,
                'HTTP_X_SIGNATURE' => $sig2,
                'HTTP_IDEMPOTENCY_KEY' => 'K-100',
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $body,
        );

        $responseIdempotent->assertStatus(200);
        $responseIdempotent->assertHeader('X-Idempotent-Replay', 'true');

        $delivery->refresh();
        $this->assertEquals(1, $delivery->attempts_count, 'attempts_count must not be incremented on idempotent replay');

        // Step 4: Re-sending with Idempotency-Key: K-100 and a MODIFIED body returns 422.
        $modifiedBodyData = [
            'status' => 'delivered',
            'provider_name' => 'postmark',
        ];
        $modifiedBody = json_encode($modifiedBodyData);

        $timestamp3 = (string) time();
        $nonce3 = bin2hex(random_bytes(16));
        $sig3 = hash_hmac('sha256', "v2.{$clientId}.{$timestamp3}.{$nonce3}.K-100.POST.{$path}.{$modifiedBody}", $secret);

        $responseMismatch = $this->call(
            method: 'POST',
            uri: $url,
            parameters: [],
            cookies: [],
            files: [],
            server: [
                'HTTP_AUTHORIZATION' => "Bearer {$token}",
                'HTTP_X_CLIENT_ID' => $clientId,
                'HTTP_X_SIGNATURE_VERSION' => 'v2',
                'HTTP_X_REQUEST_TIMESTAMP' => $timestamp3,
                'HTTP_X_REQUEST_NONCE' => $nonce3,
                'HTTP_X_SIGNATURE' => $sig3,
                'HTTP_IDEMPOTENCY_KEY' => 'K-100',
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $modifiedBody,
        );

        $responseMismatch->assertStatus(422);
        $responseMismatch->assertJson(['error' => 'Idempotency key reused with different payload']);
    }

    /**
     * Test 3b: Automation API Outbox Claim, Complete, and Fail endpoints.
     */
    public function test_automation_api_outbox_claim_complete_and_fail(): void
    {
        $outboxService = app(TransactionalOutboxService::class);

        // Enqueue two events
        $event1 = $outboxService->enqueueEvent('send_email', 'application', 1, ['msg' => 'test 1']);
        $event2 = $outboxService->enqueueEvent('send_email', 'application', 2, ['msg' => 'test 2']);

        // 1. Claim batch via API
        $claimResponse = $this->makeSignedRequest(
            method: 'POST',
            uri: '/api/internal/automation/outbox/claim',
            bodyData: ['worker_id' => 'worker-alpha', 'limit' => 5],
            idempotencyKey: 'claim-key-'.uniqid(),
        );

        $claimResponse->assertStatus(200);
        $claimed = $claimResponse->json('events');
        $this->assertGreaterThanOrEqual(2, count($claimed));

        // Find event1 in claimed
        $claimedEvent1 = collect($claimed)->firstWhere('id', $event1->id);
        $this->assertNotNull($claimedEvent1);
        $leaseToken1 = $claimedEvent1['lease_token'];
        $this->assertNotEmpty($leaseToken1);

        // 2. Complete event1 via API
        $completeResponse = $this->makeSignedRequest(
            method: 'POST',
            uri: "/api/internal/automation/outbox/{$event1->id}/complete",
            bodyData: ['lease_token' => $leaseToken1],
            idempotencyKey: 'complete-key-'.uniqid(),
        );

        $completeResponse->assertStatus(200);
        $completeResponse->assertJson(['status' => 'completed', 'event_id' => $event1->id]);
        $event1->refresh();
        $this->assertEquals('completed', $event1->status);

        // 3. Fail event2 via API
        $claimedEvent2 = collect($claimed)->firstWhere('id', $event2->id);
        $this->assertNotNull($claimedEvent2);
        $leaseToken2 = $claimedEvent2['lease_token'];

        $failResponse = $this->makeSignedRequest(
            method: 'POST',
            uri: "/api/internal/automation/outbox/{$event2->id}/fail",
            bodyData: ['lease_token' => $leaseToken2, 'error_message' => 'SMTP Connection Timeout'],
            idempotencyKey: 'fail-key-'.uniqid(),
        );

        $failResponse->assertStatus(200);
        $failResponse->assertJson(['status' => 'failed_recorded', 'event_id' => $event2->id]);
        $event2->refresh();
        $this->assertEquals(1, $event2->attempts);
        $this->assertEquals('pending', $event2->status); // Retried via backoff
    }

    /**
     * Test AUDIT-008: HMAC Binding, Atomic Nonce Reservation, and Namespace Tamper Protection.
     */
    public function test_audit_008_hmac_binding_and_replay_protection(): void
    {
        $fixedNonce = bin2hex(random_bytes(16));
        $fixedTimestamp = (string) time();

        // 1. Initial valid v2 request
        $resp1 = $this->makeSignedRequest(
            method: 'POST',
            uri: '/api/internal/automation/outbox/claim',
            bodyData: ['worker_id' => 'worker-audit-008', 'limit' => 2],
            idempotencyKey: 'key-008-1',
            clientId: 'client_008',
            nonce: $fixedNonce,
            timestamp: $fixedTimestamp,
            version: 'v2',
        );
        $resp1->assertStatus(200);

        // 2. Replay with identical nonce must be rejected with 401 Nonce Replayed
        $respReplay = $this->makeSignedRequest(
            method: 'POST',
            uri: '/api/internal/automation/outbox/claim',
            bodyData: ['worker_id' => 'worker-audit-008', 'limit' => 2],
            idempotencyKey: 'key-008-1',
            clientId: 'client_008',
            nonce: $fixedNonce,
            timestamp: $fixedTimestamp,
            version: 'v2',
        );
        $respReplay->assertStatus(401);
        $respReplay->assertJson(['error' => 'Unauthorized: Nonce Replayed']);

        // 3. Attempting to bypass nonce replay by changing X-Client-Id header under v2
        $respTamperClient = $this->call(
            method: 'POST',
            uri: '/api/internal/automation/outbox/claim',
            parameters: [],
            cookies: [],
            files: [],
            server: [
                'HTTP_AUTHORIZATION' => 'Bearer test-service-token-xyz',
                'HTTP_X_CLIENT_ID' => 'different_spoofed_client',
                'HTTP_X_REQUEST_TIMESTAMP' => $fixedTimestamp,
                'HTTP_X_REQUEST_NONCE' => bin2hex(random_bytes(16)),
                'HTTP_X_SIGNATURE' => $resp1->headers->get('X-Signature') ?? 'invalid_sig',
                'HTTP_IDEMPOTENCY_KEY' => 'key-008-1',
                'HTTP_X_SIGNATURE_VERSION' => 'v2',
                'CONTENT_TYPE' => 'application/json',
            ],
            content: json_encode(['worker_id' => 'worker-audit-008', 'limit' => 2]),
        );
        $respTamperClient->assertStatus(401);
        $respTamperClient->assertJson(['error' => 'Unauthorized: Invalid signature']);

        // 4. Attempting to bypass signature by changing Idempotency-Key under v2
        $validNonce2 = bin2hex(random_bytes(16));
        $validPayload = json_encode(['worker_id' => 'worker-audit-008', 'limit' => 2]);
        $correctSig = hash_hmac('sha256', "v2.client_008.{$fixedTimestamp}.{$validNonce2}.key-legit.POST.api/internal/automation/outbox/claim.{$validPayload}", 'test-hmac-secret-12345');

        $respTamperIdemp = $this->call(
            method: 'POST',
            uri: '/api/internal/automation/outbox/claim',
            parameters: [],
            cookies: [],
            files: [],
            server: [
                'HTTP_AUTHORIZATION' => 'Bearer test-service-token-xyz',
                'HTTP_X_CLIENT_ID' => 'client_008',
                'HTTP_X_REQUEST_TIMESTAMP' => $fixedTimestamp,
                'HTTP_X_REQUEST_NONCE' => $validNonce2,
                'HTTP_X_SIGNATURE' => $correctSig,
                'HTTP_IDEMPOTENCY_KEY' => 'key-tampered-different',
                'HTTP_X_SIGNATURE_VERSION' => 'v2',
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $validPayload,
        );
        $respTamperIdemp->assertStatus(401);
        $respTamperIdemp->assertJson(['error' => 'Unauthorized: Invalid signature']);
    }

    /**
     * Test AUDIT-009: Persistent Idempotency Expired Keys, Payload Conflicts, and Lease Ownership.
     */
    public function test_audit_009_idempotency_expired_keys_and_stale_lease_protection(): void
    {
        $idempKey = 'idemp-audit-009-'.uniqid();
        $clientId = 'n8n_test_client';

        // 1. Create a pre-existing EXPIRED idempotency key
        ApiIdempotencyKey::create([
            'client_identifier' => $clientId,
            'idempotency_key' => $idempKey,
            'endpoint_path' => 'api/internal/automation/outbox/claim',
            'request_hash' => hash('sha256', 'old_hash'),
            'status' => 'completed',
            'response_status_code' => 200,
            'response_body_json' => ['old' => 'data'],
            'locked_until' => now()->subDays(2),
            'expires_at' => now()->subDay(),
        ]);

        // 2. Sending request with expired key should renew the lifecycle with a fresh lease
        $respRenew = $this->makeSignedRequest(
            method: 'POST',
            uri: '/api/internal/automation/outbox/claim',
            bodyData: ['worker_id' => 'worker-009', 'limit' => 1],
            idempotencyKey: $idempKey,
            clientId: $clientId,
        );
        $respRenew->assertStatus(200);

        $renewedRow = ApiIdempotencyKey::where('idempotency_key', $idempKey)->firstOrFail();
        $this->assertEquals('completed', $renewedRow->status);
        $this->assertTrue($renewedRow->expires_at->isFuture());

        // 3. Replay with identical payload returns cached response
        $respReplay = $this->makeSignedRequest(
            method: 'POST',
            uri: '/api/internal/automation/outbox/claim',
            bodyData: ['worker_id' => 'worker-009', 'limit' => 1],
            idempotencyKey: $idempKey,
            clientId: $clientId,
        );
        $respReplay->assertStatus(200);
        $this->assertEquals('true', $respReplay->headers->get('X-Idempotent-Replay'));

        // 4. Replay with different payload returns 422 conflict
        $respConflict = $this->makeSignedRequest(
            method: 'POST',
            uri: '/api/internal/automation/outbox/claim',
            bodyData: ['worker_id' => 'worker-DIFFERENT', 'limit' => 99],
            idempotencyKey: $idempKey,
            clientId: $clientId,
        );
        $respConflict->assertStatus(422);
        $respConflict->assertJson(['error' => 'Idempotency key reused with different payload']);
    }

    /**
     * Test AUDIT-021: Outbox Retry Exhaustion on Expired Leases and Operator Recovery.
     */
    public function test_audit_021_outbox_retry_exhaustion_on_expired_leases(): void
    {
        $outboxService = app(TransactionalOutboxService::class);

        // 1. Enqueue poison event
        $poisonEvent = $outboxService->enqueueEvent('send_email', 'application', 999, ['task' => 'poison']);
        $poisonEvent->update([
            'attempts' => 4,
            'max_attempts' => 5,
        ]);

        // 2. Claim it once: attempts increments to 5 (reaching max_attempts)
        $claimed = $outboxService->claimBatch('worker-crash-test', 5, 10);
        $this->assertTrue($claimed->contains('id', $poisonEvent->id));

        $poisonEvent->refresh();
        $this->assertEquals(5, $poisonEvent->attempts);
        $this->assertEquals('processing', $poisonEvent->status);

        // 3. Simulate worker crash: lease expires without completeEvent or failEvent called
        $poisonEvent->update(['lease_expires_at' => now()->subSeconds(10)]);

        // 4. Worker 2 claims batch: exhausted poison event must NOT be claimed, and must transition to failed_permanent
        $claimedRound2 = $outboxService->claimBatch('worker-survivor', 5, 10);
        $this->assertFalse($claimedRound2->contains('id', $poisonEvent->id));

        $poisonEvent->refresh();
        $this->assertEquals('failed_permanent', $poisonEvent->status);
        $this->assertStringContainsString('exhausted', (string) $poisonEvent->last_error);

        // 5. Operator manual retry resets the event to pending
        $retriedEvent = $outboxService->retryEvent($poisonEvent->id);
        $this->assertEquals('pending', $retriedEvent->status);
        $this->assertEquals(0, $retriedEvent->attempts);

        // 6. Now worker can claim it again
        $claimedRound3 = $outboxService->claimBatch('worker-survivor', 5, 10);
        $this->assertTrue($claimedRound3->contains('id', $poisonEvent->id));
    }

    private function makeSignedRequest(
        string $method,
        string $uri,
        array $bodyData,
        string $idempotencyKey,
        ?string $token = null,
        ?string $secret = null,
        ?string $clientId = null,
        ?string $nonce = null,
        ?string $timestamp = null,
        string $version = 'v2',
    ): TestResponse {
        $token = $token ?? 'test-service-token-xyz';
        $secret = $secret ?? 'test-hmac-secret-12345';
        $clientId = $clientId ?? 'n8n_test_client';
        $path = ltrim($uri, '/');
        $body = json_encode($bodyData);
        $timestamp = $timestamp ?? (string) time();
        $nonce = $nonce ?? bin2hex(random_bytes(16));

        if ($version === 'v2') {
            $payloadToSign = "v2.{$clientId}.{$timestamp}.{$nonce}.{$idempotencyKey}.{$method}.{$path}.{$body}";
        } else {
            $payloadToSign = "{$timestamp}.{$nonce}.{$method}.{$path}.{$body}";
        }

        $signature = hash_hmac('sha256', $payloadToSign, $secret);

        $headers = [
            'HTTP_AUTHORIZATION' => "Bearer {$token}",
            'HTTP_X_CLIENT_ID' => $clientId,
            'HTTP_X_SIGNATURE_VERSION' => 'v2',
            'HTTP_X_REQUEST_TIMESTAMP' => $timestamp,
            'HTTP_X_REQUEST_NONCE' => $nonce,
            'HTTP_X_SIGNATURE' => $signature,
            'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
            'CONTENT_TYPE' => 'application/json',
        ];

        if ($version === 'v2') {
            $headers['HTTP_X_SIGNATURE_VERSION'] = 'v2';
        }

        return $this->call(
            method: $method,
            uri: $uri,
            parameters: [],
            cookies: [],
            files: [],
            server: $headers,
            content: $body,
        );
    }

    // ──────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────

    private function createTestApplication(ProgramRun $run, Student $student, string $status): Application
    {
        return Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'form_version_id' => $run->active_form_version_id,
            'applicant_snapshot_json' => [
                'email' => $student->email,
                'full_name' => $student->full_name,
            ],
            'answers_json' => ['q1' => 'sample answer'],
            'email_verified_at' => now(),
            'status' => $status,
        ]);
    }
}
