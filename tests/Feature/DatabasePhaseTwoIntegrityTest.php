<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ActiveBuddyMembership;
use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\BuddyPair;
use App\Models\Certificate;
use App\Models\EnrollmentStageProgress;
use App\Models\PointsLedger;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\TaskSubmission;
use App\Models\User;
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabasePhaseTwoIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Program $bootcampProgram;

    private ProgramRun $run1;

    private ProgramRun $run2;

    private BootcampStage $stage1Run1;

    private BootcampStage $stage2Run1;

    private BootcampStage $stage1Run2;

    private Student $studentA;

    private Student $studentB;

    private Application $appA;

    private Application $appB;

    private BootcampEnrollment $enrollmentA;

    private BootcampEnrollment $enrollmentB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SiteMetricsSeeder::class);

        $this->admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin-'.uniqid().'@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->bootcampProgram = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bootcamp-p2-'.uniqid(),
            'title' => 'معسكر البرمجة - المرحلة الثانية',
            'short_description' => 'وصف المعسكر',
            'full_content' => 'محتوى كامل للمعسكر',
            'created_by' => $this->admin->id,
        ]);

        $this->run1 = ProgramRun::create([
            'program_id' => $this->bootcampProgram->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-P2-1-'.uniqid(),
            'cohort_title' => 'الدفعة الأولى',
            'status' => 'ongoing',
        ]);

        $this->run2 = ProgramRun::create([
            'program_id' => $this->bootcampProgram->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-P2-2-'.uniqid(),
            'cohort_title' => 'الدفعة الثانية',
            'status' => 'ongoing',
        ]);

        $formVer1 = ProgramFormVersion::create([
            'program_run_id' => $this->run1->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);

        $this->run1->update(['active_form_version_id' => $formVer1->id]);

        $this->stage1Run1 = BootcampStage::create([
            'program_run_id' => $this->run1->id,
            'stage_number' => 1,
            'title' => 'المرحلة 1 - الدفعة 1',
            'starts_at' => now(),
            'ends_at' => now()->addWeeks(2),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);

        $this->stage2Run1 = BootcampStage::create([
            'program_run_id' => $this->run1->id,
            'stage_number' => 2,
            'title' => 'المرحلة 2 - الدفعة 1',
            'starts_at' => now()->addWeeks(2),
            'ends_at' => now()->addWeeks(4),
            'shield_refill_quota' => 1,
            'is_published' => true,
        ]);

        $this->stage1Run2 = BootcampStage::create([
            'program_run_id' => $this->run2->id,
            'stage_number' => 1,
            'title' => 'المرحلة 1 - الدفعة 2',
            'starts_at' => now(),
            'ends_at' => now()->addWeeks(2),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);

        $this->studentA = Student::create([
            'full_name' => 'أحمد العلي',
            'email' => 'ahmad-'.uniqid().'@example.com',
            'phone' => '+963911111111',
            'telegram_chat_id' => 10001,
            'telegram_username_cached' => 'ahmad_dev',
        ]);

        $this->studentB = Student::create([
            'full_name' => 'سامر السالم',
            'email' => 'samer-'.uniqid().'@example.com',
            'phone' => '+963922222222',
            'telegram_chat_id' => 10002,
            'telegram_username_cached' => 'samer_dev',
        ]);

        $this->appA = Application::create([
            'program_run_id' => $this->run1->id,
            'form_version_id' => $formVer1->id,
            'student_id' => $this->studentA->id,
            'applicant_snapshot_json' => ['full_name' => 'أحمد العلي'],
            'answers_json' => ['q1' => 'yes'],
            'email_verified_at' => now(),
            'status' => 'accepted',
            'status_updated_at' => now(),
        ]);

        $this->appB = Application::create([
            'program_run_id' => $this->run1->id,
            'form_version_id' => $formVer1->id,
            'student_id' => $this->studentB->id,
            'applicant_snapshot_json' => ['full_name' => 'سامر السالم'],
            'answers_json' => ['q1' => 'yes'],
            'email_verified_at' => now(),
            'status' => 'accepted',
            'status_updated_at' => now(),
        ]);

        $this->enrollmentA = BootcampEnrollment::create([
            'program_run_id' => $this->run1->id,
            'application_id' => $this->appA->id,
            'current_stage_id' => $this->stage1Run1->id,
            'academic_status' => 'active',
            'shields_remaining_in_stage' => 2,
        ]);

        $this->enrollmentB = BootcampEnrollment::create([
            'program_run_id' => $this->run1->id,
            'application_id' => $this->appB->id,
            'current_stage_id' => $this->stage1Run1->id,
            'academic_status' => 'active',
            'shields_remaining_in_stage' => 2,
        ]);
    }

    /**
     * Group 1: Cross-run stage enrollment rejection and cross-student certificate enrollment rejection.
     */
    public function test_group_one_cross_run_and_cross_student_enrollment_rejections(): void
    {
        $studentC = Student::create([
            'full_name' => 'خالد النور',
            'email' => 'khaled-'.uniqid().'@example.com',
            'phone' => '+963933333333',
        ]);

        $appC = Application::create([
            'program_run_id' => $this->run1->id,
            'form_version_id' => $this->run1->active_form_version_id,
            'student_id' => $studentC->id,
            'applicant_snapshot_json' => ['full_name' => 'خالد النور'],
            'answers_json' => ['q1' => 'ok'],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        // 1. Cross-run stage enrollment must be rejected by fk_enroll_current_stage_run
        $crossRunStageRejected = false;
        try {
            BootcampEnrollment::create([
                'program_run_id' => $this->run1->id,
                'application_id' => $appC->id,
                'current_stage_id' => $this->stage1Run2->id, // Belongs to Run 2, while application and enrollment belong to Run 1!
                'academic_status' => 'active',
            ]);
        } catch (QueryException $e) {
            $crossRunStageRejected = true;
            $this->assertStringContainsString('fk_enroll_current_stage_run', $e->getMessage());
        }
        $this->assertTrue($crossRunStageRejected, 'Expected cross-run stage assignment to be rejected by fk_enroll_current_stage_run');

        // 2. Cross-student certificate enrollment mismatch must be rejected by fk_cert_enrollment_exact_match
        $crossStudentCertRejected = false;
        try {
            Certificate::create([
                'verification_code' => 'CERT-MISMATCH-'.uniqid(),
                'program_run_id' => $this->run1->id,
                'student_id' => $this->studentA->id,
                'application_id' => $this->appA->id, // Student A
                'enrollment_id' => $this->enrollmentB->id, // Belongs to Student B!
                'certificate_type' => 'bootcamp_completion',
                'status' => 'active',
                'recipient_name_on_certificate' => $this->studentA->full_name,
                'issued_by' => $this->admin->id,
                'issued_at' => now(),
            ]);
        } catch (QueryException $e) {
            $crossStudentCertRejected = true;
            $this->assertStringContainsString('fk_cert_enrollment_exact_match', $e->getMessage());
        }
        $this->assertTrue($crossStudentCertRejected, 'Expected cross-student certificate enrollment mismatch to be rejected by fk_cert_enrollment_exact_match');

        // 3. Matching Certificate for Student A and Enrollment A must succeed
        $validCert = Certificate::create([
            'verification_code' => 'CERT-VALID-'.uniqid(),
            'program_run_id' => $this->run1->id,
            'student_id' => $this->studentA->id,
            'application_id' => $this->appA->id,
            'enrollment_id' => $this->enrollmentA->id,
            'certificate_type' => 'bootcamp_completion',
            'status' => 'active',
            'recipient_name_on_certificate' => $this->studentA->full_name,
            'issued_by' => $this->admin->id,
            'issued_at' => now(),
        ]);
        $this->assertNotNull($validCert->id);
    }

    /**
     * Group 2: Only one in_progress row allowed per enrollment in enrollment_stage_progress.
     */
    public function test_group_two_single_in_progress_stage_progress_guard(): void
    {
        $prog1 = EnrollmentStageProgress::create([
            'program_run_id' => $this->run1->id,
            'enrollment_id' => $this->enrollmentA->id,
            'stage_id' => $this->stage1Run1->id,
            'status' => 'in_progress',
            'entered_at' => now(),
        ]);
        $prog1->refresh();
        $this->assertEquals(1, $prog1->active_stage_guard);

        // Attempting to add another in_progress stage progress for the same enrollment must fail
        $secondActiveRejected = false;
        try {
            EnrollmentStageProgress::create([
                'program_run_id' => $this->run1->id,
                'enrollment_id' => $this->enrollmentA->id,
                'stage_id' => $this->stage2Run1->id,
                'status' => 'in_progress',
                'entered_at' => now(),
            ]);
        } catch (QueryException $e) {
            $secondActiveRejected = true;
            $this->assertStringContainsString('uq_prog_one_active_stage', $e->getMessage());
        }
        $this->assertTrue($secondActiveRejected, 'Expected uq_prog_one_active_stage to reject second concurrent in_progress stage');

        // Once Stage 1 is completed/passed, active_stage_guard becomes NULL
        $prog1->update([
            'status' => 'passed',
            'decided_at' => now(),
            'decided_by' => $this->admin->id,
            'decision_reason' => 'Passed stage 1 successfully',
        ]);
        $prog1->refresh();
        $this->assertNull($prog1->active_stage_guard);

        // Now entering Stage 2 as in_progress must succeed
        $prog2 = EnrollmentStageProgress::create([
            'program_run_id' => $this->run1->id,
            'enrollment_id' => $this->enrollmentA->id,
            'stage_id' => $this->stage2Run1->id,
            'status' => 'in_progress',
            'entered_at' => now(),
        ]);
        $prog2->refresh();
        $this->assertEquals(1, $prog2->active_stage_guard);

        // When Stage 2 also passes, multiple passed stages coexist for the same enrollment
        $prog2->update([
            'status' => 'passed',
            'decided_at' => now(),
            'decided_by' => $this->admin->id,
        ]);
        $prog2->refresh();
        $this->assertNull($prog2->active_stage_guard);

        $this->assertEquals(2, EnrollmentStageProgress::where('enrollment_id', $this->enrollmentA->id)->where('status', 'passed')->count());
    }

    /**
     * Group 3: PointsLedger integrity constraints, foreign key match, and immutability guard.
     */
    public function test_group_three_points_ledger_integrity_and_immutability(): void
    {
        $task1 = StageTask::create([
            'program_run_id' => $this->run1->id,
            'stage_id' => $this->stage1Run1->id,
            'title' => 'بناء قاعدة البيانات',
            'description' => 'مهمة عملية لتصميم قاعدة بيانات',
            'acceptance_criteria' => 'تصميم متوافق مع MySQL 8.4',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 20,
            'improvement_points_reward' => 10,
            'deadline_at' => now()->addWeek(),
        ]);

        $subA = TaskSubmission::create([
            'program_run_id' => $this->run1->id,
            'task_id' => $task1->id,
            'enrollment_id' => $this->enrollmentA->id,
            'version_number' => 1,
            'github_repo_url' => 'https://github.com/student-a/task-1',
            'status' => 'approved',
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now(),
            'reviewer_id' => $this->admin->id,
        ]);

        $subB = TaskSubmission::create([
            'program_run_id' => $this->run1->id,
            'task_id' => $task1->id,
            'enrollment_id' => $this->enrollmentB->id,
            'version_number' => 1,
            'github_repo_url' => 'https://github.com/student-b/task-1',
            'status' => 'approved',
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now(),
            'reviewer_id' => $this->admin->id,
        ]);

        // 1. Task approval reason requires task_id and submission_id (chk_ledger_task_sub_required)
        $missingTaskSubRejected = false;
        try {
            PointsLedger::create([
                'program_run_id' => $this->run1->id,
                'enrollment_id' => $this->enrollmentA->id,
                'idempotency_grant_key' => 'GRANT-'.uniqid(),
                'points_delta' => 20,
                'reason_type' => 'task_base_approved',
                'task_id' => null, // Violates check constraint
                'submission_id' => null,
                'note_or_justification' => 'Task approved without submission link',
                'actor_user_id' => $this->admin->id,
            ]);
        } catch (QueryException $e) {
            $missingTaskSubRejected = true;
            $this->assertStringContainsString('chk_ledger_task_sub_required', $e->getMessage());
        }
        $this->assertTrue($missingTaskSubRejected, 'Expected chk_ledger_task_sub_required to reject task reward with missing task or submission');

        // Non-task reasons (e.g. peer help) do not require task_id/submission_id
        $peerHelp = PointsLedger::create([
            'program_run_id' => $this->run1->id,
            'enrollment_id' => $this->enrollmentA->id,
            'idempotency_grant_key' => 'PEER-'.uniqid(),
            'points_delta' => 5,
            'reason_type' => 'peer_help_verified',
            'task_id' => null,
            'submission_id' => null,
            'note_or_justification' => 'Assisted fellow student with Git conflict',
            'actor_user_id' => $this->admin->id,
        ]);
        $this->assertNotNull($peerHelp->id);

        // 2. Reject submission belonging to another student (fk_ledger_sub_exact_match)
        $crossStudentSubRejected = false;
        try {
            PointsLedger::create([
                'program_run_id' => $this->run1->id,
                'enrollment_id' => $this->enrollmentA->id, // Enrollment A
                'idempotency_grant_key' => 'GRANT-CROSS-'.uniqid(),
                'points_delta' => 20,
                'reason_type' => 'task_base_approved',
                'task_id' => $task1->id,
                'submission_id' => $subB->id, // Belongs to Enrollment B!
                'note_or_justification' => 'Awarding points using another student submission',
                'actor_user_id' => $this->admin->id,
            ]);
        } catch (QueryException $e) {
            $crossStudentSubRejected = true;
            $this->assertStringContainsString('fk_ledger_sub_exact_match', $e->getMessage());
        }
        $this->assertTrue($crossStudentSubRejected, 'Expected fk_ledger_sub_exact_match to reject cross-student submission reference');

        // Valid points award with student's own submission
        $entryA = PointsLedger::create([
            'program_run_id' => $this->run1->id,
            'enrollment_id' => $this->enrollmentA->id,
            'idempotency_grant_key' => 'GRANT-A-'.uniqid(),
            'points_delta' => 20,
            'reason_type' => 'task_base_approved',
            'task_id' => $task1->id,
            'submission_id' => $subA->id,
            'note_or_justification' => 'Task base reward',
            'actor_user_id' => $this->admin->id,
        ]);
        $this->assertNotNull($entryA->id);

        $entryB = PointsLedger::create([
            'program_run_id' => $this->run1->id,
            'enrollment_id' => $this->enrollmentB->id,
            'idempotency_grant_key' => 'GRANT-B-'.uniqid(),
            'points_delta' => 20,
            'reason_type' => 'task_base_approved',
            'task_id' => $task1->id,
            'submission_id' => $subB->id,
            'note_or_justification' => 'Task base reward for B',
            'actor_user_id' => $this->admin->id,
        ]);

        // 3. Reject reversing another student's ledger entry (fk_ledger_reversal_same_enroll)
        $crossStudentReversalRejected = false;
        try {
            PointsLedger::create([
                'program_run_id' => $this->run1->id,
                'enrollment_id' => $this->enrollmentA->id, // Enrollment A
                'idempotency_grant_key' => 'REV-CROSS-'.uniqid(),
                'points_delta' => -20,
                'reason_type' => 'manual_reversal_or_adjustment',
                'reverses_ledger_id' => $entryB->id, // Belongs to Enrollment B!
                'note_or_justification' => 'Attempting to reverse Entry B for Student A',
                'actor_user_id' => $this->admin->id,
            ]);
        } catch (QueryException $e) {
            $crossStudentReversalRejected = true;
            $this->assertStringContainsString('fk_ledger_reversal_same_enroll', $e->getMessage());
        }
        $this->assertTrue($crossStudentReversalRejected, 'Expected fk_ledger_reversal_same_enroll to reject reversing another enrollment entry');

        // Reversing Entry A under Enrollment A succeeds
        $reversalA = PointsLedger::create([
            'program_run_id' => $this->run1->id,
            'enrollment_id' => $this->enrollmentA->id,
            'idempotency_grant_key' => 'REV-VALID-'.uniqid(),
            'points_delta' => -20,
            'reason_type' => 'manual_reversal_or_adjustment',
            'reverses_ledger_id' => $entryA->id,
            'note_or_justification' => 'Legitimate reversal of Entry A',
            'actor_user_id' => $this->admin->id,
        ]);
        $this->assertNotNull($reversalA->id);

        // 4. Reject reversing the same entry twice (uq_ledger_one_reversal_per_entry)
        $duplicateReversalRejected = false;
        try {
            PointsLedger::create([
                'program_run_id' => $this->run1->id,
                'enrollment_id' => $this->enrollmentA->id,
                'idempotency_grant_key' => 'REV-DUP-'.uniqid(),
                'points_delta' => -20,
                'reason_type' => 'manual_reversal_or_adjustment',
                'reverses_ledger_id' => $entryA->id, // Already reversed by $reversalA!
                'note_or_justification' => 'Attempting second reversal for Entry A',
                'actor_user_id' => $this->admin->id,
            ]);
        } catch (QueryException $e) {
            $duplicateReversalRejected = true;
            $this->assertStringContainsString('uq_ledger_one_reversal_per_entry', $e->getMessage());
        }
        $this->assertTrue($duplicateReversalRejected, 'Expected uq_ledger_one_reversal_per_entry to block double-reversal');

        // 5. Immutability guard blocks update and delete
        $updateBlocked = false;
        try {
            $entryA->update(['points_delta' => 100]);
        } catch (\LogicException $e) {
            $updateBlocked = true;
            $this->assertStringContainsString('Points ledger entries are immutable', $e->getMessage());
        }
        $this->assertTrue($updateBlocked);

        $deleteBlocked = false;
        try {
            $entryA->delete();
        } catch (\LogicException $e) {
            $deleteBlocked = true;
            $this->assertStringContainsString('Points ledger entries are immutable', $e->getMessage());
        }
        $this->assertTrue($deleteBlocked);
    }

    /**
     * Group 4: BuddyPair and ActiveBuddyMembership constraints, ordering, concurrency guards, and re-forming.
     */
    public function test_group_four_buddy_pairs_and_active_membership_integrity(): void
    {
        $lowId = min($this->enrollmentA->id, $this->enrollmentB->id);
        $highId = max($this->enrollmentA->id, $this->enrollmentB->id);

        // 1. Self-pair rejected by chk_buddy_ordered_no_self
        $selfPairRejected = false;
        try {
            BuddyPair::create([
                'program_run_id' => $this->run1->id,
                'enrollment_low_id' => $lowId,
                'enrollment_high_id' => $lowId, // Same ID!
                'status' => 'active',
                'started_at' => now(),
            ]);
        } catch (QueryException $e) {
            $selfPairRejected = true;
            $this->assertStringContainsString('chk_buddy_ordered_no_self', $e->getMessage());
        }
        $this->assertTrue($selfPairRejected, 'Expected chk_buddy_ordered_no_self to reject self-pairing');

        // 2. Inverted pair rejected by chk_buddy_ordered_no_self
        $invertedPairRejected = false;
        try {
            BuddyPair::create([
                'program_run_id' => $this->run1->id,
                'enrollment_low_id' => $highId, // Inverted!
                'enrollment_high_id' => $lowId,
                'status' => 'active',
                'started_at' => now(),
            ]);
        } catch (QueryException $e) {
            $invertedPairRejected = true;
            $this->assertStringContainsString('chk_buddy_ordered_no_self', $e->getMessage());
        }
        $this->assertTrue($invertedPairRejected, 'Expected chk_buddy_ordered_no_self to reject inverted pair order');

        // Valid Pair 1
        $pair1 = BuddyPair::create([
            'program_run_id' => $this->run1->id,
            'enrollment_low_id' => $lowId,
            'enrollment_high_id' => $highId,
            'status' => 'active',
            'started_at' => now(),
        ]);
        $this->assertNotNull($pair1->id);

        ActiveBuddyMembership::create([
            'enrollment_id' => $lowId,
            'program_run_id' => $this->run1->id,
            'buddy_pair_id' => $pair1->id,
            'member_slot' => 'low',
        ]);

        ActiveBuddyMembership::create([
            'enrollment_id' => $highId,
            'program_run_id' => $this->run1->id,
            'buddy_pair_id' => $pair1->id,
            'member_slot' => 'high',
        ]);

        // Create third enrollment in Run 1
        $studentC = Student::create([
            'full_name' => 'طارق الزين',
            'email' => 'tarek-'.uniqid().'@example.com',
            'phone' => '+963944444444',
        ]);
        $appC = Application::create([
            'program_run_id' => $this->run1->id,
            'form_version_id' => $this->run1->active_form_version_id,
            'student_id' => $studentC->id,
            'applicant_snapshot_json' => ['full_name' => 'طارق الزين'],
            'answers_json' => ['q1' => 'ok'],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);
        $enrollmentC = BootcampEnrollment::create([
            'program_run_id' => $this->run1->id,
            'application_id' => $appC->id,
            'current_stage_id' => $this->stage1Run1->id,
            'academic_status' => 'active',
        ]);

        $cLow = min($highId, $enrollmentC->id);
        $cHigh = max($highId, $enrollmentC->id);

        $pair2 = BuddyPair::create([
            'program_run_id' => $this->run1->id,
            'enrollment_low_id' => $cLow,
            'enrollment_high_id' => $cHigh,
            'status' => 'active',
            'started_at' => now(),
        ]);

        // 3. High student is already in an active pair; inserting into active_buddy_memberships fails on PRIMARY KEY
        $duplicateMembershipRejected = false;
        try {
            ActiveBuddyMembership::create([
                'enrollment_id' => $highId, // Already active in Pair 1!
                'program_run_id' => $this->run1->id,
                'buddy_pair_id' => $pair2->id,
                'member_slot' => ($highId === $cLow) ? 'low' : 'high',
            ]);
        } catch (QueryException $e) {
            $duplicateMembershipRejected = true;
            $this->assertStringContainsString('active_buddy_memberships', $e->getMessage());
        }
        $this->assertTrue($duplicateMembershipRejected, 'Expected active_buddy_memberships PRIMARY KEY to reject student joining second active pair');

        // 4. Duplicate active pair for same students rejected by uq_buddy_only_one_active_per_pair
        $duplicateActivePairRejected = false;
        try {
            BuddyPair::create([
                'program_run_id' => $this->run1->id,
                'enrollment_low_id' => $lowId,
                'enrollment_high_id' => $highId,
                'status' => 'active', // Second active pair for exact same enrollments!
                'started_at' => now(),
            ]);
        } catch (QueryException $e) {
            $duplicateActivePairRejected = true;
            $this->assertStringContainsString('uq_buddy_only_one_active_per_pair', $e->getMessage());
        }
        $this->assertTrue($duplicateActivePairRejected, 'Expected uq_buddy_only_one_active_per_pair to reject second active pair for same students');

        // 5. Ending a pair (status = 'ended', ended_at = now()) and dissolving active membership
        $pair1->update([
            'status' => 'ended',
            'ended_at' => now(),
            'ended_reason' => 'stage_rotation',
        ]);
        ActiveBuddyMembership::where('buddy_pair_id', $pair1->id)->delete();

        // Now forming a NEW active pair between the same students succeeds!
        $pair1Reformed = BuddyPair::create([
            'program_run_id' => $this->run1->id,
            'enrollment_low_id' => $lowId,
            'enrollment_high_id' => $highId,
            'status' => 'active',
            'started_at' => now(),
        ]);
        $this->assertNotNull($pair1Reformed->id);
        $this->assertNotEquals($pair1->id, $pair1Reformed->id);

        ActiveBuddyMembership::create([
            'enrollment_id' => $lowId,
            'program_run_id' => $this->run1->id,
            'buddy_pair_id' => $pair1Reformed->id,
            'member_slot' => 'low',
        ]);

        ActiveBuddyMembership::create([
            'enrollment_id' => $highId,
            'program_run_id' => $this->run1->id,
            'buddy_pair_id' => $pair1Reformed->id,
            'member_slot' => 'high',
        ]);

        $this->assertEquals(2, ActiveBuddyMembership::where('buddy_pair_id', $pair1Reformed->id)->count());
    }
}
