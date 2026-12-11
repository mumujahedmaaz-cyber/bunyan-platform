<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\Certificate;
use App\Models\DailyLog;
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
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Bootcamp\BuddySystemService;
use App\Services\Bootcamp\TaskSubmissionReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAndPortalEnhancementsTwoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'مشرف المعسكر',
            'email' => 'admin-enh2@bunyan.test',
            'password' => 'StrongPass123!',
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_student_portal_displays_stage_progress_buddy_card_and_reviewer_feedback_resubmission(): void
    {
        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bc-portal-e2-'.uniqid(),
            'title' => 'معسكر المهارات المتقدمة',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-E2-01',
            'cohort_title' => 'دفعة البوابة المطورة',
            'status' => 'ongoing',
        ]);

        $form = ProgramFormVersion::create([
            'program_run_id' => $run->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $run->update(['active_form_version_id' => $form->id]);

        $stage1 = BootcampStage::create([
            'program_run_id' => $run->id,
            'stage_number' => 1,
            'title' => 'مرحلة الأساسيات',
            'starts_at' => now()->subWeeks(3),
            'ends_at' => now()->subWeek(),
            'shield_refill_quota' => 2,
        ]);
        $stage2 = BootcampStage::create([
            'program_run_id' => $run->id,
            'stage_number' => 2,
            'title' => 'مرحلة البناء التطبيقي',
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->addWeeks(2),
            'shield_refill_quota' => 2,
        ]);
        $stage3 = BootcampStage::create([
            'program_run_id' => $run->id,
            'stage_number' => 3,
            'title' => 'مرحلة التخرج النهائية',
            'starts_at' => now()->addWeeks(2),
            'ends_at' => now()->addWeeks(5),
            'shield_refill_quota' => 2,
        ]);

        $task = StageTask::create([
            'program_run_id' => $run->id,
            'stage_id' => $stage2->id,
            'title' => 'مشروع المرحلة الثانية',
            'description' => 'تطوير خدمة ويب متكاملة',
            'acceptance_criteria' => 'تغطية كافة المسارات',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 40,
            'improvement_points_reward' => 10,
            'deadline_at' => now()->addWeek(),
        ]);

        $studentUser = User::create([
            'name' => 'نور الهدى',
            'email' => 'noor@bunyan.test',
            'password' => 'StudentPass123!',
            'role' => 'student',
            'is_active' => true,
        ]);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'full_name' => 'نور الهدى',
            'email' => 'noor@bunyan.test',
        ]);

        $buddyStudent = Student::create([
            'full_name' => 'ريم الخطيب',
            'email' => 'reem@bunyan.test',
            'telegram_username_cached' => 'reem_dev',
        ]);

        $appA = Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'form_version_id' => $form->id,
            'applicant_snapshot_json' => ['full_name' => 'نور الهدى', 'email' => 'noor@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);
        $appB = Application::create([
            'program_run_id' => $run->id,
            'student_id' => $buddyStudent->id,
            'form_version_id' => $form->id,
            'applicant_snapshot_json' => ['full_name' => 'ريم الخطيب', 'email' => 'reem@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        $progression = app(BootcampStageProgressionService::class);
        $enrA = $progression->enrollAcceptedApplicant($appA);
        $enrB = $progression->enrollAcceptedApplicant($appB);

        // Advance student A from stage 1 to stage 2
        EnrollmentStageProgress::where('enrollment_id', $enrA->id)
            ->where('stage_id', $stage1->id)
            ->update(['status' => 'passed', 'decided_at' => now()]);
        EnrollmentStageProgress::create([
            'program_run_id' => $run->id,
            'enrollment_id' => $enrA->id,
            'stage_id' => $stage2->id,
            'status' => 'in_progress',
            'entered_at' => now(),
        ]);
        $enrA->update(['current_stage_id' => $stage2->id]);

        // Pair buddies with shared streak
        $pair = app(BuddySystemService::class)->createBuddyPair($enrA->fresh(), $enrB, $this->admin->id);
        $pair->update(['shared_streak_days' => 5]);

        // Submit version 1 and request changes with reviewer feedback
        $reviewService = app(TaskSubmissionReviewService::class);
        $sub1 = $reviewService->submitTaskSolution(
            $enrA->fresh(),
            $task,
            'https://github.com/noor/stage2',
            'sha111',
            'التسليم الأول للمشروع'
        );
        $reviewService->reviewSubmission(
            $sub1,
            $this->admin->id,
            'changes_requested',
            'يرجى إضافة اختبارات التحقق من الصلاحيات'
        );

        $this->actingAs($studentUser)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('مسار تقدم المراحل')
            ->assertSee('مكتملة ✓')
            ->assertSee('الحالية')
            ->assertSee('قادمة')
            ->assertSee('مرحلة الأساسيات')
            ->assertSee('مرحلة البناء التطبيقي')
            ->assertSee('مرحلة التخرج النهائية')
            ->assertSee('شريك المعسكر (Buddy)')
            ->assertSee('ريم الخطيب')
            ->assertDontSee('reem@bunyan.test')
            ->assertDontSee('@reem_dev')
            ->assertSee('5 يوم')
            ->assertSee('مطلوب تعديلات من المراجع:')
            ->assertSee('يرجى إضافة اختبارات التحقق من الصلاحيات')
            ->assertSee('إعادة تسليم نسخة جديدة (الإصدار #2)');

        // Student resubmits version 2
        $this->post(route('student.tasks.submit', [$enrA->fresh(), $task]), [
            'github_repo_url' => 'https://github.com/noor/stage2',
            'commit_sha' => 'sha222',
            'explanation_text' => 'أضفت اختبارات الصلاحيات المطلوبة بالكامل',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('task_submissions', [
            'enrollment_id' => $enrA->id,
            'task_id' => $task->id,
            'version_number' => 2,
            'status' => 'pending_review',
        ]);
    }

    public function test_admin_bootcamp_workspace_blockers_attendance_shields_and_certificate_project_fields(): void
    {
        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bc-ws-e2-'.uniqid(),
            'title' => 'معسكر العمليات المتكاملة',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-WS-E2',
            'cohort_title' => 'دفعة العمليات',
            'status' => 'ongoing',
        ]);

        $form = ProgramFormVersion::create([
            'program_run_id' => $run->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $run->update(['active_form_version_id' => $form->id]);

        $stage = BootcampStage::create([
            'program_run_id' => $run->id,
            'stage_number' => 1,
            'title' => 'المرحلة الأولى',
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->addWeeks(2),
            'shield_refill_quota' => 2,
        ]);

        $session = StageSession::create([
            'program_run_id' => $run->id,
            'stage_id' => $stage->id,
            'title' => 'جلسة معمارية النظم',
            'scheduled_at' => now()->subDay(),
        ]);

        $student = Student::create(['full_name' => 'خالد عمر', 'email' => 'khaled-e2@bunyan.test']);
        $app = Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'form_version_id' => $form->id,
            'applicant_snapshot_json' => ['full_name' => 'خالد عمر', 'email' => 'khaled-e2@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        $enrollment = app(BootcampStageProgressionService::class)->enrollAcceptedApplicant($app);

        $blockerLog = DailyLog::create([
            'program_run_id' => $run->id,
            'enrollment_id' => $enrollment->id,
            'log_date' => now()->format('Y-m-d'),
            'hours_studied' => 2.5,
            'accomplishment_summary' => 'إعداد البيئة',
            'has_blocker' => true,
            'blocker_details' => 'مشكلة في إعداد Composer محلياً',
            'blocker_status' => 'open',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.bootcamp.workspace', $run))
            ->assertOk()
            ->assertSee('العوائق اليومية المفتوحة (1)')
            ->assertSee('مشكلة في إعداد Composer محلياً')
            ->assertSee('تحديد كمحلول')
            ->assertSee('تسجيل حضور الطلاب')
            ->assertSee('درع / إجازة');

        // Resolve blocker
        $this->actingAs($this->admin)
            ->post(route('admin.bootcamp.daily-logs.resolve-blocker', $blockerLog), [
                'blocker_status' => 'resolved',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('resolved', $blockerLog->fresh()->blocker_status);

        // Record session attendance
        $this->actingAs($this->admin)
            ->post(route('admin.bootcamp.sessions.attendance', $session), [
                'enrollment_id' => $enrollment->id,
                'status' => 'present_live',
                'evidence_source' => 'moderator_manual',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('session_attendances', [
            'session_id' => $session->id,
            'enrollment_id' => $enrollment->id,
            'status' => 'present_live',
        ]);

        // Grant shield
        $this->actingAs($this->admin)
            ->post(route('admin.bootcamp.enrollments.grant-shield', $enrollment), [
                'action_type' => 'admin_manual_grant',
                'start_date' => now()->format('Y-m-d'),
                'end_date' => now()->format('Y-m-d'),
                'reason' => 'تكريم الالتزام المتميز',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(3, $enrollment->fresh()->shields_remaining_in_stage);

        // Mark graduated and check certificate project fields appear and persist
        $enrollment->update(['academic_status' => 'completed_graduated', 'graduated_at' => now()]);

        $this->actingAs($this->admin)
            ->get(route('admin.bootcamp.workspace', $run))
            ->assertOk()
            ->assertSee('final_project_github_url')
            ->assertSee('is_project_url_public');

        $this->actingAs($this->admin)
            ->post(route('admin.bootcamp.enrollments.issue-certificate', $enrollment), [
                'final_project_github_url' => 'https://github.com/khaled/graduation-project',
                'is_project_url_public' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('certificates', [
            'enrollment_id' => $enrollment->id,
            'final_project_github_url' => 'https://github.com/khaled/graduation-project',
            'is_project_url_public' => true,
        ]);
    }

    public function test_certificate_verify_page_has_print_pdf_and_linkedin_add_button(): void
    {
        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bc-cert-e2-'.uniqid(),
            'title' => 'معسكر الأمن السيبراني',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-CERT-E2',
            'cohort_title' => 'الدفعة الأولى',
            'status' => 'completed',
        ]);

        $form = ProgramFormVersion::create([
            'program_run_id' => $run->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $run->update(['active_form_version_id' => $form->id]);

        BootcampStage::create([
            'program_run_id' => $run->id,
            'stage_number' => 1,
            'title' => 'المرحلة الأولى',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subWeek(),
            'shield_refill_quota' => 2,
        ]);

        $student = Student::create(['full_name' => 'يوسف النجار', 'email' => 'yusuf@bunyan.test']);
        $app = Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'form_version_id' => $form->id,
            'applicant_snapshot_json' => ['full_name' => 'يوسف النجار', 'email' => 'yusuf@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        $enrollment = app(BootcampStageProgressionService::class)->enrollAcceptedApplicant($app);
        $issuedAt = now()->setDate(2026, 6, 15);

        Certificate::create([
            'verification_code' => 'BUN-BC-LNKD26',
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'application_id' => $app->id,
            'enrollment_id' => $enrollment->id,
            'certificate_type' => 'bootcamp_completion',
            'status' => 'active',
            'recipient_name_on_certificate' => 'يوسف النجار',
            'issued_by' => $this->admin->id,
            'issued_at' => $issuedAt,
        ]);

        $response = $this->get(route('public.certificates.verify', 'BUN-BC-LNKD26'));

        $response->assertOk()
            ->assertSee('@media print', false)
            ->assertSee('window.print()', false)
            ->assertSee('طباعة / حفظ كـ PDF')
            ->assertSee('أضفها إلى LinkedIn')
            ->assertSee('https://www.linkedin.com/profile/add?', false)
            ->assertSee('startTask=CERTIFICATION_NAME', false)
            ->assertSee('certId=BUN-BC-LNKD26', false)
            ->assertSee('issueYear=2026', false)
            ->assertSee('issueMonth=6', false);
    }

    public function test_public_home_page_displays_quick_filters_run_metadata_and_faq(): void
    {
        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bc-home-e2-'.uniqid(),
            'title' => 'معسكر الحوسبة السحابية',
            'short_description' => 'وصف المعسكر',
            'full_content' => 'محتوى كامل',
            'is_published_on_catalog' => true,
            'created_by' => $this->admin->id,
        ]);

        ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-HOME-01',
            'cohort_title' => 'دفعة السحابة الأولى',
            'status' => 'registration_open',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(26),
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('data-quick-filter="all"', false)
            ->assertSee('data-quick-filter="bootcamp"', false)
            ->assertSee('data-quick-filter="workshop"', false)
            ->assertSee('data-quick-filter="recorded"', false)
            ->assertSee('لقاءات مسجّلة')
            ->assertSee('تاريخ البدء:')
            ->assertSee('المدة:')
            ->assertSee('3 أسابيع')
            ->assertSee('الأسئلة الشائعة')
            ->assertSee('هل برامج ومعسكرات منصة بنيان مجانية؟');
    }
}
