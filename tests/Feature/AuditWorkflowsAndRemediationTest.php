<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\Certificate;
use App\Models\DailyLog;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\SessionAttendance;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Credentials\CertificateAndReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuditWorkflowsAndRemediationTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $mentor;

    private Program $bootcampProgram;

    private ProgramRun $bootcampRun;

    private BootcampStage $stage1;

    private StageTask $task1;

    private StageSession $session1;

    private string $hmacSecret = 'audit-test-hmac-secret-123';

    private string $serviceToken = 'audit-test-service-token-456';

    private string $clientId = 'n8n_test_worker';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.automation.token', $this->serviceToken);
        Config::set('services.automation.hmac_secret', $this->hmacSecret);

        $this->superAdmin = User::create([
            'name' => 'سوبر أدمن',
            'email' => 'admin-'.uniqid().'@bunyan.test',
            'password' => 'Pass123!',
            'role' => 'super_admin',
            'is_active' => true,
            'telegram_chat_id' => 990001,
        ]);

        $this->mentor = User::create([
            'name' => 'مرشد تقني',
            'email' => 'mentor-'.uniqid().'@bunyan.test',
            'password' => 'Pass123!',
            'role' => 'mentor',
            'is_active' => true,
            'telegram_chat_id' => 990002,
        ]);

        $this->bootcampProgram = Program::create([
            'type' => 'bootcamp',
            'title' => 'معسكر هندسة البرمجيات',
            'slug' => 'swe-bootcamp',
            'short_description' => 'وصف المعسكر',
            'full_content' => 'محتوى المعسكر',
            'is_published_on_catalog' => true,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->bootcampRun = ProgramRun::create([
            'program_id' => $this->bootcampProgram->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-AUDIT-2026',
            'cohort_title' => 'الدفعة التجريبية للاختبار',
            'status' => 'ongoing',
            'timezone_name' => 'Asia/Riyadh',
            'study_day_cutoff_hour' => 0,
        ]);

        $this->formVersion = ProgramFormVersion::create([
            'program_run_id' => $this->bootcampRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->superAdmin->id,
        ]);
        $this->bootcampRun->update(['active_form_version_id' => $this->formVersion->id]);

        $this->stage1 = BootcampStage::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_number' => 1,
            'title' => 'المرحلة التأسيسية',
            'starts_at' => now()->subWeeks(2),
            'ends_at' => now()->addWeeks(2),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);

        $this->task1 = StageTask::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'title' => 'مشروع بنية المعطيات',
            'description' => 'وصف تفصيلي للمشروع البرمجي',
            'acceptance_criteria' => 'معايير القبول الفنية للمشروع',
            'base_points_reward' => 20,
            'is_mandatory_stage_project' => true,
            'deadline_at' => now()->addDays(5),
        ]);

        $this->session1 = StageSession::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'title' => 'ورشة التصميم المعماري',
            'scheduled_at' => now()->subDay(),
        ]);
    }

    public function test_scheduled_refresh_expires_an_inactive_streak(): void
    {
        $this->freezeTime();
        [, $enrollment] = $this->createStudentWithEnrollment('Streak Student', 'streak-refresh@example.test', 88301);
        DailyLog::create([
            'program_run_id' => $this->bootcampRun->id, 'enrollment_id' => $enrollment->id,
            'log_date' => now()->subDays(3)->toDateString(), 'hours_studied' => 2,
            'accomplishment_summary' => 'Completed study',
        ]);
        $enrollment->update(['current_streak_days' => 1, 'longest_streak_days' => 1]);
        $this->artisan('bunyan:refresh-streaks')->assertSuccessful();
        $this->assertSame(0, $enrollment->fresh()->current_streak_days);
        $this->assertSame(1, $enrollment->fresh()->longest_streak_days);
    }

    public function test_deactivated_mentor_cannot_award_points_through_the_bot(): void
    {
        [, $enrollment] = $this->createStudentWithEnrollment('Student', 'disabled-mentor@example.test', 88302);
        $this->mentor->update(['deactivated_at' => now()]);
        $this->sendSignedWebhook([
            'action' => 'award_peer_help', 'telegram_chat_id' => $this->mentor->telegram_chat_id,
            'enrollment_id' => $enrollment->id, 'help_context_unique_ref' => 'disabled-mentor',
            'note' => 'Peer help evidence',
        ])->assertForbidden();
        $this->assertDatabaseMissing('points_ledger', ['enrollment_id' => $enrollment->id]);
    }

    private function sendSignedWebhook(array $payload, string $idempotencyKey = ''): TestResponse
    {
        $path = 'api/internal/automation/telegram/webhook';
        $uri = '/'.$path;
        $body = json_encode($payload);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $idemp = $idempotencyKey ?: 'idemp_'.bin2hex(random_bytes(8));

        $payloadToSign = "v2.{$this->clientId}.{$timestamp}.{$nonce}.{$idemp}.POST.{$path}.{$body}";
        $signature = hash_hmac('sha256', $payloadToSign, $this->hmacSecret);

        return $this->call(
            method: 'POST',
            uri: $uri,
            parameters: [],
            cookies: [],
            files: [],
            server: [
                'HTTP_AUTHORIZATION' => "Bearer {$this->serviceToken}",
                'HTTP_X_CLIENT_ID' => $this->clientId,
                'HTTP_X_REQUEST_TIMESTAMP' => $timestamp,
                'HTTP_X_REQUEST_NONCE' => $nonce,
                'HTTP_X_SIGNATURE' => $signature,
                'HTTP_X_SIGNATURE_VERSION' => 'v2',
                'HTTP_IDEMPOTENCY_KEY' => $idemp,
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $body,
        );
    }

    private function createStudentWithEnrollment(string $name, string $email, int $chatId): array
    {
        $student = Student::create([
            'full_name' => $name,
            'email' => $email,
            'email_normalized' => strtolower($email),
            'telegram_chat_id' => $chatId,
            'telegram_linked_at' => now(),
        ]);

        $app = Application::create([
            'program_run_id' => $this->bootcampRun->id,
            'student_id' => $student->id,
            'form_version_id' => $this->formVersion->id,
            'status' => 'accepted',
            'attendance_status' => 'unverified',
            'email_verified_at' => now(),
            'applicant_snapshot_json' => [
                'full_name' => $name,
                'email' => $email,
            ],
            'answers_json' => ['q' => 'ans'],
        ]);

        $enrollment = BootcampEnrollment::create([
            'program_run_id' => $this->bootcampRun->id,
            'application_id' => $app->id,
            'current_stage_id' => $this->stage1->id,
            'academic_status' => 'active',
            'leave_status' => 'none',
            'cached_total_points' => 0,
            'current_streak_days' => 0,
            'longest_streak_days' => 0,
            'shields_remaining_in_stage' => 2,
        ]);

        return [$student, $enrollment, $app];
    }

    // ──────────────────────────────────────────────────────────────────
    // AUDIT-012: Operational Workflows
    // ──────────────────────────────────────────────────────────────────

    public function test_audit_012_student_task_submission_via_webhook(): void
    {
        [$student, $enrollment] = $this->createStudentWithEnrollment('أحمد الطالب', 'ahmed@example.com', 88001);

        $response = $this->sendSignedWebhook([
            'action' => 'submit_task',
            'telegram_chat_id' => 88001,
            'task_id' => $this->task1->id,
            'github_repo_url' => 'https://github.com/ahmed/data-structures',
            'commit_sha' => 'abc1234def5678',
            'explanation_text' => 'تم تطبيق خوارزميات الشجرة الثنائية ومصفوفة الأولويات.',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'version_number' => 1,
            'submission_status' => 'pending_review',
        ]);

        $this->assertDatabaseHas('task_submissions', [
            'enrollment_id' => $enrollment->id,
            'task_id' => $this->task1->id,
            'github_repo_url' => 'https://github.com/ahmed/data-structures',
            'status' => 'pending_review',
        ]);

        // Unlinked chat ID cannot submit
        $unlinkedResponse = $this->sendSignedWebhook([
            'action' => 'submit_task',
            'telegram_chat_id' => 99999999,
            'task_id' => $this->task1->id,
            'github_repo_url' => 'https://github.com/unknown/repo',
            'explanation_text' => 'محاولة اختراق',
        ]);
        $unlinkedResponse->assertStatus(403);
    }

    public function test_audit_012_student_daily_log_submission_via_webhook(): void
    {
        [$student, $enrollment] = $this->createStudentWithEnrollment('فاطمة المجدة', 'fatima@example.com', 88002);

        $response = $this->sendSignedWebhook([
            'action' => 'submit_daily_log',
            'telegram_chat_id' => 88002,
            'hours_studied' => 4.5,
            'summary' => 'قضيت اليوم في كتابة اختبارات الوحدة واستكشاف مشاكل التزامن.',
            'has_blocker' => true,
            'blocker_details' => 'مشكلة في إعدادات الاتصال بقاعدة البيانات.',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'current_streak_days' => 1,
        ]);

        $this->assertDatabaseHas('daily_logs', [
            'enrollment_id' => $enrollment->id,
            'hours_studied' => 4.5,
            'has_blocker' => true,
            'blocker_status' => 'open',
        ]);

        // Outbox blocker event was enqueued
        $this->assertDatabaseHas('automation_outbox', [
            'event_type' => 'student_blocker_reported',
        ]);
    }

    public function test_audit_012_session_attendance_recording_via_webhook_and_admin_route(): void
    {
        [$student, $enrollment] = $this->createStudentWithEnrollment('سعد الحاضر', 'saad@example.com', 88003);

        // 1. Student check-in via webhook
        $studentCheckin = $this->sendSignedWebhook([
            'action' => 'record_session_attendance',
            'telegram_chat_id' => 88003,
            'session_id' => $this->session1->id,
        ]);

        $studentCheckin->assertStatus(200);
        $studentCheckin->assertJson([
            'status' => 'success',
            'session_attendance_status' => 'present_live',
        ]);

        $this->assertDatabaseHas('session_attendances', [
            'session_id' => $this->session1->id,
            'enrollment_id' => $enrollment->id,
            'status' => 'present_live',
            'evidence_source' => 'bot_checkin',
        ]);

        // 2. Admin HTTP attendance route
        $this->actingAs($this->superAdmin);
        $adminResponse = $this->post(route('admin.bootcamp.sessions.attendance', $this->session1), [
            'enrollment_id' => $enrollment->id,
            'status' => 'excused_completed_summary',
            'evidence_source' => 'summary_submission',
        ]);

        $adminResponse->assertRedirect();
        $this->assertDatabaseHas('session_attendances', [
            'session_id' => $this->session1->id,
            'enrollment_id' => $enrollment->id,
            'status' => 'excused_completed_summary',
            'evidence_source' => 'summary_submission',
            'verified_by' => $this->superAdmin->id,
        ]);
    }

    public function test_audit_012_peer_help_award_via_webhook_and_admin_route(): void
    {
        [$student, $enrollment] = $this->createStudentWithEnrollment('خالد المعين', 'khaled@example.com', 88004);

        // 1. Authorized mentor awards peer help via webhook
        $response = $this->sendSignedWebhook([
            'action' => 'award_peer_help',
            'telegram_chat_id' => $this->mentor->telegram_chat_id,
            'enrollment_id' => $enrollment->id,
            'help_context_unique_ref' => 'msg_thread_991',
            'note' => 'مساعدة متميزة لزميله في حل تضارب Git.',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'points_delta' => 5,
        ]);

        $this->assertDatabaseHas('points_ledger', [
            'enrollment_id' => $enrollment->id,
            'reason_type' => 'peer_help_verified',
            'points_delta' => 5,
        ]);

        // Arbitrary student chat ID cannot award points
        $unauthorized = $this->sendSignedWebhook([
            'action' => 'award_peer_help',
            'telegram_chat_id' => 88004,
            'enrollment_id' => $enrollment->id,
            'help_context_unique_ref' => 'unauth_ref',
            'note' => 'محاولة غير مصرح بها',
        ]);
        $unauthorized->assertStatus(403);

        // 2. Admin HTTP peer help route
        $this->actingAs($this->superAdmin);
        $adminAward = $this->post(route('admin.bootcamp.enrollments.peer-help', $enrollment), [
            'note' => 'مساعدة زميل في كتابة اختبارات الوحدة.',
            'help_context_unique_ref' => 'admin_award_ref_02',
        ]);

        $adminAward->assertRedirect();
        $this->assertDatabaseHas('points_ledger', [
            'enrollment_id' => $enrollment->id,
            'idempotency_grant_key' => "peer_help:enroll_{$enrollment->id}:admin_award_ref_02",
        ]);
    }

    public function test_audit_012_telegram_kb_capture_with_role_authorization(): void
    {
        // 1. Authorized mentor captures technical QA
        $response = $this->sendSignedWebhook([
            'action' => 'capture_kb',
            'telegram_chat_id' => $this->mentor->telegram_chat_id,
            'question_or_title' => 'كيفية تهيئة الاتصال بقاعدة بيانات MySQL في بيئة Docker',
            'answer_markdown' => 'استخدم اسم خدمة docker-compose مع المنفذ 3306 وتحقق من شبكة docker.',
            'program_run_id' => $this->bootcampRun->id,
            'source_reference_url' => 'https://t.me/c/12345/678',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'status_name' => 'draft_from_telegram',
        ]);

        $this->assertDatabaseHas('knowledge_base_items', [
            'question_or_title' => 'كيفية تهيئة الاتصال بقاعدة بيانات MySQL في بيئة Docker',
            'status' => 'draft_from_telegram',
            'owner_user_id' => $this->mentor->id,
        ]);

        // 2. Unauthorized visitor/student is rejected
        $unauth = $this->sendSignedWebhook([
            'action' => 'capture_kb',
            'telegram_chat_id' => 12345678,
            'question_or_title' => 'سؤال غير مصرح به',
            'answer_markdown' => 'إجابة',
        ]);
        $unauth->assertStatus(403);
    }

    public function test_audit_012_program_run_lifecycle_status_update(): void
    {
        $this->actingAs($this->superAdmin);

        $draftRun = ProgramRun::create([
            'program_id' => $this->bootcampProgram->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-DRAFT-01',
            'cohort_title' => 'دفعة في طور الإعداد',
            'status' => 'draft',
        ]);

        // Update status to registration_open
        $response = $this->patch(route('admin.runs.status.update', $draftRun), [
            'status' => 'registration_open',
        ]);

        $response->assertRedirect();
        $draftRun->refresh();
        $this->assertSame('registration_open', $draftRun->status);

        // Transitioning to registration_open enqueued provision_drive_folders outbox event
        $this->assertDatabaseHas('automation_outbox', [
            'event_type' => 'provision_drive_folders',
            'aggregate_id' => $draftRun->id,
        ]);
    }

    // ──────────────────────────────────────────────────────────────────
    // AUDIT-018: Workspace Query Bounding & Eligibility Equivalence
    // ──────────────────────────────────────────────────────────────────

    public function test_audit_018_batch_stage_eligibility_equivalence_and_bounded_queries(): void
    {
        $progressionService = app(BootcampStageProgressionService::class);

        // Create 3 students with distinct outcomes:
        // Student A: passed project + attended session -> eligible
        [$studentA, $enrA] = $this->createStudentWithEnrollment('طالب أ مستوف', 'a@test.com', 88101);
        TaskSubmission::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'task_id' => $this->task1->id,
            'enrollment_id' => $enrA->id,
            'version_number' => 1,
            'github_repo_url' => 'https://github.com/a/project',
            'status' => 'approved',
            'submitted_at' => now(),
            'reviewed_at' => now(),
        ]);
        SessionAttendance::create([
            'program_run_id' => $this->bootcampRun->id,
            'session_id' => $this->session1->id,
            'enrollment_id' => $enrA->id,
            'status' => 'present_live',
            'evidence_source' => 'bot_checkin',
        ]);

        // Student B: passed project, but missed session -> ineligible
        [$studentB, $enrB] = $this->createStudentWithEnrollment('طالب ب ناقص جلسة', 'b@test.com', 88102);
        TaskSubmission::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'task_id' => $this->task1->id,
            'enrollment_id' => $enrB->id,
            'version_number' => 1,
            'github_repo_url' => 'https://github.com/b/project',
            'status' => 'approved',
            'submitted_at' => now(),
            'reviewed_at' => now(),
        ]);

        // Student C: attended session, but missed project -> ineligible
        [$studentC, $enrC] = $this->createStudentWithEnrollment('طالب ج ناقص مشروع', 'c@test.com', 88103);
        SessionAttendance::create([
            'program_run_id' => $this->bootcampRun->id,
            'session_id' => $this->session1->id,
            'enrollment_id' => $enrC->id,
            'status' => 'present_live',
            'evidence_source' => 'bot_checkin',
        ]);

        $enrollments = collect([$enrA, $enrB, $enrC]);

        // 1. Assert identical equivalence with individual checkStageEligibility
        $batchResults = $progressionService->batchCheckStageEligibility($enrollments);

        foreach ($enrollments as $enr) {
            $singleResult = $progressionService->checkStageEligibility($enr, $this->stage1);
            $this->assertSame($singleResult, $batchResults[$enr->id], "Batch eligibility for enrollment {$enr->id} must match single check exactly");
        }

        $this->assertTrue($batchResults[$enrA->id]['eligible']);
        $this->assertTrue($batchResults[$enrA->id]['projects_passed']);
        $this->assertTrue($batchResults[$enrA->id]['sessions_satisfied']);

        $this->assertFalse($batchResults[$enrB->id]['eligible']);
        $this->assertTrue($batchResults[$enrB->id]['projects_passed']);
        $this->assertFalse($batchResults[$enrB->id]['sessions_satisfied']);

        $this->assertFalse($batchResults[$enrC->id]['eligible']);
        $this->assertFalse($batchResults[$enrC->id]['projects_passed']);
        $this->assertTrue($batchResults[$enrC->id]['sessions_satisfied']);

        // 2. Assert bounded query count: batchCheckStageEligibility performs exactly 4 DB queries
        DB::enableQueryLog();
        DB::flushQueryLog();

        $progressionService->batchCheckStageEligibility($enrollments);

        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(4, $queryCount, 'Batch eligibility query count must be constant O(1)');

        // 3. Admin workspace loads successfully with paginated queues and batch eligibility
        $this->actingAs($this->superAdmin);
        $workspaceResponse = $this->get(route('admin.bootcamp.workspace', $this->bootcampRun));
        $workspaceResponse->assertStatus(200);
        $workspaceResponse->assertSee('طالب أ مستوف');
        $workspaceResponse->assertSee('مستوفٍ للشروط');
        $workspaceResponse->assertSee('غير مستوفٍ');
    }

    // ──────────────────────────────────────────────────────────────────
    // AUDIT-020: Certificate Verification Navigation & Code Lookup
    // ──────────────────────────────────────────────────────────────────

    public function test_audit_020_certificate_verification_navigation_and_lookup(): void
    {
        $certService = app(CertificateAndReviewService::class);

        [$student, $enrollment, $app] = $this->createStudentWithEnrollment('عمر الشهابي', 'omar@example.com', 88201);
        $enrollment->update(['academic_status' => 'completed_graduated']);

        // 1. Issue an active certificate
        $certActive = $certService->issueBootcampCertificate(
            enrollment: $enrollment,
            issuedByUserId: $this->superAdmin->id,
            finalProjectGithubUrl: 'https://github.com/omar/capstone',
            isProjectUrlPublic: true,
        );

        // 2. Issue and revoke another certificate
        [$student2, $enr2, $app2] = $this->createStudentWithEnrollment('ليلى الملغاة', 'layla@example.com', 88202);
        $enr2->update(['academic_status' => 'completed_graduated']);
        $certRevoked = $certService->issueBootcampCertificate(
            enrollment: $enr2,
            issuedByUserId: $this->superAdmin->id,
        );
        $certService->revokeCertificate($certRevoked, $this->superAdmin->id, 'إلغاء لخطأ مطبعي');

        // Test GET /verify index landing page
        $indexResponse = $this->get(route('public.certificates.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('التحقق من صحة وموثوقية الشهادات');

        // Test GET /verify?code=... redirects to /verify/{code}
        $searchResponse = $this->get(route('public.certificates.index', ['code' => $certActive->verification_code]));
        $searchResponse->assertRedirect(route('public.certificates.verify', $certActive->verification_code));

        // Test GET /verify/{code} with valid active certificate
        $activeResponse = $this->get(route('public.certificates.verify', $certActive->verification_code));
        $activeResponse->assertStatus(200);
        $activeResponse->assertSee('شهادة موثقة وفعّالة');
        $activeResponse->assertSee('عمر الشهابي');
        $activeResponse->assertSee($certActive->verification_code);

        // Test GET /verify/{code} with revoked certificate
        $revokedResponse = $this->get(route('public.certificates.verify', $certRevoked->verification_code));
        $revokedResponse->assertStatus(200);
        $revokedResponse->assertSee('شهادة مسحوبة / ملغاة رسميًا');
        $revokedResponse->assertSee('تاريخ سحب الشهادة');

        // Test GET /verify/{code} with invalid / nonexistent code renders graceful not-found view with search form
        $invalidResponse = $this->get(route('public.certificates.verify', 'BUN-INVALID-NONEXISTENT'));
        $invalidResponse->assertStatus(200);
        $invalidResponse->assertSee('لم يتم العثور على هذه الشهادة');
        $invalidResponse->assertSee('BUN-INVALID-NONEXISTENT');
        $invalidResponse->assertSee('إعادة الفحص');
    }
}
