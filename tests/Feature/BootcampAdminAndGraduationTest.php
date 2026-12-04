<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\UnverifiedGraduationException;
use App\Models\Application;
use App\Models\AutomationOutbox;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\BuddyPair;
use App\Models\Certificate;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\User;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Bootcamp\BuddySystemService;
use App\Services\Bootcamp\PointsLedgerService;
use App\Services\Bootcamp\TaskSubmissionReviewService;
use App\Services\Credentials\CertificateAndReviewService;
use App\Services\Knowledge\KnowledgeBaseService;
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class BootcampAdminAndGraduationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ProgramRun $bootcampRun;

    private BootcampStage $stage1;

    private CertificateAndReviewService $certificateService;

    private PointsLedgerService $pointsService;

    private BootcampStageProgressionService $progressionService;

    private TaskSubmissionReviewService $reviewService;

    private BuddySystemService $buddyService;

    private KnowledgeBaseService $kbService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SiteMetricsSeeder::class);

        $this->certificateService = app(CertificateAndReviewService::class);
        $this->pointsService = app(PointsLedgerService::class);
        $this->progressionService = app(BootcampStageProgressionService::class);
        $this->reviewService = app(TaskSubmissionReviewService::class);
        $this->buddyService = app(BuddySystemService::class);
        $this->kbService = app(KnowledgeBaseService::class);

        $this->admin = User::create([
            'name' => 'مشرف المعسكر',
            'email' => 'admin-'.uniqid().'@bunyan.team',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bootcamp-fs-'.uniqid(),
            'title' => 'معسكر هندسة البرمجيات المتكاملة',
            'short_description' => 'معسكر مكثف',
            'full_content' => 'محتوى معسكر متقدم',
            'created_by' => $this->admin->id,
        ]);

        $this->bootcampRun = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-RUN-'.uniqid(),
            'cohort_title' => 'الدفعة الأولى',
            'status' => 'ongoing',
            'timezone_name' => 'Asia/Damascus',
            'study_day_cutoff_hour' => 4,
            'telegram_group_id' => -1001122334455,
        ]);

        $formVer = ProgramFormVersion::create([
            'program_run_id' => $this->bootcampRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $this->bootcampRun->update(['active_form_version_id' => $formVer->id]);

        $this->stage1 = BootcampStage::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_number' => 1,
            'title' => 'المرحلة الختامية: مشروع التخرج المتكامل',
            'starts_at' => now()->subWeeks(2),
            'ends_at' => now()->addWeeks(2),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);
    }

    private function createStudentAndEnroll(string $name): BootcampEnrollment
    {
        $student = Student::create([
            'full_name' => $name,
            'email' => 'student-'.uniqid().'@example.com',
            'phone' => '+9639'.fake()->numerify('########'),
            'telegram_chat_id' => fake()->numberBetween(100000, 999999),
        ]);

        $app = Application::create([
            'program_run_id' => $this->bootcampRun->id,
            'form_version_id' => $this->bootcampRun->active_form_version_id,
            'student_id' => $student->id,
            'applicant_snapshot_json' => ['full_name' => $name, 'email' => $student->email],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        return $this->progressionService->enrollAcceptedApplicant($app, $this->admin->id, $this->admin->id);
    }

    /**
     * 1. Bootcamp Graduation Certificate Guard & Public Opt-In Privacy.
     */
    public function test_bootcamp_graduation_certificate_guard_and_public_opt_in_privacy(): void
    {
        $enrollment = $this->createStudentAndEnroll('زينب البكري');
        $student = $enrollment->application->student;

        // Even with 500 points, issuance MUST be rejected if academic_status is 'active'
        $this->pointsService->grantPoints(
            enrollment: $enrollment,
            pointsDelta: 500,
            reasonType: 'peer_help_verified',
            idempotencyGrantKey: 'test_cert_points_'.uniqid(),
            note: 'نقاط مساعدة الزملاء',
            actorUserId: $this->admin->id
        );

        $this->assertSame(500, (int) $enrollment->fresh()->cached_total_points);
        $this->assertSame('active', $enrollment->fresh()->academic_status);

        $this->expectException(UnverifiedGraduationException::class);
        $this->certificateService->issueBootcampCertificate(
            enrollment: $enrollment,
            issuedByUserId: $this->admin->id,
            finalProjectGithubUrl: 'https://github.com/bunyan/student-capstone',
            isProjectUrlPublic: false
        );
    }

    /**
     * 1B. Graduated student gets certificate and verified review badge.
     */
    public function test_graduated_student_receives_certificate_with_privacy_and_earns_review_badge(): void
    {
        $enrollment = $this->createStudentAndEnroll('طارق المحمود');
        $student = $enrollment->application->student;

        // Pass stage 1 (which is the only and final stage, so passing graduates the student)
        $this->progressionService->transitionEnrollmentStage(
            enrollment: $enrollment,
            currentStage: $this->stage1,
            decision: 'passed',
            decidedByUserId: $this->admin->id,
            reason: 'اجتاز متطلبات مشروع التخرج بامتياز'
        );

        $freshEnrollment = $enrollment->fresh();
        $this->assertSame('completed_graduated', $freshEnrollment->academic_status);
        $this->assertNotNull($freshEnrollment->graduated_at);

        // Issue certificate with isProjectUrlPublic = false (default)
        $certPrivate = $this->certificateService->issueBootcampCertificate(
            enrollment: $freshEnrollment,
            issuedByUserId: $this->admin->id,
            finalProjectGithubUrl: 'https://github.com/tariq/bunyan-capstone',
            isProjectUrlPublic: false
        );

        $this->assertStringStartsWith('BUN-BC-', $certPrivate->verification_code);
        $this->assertFalse($certPrivate->is_project_url_public);
        $this->assertSame('bootcamp_completion', $certPrivate->certificate_type);

        // Verification payload must hide the GitHub project URL when not public
        $payloadPrivate = $this->certificateService->getPublicVerificationPayload($certPrivate->verification_code);
        $this->assertNull($payloadPrivate['final_project_github_url']);
        $this->assertSame('طارق المحمود', $payloadPrivate['recipient_name_on_certificate']);

        // When is_project_url_public = true, verification payload exposes the GitHub project URL
        $certPrivate->update(['is_project_url_public' => true]);
        $payloadPublic = $this->certificateService->getPublicVerificationPayload($certPrivate->verification_code);
        $this->assertSame('https://github.com/tariq/bunyan-capstone', $payloadPublic['final_project_github_url']);

        // Now submit a verified review for this bootcamp run -> must award 'bootcamp_graduate' badge!
        $tokenData = $this->certificateService->requestReviewToken($student->email, $this->bootcampRun->id);
        $review = $this->certificateService->submitVerifiedReview(
            plainToken: $tokenData['plain_token'],
            programRunId: $this->bootcampRun->id,
            rating: 5,
            comment: 'تجربة برمجية استثنائية ونقلة نوعية في تفكيري المعماري وهندسة النظم.'
        );

        $this->assertSame('bootcamp_graduate', $review->verified_badge_type);
        $this->assertSame(5, $review->rating);
        $this->assertSame($this->bootcampRun->id, $review->program_run_id);
    }

    /**
     * 2. Admin Bootcamp Workspace & Operations Endpoints.
     */
    public function test_admin_bootcamp_workspace_and_operations_endpoints(): void
    {
        $this->actingAs($this->admin);

        $enrollment = $this->createStudentAndEnroll('سارة الحسن');

        // 2.1 View Workspace
        $response = $this->get(route('admin.bootcamp.workspace', $this->bootcampRun));
        $response->assertOk();
        $response->assertSee('المرحلة الختامية: مشروع التخرج المتكامل');
        $response->assertSee('سارة الحسن');

        // 2.2 Create Stage via Endpoint
        $stageResponse = $this->post(route('admin.bootcamp.stages.store', $this->bootcampRun), [
            'stage_number' => 2,
            'title' => 'المرحلة المتقدمة: معمارية الخدمات المصغرة',
            'description' => 'تطوير الخدمات الموزعة',
            'starts_at' => now()->addWeeks(3)->toDateTimeString(),
            'ends_at' => now()->addWeeks(6)->toDateTimeString(),
            'shield_refill_quota' => 3,
            'is_published' => true,
        ]);
        $stageResponse->assertRedirect();
        $newStage = BootcampStage::where('program_run_id', $this->bootcampRun->id)
            ->where('stage_number', 2)
            ->firstOrFail();
        $this->assertSame('المرحلة المتقدمة: معمارية الخدمات المصغرة', $newStage->title);

        // 2.3 Create Task via Endpoint
        $taskResponse = $this->post(route('admin.bootcamp.tasks.store', $newStage), [
            'title' => 'مشروع التصفية للمرحلة 2',
            'description' => 'بناء مسار الأحداث الموزع',
            'acceptance_criteria' => 'إنجاز اختبارات التكامل',
            'is_mandatory_stage_project' => 1,
            'base_points_reward' => 40,
            'improvement_points_reward' => 15,
            'deadline_at' => now()->addWeeks(5)->toDateTimeString(),
        ]);
        $taskResponse->assertRedirect();
        $newTask = StageTask::where('stage_id', $newStage->id)->firstOrFail();
        $this->assertSame('مشروع التصفية للمرحلة 2', $newTask->title);

        // 2.4 Create Session via Endpoint
        $sessionResponse = $this->post(route('admin.bootcamp.sessions.store', $newStage), [
            'title' => 'ورشة نقاش معمارية Event-Driven',
            'scheduled_at' => now()->addWeeks(4)->toDateTimeString(),
            'meeting_url' => 'https://meet.google.com/bunyan-event-session',
        ]);
        $sessionResponse->assertRedirect();
        $newSession = StageSession::where('stage_id', $newStage->id)->firstOrFail();
        $this->assertSame('https://meet.google.com/bunyan-event-session', $newSession->meeting_url);

        // 2.5 Submit Task & Review via Endpoint
        $submission = $this->reviewService->submitTaskSolution(
            enrollment: $enrollment,
            task: $newTask,
            githubRepoUrl: 'https://github.com/sara/event-driven-arch',
            commitSha: 'abcdef1234567890abcdef1234567890abcdef12',
            explanationText: 'تم استيفاء جميع الشروط'
        );

        $reviewResponse = $this->post(route('admin.bootcamp.submissions.review', $submission), [
            'decision_status' => 'approved',
            'feedback_text' => 'عمل متقن وتصميم نظيف جداً',
        ]);
        $reviewResponse->assertRedirect();
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertSame(40, (int) $enrollment->fresh()->cached_total_points);

        // 2.6 Transition Student Stage via Endpoint
        $transResponse = $this->post(route('admin.bootcamp.enrollments.stage-transition', $enrollment), [
            'decision' => 'passed',
            'reason' => 'اجتازت المرحلة 1 وتأهلت للمرحلة 2',
        ]);
        $transResponse->assertRedirect();
        $this->assertSame($newStage->id, $enrollment->fresh()->current_stage_id);

        // 2.7 Create Buddy Pair via Endpoint
        $enrollmentB = $this->createStudentAndEnroll('خالد النجار');
        $buddyResponse = $this->post(route('admin.bootcamp.buddy-pairs.store', $this->bootcampRun), [
            'enrollment_a_id' => $enrollment->id,
            'enrollment_b_id' => $enrollmentB->id,
        ]);
        $buddyResponse->assertRedirect();
        $pair = BuddyPair::where('program_run_id', $this->bootcampRun->id)
            ->where('status', 'active')
            ->firstOrFail();
        $this->assertNotNull($pair);

        // 2.8 Approve Knowledge Base Item via Endpoint
        $kbItem = $this->kbService->captureDraftFromTelegram(
            documentedByUserId: $this->admin->id,
            questionOrTitle: 'حل مشكلة إقفال الصفوف في MySQL 8.4',
            answerMarkdown: 'عند تنفيذ التحديثات المتزامنة احرص على استخدام lockForUpdate داخل Transaction.',
            programId: $this->bootcampRun->program_id,
            programRunId: $this->bootcampRun->id
        );

        $kbResponse = $this->post(route('admin.bootcamp.kb.approve', $kbItem), [
            'visibility_scope' => 'public_bot_and_web',
        ]);
        $kbResponse->assertRedirect();
        $this->assertSame('approved_published', $kbItem->fresh()->status);
        $this->assertSame('public_bot_and_web', $kbItem->fresh()->visibility_scope);
    }

    /**
     * 3. Weekly Leaderboard Console Command.
     */
    public function test_publish_weekly_leaderboards_command(): void
    {
        $enrollment1 = $this->createStudentAndEnroll('أنس الشامي');
        $enrollment2 = $this->createStudentAndEnroll('ميساء العلي');

        $this->pointsService->grantPoints(
            enrollment: $enrollment1,
            pointsDelta: 80,
            reasonType: 'peer_help_verified',
            idempotencyGrantKey: 'cmd_points_1_'.uniqid(),
            note: 'مشروع متميز',
            actorUserId: $this->admin->id
        );

        $this->pointsService->grantPoints(
            enrollment: $enrollment2,
            pointsDelta: 50,
            reasonType: 'peer_help_verified',
            idempotencyGrantKey: 'cmd_points_2_'.uniqid(),
            note: 'مساعدة زميل في المعسكر',
            actorUserId: $this->admin->id
        );

        // Run artisan command
        $exitCode = Artisan::call('bunyan:publish-weekly-leaderboards');
        $this->assertSame(0, $exitCode);

        // Verify outbox event enqueued
        $outboxEvent = AutomationOutbox::where('event_type', 'publish_weekly_leaderboard_to_telegram')
            ->where('aggregate_type', 'program_run')
            ->where('aggregate_id', $this->bootcampRun->id)
            ->first();

        $this->assertNotNull($outboxEvent, 'Outbox event for weekly leaderboard must be enqueued.');
        $payload = $outboxEvent->payload_json;

        $this->assertSame($this->bootcampRun->id, $payload['program_run_id']);
        $this->assertSame($this->bootcampRun->telegram_group_id, $payload['telegram_group_id']);
        $this->assertIsArray($payload['leaderboard']);
        $this->assertNotEmpty($payload['leaderboard']);
        $this->assertStringContainsString('صدارة الأسبوع', $payload['telegram_text_ar']);
        $this->assertStringContainsString('أنس الشامي', $payload['telegram_text_ar']);
        $this->assertStringContainsString('80', $payload['telegram_text_ar']);
    }
}
