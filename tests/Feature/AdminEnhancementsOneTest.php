<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccessToken;
use App\Models\Application;
use App\Models\ApplicationDraft;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\Certificate;
use App\Models\DailyLog;
use App\Models\EnrollmentStageProgress;
use App\Models\Inquiry;
use App\Models\PointsLedger;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Models\SessionAttendance;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Services\Bootcamp\BootcampStageProgressionService;
use App\Services\Bootcamp\BuddySystemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminEnhancementsOneTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'مشرف بنيان',
            'email' => 'admin-enh@bunyan.test',
            'password' => 'StrongPass123!',
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_safe_delete_program_blocks_when_runs_exist_and_allows_empty_program(): void
    {
        $program = Program::create([
            'type' => 'workshop',
            'slug' => 'prog-del-'.uniqid(),
            'title' => 'برنامج قابل للحذف',
            'short_description' => 'وصف قصير',
            'full_content' => 'محتوى كامل',
            'created_by' => $this->admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'workshop',
            'run_code' => 'WS-DEL-'.uniqid(),
            'cohort_title' => 'دفعة أولى',
            'status' => 'draft',
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.programs.destroy', $program))
            ->assertRedirect()
            ->assertSessionHasErrors('delete_error');
        $this->assertDatabaseHas('programs', ['id' => $program->id]);

        $run->delete();

        $this->actingAs($this->admin)
            ->delete(route('admin.programs.destroy', $program))
            ->assertRedirect()
            ->assertSessionHas('success_message');
        $this->assertDatabaseMissing('programs', ['id' => $program->id]);
    }

    public function test_safe_delete_program_run_blocks_on_certificates_and_cascades_otherwise(): void
    {
        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bc-run-del-'.uniqid(),
            'title' => 'معسكر اختبار الحذف',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->admin->id,
        ]);

        $runWithCert = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-CERT-'.uniqid(),
            'cohort_title' => 'دفعة بشهادة',
            'status' => 'ongoing',
        ]);

        $formWithCert = ProgramFormVersion::create([
            'program_run_id' => $runWithCert->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $runWithCert->update(['active_form_version_id' => $formWithCert->id]);

        $student = Student::create(['full_name' => 'طالب 1', 'email' => 's1@bunyan.test']);
        $appWithCert = Application::create([
            'program_run_id' => $runWithCert->id,
            'student_id' => $student->id,
            'form_version_id' => $formWithCert->id,
            'applicant_snapshot_json' => ['full_name' => 'طالب 1', 'email' => 's1@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        $stageCert = BootcampStage::create([
            'program_run_id' => $runWithCert->id,
            'stage_number' => 1,
            'title' => 'مرحلة 1',
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->addWeek(),
            'shield_refill_quota' => 2,
        ]);

        $enrollmentWithCert = app(BootcampStageProgressionService::class)->enrollAcceptedApplicant($appWithCert);

        Certificate::create([
            'verification_code' => 'BUN-BC-PROTECT',
            'program_run_id' => $runWithCert->id,
            'student_id' => $student->id,
            'application_id' => $appWithCert->id,
            'enrollment_id' => $enrollmentWithCert->id,
            'certificate_type' => 'bootcamp_completion',
            'status' => 'active',
            'recipient_name_on_certificate' => 'طالب 1',
            'issued_by' => $this->admin->id,
            'issued_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.runs.destroy', $runWithCert))
            ->assertRedirect()
            ->assertSessionHasErrors('delete_error');
        $this->assertDatabaseHas('program_runs', ['id' => $runWithCert->id]);

        // Deletable run with full dependency tree (drafts, apps, reviews, stages, enrollments, tasks, buddies)
        $cleanRun = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-CLEAN-'.uniqid(),
            'cohort_title' => 'دفعة بدون شهادات',
            'status' => 'ongoing',
        ]);
        $cleanForm = ProgramFormVersion::create([
            'program_run_id' => $cleanRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $cleanRun->update(['active_form_version_id' => $cleanForm->id]);

        $cleanStage = BootcampStage::create([
            'program_run_id' => $cleanRun->id,
            'stage_number' => 1,
            'title' => 'المرحلة الأولى',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addWeek(),
            'shield_refill_quota' => 2,
        ]);

        $studentA = Student::create(['full_name' => 'أحمد', 'email' => 'ahmad-del@bunyan.test']);
        $studentB = Student::create(['full_name' => 'سليم', 'email' => 'salim-del@bunyan.test']);

        $draft = ApplicationDraft::create([
            'program_run_id' => $cleanRun->id,
            'form_version_id' => $cleanForm->id,
            'submitted_email' => 'draft-del@bunyan.test',
            'applicant_snapshot_json' => ['full_name' => 'مسودة'],
            'answers_json' => [],
            'expires_at' => now()->addDay(),
        ]);
        AccessToken::create([
            'token_hash' => hash('sha256', 'draft-tok'),
            'purpose' => 'draft_email_verification',
            'draft_id' => $draft->id,
            'max_uses' => 1,
            'expires_at' => now()->addDay(),
        ]);

        $appA = Application::create([
            'program_run_id' => $cleanRun->id,
            'student_id' => $studentA->id,
            'form_version_id' => $cleanForm->id,
            'applicant_snapshot_json' => ['full_name' => 'أحمد', 'email' => 'ahmad-del@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);
        $appB = Application::create([
            'program_run_id' => $cleanRun->id,
            'student_id' => $studentB->id,
            'form_version_id' => $cleanForm->id,
            'applicant_snapshot_json' => ['full_name' => 'سليم', 'email' => 'salim-del@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);

        Review::create([
            'student_id' => $studentA->id,
            'application_id' => $appA->id,
            'program_run_id' => $cleanRun->id,
            'verified_badge_type' => 'bootcamp_graduate',
            'rating' => 5,
            'comment' => 'رائع',
            'moderation_status' => 'approved',
        ]);

        $enrA = app(BootcampStageProgressionService::class)->enrollAcceptedApplicant($appA);
        $enrB = app(BootcampStageProgressionService::class)->enrollAcceptedApplicant($appB);
        app(BuddySystemService::class)->createBuddyPair($enrA, $enrB, $this->admin->id);

        $this->actingAs($this->admin)
            ->delete(route('admin.runs.destroy', $cleanRun))
            ->assertRedirect(route('admin.runs.index'))
            ->assertSessionHas('success_message');

        $this->assertDatabaseMissing('program_runs', ['id' => $cleanRun->id]);
        $this->assertDatabaseMissing('applications', ['id' => $appA->id]);
        $this->assertDatabaseMissing('bootcamp_stages', ['id' => $cleanStage->id]);
    }

    public function test_bootcamp_stage_task_session_safe_deletion_and_guard(): void
    {
        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bc-ops-del-'.uniqid(),
            'title' => 'معسكر مراحل',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-OPS-'.uniqid(),
            'cohort_title' => 'دفعة 1',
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
            'title' => 'مرحلة بها طلاب',
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->addWeek(),
            'shield_refill_quota' => 2,
        ]);

        $stage2 = BootcampStage::create([
            'program_run_id' => $run->id,
            'stage_number' => 2,
            'title' => 'مرحلة فارغة',
            'starts_at' => now()->addWeeks(2),
            'ends_at' => now()->addWeeks(4),
            'shield_refill_quota' => 2,
        ]);

        $task = StageTask::create([
            'program_run_id' => $run->id,
            'stage_id' => $stage2->id,
            'title' => 'مهمة تجريبية',
            'description' => 'وصف',
            'acceptance_criteria' => 'معايير',
            'base_points_reward' => 10,
            'improvement_points_reward' => 5,
            'deadline_at' => now()->addWeeks(3),
        ]);

        $session = StageSession::create([
            'program_run_id' => $run->id,
            'stage_id' => $stage2->id,
            'title' => 'جلسة تجريبية',
            'scheduled_at' => now()->addWeeks(2),
        ]);

        $student = Student::create(['full_name' => 'طالب مرحلة', 'email' => 'stg@bunyan.test']);
        $app = Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'form_version_id' => $form->id,
            'applicant_snapshot_json' => ['full_name' => 'طالب مرحلة', 'email' => 'stg@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
        ]);
        $enrollment = app(BootcampStageProgressionService::class)->enrollAcceptedApplicant($app);

        $sub = TaskSubmission::create([
            'program_run_id' => $run->id,
            'task_id' => $task->id,
            'enrollment_id' => $enrollment->id,
            'version_number' => 1,
            'github_repo_url' => 'https://github.com/test/repo',
            'status' => 'approved',
            'submitted_at' => now(),
        ]);

        PointsLedger::create([
            'program_run_id' => $run->id,
            'enrollment_id' => $enrollment->id,
            'idempotency_grant_key' => 'grant-del-test-1',
            'points_delta' => 10,
            'reason_type' => 'task_base',
            'task_id' => $task->id,
            'submission_id' => $sub->id,
            'note_or_justification' => 'اختبار',
        ]);

        SessionAttendance::create([
            'program_run_id' => $run->id,
            'session_id' => $session->id,
            'enrollment_id' => $enrollment->id,
            'status' => 'present_live',
            'evidence_source' => 'moderator_manual',
            'verified_by' => $this->admin->id,
            'verified_at' => now(),
        ]);

        // Stage 1 has active enrollment -> blocked
        $this->actingAs($this->admin)
            ->delete(route('admin.bootcamp.stages.destroy', $stage1))
            ->assertRedirect()
            ->assertSessionHasErrors('delete_error');
        $this->assertDatabaseHas('bootcamp_stages', ['id' => $stage1->id]);

        // Delete task & session individually
        $this->actingAs($this->admin)
            ->delete(route('admin.bootcamp.tasks.destroy', $task))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertDatabaseMissing('stage_tasks', ['id' => $task->id]);

        $this->actingAs($this->admin)
            ->delete(route('admin.bootcamp.sessions.destroy', $session))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertDatabaseMissing('stage_sessions', ['id' => $session->id]);

        // Stage 2 has no enrolled students -> deleted cleanly
        $this->actingAs($this->admin)
            ->delete(route('admin.bootcamp.stages.destroy', $stage2))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertDatabaseMissing('bootcamp_stages', ['id' => $stage2->id]);
    }

    public function test_safe_delete_application_review_and_inquiry(): void
    {
        $program = Program::create([
            'type' => 'workshop',
            'slug' => 'ws-app-del-'.uniqid(),
            'title' => 'ورشة حذف',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'workshop',
            'run_code' => 'WS-APP-DEL',
            'cohort_title' => 'دفعة ورشة',
            'status' => 'ongoing',
        ]);

        $form = ProgramFormVersion::create([
            'program_run_id' => $run->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);

        $student = Student::create(['full_name' => 'متقدم', 'email' => 'appdel@bunyan.test']);
        $protectedApp = Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'form_version_id' => $form->id,
            'applicant_snapshot_json' => ['full_name' => 'متقدم', 'email' => 'appdel@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
            'attendance_status' => 'confirmed_present',
        ]);

        Certificate::create([
            'verification_code' => 'BUN-WS-LOCKED',
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'application_id' => $protectedApp->id,
            'certificate_type' => 'workshop_attendance',
            'status' => 'active',
            'recipient_name_on_certificate' => 'متقدم',
            'issued_by' => $this->admin->id,
            'issued_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.applications.destroy', $protectedApp))
            ->assertRedirect()
            ->assertSessionHasErrors('delete_error');
        $this->assertDatabaseHas('applications', ['id' => $protectedApp->id]);

        $student2 = Student::create(['full_name' => 'متقدم ثاني', 'email' => 'appdel2@bunyan.test']);
        $deletableApp = Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student2->id,
            'form_version_id' => $form->id,
            'applicant_snapshot_json' => ['full_name' => 'متقدم ثاني', 'email' => 'appdel2@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'under_review',
        ]);

        $review = Review::create([
            'student_id' => $student->id,
            'application_id' => $protectedApp->id,
            'program_run_id' => $run->id,
            'verified_badge_type' => 'workshop_attendee',
            'rating' => 5,
            'comment' => 'ممتاز',
            'moderation_status' => 'pending',
        ]);

        $inquiry = Inquiry::create([
            'inquiry_type' => 'mentor',
            'full_name' => 'متطوع',
            'email' => 'inq@bunyan.test',
            'phone_or_telegram' => '@inq',
            'message_or_proposal' => 'أرغب بالتطوع',
            'status' => 'new',
        ]);

        $this->actingAs($this->admin)->delete(route('admin.applications.destroy', $deletableApp))->assertRedirect()->assertSessionHas('success_message');
        $this->assertDatabaseMissing('applications', ['id' => $deletableApp->id]);

        $this->actingAs($this->admin)->delete(route('admin.reviews.destroy', $review))->assertRedirect()->assertSessionHas('success_message');
        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);

        $this->actingAs($this->admin)->delete(route('admin.inquiries.destroy', $inquiry))->assertRedirect()->assertSessionHas('success_message');
        $this->assertDatabaseMissing('inquiries', ['id' => $inquiry->id]);
    }

    public function test_admin_users_management_filters_creation_toggle_and_protections(): void
    {
        $studentUser = User::create([
            'name' => 'طالب مقيد',
            'email' => 'stud-dir@bunyan.test',
            'password' => 'StudentPass123!',
            'role' => 'student',
            'is_active' => true,
        ]);

        Student::create([
            'user_id' => $studentUser->id,
            'full_name' => 'طالب مقيد',
            'email' => 'stud-dir@bunyan.test',
        ]);

        // Students cannot access /admin/users
        $this->actingAs($studentUser)->get(route('admin.users.index'))->assertRedirect(route('student.dashboard'));
        $this->actingAs($studentUser)->getJson(route('admin.users.index'))->assertForbidden();

        // Filter & search
        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['role' => 'student', 'search' => 'stud-dir']))
            ->assertOk()
            ->assertSee('طالب مقيد')
            ->assertDontSee('admin-enh@bunyan.test');

        // Create new admin
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [
                'name' => 'مدير إضافي',
                'email' => 'NewAdmin@Bunyan.Test',
                'password' => 'AdminPass999!',
            ])
            ->assertRedirect()
            ->assertSessionHas('success_message');

        $newAdmin = User::where('email_normalized', 'newadmin@bunyan.test')->firstOrFail();
        $this->assertSame('admin', $newAdmin->role);

        // Cannot toggle or delete self
        $this->actingAs($this->admin)
            ->patch(route('admin.users.toggle-active', $this->admin))
            ->assertSessionHasErrors('user_error');

        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $this->admin))
            ->assertSessionHasErrors('user_error');

        // Cannot delete user who owns a Program (created_by)
        Program::create([
            'type' => 'workshop',
            'slug' => 'owned-prog-'.uniqid(),
            'title' => 'برنامج مملوك',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $newAdmin->id,
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $newAdmin))
            ->assertSessionHasErrors('user_error');
        $this->assertDatabaseHas('users', ['id' => $newAdmin->id]);

        // Toggle active/inactive on student user, and delete clean student user safely
        $this->actingAs($this->admin)
            ->patch(route('admin.users.toggle-active', $studentUser))
            ->assertRedirect()
            ->assertSessionHas('success_message');
        $this->assertFalse($studentUser->fresh()->is_active);
        $this->assertNotNull($studentUser->fresh()->deactivated_at);

        $this->actingAs($this->admin)
            ->patch(route('admin.users.toggle-active', $studentUser))
            ->assertRedirect();
        $this->assertTrue($studentUser->fresh()->is_active);
        $this->assertNull($studentUser->fresh()->deactivated_at);

        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $studentUser))
            ->assertRedirect()
            ->assertSessionHas('success_message');
        $this->assertDatabaseMissing('users', ['id' => $studentUser->id]);
    }

    public function test_csv_export_includes_utf8_bom_arabic_status_dynamic_answers_and_formula_protection(): void
    {
        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bc-csv-'.uniqid(),
            'title' => 'معسكر التصدير',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $this->admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-CSV-01',
            'cohort_title' => 'دفعة التصدير',
            'status' => 'registration_open',
        ]);

        $form = ProgramFormVersion::create([
            'program_run_id' => $run->id,
            'version_number' => 1,
            'schema_snapshot_json' => [
                'questions' => [
                    ['question_uid' => 'q_goal', 'label' => 'هدفك من المعسكر', 'type' => 'short_text'],
                    ['question_uid' => 'q_skills', 'label' => 'المهارات', 'type' => 'multi_select', 'options' => ['PHP', 'SQL']],
                ],
            ],
            'created_by' => $this->admin->id,
        ]);
        $run->update(['active_form_version_id' => $form->id]);

        $student = Student::create([
            'full_name' => 'طارق السالم',
            'email' => 'tariq@bunyan.test',
            'phone' => '+963912345678',
        ]);

        Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'form_version_id' => $form->id,
            'applicant_snapshot_json' => [
                'full_name' => 'طارق السالم',
                'email' => 'tariq@bunyan.test',
                'phone' => '+963912345678',
            ],
            'answers_json' => [
                'q_goal' => '=CMD("calc")',
                'q_skills' => ['PHP', 'SQL'],
            ],
            'email_verified_at' => now(),
            'status' => 'accepted',
            'interview_confirmed' => true,
            'attendance_status' => 'confirmed_present',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.runs.applications.export', $run));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $body = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('الرقم', $body);
        $this->assertStringContainsString('هدفك من المعسكر', $body);
        $this->assertStringContainsString('مقبول', $body);
        $this->assertStringContainsString('حاضر', $body);
        $this->assertStringContainsString('PHP، SQL', $body);
        $this->assertStringContainsString("'+963912345678", $body);
        $this->assertStringContainsString("'=CMD", $body);
    }
}
