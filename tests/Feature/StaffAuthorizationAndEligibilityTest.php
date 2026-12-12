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

    private User $admin;

    private User $studentUser;

    private Student $student;

    private ProgramRun $bootcampRun;

    private BootcampStage $stage1;

    private BootcampStage $stage2;

    private BootcampEnrollment $enrollment;

    private Certificate $certificate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SiteMetricsSeeder::class);

        $this->admin = User::create([
            'name' => 'مشرف النظام',
            'email' => 'admin-'.uniqid().'@bunyan.test',
            'password' => 'Pass123!',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $studentEmail = 'stud-'.uniqid().'@example.com';

        $this->studentUser = User::create([
            'name' => 'طالب تجريبي',
            'email' => $studentEmail,
            'password' => 'Pass123!',
            'role' => 'student',
            'is_active' => true,
        ]);

        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'auth-bc-'.uniqid(),
            'title' => 'معسكر اختبار الصلاحيات',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->admin->id,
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
            'created_by' => $this->admin->id,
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

        $this->student = Student::create([
            'user_id' => $this->studentUser->id,
            'full_name' => 'طالب تجريبي',
            'email' => $studentEmail,
            'phone' => '+9639'.fake()->numerify('########'),
        ]);

        $app = Application::create([
            'program_run_id' => $this->bootcampRun->id,
            'form_version_id' => $this->bootcampRun->active_form_version_id,
            'student_id' => $this->student->id,
            'applicant_snapshot_json' => ['full_name' => 'طالب تجريبي', 'email' => $studentEmail],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        $this->enrollment = app(BootcampStageProgressionService::class)
            ->enrollAcceptedApplicant($app, $this->admin->id, $this->admin->id);

        $this->certificate = Certificate::create([
            'verification_code' => 'CERT-AUTH-'.uniqid(),
            'program_run_id' => $this->bootcampRun->id,
            'application_id' => $app->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $this->enrollment->id,
            'certificate_type' => 'bootcamp_completion',
            'recipient_name_on_certificate' => 'طالب تجريبي',
            'issued_by' => $this->admin->id,
            'issued_at' => now(),
            'status' => 'active',
            'public_payload_snapshot_json' => ['recipient' => 'طالب تجريبي'],
        ]);
    }

    public function test_certificate_directory_displays_active_status_and_filters_records(): void
    {
        $this->actingAs($this->admin)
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
            'revoked_by' => $this->admin->id,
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

    public function test_role_authorization_matrix_for_guest_student_and_admin(): void
    {
        // 1. Guests redirect to role-appropriate login pages
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/student/dashboard')->assertRedirect(route('student.login'));

        // 2. Active student can access Student Portal, and is blocked from all Admin routes
        $this->actingAs($this->studentUser)->get(route('student.dashboard'))->assertOk();
        $this->actingAs($this->studentUser)->get('/admin')->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->studentUser)->getJson('/admin')->assertForbidden();
        $this->actingAs($this->studentUser)->get('/admin/programs')->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->studentUser)->get('/admin/reviews')->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->studentUser)->get('/admin/certificates')->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->studentUser)->get('/admin/inquiries')->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->studentUser)->get('/admin/saddad/knowledge')->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->studentUser)->getJson('/admin/saddad/knowledge')->assertForbidden();
        $this->actingAs($this->studentUser)->get(route('admin.runs.applications.index', $this->bootcampRun))->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->studentUser)->get(route('admin.bootcamp.workspace', $this->bootcampRun))->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->studentUser)
            ->post("/admin/certificates/{$this->certificate->id}/revoke", ['revocation_reason' => 'Unauthorized student attempt'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertSame('active', $this->certificate->fresh()->status);

        // 3. Active admin can access Admin routes and revoke certificates
        $this->actingAs($this->admin)->get('/admin')->assertOk();
        $this->actingAs($this->admin)->get('/admin/programs')->assertOk();
        $this->actingAs($this->admin)->get('/admin/reviews')->assertOk();
        $this->actingAs($this->admin)->get('/admin/certificates')->assertOk();
        $this->actingAs($this->admin)->get(route('admin.runs.applications.index', $this->bootcampRun))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.bootcamp.workspace', $this->bootcampRun))->assertOk();

        $this->actingAs($this->admin)
            ->post("/admin/certificates/{$this->certificate->id}/revoke", ['revocation_reason' => 'Authorized revocation'])
            ->assertRedirect();
        $this->assertSame('revoked', $this->certificate->fresh()->status);

        // 4. Deactivated accounts are denied across their portals
        $this->studentUser->update(['is_active' => false]);
        $this->actingAs($this->studentUser)->get(route('student.dashboard'))->assertRedirect(route('student.login'));

        $this->admin->update(['deactivated_at' => now()]);
        $this->actingAs($this->admin)->get('/admin')->assertForbidden();
    }

    public function test_mentor_scope_and_coordinator_permissions(): void
    {
        $mentor = User::create([
            'name' => 'Mentor', 'email' => 'mentor@example.test', 'password' => 'Password1!',
            'role' => 'staff', 'staff_responsibilities' => ['mentor'], 'is_active' => true,
        ]);
        $coordinator = User::create([
            'name' => 'Coordinator', 'email' => 'coordinator@example.test', 'password' => 'Password1!',
            'role' => 'staff', 'staff_responsibilities' => ['coordinator'], 'is_active' => true,
        ]);

        $this->actingAs($mentor)->get(route('admin.mentor.show', $this->bootcampRun))->assertForbidden();

        $this->actingAs($this->admin)->patch(route('admin.users.responsibilities', $mentor), [
            'responsibilities' => ['mentor'], 'runs' => [$this->bootcampRun->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($mentor)->get(route('admin.mentor.show', $this->bootcampRun))
            ->assertOk()->assertSee('تقدّم الطلاب');
        $this->get(route('admin.runs.applications.index', $this->bootcampRun))->assertForbidden();

        $this->actingAs($coordinator)->get(route('admin.runs.applications.index', $this->bootcampRun))->assertOk();
        $this->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_ordinary_pass_rejected_when_ineligible_for_mandatory_tasks_or_sessions(): void
    {
        StageTask::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'title' => 'المشروع الإلزامي',
            'description' => 'وصف تفصيلي للمشروع',
            'acceptance_criteria' => 'معايير القبول الفنية',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 100,
            'deadline_at' => now()->addDays(5),
        ]);

        StageSession::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_id' => $this->stage1->id,
            'title' => 'الجلسة التفاعلية',
            'scheduled_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($this->admin)->post(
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

    public function test_student_cannot_grant_waiver_but_admin_can(): void
    {
        $responseStudent = $this->actingAs($this->studentUser)->postJson(
            route('admin.bootcamp.enrollments.stage-transition', $this->enrollment),
            [
                'decision' => 'waived_with_plan',
                'reason' => 'خطة تعويضية معتمدة لإكمال المهام لاحقاً',
            ]
        );
        $responseStudent->assertForbidden();
        $this->assertSame($this->stage1->id, $this->enrollment->fresh()->current_stage_id);

        $responseAdmin = $this->actingAs($this->admin)->post(
            route('admin.bootcamp.enrollments.stage-transition', $this->enrollment),
            [
                'decision' => 'waived_with_plan',
                'reason' => 'خطة تعويضية معتمدة لإكمال المهام لاحقاً',
            ]
        );
        $responseAdmin->assertRedirect();
        $this->assertSame($this->stage2->id, $this->enrollment->fresh()->current_stage_id);
    }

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
            'verified_by' => $this->admin->id,
            'verified_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->post(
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
