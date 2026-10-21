<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\Certificate;
use App\Models\EnrollmentStageProgress;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\SessionAttendance;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\TaskSubmission;
use App\Models\User;
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BootcampEngineBatchOneIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Program $bootcampProgram;

    private ProgramRun $run1;

    private ProgramRun $run2;

    private BootcampStage $stage1Run1;

    private BootcampStage $stage2Run1;

    private BootcampStage $stage1Run2;

    private Student $student;

    private Application $app1;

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
            'slug' => 'bootcamp-test-'.uniqid(),
            'title' => 'معسكر اختبار المرحلة الثانية',
            'short_description' => 'وصف تجريبي',
            'full_content' => 'محتوى كامل',
            'created_by' => $this->admin->id,
        ]);

        $this->run1 = ProgramRun::create([
            'program_id' => $this->bootcampProgram->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-1-'.uniqid(),
            'cohort_title' => 'الدفعة الأولى',
            'status' => 'ongoing',
        ]);

        $this->run2 = ProgramRun::create([
            'program_id' => $this->bootcampProgram->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-2-'.uniqid(),
            'cohort_title' => 'الدفعة الثانية',
            'status' => 'ongoing',
        ]);

        $formVer1 = ProgramFormVersion::create([
            'program_run_id' => $this->run1->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);

        $this->stage1Run1 = BootcampStage::create([
            'program_run_id' => $this->run1->id,
            'stage_number' => 1,
            'title' => 'المرحلة الأولى: الأساسيات',
            'starts_at' => now(),
            'ends_at' => now()->addWeeks(2),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);

        $this->stage2Run1 = BootcampStage::create([
            'program_run_id' => $this->run1->id,
            'stage_number' => 2,
            'title' => 'المرحلة الثانية: المشاريع',
            'starts_at' => now()->addWeeks(2),
            'ends_at' => now()->addWeeks(4),
            'shield_refill_quota' => 1,
            'is_published' => false,
        ]);

        $this->stage1Run2 = BootcampStage::create([
            'program_run_id' => $this->run2->id,
            'stage_number' => 1,
            'title' => 'المرحلة الأولى للدفعة الثانية',
            'starts_at' => now(),
            'ends_at' => now()->addWeeks(2),
            'is_published' => true,
        ]);

        $this->student = Student::create([
            'full_name' => 'طالب تجريبي',
            'email' => 'student-'.uniqid().'@example.com',
            'email_verified_at' => now(),
        ]);

        $this->app1 = Application::create([
            'program_run_id' => $this->run1->id,
            'student_id' => $this->student->id,
            'form_version_id' => $formVer1->id,
            'applicant_snapshot_json' => ['full_name' => 'طالب تجريبي'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);
    }

    /**
     * 1. Stage constraints: positive stage number, chronological dates, unique stage number per run.
     */
    public function test_stage_number_and_date_constraints(): void
    {
        // 1. Stage number must be >= 1
        $this->expectException(QueryException::class);
        BootcampStage::create([
            'program_run_id' => $this->run1->id,
            'stage_number' => 0,
            'title' => 'مرحلة غير صالحة',
            'starts_at' => now(),
            'ends_at' => now()->addDays(5),
        ]);
    }

    public function test_stage_dates_must_be_strictly_chronological(): void
    {
        // 2. ends_at must be > starts_at
        $this->expectException(QueryException::class);
        BootcampStage::create([
            'program_run_id' => $this->run1->id,
            'stage_number' => 3,
            'title' => 'مرحلة تواريخ معكوسة',
            'starts_at' => now()->addDays(5),
            'ends_at' => now(),
        ]);
    }

    public function test_stage_number_must_be_unique_per_run(): void
    {
        // 3. Stage number 1 already exists on run 1
        $this->expectException(QueryException::class);
        BootcampStage::create([
            'program_run_id' => $this->run1->id,
            'stage_number' => 1,
            'title' => 'مرحلة مكررة',
            'starts_at' => now()->addDays(1),
            'ends_at' => now()->addDays(10),
        ]);
    }

    /**
     * 2. Enrollment composite FK & single enrollment per application.
     */
    public function test_enrollment_creation_and_composite_fk_enforcement(): void
    {
        // 1. Valid enrollment creation succeeds
        $enrollment = BootcampEnrollment::create([
            'program_run_id' => $this->run1->id,
            'application_id' => $this->app1->id,
            'current_stage_id' => $this->stage1Run1->id,
            'academic_status' => 'active',
            'shields_remaining_in_stage' => 2,
        ]);

        $this->assertDatabaseHas('bootcamp_enrollments', [
            'id' => $enrollment->id,
            'program_run_id' => $this->run1->id,
            'application_id' => $this->app1->id,
            'current_stage_id' => $this->stage1Run1->id,
        ]);

        // 2. Cannot enroll the same application twice
        try {
            BootcampEnrollment::create([
                'program_run_id' => $this->run1->id,
                'application_id' => $this->app1->id,
                'current_stage_id' => $this->stage1Run1->id,
            ]);
            $this->fail('Expected QueryException on duplicate application enrollment.');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }

        // 3. Cross-run current_stage_id is rejected by fk_enroll_current_stage_run
        $app2 = Application::create([
            'program_run_id' => $this->run1->id,
            'student_id' => Student::create(['full_name' => 'طالب 2', 'email' => 's2-'.uniqid().'@test.com', 'email_verified_at' => now()])->id,
            'form_version_id' => $this->app1->form_version_id,
            'applicant_snapshot_json' => ['full_name' => 'طالب 2'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        try {
            BootcampEnrollment::create([
                'program_run_id' => $this->run1->id,
                'application_id' => $app2->id,
                'current_stage_id' => $this->stage1Run2->id, // belongs to run2!
            ]);
            $this->fail('Expected QueryException when current_stage belongs to another program_run.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('fk_enroll_current_stage_run', $e->getMessage());
        }
    }

    /**
     * 3. Certificate enrollment composite FK exact match.
     */
    public function test_certificate_enrollment_composite_fk_exact_match(): void
    {
        $enrollment = BootcampEnrollment::create([
            'program_run_id' => $this->run1->id,
            'application_id' => $this->app1->id,
            'current_stage_id' => $this->stage1Run1->id,
            'academic_status' => 'completed_graduated',
            'graduated_at' => now(),
        ]);

        // Valid certificate with matching enrollment succeeds
        $cert = Certificate::create([
            'verification_code' => 'CERT-BC-'.uniqid(),
            'program_run_id' => $this->run1->id,
            'student_id' => $this->student->id,
            'application_id' => $this->app1->id,
            'enrollment_id' => $enrollment->id,
            'certificate_type' => 'bootcamp_completion',
            'status' => 'active',
            'recipient_name_on_certificate' => $this->student->full_name,
            'issued_by' => $this->admin->id,
            'issued_at' => now(),
        ]);

        $this->assertDatabaseHas('certificates', [
            'id' => $cert->id,
            'enrollment_id' => $enrollment->id,
        ]);

        // Attempting to create certificate with cross-run enrollment fails FK constraint
        $otherRunEnrollment = BootcampEnrollment::create([
            'program_run_id' => $this->run2->id,
            'application_id' => Application::create([
                'program_run_id' => $this->run2->id,
                'student_id' => $this->student->id,
                'form_version_id' => ProgramFormVersion::create([
                    'program_run_id' => $this->run2->id,
                    'version_number' => 1,
                    'schema_snapshot_json' => ['questions' => []],
                    'created_by' => $this->admin->id,
                ])->id,
                'applicant_snapshot_json' => ['full_name' => $this->student->full_name],
                'answers_json' => [],
                'email_verified_at' => now(),
                'status' => 'accepted',
            ])->id,
            'current_stage_id' => $this->stage1Run2->id,
        ]);

        $this->expectException(QueryException::class);
        Certificate::create([
            'verification_code' => 'CERT-MISMATCH-'.uniqid(),
            'program_run_id' => $this->run1->id,
            'student_id' => $this->student->id,
            'application_id' => $this->app1->id,
            'enrollment_id' => $otherRunEnrollment->id, // Mismatched enrollment from run2!
            'certificate_type' => 'bootcamp_completion',
            'status' => 'active',
            'recipient_name_on_certificate' => $this->student->full_name,
            'issued_by' => $this->admin->id,
            'issued_at' => now(),
        ]);
    }

    /**
     * 4. Enrollment Stage Progress: single active stage guard.
     */
    public function test_enrollment_stage_progress_single_active_stage_guard(): void
    {
        $enrollment = BootcampEnrollment::create([
            'program_run_id' => $this->run1->id,
            'application_id' => $this->app1->id,
            'current_stage_id' => $this->stage1Run1->id,
        ]);

        // 1. Enter stage 1 with status 'in_progress'
        $prog1 = EnrollmentStageProgress::create([
            'program_run_id' => $this->run1->id,
            'enrollment_id' => $enrollment->id,
            'stage_id' => $this->stage1Run1->id,
            'status' => 'in_progress',
            'entered_at' => now(),
        ]);

        $prog1->refresh();
        $this->assertEquals(1, $prog1->active_stage_guard);

        // 2. Trying to enter stage 2 as 'in_progress' while stage 1 is still 'in_progress' violates uq_prog_one_active_stage
        try {
            EnrollmentStageProgress::create([
                'program_run_id' => $this->run1->id,
                'enrollment_id' => $enrollment->id,
                'stage_id' => $this->stage2Run1->id,
                'status' => 'in_progress',
                'entered_at' => now(),
            ]);
            $this->fail('Expected QueryException when having two in_progress stages for the same enrollment.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('uq_prog_one_active_stage', $e->getMessage());
        }

        // 3. Complete stage 1 ('passed')
        $prog1->update([
            'status' => 'passed',
            'decided_at' => now(),
            'decided_by' => $this->admin->id,
            'decision_reason' => 'اجتاز جميع المتطلبات بنجاح',
        ]);
        $prog1->refresh();
        $this->assertNull($prog1->active_stage_guard);

        // 4. Now stage 2 can become 'in_progress'
        $prog2 = EnrollmentStageProgress::create([
            'program_run_id' => $this->run1->id,
            'enrollment_id' => $enrollment->id,
            'stage_id' => $this->stage2Run1->id,
            'status' => 'in_progress',
            'entered_at' => now(),
        ]);

        $this->assertDatabaseHas('enrollment_stage_progress', [
            'id' => $prog2->id,
            'status' => 'in_progress',
        ]);
    }

    /**
     * 5. Sessions and Attendance relational integrity.
     */
    public function test_sessions_and_attendance_relational_integrity(): void
    {
        $enrollment = BootcampEnrollment::create([
            'program_run_id' => $this->run1->id,
            'application_id' => $this->app1->id,
            'current_stage_id' => $this->stage1Run1->id,
        ]);

        $session = StageSession::create([
            'program_run_id' => $this->run1->id,
            'stage_id' => $this->stage1Run1->id,
            'title' => 'الجلسة الافتتاحية للمرحلة الأولى',
            'scheduled_at' => now()->addDays(2),
            'meeting_url' => 'https://meet.google.com/test-session',
        ]);

        // Attendance creation
        $attendance = SessionAttendance::create([
            'program_run_id' => $this->run1->id,
            'session_id' => $session->id,
            'enrollment_id' => $enrollment->id,
            'status' => 'present_live',
            'evidence_source' => 'moderator_manual',
            'verified_by' => $this->admin->id,
            'verified_at' => now(),
        ]);

        $this->assertDatabaseHas('session_attendances', [
            'id' => $attendance->id,
            'status' => 'present_live',
        ]);

        // Cannot create duplicate attendance for the same session and enrollment
        $this->expectException(QueryException::class);
        SessionAttendance::create([
            'program_run_id' => $this->run1->id,
            'session_id' => $session->id,
            'enrollment_id' => $enrollment->id,
            'status' => 'absent',
        ]);
    }

    /**
     * 6. Stage Tasks and Task Submissions versioning & cross-run isolation.
     */
    public function test_tasks_and_submissions_versioning_and_relational_isolation(): void
    {
        $enrollment = BootcampEnrollment::create([
            'program_run_id' => $this->run1->id,
            'application_id' => $this->app1->id,
            'current_stage_id' => $this->stage1Run1->id,
        ]);

        $task = StageTask::create([
            'program_run_id' => $this->run1->id,
            'stage_id' => $this->stage1Run1->id,
            'title' => 'مشروع بناء متجر إلكتروني مصغر',
            'description' => 'بناء تطبيق متكامل باستخدام Laravel',
            'acceptance_criteria' => '1. توفر التوثيق. 2. وجود اختبارات آلية.',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 20,
            'improvement_points_reward' => 10,
            'deadline_at' => now()->addDays(7),
        ]);

        // 1. Submit version 1
        $subV1 = TaskSubmission::create([
            'program_run_id' => $this->run1->id,
            'task_id' => $task->id,
            'enrollment_id' => $enrollment->id,
            'version_number' => 1,
            'github_repo_url' => 'https://github.com/student/e-commerce',
            'commit_sha' => '1234567890abcdef1234567890abcdef12345678',
            'explanation_text' => 'تم إنجاز المتطلبات الأساسية',
            'status' => 'changes_requested',
            'submitted_at' => now(),
            'reviewed_at' => now()->addHours(2),
            'reviewer_id' => $this->admin->id,
            'reviewer_feedback_text' => 'يرجى تصحيح علاقات قاعدة البيانات',
        ]);

        $this->assertDatabaseHas('task_submissions', [
            'id' => $subV1->id,
            'version_number' => 1,
            'status' => 'changes_requested',
        ]);

        // 2. Cannot submit version 1 again (unique constraint: task_id, enrollment_id, version_number)
        try {
            TaskSubmission::create([
                'program_run_id' => $this->run1->id,
                'task_id' => $task->id,
                'enrollment_id' => $enrollment->id,
                'version_number' => 1,
                'github_repo_url' => 'https://github.com/student/e-commerce',
                'submitted_at' => now(),
            ]);
            $this->fail('Expected QueryException on duplicate task submission version.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('uq_sub_task_enroll_ver', $e->getMessage());
        }

        // 3. Submit version 2 with improvements
        $subV2 = TaskSubmission::create([
            'program_run_id' => $this->run1->id,
            'task_id' => $task->id,
            'enrollment_id' => $enrollment->id,
            'version_number' => 2,
            'github_repo_url' => 'https://github.com/student/e-commerce',
            'commit_sha' => 'abcdef1234567890abcdef1234567890abcdef12',
            'explanation_text' => 'تم تصحيح العلاقات وإضافة الاختبارات المطلوبة',
            'status' => 'approved_distinction',
            'submitted_at' => now(),
            'reviewed_at' => now()->addHours(1),
            'reviewer_id' => $this->admin->id,
            'reviewer_feedback_text' => 'عمل متقن ومتميز جداً',
        ]);

        $this->assertEquals(2, $subV2->version_number);
        $this->assertEquals('approved_distinction', $subV2->status);

        // 4. Verify version_number must be >= 1 (chk_sub_ver_pos)
        $this->expectException(QueryException::class);
        TaskSubmission::create([
            'program_run_id' => $this->run1->id,
            'task_id' => $task->id,
            'enrollment_id' => $enrollment->id,
            'version_number' => 0,
            'github_repo_url' => 'https://github.com/student/e-commerce',
            'submitted_at' => now(),
        ]);
    }
}
