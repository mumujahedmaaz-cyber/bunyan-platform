<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\Certificate;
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
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffAuthorizationAndEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $programManager;

    private User $mentor;

    private User $hr;

    private User $community;

    private ProgramRun $bootcampRun;

    private BootcampStage $stage1;

    private BootcampStage $stage2;

    private BootcampEnrollment $enrollment;

    private Certificate $certificate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SiteMetricsSeeder::class);

        $this->superAdmin = User::create([
            'name' => 'سوبر أدمن',
            'email' => 'super-'.uniqid().'@bunyan.test',
            'password' => 'Pass123!',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->programManager = User::create([
            'name' => 'مدير البرامج',
            'email' => 'pm-'.uniqid().'@bunyan.test',
            'password' => 'Pass123!',
            'role' => 'program_manager',
            'is_active' => true,
        ]);

        $this->mentor = User::create([
            'name' => 'مرشد تقني',
            'email' => 'mentor-'.uniqid().'@bunyan.test',
            'password' => 'Pass123!',
            'role' => 'mentor',
            'is_active' => true,
        ]);

        $this->hr = User::create([
            'name' => 'مسؤول استقطاب',
            'email' => 'hr-'.uniqid().'@bunyan.test',
            'password' => 'Pass123!',
            'role' => 'hr',
            'is_active' => true,
        ]);

        $this->community = User::create([
            'name' => 'مسؤول مجتمع',
            'email' => 'comm-'.uniqid().'@bunyan.test',
            'password' => 'Pass123!',
            'role' => 'community',
            'is_active' => true,
        ]);

        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'auth-bc-'.uniqid(),
            'title' => 'معسكر اختبار الصلاحيات',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->superAdmin->id,
        ]);

        $this->bootcampRun = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-AUTH-'.uniqid(),
            'cohort_title' => 'دفعة اختبار الصلاحيات',
            'status' => 'ongoing',
        ]);

        $formVer = ProgramFormVersion::create([
            'program_run_id' => $this->bootcampRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->superAdmin->id,
        ]);
        $this->bootcampRun->update(['active_form_version_id' => $formVer->id]);

        $this->stage1 = BootcampStage::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_number' => 1,
            'title' => 'المرحلة الأولى: الأساسيات',
            'starts_at' => now()->subWeeks(2),
            'ends_at' => now()->addWeeks(1),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);

        $this->stage2 = BootcampStage::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_number' => 2,
            'title' => 'المرحلة الثانية: المتقدمة',
            'starts_at' => now()->addWeeks(1),
            'ends_at' => now()->addWeeks(4),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);

        $student = Student::create([
            'full_name' => 'طالب تجريبي',
            'email' => 'stud-'.uniqid().'@example.com',
            'phone' => '+9639'.fake()->numerify('########'),
        ]);

        $app = Application::create([
            'program_run_id' => $this->bootcampRun->id,
            'form_version_id' => $this->bootcampRun->active_form_version_id,
            'student_id' => $student->id,
            'applicant_snapshot_json' => ['full_name' => 'طالب تجريبي', 'email' => $student->email],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        $this->enrollment = app(BootcampStageProgressionService::class)
            ->enrollAcceptedApplicant($app, $this->superAdmin->id, $this->superAdmin->id);

        $this->certificate = Certificate::create([
            'verification_code' => 'CERT-AUTH-'.uniqid(),
            'program_run_id' => $this->bootcampRun->id,
            'application_id' => $app->id,
            'student_id' => $student->id,
            'enrollment_id' => $this->enrollment->id,
            'certificate_type' => 'bootcamp_completion',
            'recipient_name_on_certificate' => 'طالب تجريبي',
            'issued_by' => $this->superAdmin->id,
            'issued_at' => now(),
            'status' => 'active',
            'public_payload_snapshot_json' => ['recipient' => 'طالب تجريبي'],
        ]);
    }

    public function test_certificate_directory_displays_active_status_and_filters_records(): void
    {
        $this->actingAs($this->superAdmin)
            ->get('/admin/certificates?status=active')
            ->assertOk()
            ->assertSee($this->certificate->verification_code)
            ->assertSee('سارية وموثقة')
            ->assertDontSee('إعادة إصدار شهادة جديدة');

        $this->get('/admin/certificates?status=revoked')
            ->assertOk()
            ->assertDontSee($this->certificate->verification_code);

        $this->certificate->update([
            'status' => 'revoked',
            'revoked_by' => $this->superAdmin->id,
            'revoked_at' => now(),
            'revocation_reason' => 'تصحيح شهادة اختبار',
        ]);

        $this->get('/admin/certificates?status=revoked')
            ->assertOk()
            ->assertSee($this->certificate->verification_code)
            ->assertSee('مبطلة وملغاة')
            ->assertSee('إعادة إصدار شهادة جديدة');

        $this->get('/admin/certificates?status=active')
            ->assertOk()
            ->assertDontSee($this->certificate->verification_code);

        $this->get('/admin/certificates?status=unknown')
            ->assertOk()
            ->assertSee($this->certificate->verification_code);
    }

    /**
     * Test AUDIT-002: Deny-by-default role authorization on direct HTTP requests
     */
    public function test_deny_by_default_role_matrix_on_direct_http_requests(): void
    {
        // 1. Mentor checks
        // Mentor CAN access bootcamp workspace
        $this->actingAs($this->mentor)->get(route('admin.bootcamp.workspace', $this->bootcampRun))
            ->assertOk();

        // Mentor CANNOT access general dashboard, programs, reviews, or certificates
        $this->actingAs($this->mentor)->get('/admin')->assertForbidden();
        $this->actingAs($this->mentor)->get('/admin/programs')->assertForbidden();
        $this->actingAs($this->mentor)->get('/admin/reviews')->assertForbidden();
        $this->actingAs($this->mentor)->get('/admin/certificates')->assertForbidden();

        // 2. HR checks
        // HR CAN access screening room
        $this->actingAs($this->hr)->get(route('admin.runs.applications.index', $this->bootcampRun))
            ->assertOk();

        // HR CANNOT access bootcamp workspace or programs index
        $this->actingAs($this->hr)->get(route('admin.bootcamp.workspace', $this->bootcampRun))->assertForbidden();
        $this->actingAs($this->hr)->get('/admin/programs')->assertForbidden();

        // 3. Community checks
        // Community CAN access reviews and inquiries
        $this->actingAs($this->community)->get('/admin/reviews')->assertOk();
        $this->actingAs($this->community)->get('/admin/inquiries')->assertOk();

        // Community CANNOT access programs or bootcamp workspace
        $this->actingAs($this->community)->get('/admin/programs')->assertForbidden();
        $this->actingAs($this->community)->get(route('admin.bootcamp.workspace', $this->bootcampRun))->assertForbidden();

        // 4. Program Manager vs Super Admin: Certificate Revocation
        // Program manager CANNOT revoke certificates (super_admin only)
        $this->actingAs($this->programManager)
            ->post("/admin/certificates/{$this->certificate->id}/revoke", ['revocation_reason' => 'Unauthorized attempt'])
            ->assertForbidden();

        // Super Admin CAN revoke certificates
        $this->actingAs($this->superAdmin)
            ->post("/admin/certificates/{$this->certificate->id}/revoke", ['revocation_reason' => 'Authorized revocation'])
            ->assertRedirect();
        $this->assertSame('revoked', $this->certificate->fresh()->status);
    }

    /**
     * Test AUDIT-005: Ordinary pass is strictly rejected when requirements are missing
     */
    public function test_ordinary_pass_rejected_when_ineligible_for_mandatory_tasks_or_sessions(): void
    {
        // Stage 1 has a mandatory task and a session
        $mandatoryTask = StageTask::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'title' => 'المشروع الإلزامي',
            'description' => 'وصف تفصيلي للمشروع',
            'acceptance_criteria' => 'معايير القبول الفنية',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 100,
            'deadline_at' => now()->addDays(5),
        ]);

        $session = StageSession::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'title' => 'الجلسة التفاعلية',
            'scheduled_at' => now()->subDay(),
        ]);

        // Attempt ordinary 'passed' transition without completing task or session
        $response = $this->actingAs($this->superAdmin)->post(
            route('admin.bootcamp.enrollments.stage-transition', $this->enrollment),
            [
                'decision' => 'passed',
                'reason' => 'محاولة ترقية عادية دون استيفاء الشروط',
            ]
        );

        $response->assertSessionHasErrors('decision');
        $this->assertSame('active', $this->enrollment->fresh()->academic_status);
        $this->assertSame($this->stage1->id, $this->enrollment->fresh()->current_stage_id);
    }

    /**
     * Test AUDIT-002 & AUDIT-005: Mentor cannot grant waiver; Program Manager can
     */
    public function test_mentor_cannot_grant_waiver_but_program_manager_can(): void
    {
        // 1. Mentor tries to grant waiver -> 403 Forbidden
        $responseMentor = $this->actingAs($this->mentor)->post(
            route('admin.bootcamp.enrollments.stage-transition', $this->enrollment),
            [
                'decision' => 'waived_with_plan',
                'reason' => 'خطة تعويضية معتمدة لإكمال المهام لاحقاً',
            ]
        );
        $responseMentor->assertForbidden();

        // 2. Program Manager grants waiver -> Allowed and transitions to Stage 2
        $responsePm = $this->actingAs($this->programManager)->post(
            route('admin.bootcamp.enrollments.stage-transition', $this->enrollment),
            [
                'decision' => 'waived_with_plan',
                'reason' => 'خطة تعويضية معتمدة لإكمال المهام لاحقاً',
            ]
        );
        $responsePm->assertRedirect();
        $this->assertSame($this->stage2->id, $this->enrollment->fresh()->current_stage_id);
    }

    /**
     * Test AUDIT-005: Eligible student passes ordinary transition
     */
    public function test_eligible_student_passes_ordinary_transition(): void
    {
        $mandatoryTask = StageTask::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'title' => 'المشروع الإلزامي',
            'description' => 'وصف تفصيلي للمشروع',
            'acceptance_criteria' => 'معايير القبول الفنية',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 100,
            'deadline_at' => now()->addDays(5),
        ]);

        $session = StageSession::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'title' => 'الجلسة التفاعلية',
            'scheduled_at' => now()->subDay(),
        ]);

        // Fulfill requirements
        TaskSubmission::create([
            'program_run_id' => $this->bootcampRun->id,
            'task_id' => $mandatoryTask->id,
            'enrollment_id' => $this->enrollment->id,
            'version_number' => 1,
            'github_repo_url' => 'https://github.com/example/project',
            'status' => 'approved',
            'submitted_at' => now()->subDay(),
        ]);

        SessionAttendance::create([
            'program_run_id' => $this->bootcampRun->id,
            'session_id' => $session->id,
            'enrollment_id' => $this->enrollment->id,
            'status' => 'present_live',
            'evidence_source' => 'moderator_manual',
            'verified_by' => $this->superAdmin->id,
            'verified_at' => now(),
        ]);

        // Submit 'passed' transition
        $response = $this->actingAs($this->mentor)->post(
            route('admin.bootcamp.enrollments.stage-transition', $this->enrollment),
            [
                'decision' => 'passed',
                'reason' => 'اجتياز مستحق لكافة متطلبات المرحلة',
            ]
        );

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();
        $this->assertSame($this->stage2->id, $this->enrollment->fresh()->current_stage_id);
    }
}
