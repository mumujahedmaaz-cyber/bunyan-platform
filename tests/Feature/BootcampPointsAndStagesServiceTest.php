<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ActiveBuddyMembership;
use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\BuddyPair;
use App\Models\PointsLedger;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\SessionAttendance;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\User;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Bootcamp\PointsLedgerService;
use App\Services\Bootcamp\TaskSubmissionReviewService;
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BootcampPointsAndStagesServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ProgramRun $run;

    private BootcampStage $stage1;

    private BootcampStage $stage2;

    private PointsLedgerService $pointsService;

    private TaskSubmissionReviewService $reviewService;

    private BootcampStageProgressionService $progressionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SiteMetricsSeeder::class);

        $this->pointsService = app(PointsLedgerService::class);
        $this->reviewService = app(TaskSubmissionReviewService::class);
        $this->progressionService = app(BootcampStageProgressionService::class);

        $this->admin = User::create([
            'name' => 'Mentor Lead',
            'email' => 'lead-'.uniqid().'@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bootcamp-eng-'.uniqid(),
            'title' => 'معسكر هندسة البرمجيات',
            'short_description' => 'معسكر مكثف',
            'full_content' => 'محتوى كامل',
            'created_by' => $this->admin->id,
        ]);

        $this->run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-ENG-'.uniqid(),
            'cohort_title' => 'الدفعة الشاملة',
            'status' => 'ongoing',
            'timezone_name' => 'Asia/Damascus',
            'telegram_group_id' => -100987654321,
        ]);

        $formVer = ProgramFormVersion::create([
            'program_run_id' => $this->run->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $this->run->update(['active_form_version_id' => $formVer->id]);

        $this->stage1 = BootcampStage::create([
            'program_run_id' => $this->run->id,
            'stage_number' => 1,
            'title' => 'المرحلة 1: الأساسيات',
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->addDays(4),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);

        $this->stage2 = BootcampStage::create([
            'program_run_id' => $this->run->id,
            'stage_number' => 2,
            'title' => 'المرحلة 2: التطوير المتقدم',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(19),
            'shield_refill_quota' => 1,
            'is_published' => true,
        ]);
    }

    private function createEnrollment(string $studentName): BootcampEnrollment
    {
        $student = Student::create([
            'full_name' => $studentName,
            'email' => 'student-'.uniqid().'@example.com',
            'phone' => '+9639'.fake()->numerify('########'),
            'telegram_chat_id' => fake()->numberBetween(100000, 999999),
        ]);

        $app = Application::create([
            'program_run_id' => $this->run->id,
            'form_version_id' => $this->run->active_form_version_id,
            'student_id' => $student->id,
            'applicant_snapshot_json' => ['full_name' => $studentName],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        return $this->progressionService->enrollAcceptedApplicant($app, $this->admin->id, $this->admin->id);
    }

    /**
     * 1. Task submission versioning, improvement bonus & anti-double-reward.
     */
    public function test_task_submission_versioning_improvement_bonus_and_anti_double_reward(): void
    {
        $enrollment = $this->createEnrollment('عمر الفاروق');

        $task = StageTask::create([
            'program_run_id' => $this->run->id,
            'stage_id' => $this->stage1->id,
            'title' => 'مشروع متجر إلكتروني',
            'description' => 'تنفيذ منطق السلة والطلبات',
            'acceptance_criteria' => 'تغطية الاختبارات 80%',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 10,
            'improvement_points_reward' => 5,
            'deadline_at' => now()->addDays(3),
        ]);

        // Step 1: Version 1 submitted -> mentor requests changes -> 0 points granted
        $sub1 = $this->reviewService->submitTaskSolution(
            enrollment: $enrollment,
            task: $task,
            githubRepoUrl: 'https://github.com/omar/task-cart-v1',
            commitSha: 'commit-sha-v1',
            explanationText: 'شرح أولي للحل المتبع في السلة'
        );
        $this->assertEquals(1, $sub1->version_number);
        $this->assertEquals('pending_review', $sub1->status);

        // Submitting again while pending updates in place without bumping version
        $sub1Updated = $this->reviewService->submitTaskSolution(
            enrollment: $enrollment,
            task: $task,
            githubRepoUrl: 'https://github.com/omar/task-cart-v1-patch',
            commitSha: 'commit-sha-v1-patch',
            explanationText: 'تحديث الشرح قبل مراجعة المرشد'
        );
        $this->assertEquals($sub1->id, $sub1Updated->id);
        $this->assertEquals(1, $sub1Updated->version_number);

        // Mentor reviews and requests changes
        $review1 = $this->reviewService->reviewSubmission(
            submission: $sub1Updated,
            reviewerUserId: $this->admin->id,
            decisionStatus: 'changes_requested',
            feedbackText: 'يرجى إصلاح التعامل مع الكميات السالبة'
        );
        $this->assertEmpty($review1['ledger_entries']);
        $this->assertEquals('changes_requested', $review1['submission']->status);
        $enrollment->refresh();
        $this->assertEquals(0, $enrollment->cached_total_points);

        // Step 2: Version 2 submitted after changes requested -> mentor approves -> +10 base + 5 improvement = 15 total
        $sub2 = $this->reviewService->submitTaskSolution(
            enrollment: $enrollment,
            task: $task,
            githubRepoUrl: 'https://github.com/omar/task-cart-v2',
            commitSha: 'commit-sha-v2',
            explanationText: 'تم تصحيح التحقق من الكميات وإضافة اختبار وحدة'
        );
        $this->assertEquals(2, $sub2->version_number);

        $review2 = $this->reviewService->reviewSubmission(
            submission: $sub2,
            reviewerUserId: $this->admin->id,
            decisionStatus: 'approved',
            feedbackText: 'عمل رائع، تم قبول الحل مع مكافأة التحسين'
        );

        $this->assertCount(2, $review2['ledger_entries']);
        $this->assertEquals(10, $review2['ledger_entries'][0]->points_delta);
        $this->assertEquals('stage_project_approved', $review2['ledger_entries'][0]->reason_type);
        $this->assertEquals(5, $review2['ledger_entries'][1]->points_delta);
        $this->assertEquals('task_improvement_approved', $review2['ledger_entries'][1]->reason_type);

        $enrollment->refresh();
        $this->assertEquals(15, $enrollment->cached_total_points);

        // Step 3: Student submits Version 3 (e.g. extra polish) -> approved with distinction -> 0 extra base and 0 extra improvement
        $sub3 = $this->reviewService->submitTaskSolution(
            enrollment: $enrollment,
            task: $task,
            githubRepoUrl: 'https://github.com/omar/task-cart-v3',
            commitSha: 'commit-sha-v3',
            explanationText: 'تحسين إضافي في سرعة الاستعلامات'
        );
        $this->assertEquals(3, $sub3->version_number);

        $review3 = $this->reviewService->reviewSubmission(
            submission: $sub3,
            reviewerUserId: $this->admin->id,
            decisionStatus: 'approved_distinction',
            feedbackText: 'ممتاز جداً مع مرتبة الشرف'
        );

        $this->assertCount(2, $review3['ledger_entries']);
        $enrollment->refresh();
        // Cached total points must strictly remain 15, no double rewards
        $this->assertEquals(15, $enrollment->cached_total_points);
        $this->assertEquals(2, PointsLedger::where('enrollment_id', $enrollment->id)->count());
    }

    /**
     * 2. Ledger reversal & timezone-aware weekly leaderboard.
     */
    public function test_ledger_reversal_and_timezone_aware_weekly_leaderboard(): void
    {
        $studentA = $this->createEnrollment('طالب أ (أحمد)');
        $studentB = $this->createEnrollment('طالب ب (بشار)');

        // Student A earns +20 points 8 days ago (last cohort week) and +10 points today (current cohort week)
        $this->pointsService->grantPoints(
            enrollment: $studentA,
            pointsDelta: 20,
            reasonType: 'peer_help_verified',
            idempotencyGrantKey: 'A_OLD_WEEK',
            note: 'مساعدة زميل في الأسبوع الماضي',
            actorUserId: $this->admin->id,
            effectiveAt: now()->subDays(8),
        );

        $this->pointsService->grantPoints(
            enrollment: $studentA,
            pointsDelta: 10,
            reasonType: 'peer_help_verified',
            idempotencyGrantKey: 'A_CURR_WEEK',
            note: 'مساعدة زميل في الأسبوع الحالي',
            actorUserId: $this->admin->id,
            effectiveAt: now(),
        );

        $studentA->refresh();
        $this->assertEquals(30, $studentA->cached_total_points);

        // Student B is new and earns +15 points today (current cohort week)
        $entryB = $this->pointsService->grantPoints(
            enrollment: $studentB,
            pointsDelta: 15,
            reasonType: 'peer_help_verified',
            idempotencyGrantKey: 'B_CURR_WEEK',
            note: 'نشاط متميز هذا الأسبوع',
            actorUserId: $this->admin->id,
            effectiveAt: now(),
        );

        $studentB->refresh();
        $this->assertEquals(15, $studentB->cached_total_points);

        // Leaderboard check: Student B (15 weekly points) must rank #1 over Student A (10 weekly points)
        $leaderboard = $this->pointsService->getWeeklyLeaderboard($this->run);

        $this->assertGreaterThanOrEqual(2, $leaderboard->count());
        $first = $leaderboard->first();
        $second = $leaderboard->get(1);

        $this->assertEquals($studentB->id, $first['enrollment_id']);
        $this->assertEquals(15, $first['weekly_points']);
        $this->assertEquals(15, $first['cached_total_points']);

        $this->assertEquals($studentA->id, $second['enrollment_id']);
        $this->assertEquals(10, $second['weekly_points']);
        $this->assertEquals(30, $second['cached_total_points']);

        // Reversal check: Reverse Student B's entry -> cached_total_points = 0, weekly_points = 0
        $reversal = $this->pointsService->reverseLedgerEntry(
            originalEntry: $entryB,
            actorUserId: $this->admin->id,
            justification: 'تصحيح خطأ إدخال بالنقاط'
        );
        $this->assertEquals(-15, $reversal->points_delta);

        $studentB->refresh();
        $this->assertEquals(0, $studentB->cached_total_points);

        $leaderboardAfter = $this->pointsService->getWeeklyLeaderboard($this->run);
        $firstAfter = $leaderboardAfter->first();
        $this->assertEquals($studentA->id, $firstAfter['enrollment_id']);
        $this->assertEquals(10, $firstAfter['weekly_points']);
    }

    /**
     * 3. Stage eligibility, promotion (with shield refill) & elimination (with buddy pair cleanup).
     */
    public function test_stage_eligibility_promotion_and_elimination_with_buddy_pair_cleanup(): void
    {
        $student1 = $this->createEnrollment('فادي العلي');
        $student2 = $this->createEnrollment('كريم الحموي');

        // Create a mandatory stage project and a live stage session in Stage 1
        $project = StageTask::create([
            'program_run_id' => $this->run->id,
            'stage_id' => $this->stage1->id,
            'title' => 'مشروع المرحلة الأولى الأساسي',
            'description' => 'متطلب تصفية',
            'acceptance_criteria' => 'معايير الإنجاز',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 20,
            'deadline_at' => now()->addDays(2),
        ]);

        $session = StageSession::create([
            'program_run_id' => $this->run->id,
            'stage_id' => $this->stage1->id,
            'title' => 'جلسة نقاش معمارية البرمجيات',
            'scheduled_at' => now()->subDay(),
        ]);

        // Form an active buddy pair between Student 1 and Student 2
        $lowId = min($student1->id, $student2->id);
        $highId = max($student1->id, $student2->id);

        $pair = BuddyPair::create([
            'program_run_id' => $this->run->id,
            'enrollment_low_id' => $lowId,
            'enrollment_high_id' => $highId,
            'status' => 'active',
            'started_at' => now()->subDays(5),
        ]);

        ActiveBuddyMembership::create([
            'enrollment_id' => $lowId,
            'program_run_id' => $this->run->id,
            'buddy_pair_id' => $pair->id,
            'member_slot' => 'low',
        ]);

        ActiveBuddyMembership::create([
            'enrollment_id' => $highId,
            'program_run_id' => $this->run->id,
            'buddy_pair_id' => $pair->id,
            'member_slot' => 'high',
        ]);

        // Student 1 satisfies both requirements: submits project (approved) and attends session
        $sub = $this->reviewService->submitTaskSolution(
            enrollment: $student1,
            task: $project,
            githubRepoUrl: 'https://github.com/fadi/stage-project',
            explanationText: 'شرح تسليم المشروع الإلزامي'
        );
        $this->reviewService->reviewSubmission($sub, $this->admin->id, 'approved', 'مقبول');

        SessionAttendance::create([
            'program_run_id' => $this->run->id,
            'session_id' => $session->id,
            'enrollment_id' => $student1->id,
            'status' => 'present_live',
            'evidence_source' => 'bot_checkin',
        ]);

        $eligibility1 = $this->progressionService->checkStageEligibility($student1, $this->stage1);
        $this->assertTrue($eligibility1['eligible']);
        $this->assertTrue($eligibility1['projects_passed']);
        $this->assertTrue($eligibility1['sessions_satisfied']);

        // Student 2 missed the project
        $eligibility2 = $this->progressionService->checkStageEligibility($student2, $this->stage1);
        $this->assertFalse($eligibility2['eligible']);
        $this->assertFalse($eligibility2['projects_passed']);
        $this->assertContains($project->id, $eligibility2['missing_tasks']);

        // Promote Student 1 to Stage 2
        $promoted1 = $this->progressionService->transitionEnrollmentStage(
            enrollment: $student1,
            currentStage: $this->stage1,
            decision: 'passed',
            decidedByUserId: $this->admin->id,
            reason: 'استوفى كافة الشروط وتأهل للمرحلة الثانية'
        );

        $this->assertEquals($this->stage2->id, $promoted1->current_stage_id);
        $this->assertEquals('active', $promoted1->academic_status);
        $this->assertEquals(1, $promoted1->shields_remaining_in_stage); // Stage 2 quota is 1
        $this->assertDatabaseHas('enrollment_stage_progress', [
            'enrollment_id' => $student1->id,
            'stage_id' => $this->stage2->id,
            'status' => 'in_progress',
        ]);

        // Eliminate Student 2 -> status = 'eliminated', buddy pair ended, active memberships dissolved
        $eliminated2 = $this->progressionService->transitionEnrollmentStage(
            enrollment: $student2,
            currentStage: $this->stage1,
            decision: 'failed_eliminated',
            decidedByUserId: $this->admin->id,
            reason: 'لم يسلّم المشروع الإلزامي في الموعد المحدد'
        );

        $this->assertEquals('eliminated', $eliminated2->academic_status);
        $this->assertNotNull($eliminated2->eliminated_at);

        $pair->refresh();
        $this->assertEquals('ended', $pair->status);
        $this->assertNotNull($pair->ended_at);
        $this->assertEquals('Member eliminated at stage filter', $pair->ended_reason);

        // Active memberships must be completely deleted
        $this->assertEquals(0, ActiveBuddyMembership::where('buddy_pair_id', $pair->id)->count());

        // Outbox event enqueued for eliminated student
        $this->assertDatabaseHas('automation_outbox', [
            'event_type' => 'bootcamp_student_eliminated',
            'aggregate_id' => $student2->id,
        ]);
    }
}
