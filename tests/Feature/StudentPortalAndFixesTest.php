<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Application;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\DailyLog;
use App\Models\NotificationDelivery;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Services\Admissions\ApplicationScreeningService;
use App\Services\Admissions\SafeApplicationService;
use App\Services\Credentials\CertificateAndReviewService;
use App\Services\Telegram\SaddadTelegramBotService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Tests\TestCase;

class StudentPortalAndFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_runs_cleanly_on_sqlite_and_populates_normalized_emails(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email_normalized', 'admin@bunyan.team')->first();
        $studentUser = User::where('email_normalized', 'student@bunyan.team')->first();

        $this->assertNotNull($admin);
        $this->assertSame('admin', $admin->role);
        $this->assertNotNull($studentUser);
        $this->assertSame('student', $studentUser->role);
    }

    public function test_guest_redirects_and_branded_error_page_do_not_expose_admin_login_to_guests_or_students(): void
    {
        $this->get('/student/dashboard')->assertRedirect(route('student.login'));
        $this->get('/admin')->assertRedirect(route('admin.login'));

        $this->get('/non-existent-page-404')
            ->assertNotFound()
            ->assertSee(route('student.login'))
            ->assertDontSee(route('admin.login'));

        $studentUser = User::create([
            'name' => 'طالب',
            'email' => 'student-err@bunyan.test',
            'password' => 'Pass1234!',
            'role' => 'student',
            'is_active' => true,
        ]);

        $this->actingAs($studentUser)
            ->get('/admin/non-existent-page')
            ->assertNotFound()
            ->assertSee(route('student.dashboard'))
            ->assertDontSee(route('admin.login'));
    }

    public function test_admin_login_uses_normalized_email_and_rejects_student_accounts(): void
    {
        $admin = User::create([
            'name' => 'مشرف',
            'email' => 'Admin.User@Bunyan.Test',
            'password' => 'AdminPass123!',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $studentUser = User::create([
            'name' => 'طالب',
            'email' => 'student.only@bunyan.test',
            'password' => 'StudentPass123!',
            'role' => 'student',
            'is_active' => true,
        ]);

        $this->post('/admin/login', [
            'email' => 'admin.user@bunyan.test',
            'password' => 'AdminPass123!',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->post(route('admin.logout'));
        $this->assertGuest();

        $this->post('/admin/login', [
            'email' => 'student.only@bunyan.test',
            'password' => 'StudentPass123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Signed-in student visiting /admin/login is routed to student dashboard instead of admin login form
        $this->actingAs($studentUser)->get(route('admin.login'))->assertRedirect(route('student.dashboard'));
    }

    public function test_admin_can_enroll_and_activate_accepted_bootcamp_student_who_can_then_use_portal(): void
    {
        config([
            'mail.from.address' => 'noreply@bunyan.test',
            'mail.from.name' => 'Bunyan Platform',
        ]);

        $admin = User::create([
            'name' => 'مدير بُنيان',
            'email' => 'admin-flow@bunyan.test',
            'password' => 'Pass1234!',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'bc-portal-'.uniqid(),
            'title' => 'معسكر تطوير الويب',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-PORTAL-'.uniqid(),
            'cohort_title' => 'الدفعة التفاعلية',
            'status' => 'ongoing',
        ]);

        $form = ProgramFormVersion::create([
            'program_run_id' => $run->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $admin->id,
        ]);
        $run->update(['active_form_version_id' => $form->id]);

        $student = Student::create([
            'full_name' => 'سارة المنصور',
            'email' => 'sara.mansour@bunyan.test',
            'email_verified_at' => now(),
        ]);

        $application = Application::create([
            'program_run_id' => $run->id,
            'form_version_id' => $form->id,
            'student_id' => $student->id,
            'applicant_snapshot_json' => ['full_name' => $student->full_name, 'email' => $student->email],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
            'interview_confirmed' => true,
        ]);

        // Before creating Stage 1, admin button returns a friendly validation error instead of 404/500
        $this->actingAs($admin)
            ->post(route('admin.applications.enroll-and-activate', $application))
            ->assertRedirect()
            ->assertSessionHasErrors('bootcamp_enroll_error');

        $stage1 = BootcampStage::create([
            'program_run_id' => $run->id,
            'stage_number' => 1,
            'title' => 'المرحلة الأولى: التأسيس',
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->addWeeks(2),
            'shield_refill_quota' => 2,
            'is_published' => true,
        ]);

        $task = StageTask::create([
            'program_run_id' => $run->id,
            'stage_id' => $stage1->id,
            'title' => 'بناء واجهة برمجية',
            'description' => 'بناء API متكامل مع اختبارات',
            'acceptance_criteria' => 'تغطية الاختبارات الأساسية',
            'is_mandatory_stage_project' => true,
            'base_points_reward' => 50,
            'deadline_at' => now()->addDays(7),
        ]);

        StageSession::create([
            'program_run_id' => $run->id,
            'stage_id' => $stage1->id,
            'title' => 'جلسة مراجعة الكود',
            'scheduled_at' => now()->addDay(),
            'meeting_url' => 'https://meet.example.test/session-1',
        ]);

        // Now enrolling & activating creates Student User, links Student, enrolls in Stage 1, and sends mail via Laravel Mail
        $this->actingAs($admin)
            ->post(route('admin.applications.enroll-and-activate', $application))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $enrollment = BootcampEnrollment::where('application_id', $application->id)->first();
        $this->assertNotNull($enrollment);
        $this->assertNotNull($student->fresh()->user_id);

        /** @var array<int, SentMessage> $messages */
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages()->all();
        $this->assertNotEmpty($messages);
        $lastEmail = end($messages)->getOriginalMessage();
        $this->assertSame('noreply@bunyan.test', $lastEmail->getFrom()[0]->getAddress());
        $html = (string) $lastEmail->getHtmlBody();
        preg_match('/activate\/([^\?"&]+)/', $html, $matches);
        $this->assertNotEmpty($matches[1]);

        $this->post(route('admin.logout'));

        // Student completes password setup & enters dashboard
        $this->get(route('student.password.setup', ['token' => $matches[1], 'email' => $student->email]))
            ->assertOk();

        $this->post(route('student.password.setup.submit'), [
            'token' => $matches[1],
            'email' => $student->email,
            'password' => 'SaraStrongPass99!',
            'password_confirmation' => 'SaraStrongPass99!',
        ])->assertRedirect(route('student.dashboard'));

        $this->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('بناء واجهة برمجية')
            ->assertSee('جلسة مراجعة الكود')
            ->assertSee('المرحلة الأولى: التأسيس')
            ->assertSee('نشط')
            ->assertSee('مقبول');

        // Student submits daily log with blocker
        $this->post(route('student.daily-log.store', $enrollment), [
            'hours_studied' => 3.5,
            'accomplishment_summary' => 'أنهيت إعداد المسارات الأساسية والاختبارات',
            'has_blocker' => '1',
            'blocker_details' => 'بحاجة لمراجعة إعدادات قاعدة البيانات',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $log = DailyLog::where('enrollment_id', $enrollment->id)->firstOrFail();
        $this->assertTrue($log->has_blocker);
        $this->assertSame('بحاجة لمراجعة إعدادات قاعدة البيانات', $log->blocker_details);

        // Student submits task solution; javascript/data schemes rejected cleanly
        $this->post(route('student.tasks.submit', [$enrollment, $task]), [
            'github_repo_url' => 'javascript:alert(1)',
            'explanation_text' => 'محاولة رابط غير آمن',
        ])->assertSessionHasErrors('github_repo_url');

        $this->post(route('student.tasks.submit', [$enrollment, $task]), [
            'github_repo_url' => 'https://github.com/sara/bunyan-api',
            'commit_sha' => 'abc1234',
            'explanation_text' => 'تم تنفيذ كل المسارات المطلوبة مع اختبارات كاملة',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $submission = TaskSubmission::where('enrollment_id', $enrollment->id)->where('task_id', $task->id)->first();
        $this->assertNotNull($submission);
        $this->assertSame('pending_review', $submission->status);

        $this->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('قيد المراجعة')
            ->assertSee('أنهيت إعداد المسارات الأساسية')
            ->assertSee('يوجد عائق');

        // Eliminated enrollment daily log returns controlled validation error instead of 500
        $enrollment->update(['academic_status' => 'eliminated', 'eliminated_at' => now()]);
        $this->post(route('student.daily-log.store', $enrollment), [
            'hours_studied' => 2,
            'accomplishment_summary' => 'محاولة تسجيل بعد الاستبعاد',
        ])->assertRedirect()->assertSessionHasErrors('daily_log');
    }

    public function test_direct_laravel_mail_sending_across_core_flows_without_outbox_consumer_flag(): void
    {
        config([
            'services.resend.verification_consumer_enabled' => false,
            'mail.from.address' => 'direct@bunyan.test',
            'mail.from.name' => 'Bunyan Direct',
        ]);

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-direct@bunyan.test',
            'password' => 'Pass1234!',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $program = Program::create([
            'type' => 'workshop',
            'slug' => 'ws-direct-'.uniqid(),
            'title' => 'ورشة مباشرة',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'created_by' => $admin->id,
        ]);

        $run = ProgramRun::create([
            'program_id' => $program->id,
            'program_type' => 'workshop',
            'run_code' => 'WS-DIRECT-'.uniqid(),
            'cohort_title' => 'دفعة البريد المباشر',
            'status' => 'registration_open',
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(5),
        ]);

        $form = ProgramFormVersion::create([
            'program_run_id' => $run->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $admin->id,
        ]);
        $run->update(['active_form_version_id' => $form->id]);

        // 1. Draft verification email sent directly
        $draftResult = app(SafeApplicationService::class)->submitDraft($run, [
            'full_name' => 'زياد العلي',
            'email' => 'ziad@bunyan.test',
        ], []);

        $verifyDelivery = NotificationDelivery::where('draft_id', $draftResult['draft']->id)->sole();
        $this->assertSame('accepted_by_provider', $verifyDelivery->status);

        $app = app(SafeApplicationService::class)->verifyDraftAndCommit($draftResult['plain_verification_token']);
        $screening = app(ApplicationScreeningService::class);
        $screening->recordDecision($app, 'accepted', $admin->id);

        // 2. Decision email sent directly
        $screening->dispatchPendingDecisionNotifications($run->id, $admin->id);
        $decisionDelivery = NotificationDelivery::where('application_id', $app->id)
            ->where('message_type', 'decision_accepted')
            ->sole();
        $this->assertSame('accepted_by_provider', $decisionDelivery->status);

        // 3. Certificate issued & 4. Review invitation emails sent directly
        $app->update(['attendance_status' => 'confirmed_present', 'attendance_confirmed_at' => now()]);
        $certs = app(CertificateAndReviewService::class);
        $cert = $certs->issueWorkshopCertificate($app->fresh(), $admin->id);
        $certDelivery = NotificationDelivery::where('message_type', 'certificate_issued')->sole();
        $this->assertSame('accepted_by_provider', $certDelivery->status);

        $certs->requestReviewToken('ziad@bunyan.test', $run->id);
        $reviewDelivery = NotificationDelivery::where('message_type', 'post_event_survey')->sole();
        $this->assertSame('accepted_by_provider', $reviewDelivery->status);

        // 5. Telegram relink email sent directly
        $student = $app->student;
        $student->update(['telegram_chat_id' => 777001]);
        app(SaddadTelegramBotService::class)->initiateTelegramRelink($student, $admin->id);

        $relinkDelivery = NotificationDelivery::where('student_id', $student->id)
            ->where('message_type', 'email_verification')
            ->sole();
        $this->assertSame('accepted_by_provider', $relinkDelivery->status);

        $sentEmails = Mail::mailer('array')->getSymfonyTransport()->messages()->all();
        $this->assertGreaterThanOrEqual(5, count($sentEmails));
        foreach ($sentEmails as $sent) {
            $this->assertSame('direct@bunyan.test', $sent->getOriginalMessage()->getFrom()[0]->getAddress());
        }
    }

    public function test_operational_fixes_for_slugs_featured_reviews_knowledge_url_metrics_and_admin_bot_role(): void
    {
        $admin = User::create([
            'name' => 'Admin Op',
            'email' => 'admin-op@bunyan.test',
            'password' => 'Pass1234!',
            'role' => 'admin',
            'is_active' => true,
            'telegram_chat_id' => 665544,
        ]);

        // 1. Arabic program title creates clean non-dash slug; duplicate normalized slug returns validation error instead of 500
        $this->actingAs($admin)->post(route('admin.programs.store'), [
            'type' => 'bootcamp',
            'title' => 'معسكر هندسة النظم',
            'slug' => 'Systems Engineering',
            'short_description' => 'وصف مختصر',
            'full_content' => 'محتوى كامل',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('programs', ['slug' => 'systems-engineering']);

        $this->actingAs($admin)->post(route('admin.programs.store'), [
            'type' => 'bootcamp',
            'title' => 'معسكر ثانٍ',
            'slug' => 'systems engineering',
            'short_description' => 'وصف مختصر',
            'full_content' => 'محتوى كامل',
        ])->assertRedirect()->assertSessionHasErrors('slug');

        $this->actingAs($admin)->post(route('admin.programs.store'), [
            'type' => 'workshop',
            'title' => '🚀 !!!',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $fallbackProgram = Program::where('title', '🚀 !!!')->firstOrFail();
        $this->assertStringStartsWith('program-', $fallbackProgram->slug);

        $this->actingAs($admin)->post(route('admin.programs.store'), [
            'type' => 'workshop',
            'title' => 'ورشة عربية خالصة',
            'short_description' => 'وصف',
            'full_content' => 'محتوى',
            'is_published_on_catalog' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $arabicProgram = Program::where('title', 'ورشة عربية خالصة')->firstOrFail();
        $this->assertFalse(str_starts_with($arabicProgram->slug, '-'));

        // 2. Review featured checkbox can be unchecked cleanly via AdminModerationController
        $revRun = ProgramRun::create([
            'program_id' => $arabicProgram->id,
            'program_type' => 'workshop',
            'run_code' => 'WS-REV-1',
            'cohort_title' => 'دفعة التقييم',
            'status' => 'completed',
        ]);
        $revForm = ProgramFormVersion::create([
            'program_run_id' => $revRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $admin->id,
        ]);
        $revStudent = Student::create(['full_name' => 'مقيم', 'email' => 'rev@bunyan.test']);
        $revApp = Application::create([
            'program_run_id' => $revRun->id,
            'form_version_id' => $revForm->id,
            'student_id' => $revStudent->id,
            'applicant_snapshot_json' => ['full_name' => 'مقيم', 'email' => 'rev@bunyan.test'],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => 'accepted',
            'attendance_status' => 'confirmed_present',
        ]);
        $review = Review::create([
            'student_id' => $revStudent->id,
            'application_id' => $revApp->id,
            'verified_badge_type' => 'workshop_attendee',
            'rating' => 5,
            'comment' => 'ممتاز جداً',
            'moderation_status' => 'approved',
            'is_featured_on_home' => true,
        ]);

        $this->actingAs($admin)->patch(route('admin.reviews.update', $review), [
            'moderation_status' => 'approved',
            'is_featured_on_home' => '0',
        ])->assertRedirect();
        $this->assertFalse($review->fresh()->is_featured_on_home);

        // 3. SaddadKnowledgeController accepts local http://127.0.0.1:8000 in non-production
        config(['app.url' => 'http://127.0.0.1:8000']);
        $this->actingAs($admin)->post(route('admin.saddad.knowledge.store'), [
            'question_or_title' => 'ما شروط التقديم؟',
            'answer_markdown' => 'التقديم متاح إلكترونياً عبر صفحة البرنامج.',
            'source_reference_url' => 'http://127.0.0.1:8000/programs',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // 4. Closed registration does not increment form_starts_total
        $closedRun = ProgramRun::create([
            'program_id' => $arabicProgram->id,
            'program_type' => 'workshop',
            'run_code' => 'WS-CLOSED-1',
            'cohort_title' => 'دفعة مغلقة',
            'status' => 'registration_closed',
            'form_starts_total' => 0,
        ]);
        $this->post(route('public.runs.apply', [$arabicProgram->slug, $closedRun->run_code]), [
            'full_name' => 'متقدم متأخر',
            'email' => 'late@bunyan.test',
            'privacy_consent' => '1',
            'adult_confirmation' => '1',
        ])->assertSessionHasErrors('registration');
        $this->assertSame(0, $closedRun->fresh()->form_starts_total);

        // 5. SaddadTelegramBotService recognizes role=admin for mentor_queue_count
        $homePayload = app(SaddadTelegramBotService::class)->buildHomePayloadForChatId(665544);
        $this->assertArrayHasKey('mentor_queue_count', $homePayload);
    }
}
