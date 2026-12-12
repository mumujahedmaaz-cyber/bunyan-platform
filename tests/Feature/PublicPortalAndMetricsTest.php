<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccessToken;
use App\Models\Application;
use App\Models\ApplicationDraft;
use App\Models\AutomationOutbox;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
use App\Models\Certificate;
use App\Models\NotificationDelivery;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Models\SiteMetric;
use App\Models\Student;
use App\Models\User;
use App\Services\Analytics\SiteMetricsService;
use App\Services\Security\AccessTokenService;
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class PublicPortalAndMetricsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Program $bootcampProgram;

    private Program $workshopProgram;

    private ProgramRun $bootcampRun;

    private BootcampStage $bootcampStage;

    private ProgramRun $workshopRun;

    private ProgramFormVersion $workshopForm;

    private SiteMetricsService $metricsService;

    private AccessTokenService $tokenService;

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
            'slug' => 'bootcamp-fullstack-'.uniqid(),
            'title' => 'معسكر تطوير الويب المتكامل',
            'short_description' => 'معسكر برمجي مكثف لتأهيل مهندسي البرمجيات.',
            'full_content' => 'محتوى تفصيلي للمعسكر التدريبي.',
            'is_published_on_catalog' => true,
            'created_by' => $this->admin->id,
        ]);

        $this->workshopProgram = Program::create([
            'type' => 'workshop',
            'slug' => 'workshop-ai-'.uniqid(),
            'title' => 'ورشة الذكاء الاصطناعي التوليدي',
            'short_description' => 'ورشة تطبيقية في الذكاء الاصطناعي.',
            'full_content' => 'محتوى تفصيلي لورشة العمل.',
            'is_published_on_catalog' => true,
            'created_by' => $this->admin->id,
        ]);

        $this->bootcampRun = ProgramRun::create([
            'program_id' => $this->bootcampProgram->id,
            'program_type' => 'bootcamp',
            'run_code' => 'BC-'.uniqid(),
            'cohort_title' => 'الدفعة الأولى 2026',
            'status' => 'completed',
            'page_views_total' => 250,
            'starts_at' => now()->subMonths(3),
            'ends_at' => now()->subMonth(),
        ]);

        $bootcampForm = ProgramFormVersion::create([
            'program_run_id' => $this->bootcampRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []],
            'created_by' => $this->admin->id,
        ]);
        $this->bootcampRun->update(['active_form_version_id' => $bootcampForm->id]);

        $this->bootcampStage = BootcampStage::create([
            'program_run_id' => $this->bootcampRun->id,
            'stage_number' => 1,
            'title' => 'المرحلة الأولى',
            'starts_at' => now()->subMonths(3),
            'ends_at' => now()->subMonth(),
            'is_published' => true,
        ]);

        $this->workshopRun = ProgramRun::create([
            'program_id' => $this->workshopProgram->id,
            'program_type' => 'workshop',
            'run_code' => 'WS-'.uniqid(),
            'cohort_title' => 'دفعة الربيع 2026',
            'status' => 'registration_open',
            'page_views_total' => 150,
            'live_meeting_url' => 'https://meet.google.com/abc-defg-hij',
            'registration_starts_at' => now()->subDay(),
            'registration_ends_at' => now()->addDays(10),
            'starts_at' => now()->addDays(12),
            'ends_at' => now()->addDays(13),
        ]);

        $this->workshopForm = ProgramFormVersion::create([
            'program_run_id' => $this->workshopRun->id,
            'version_number' => 1,
            'schema_snapshot_json' => [
                'questions' => [
                    [
                        'question_uid' => 'q_experience',
                        'type' => 'short_text',
                        'label' => 'سنوات الخبرة في البرمجة',
                        'required' => true,
                    ],
                    [
                        'question_uid' => 'q_motivation',
                        'type' => 'long_text',
                        'label' => 'لماذا ترغب في حضور هذه الورشة؟',
                        'required' => false,
                    ],
                ],
            ],
            'created_by' => $this->admin->id,
        ]);

        $this->workshopRun->update(['active_form_version_id' => $this->workshopForm->id]);

        $this->metricsService = app(SiteMetricsService::class);
        $this->tokenService = app(AccessTokenService::class);
    }

    /**
     * Test 1: SiteMetricsService Exact Calculation Test.
     */
    public function test_site_metrics_exact_calculation(): void
    {
        // 1. Set historical base values for metrics
        SiteMetric::where('metric_key', 'total_applications_submitted')->update(['historical_base_value' => 500]);
        SiteMetric::where('metric_key', 'bootcamp_graduates_count')->update(['historical_base_value' => 50]);

        // 2. Create sample students and applications
        $student1 = Student::create(['full_name' => 'Student One', 'email' => 's1@example.com']);
        $student2 = Student::create(['full_name' => 'Student Two', 'email' => 's2@example.com']);
        $student3 = Student::create(['full_name' => 'Student Three', 'email' => 's3@example.com']);

        // App 1: Student 1 accepted in bootcamp run
        $app1 = $this->makeAppRecord($this->bootcampRun, $student1, 'accepted', 'confirmed_present');

        // App 2: Student 2 waitlisted in bootcamp run
        $app2 = $this->makeAppRecord($this->bootcampRun, $student2, 'waitlisted', 'unverified');

        // App 3: Student 1 also applied to workshop run (accepted)
        $this->makeAppRecord($this->workshopRun, $student1, 'accepted', 'confirmed_present');

        // App 4: Student 3 applied to workshop run (under_review)
        $this->makeAppRecord($this->workshopRun, $student3, 'under_review', 'unverified');

        // 3. Create 1 completed workshop run
        $completedWorkshop = ProgramRun::create([
            'program_id' => $this->workshopProgram->id,
            'program_type' => 'workshop',
            'run_code' => 'WS-COMPLETED-'.uniqid(),
            'cohort_title' => 'Completed Workshop',
            'status' => 'completed',
            'page_views_total' => 100,
        ]);

        // 4. Create active and revoked bootcamp certificates
        $enrollment1 = BootcampEnrollment::create([
            'program_run_id' => $this->bootcampRun->id,
            'application_id' => $app1->id,
            'current_stage_id' => $this->bootcampStage->id,
            'academic_status' => 'completed_graduated',
        ]);

        // Active certificate for student 1
        Certificate::create([
            'verification_code' => 'BUN-BC-ACTIVE01',
            'program_run_id' => $this->bootcampRun->id,
            'student_id' => $student1->id,
            'application_id' => $app1->id,
            'enrollment_id' => $enrollment1->id,
            'certificate_type' => 'bootcamp_completion',
            'status' => 'active',
            'recipient_name_on_certificate' => 'Student One',
            'issued_by' => $this->admin->id,
            'issued_at' => now(),
        ]);

        $enrollment2 = BootcampEnrollment::create([
            'program_run_id' => $this->bootcampRun->id,
            'application_id' => $app2->id,
            'current_stage_id' => $this->bootcampStage->id,
            'academic_status' => 'completed_graduated',
        ]);

        // Revoked certificate for student 2 (must NOT count towards active graduates)
        Certificate::create([
            'verification_code' => 'BUN-BC-REVOKED02',
            'program_run_id' => $this->bootcampRun->id,
            'student_id' => $student2->id,
            'application_id' => $app2->id,
            'enrollment_id' => $enrollment2->id,
            'certificate_type' => 'bootcamp_completion',
            'status' => 'revoked',
            'recipient_name_on_certificate' => 'Student Two',
            'issued_by' => $this->admin->id,
            'issued_at' => now()->subDays(10),
            'revoked_by' => $this->admin->id,
            'revoked_at' => now()->subDay(),
            'revocation_reason' => 'Disciplinary action',
        ]);

        // 5. Recalculate metrics
        $metrics = $this->metricsService->recalculateAllMetrics($this->admin->id);
        $metricMap = $metrics->keyBy('metric_key');

        // Assert exact counts:
        // page_views_total: 250 + 150 + 100 = 500
        $this->assertEquals(500, $metricMap['page_views_total']->cached_live_value);

        // total_applications_submitted: 4
        $this->assertEquals(4, $metricMap['total_applications_submitted']->cached_live_value);

        // unique_applicants_count: student 1, student 2, student 3 = 3
        $this->assertEquals(3, $metricMap['unique_applicants_count']->cached_live_value);

        // total_accepted_seats: 2 (app1 and app3)
        $this->assertEquals(2, $metricMap['total_accepted_seats']->cached_live_value);

        // unique_beneficiaries_count: student 1 (accepted & present) = 1
        $this->assertEquals(1, $metricMap['unique_beneficiaries_count']->cached_live_value);

        // bootcamp_graduates_count: exactly 1 (revoked certificate excluded!)
        $this->assertEquals(1, $metricMap['bootcamp_graduates_count']->cached_live_value);

        // verified_workshop_attendances: 2 (app1 and app3 marked confirmed_present)
        $this->assertEquals(2, $metricMap['verified_workshop_attendances']->cached_live_value);

        // completed_bootcamp_runs: 1
        $this->assertEquals(1, $metricMap['completed_bootcamp_runs']->cached_live_value);

        // completed_workshop_runs: 1
        $this->assertEquals(1, $metricMap['completed_workshop_runs']->cached_live_value);

        // 6. Test public home metrics display_total
        $publicMetrics = $this->metricsService->getPublicHomeMetrics();
        $publicMap = $publicMetrics->keyBy('metric_key');

        // total_applications_submitted: historical 500 + live 4 = 504
        $this->assertEquals(504, $publicMap['total_applications_submitted']->display_total);

        // bootcamp_graduates_count: historical 50 + live 1 = 51
        $this->assertEquals(51, $publicMap['bootcamp_graduates_count']->display_total);
    }

    /**
     * Test 2: Public Home & Program Run View + Atomic Counter Test.
     */
    public function test_public_home_and_program_run_view_with_atomic_counter(): void
    {
        // 1. Visit public home
        $homeResponse = $this->get(route('public.home'));
        $homeResponse->assertStatus(200);
        $homeResponse->assertSee('بنيان');
        $homeResponse->assertSee($this->bootcampProgram->title);
        $homeResponse->assertSee($this->workshopProgram->title);

        // 2. Visit program run page with ?ref=
        $initialViews = $this->workshopRun->page_views_total;

        $runUrl = route('public.runs.show', [
            'programSlug' => $this->workshopProgram->slug,
            'runCode' => $this->workshopRun->run_code,
            'ref' => 'telegram_channel',
        ]);

        $runResponse = $this->get($runUrl);
        $runResponse->assertStatus(200);

        // Asserts dynamic form questions from schema_snapshot_json are rendered
        $runResponse->assertSee('سنوات الخبرة في البرمجة');
        $runResponse->assertSee('لماذا ترغب في حضور هذه الورشة؟');
        $runResponse->assertSee('telegram_channel'); // traffic_source prefilled

        // Page view counter incremented atomically
        $this->workshopRun->refresh();
        $this->assertEquals($initialViews + 1, $this->workshopRun->page_views_total);
    }

    /**
     * Test 3: End-to-End Public Application Draft -> Email Verification Web Flow.
     */
    public function test_archive_lists_only_completed_public_workshop_recordings(): void
    {
        $recording = 'https://example.test/workshop-recording';
        $this->workshopRun->update(['status' => 'completed', 'recorded_video_url' => $recording]);
        $this->bootcampRun->update(['recorded_video_url' => 'https://example.test/bootcamp-recording']);

        $hiddenProgram = $this->workshopProgram->replicate();
        $hiddenProgram->slug = 'unpublished-workshop';
        $hiddenProgram->is_published_on_catalog = false;
        $hiddenProgram->save();
        $hiddenRun = $this->workshopRun->replicate();
        $hiddenRun->program_id = $hiddenProgram->id;
        $hiddenRun->run_code = 'UNPUBLISHED';
        $hiddenRun->recorded_video_url = 'https://example.test/unpublished-recording';
        $hiddenRun->save();

        foreach (['public.workshops.archive', 'public.home'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee($recording)
                ->assertDontSee('https://example.test/bootcamp-recording')
                ->assertDontSee('https://example.test/unpublished-recording');
        }

        $this->workshopRun->update(['status' => 'ongoing']);
        $this->get(route('public.workshops.archive'))->assertOk()
            ->assertSee('لا توجد تسجيلات منشورة حالياً.')
            ->assertDontSee($recording);
    }

    public function test_end_to_end_public_application_draft_to_email_verification_web_flow(): void
    {
        $initialFormStarts = $this->workshopRun->form_starts_total;

        // 1. Submit application draft via web form
        $applyUrl = route('public.runs.apply', [
            'programSlug' => $this->workshopProgram->slug,
            'runCode' => $this->workshopRun->run_code,
        ]);

        $applyResponse = $this->post($applyUrl, [
            'full_name' => 'Fahad Developer',
            'email' => 'fahad@example.com',
            'phone' => '+963912345678',
            'telegram_username' => '@fahad_dev',
            'traffic_source' => 'twitter',
            'privacy_consent' => '1',
            'adult_confirmation' => '1',
            'answers' => [
                'q_experience' => '3 years',
                'q_motivation' => 'Want to build agentic workflows',
            ],
        ]);

        $applyResponse->assertRedirect();
        $applyResponse->assertSessionHas('success_message');

        // Assert form_starts_total incremented
        $this->workshopRun->refresh();
        $this->assertEquals($initialFormStarts + 1, $this->workshopRun->form_starts_total);

        // Assert draft created in database
        $draft = ApplicationDraft::where('submitted_email_normalized', 'fahad@example.com')->first();
        $this->assertNotNull($draft);
        $this->assertEquals('pending_verification', $draft->status);

        // 2. Verify that the actual delivery contract was fulfilled:
        // Outbox event and notification delivery were queued atomically with deliverable verification material
        $outbox = AutomationOutbox::where('event_type', 'send_verification_email')
            ->where('aggregate_type', 'application_draft')
            ->where('aggregate_id', $draft->id)
            ->firstOrFail();

        $this->assertNotEmpty($outbox->payload_json['plain_token']);
        $this->assertNotEmpty($outbox->payload_json['verification_url']);
        $this->assertEquals($draft->submitted_email, $outbox->payload_json['email']);

        $plainToken = $outbox->payload_json['plain_token'];
        $verificationUrl = $outbox->payload_json['verification_url'];

        // Verify stored access_tokens record remains hash-only
        $tokenRecord = AccessToken::where('draft_id', $draft->id)
            ->where('purpose', 'draft_email_verification')
            ->firstOrFail();
        $this->assertEquals(hash('sha256', $plainToken), $tokenRecord->token_hash);
        $this->assertNotEquals($plainToken, $tokenRecord->token_hash);

        // Assert notification delivery row was created and linked to the outbox event
        $delivery = NotificationDelivery::where('draft_id', $draft->id)
            ->where('message_type', 'email_verification')
            ->firstOrFail();
        $this->assertEquals($outbox->id, $delivery->outbox_event_id);
        $this->assertEquals('accepted_by_provider', $delivery->status);

        // 3. Visit verification link extracted directly from the outbox delivery payload
        $verifyResponse = $this->get($verificationUrl);
        $verifyResponse->assertStatus(200);
        $verifyResponse->assertSee('تم التحقق من بريدك الإلكتروني بنجاح!');

        // 4. Assert draft converted to verified application
        $app = Application::where('program_run_id', $this->workshopRun->id)->first();
        $this->assertNotNull($app);
        $this->assertEquals('under_review', $app->status);
        $this->assertEquals('Fahad Developer', $app->applicant_snapshot_json['full_name']);

        $privateStatus = route('public.applications.status.token', $verifyResponse->viewData('statusToken'));
        $this->get($privateStatus)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('قيد المراجعة')->assertDontSee('fahad@example.com');
        $app->update(['status' => 'accepted']);
        $this->get($privateStatus)->assertOk()->assertSee('مقبول');
        $this->travel(8)->days();
        $this->get($privateStatus)->assertOk()->assertSee('انتهت مدته')->assertDontSee('مقبول');
        $this->travelBack();


        // 5. Re-visiting with consumed token shows already finalized / invalid token view
        $verifyAgainResponse = $this->get(route('public.applications.verify', ['token' => $plainToken]));
        $verifyAgainResponse->assertStatus(200);
        $verifyAgainResponse->assertSee('رابط التحقق غير صالح أو انتهت صلاحيته');
    }

    public function test_enabled_email_worker_owns_initial_verification_and_decision_delivery(): void
    {
        config([
            'app.url' => 'http://localhost',
            'services.resend.verification_consumer_enabled' => true,
        ]);
        $applications = app(\App\Services\Admissions\SafeApplicationService::class);
        $draft = $applications->submitDraft(
            $this->workshopRun,
            ['full_name' => 'Queue Test', 'email' => 'queue@example.test'],
            ['q_experience' => 'Beginner', 'q_motivation' => 'Practice building a project'],
        );
        $verification = NotificationDelivery::where('draft_id', $draft['draft']->id)->sole();
        $this->assertSame('queued', $verification->status);
        $this->assertSame(0, $verification->attempts_count);
        $this->artisan('bunyan:consume-verification-emails')->assertSuccessful();
        $this->assertSame('accepted_by_provider', $verification->fresh()->status);

        $application = $applications->verifyDraftAndCommit($draft['plain_verification_token']);
        $screening = app(\App\Services\Admissions\ApplicationScreeningService::class);
        $screening->recordDecision($application, 'accepted', $this->admin->id);
        $screening->dispatchPendingDecisionNotifications(
            $this->workshopRun->id,
            $this->admin->id,
            applicationIds: [$application->id],
        );
        $decision = NotificationDelivery::where('application_id', $application->id)
            ->where('message_type', 'decision_accepted')->sole();
        $this->assertSame('queued', $decision->status);
        $this->assertSame(0, $decision->attempts_count);
        $this->artisan('bunyan:consume-decision-emails')->assertSuccessful();
        $this->assertSame('accepted_by_provider', $decision->fresh()->status);
    }

    public function test_expired_confirmation_can_be_resent_without_recreating_the_application_draft(): void
    {
        $route = route('public.runs.apply', [$this->workshopProgram->slug, $this->workshopRun->run_code]);
        $input = ['full_name' => 'Test Applicant', 'email' => 'journey@example.test', 'privacy_consent' => '1',
            'answers' => ['q_experience' => 'New learner', 'q_motivation' => 'Practice building a project']];
        $this->post($route, $input)->assertSessionHasErrors('adult_confirmation');
        $this->post($route, $input + ['adult_confirmation' => '1'])->assertSessionHasNoErrors();

        $draft = ApplicationDraft::where('submitted_email_normalized', $input['email'])->sole();
        $this->travel(25)->hours();
        $this->post(route('public.applications.status.resend'), ['email' => $input['email']])
            ->assertRedirect(route('public.applications.status'));

        $this->assertSame(2, $draft->fresh()->verification_send_count);
        $this->assertSame(1, ApplicationDraft::where('submitted_email_normalized', $input['email'])->count());
        $event = AutomationOutbox::where('event_type', 'send_verification_email')->latest('id')->firstOrFail();
        $this->get($event->payload_json['verification_url'])->assertOk()
            ->assertSee('افتح رابط متابعة طلبك');
        $this->travelBack();
    }

    public function test_public_support_and_volunteering_have_separate_forms_with_one_contact_method(): void
    {
        $this->get(route('public.volunteer'))->assertOk()->assertSee('إرسال طلب التطوع')->assertDontSee('phone_or_telegram');
        $this->get(route('public.support'))->assertOk()->assertSee('إرسال عرض الدعم')->assertDontSee('phone_or_telegram');
        $this->from(route('public.support'))->post(route('public.inquiries.store'), [
            'inquiry_type' => 'sponsor',
            'full_name' => 'Example Supporter',
            'email' => 'supporter@example.test',
            'message_or_proposal' => 'Training resources',
        ])->assertRedirect(route('public.support'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('inquiries', ['email' => 'supporter@example.test', 'status' => 'new']);
    }

    /**
     * Test 4: Smart Workshop Attendance Redirect & Open Redirect Protection.
     */
    public function test_smart_workshop_attendance_redirect_and_open_redirect_protection(): void
    {
        $student = Student::create(['full_name' => 'Attendee Student', 'email' => 'att@example.com']);
        $app = $this->makeAppRecord($this->workshopRun, $student, 'accepted');

        // Valid attendance token
        $tokenData = $this->tokenService->issueToken(
            purpose: 'workshop_meeting_entry',
            expiresAt: now()->addDays(5),
            studentId: $student->id,
            applicationId: $app->id,
        );

        // 1. Visit /attend/{validToken} -> 302 redirects to https://meet.google.com/abc-defg-hij
        $response = $this->get(route('public.workshops.attend', ['token' => $tokenData['plain_token']]));
        $response->assertStatus(302);
        $response->assertRedirect('https://meet.google.com/abc-defg-hij');

        $app->refresh();
        $this->assertNotNull($app->meeting_link_opened_at);
        $this->assertEquals(1, $app->meeting_link_open_count);
        $this->assertEquals('unverified', $app->attendance_status, 'Attendance must not be confirmed just by opening link');

        // 2. Open redirect tamper protection
        // Update live_meeting_url to insecure URL
        $this->workshopRun->update(['live_meeting_url' => 'http://insecure-phishing.com/login']);
        $tokenDataInsecure = $this->tokenService->issueToken(
            purpose: 'workshop_meeting_entry',
            expiresAt: now()->addDays(5),
            studentId: $student->id,
            applicationId: $app->id,
        );

        $responseInsecure = $this->get(route('public.workshops.attend', ['token' => $tokenDataInsecure['plain_token']]));
        $responseInsecure->assertStatus(422);

        // Update live_meeting_url to javascript: URI
        $this->workshopRun->update(['live_meeting_url' => 'javascript:alert(1)']);
        $tokenDataJs = $this->tokenService->issueToken(
            purpose: 'workshop_meeting_entry',
            expiresAt: now()->addDays(5),
            studentId: $student->id,
            applicationId: $app->id,
        );

        $responseJs = $this->get(route('public.workshops.attend', ['token' => $tokenDataJs['plain_token']]));
        $responseJs->assertStatus(422);
    }

    /**
     * Test 5: Public Certificate Verification View Privacy Test.
     */
    public function test_public_certificate_verification_view_privacy(): void
    {
        $student = Student::create(['full_name' => 'Graduate Student', 'email' => 'grad@example.com']);
        $app = $this->makeAppRecord($this->bootcampRun, $student, 'accepted');

        $enrollment = BootcampEnrollment::create([
            'program_run_id' => $this->bootcampRun->id,
            'application_id' => $app->id,
            'current_stage_id' => $this->bootcampStage->id,
            'academic_status' => 'completed_graduated',
        ]);

        // 1. Active certificate with private project URL
        $certCode = 'BUN-BC-PRIVACY101';
        Certificate::create([
            'verification_code' => $certCode,
            'program_run_id' => $this->bootcampRun->id,
            'student_id' => $student->id,
            'application_id' => $app->id,
            'enrollment_id' => $enrollment->id,
            'certificate_type' => 'bootcamp_completion',
            'status' => 'active',
            'recipient_name_on_certificate' => 'Graduate Student',
            'final_project_github_url' => 'https://github.com/secret/repo',
            'is_project_url_public' => false,
            'issued_by' => $this->admin->id,
            'issued_at' => now(),
        ]);

        $activeResponse = $this->get(route('public.certificates.verify', ['verificationCode' => $certCode]));
        $activeResponse->assertStatus(200);
        $activeResponse->assertSee('Graduate Student');
        $activeResponse->assertSee('شهادة موثقة وفعّالة');
        $activeResponse->assertDontSee('https://github.com/secret/repo'); // Private project URL hidden
        $activeResponse->assertDontSee('grad@example.com'); // Private student email hidden

        // 2. Revoked certificate
        $revokedCode = 'BUN-BC-REVOKED102';
        Certificate::create([
            'verification_code' => $revokedCode,
            'program_run_id' => $this->bootcampRun->id,
            'student_id' => $student->id,
            'application_id' => $app->id,
            'enrollment_id' => $enrollment->id,
            'certificate_type' => 'bootcamp_completion',
            'status' => 'revoked',
            'recipient_name_on_certificate' => 'Revoked Graduate',
            'final_project_github_url' => 'https://github.com/revoked/repo',
            'is_project_url_public' => true,
            'issued_by' => $this->admin->id,
            'issued_at' => now()->subMonths(2),
            'revoked_by' => $this->admin->id,
            'revoked_at' => now()->subDays(5),
            'revocation_reason' => 'Secret internal revocation reason: Plagiarism detected',
        ]);

        $revokedResponse = $this->get(route('public.certificates.verify', ['verificationCode' => $revokedCode]));
        $revokedResponse->assertStatus(200);
        $revokedResponse->assertSee('شهادة مسحوبة / ملغاة رسميًا');
        $revokedResponse->assertDontSee('Secret internal revocation reason'); // Internal reason never leaked
        $revokedResponse->assertDontSee('https://github.com/revoked/repo'); // Revoked cert hides project URL
    }

    /**
     * Test 6: Public Review and Inquiry Submissions.
     */
    public function test_public_review_and_inquiry_submissions(): void
    {
        // 1. Request token as ineligible user -> redirected back with review_error
        $ineligibleStudent = Student::create(['full_name' => 'Ineligible User', 'email' => 'inel@example.com']);
        $this->makeAppRecord($this->workshopRun, $ineligibleStudent, 'under_review', 'unverified');

        $tokenIneligibleResponse = $this->post(route('public.reviews.request_token'), [
            'email' => 'inel@example.com',
            'program_run_id' => $this->workshopRun->id,
        ]);

        $tokenIneligibleResponse->assertRedirect();
        $tokenIneligibleResponse->assertSessionHasErrors('review_error');

        // 2. Request token as confirmed attendee -> succeeds with review_token_sent
        $eligibleStudent = Student::create(['full_name' => 'Eligible Attendee', 'email' => 'elig@example.com']);
        $this->makeAppRecord($this->workshopRun, $eligibleStudent, 'accepted', 'confirmed_present');

        $tokenEligibleResponse = $this->post(route('public.reviews.request_token'), [
            'email' => 'elig@example.com',
            'program_run_id' => $this->workshopRun->id,
        ]);

        $tokenEligibleResponse->assertRedirect();
        $tokenEligibleResponse->assertSessionHas('review_token_sent');

        $outbox = AutomationOutbox::where('event_type', 'send_review_invitation_email')->latest('id')->firstOrFail();
        $token = $outbox->payload_json['review_token'];

        // Submit review using plain token
        $reviewEligibleResponse = $this->post(route('public.reviews.store'), [
            'review_token' => $token,
            'program_run_id' => $this->workshopRun->id,
            'rating' => 5,
            'comment' => 'Exceptional workshop content and instruction!',
        ]);

        $reviewEligibleResponse->assertRedirect();
        $reviewEligibleResponse->assertSessionHas('review_success');

        // 3. Submit inquiry
        $inquiryResponse = $this->post(route('public.inquiries.store'), [
            'inquiry_type' => 'mentor',
            'full_name' => 'Tech Mentor',
            'email' => 'mentor@example.com',
            'phone_or_telegram' => '+963987654321',
            'organization_name' => 'Tech Solutions Ltd',
            'role_or_specialty' => 'Senior Backend Engineer',
            'weekly_availability_hours' => 5,
            'portfolio_or_linkedin_url' => 'https://linkedin.com/in/techmentor',
            'message_or_proposal' => 'I would like to volunteer as a mentor for the upcoming bootcamp cohort.',
        ]);

        $inquiryResponse->assertRedirect();
        $inquiryResponse->assertSessionHas('inquiry_success');

        $this->assertDatabaseHas('inquiries', [
            'email' => 'mentor@example.com',
            'inquiry_type' => 'mentor',
            'status' => 'new',
        ]);
    }

    /**
     * Test AUDIT-003: Review Authorship, Token Boundaries, Replay, and Duplicate Prevention.
     */
    public function test_review_authorship_token_security_and_duplicate_prevention(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        $student = Student::create(['full_name' => 'Graduate Reviewer', 'email' => 'grad@example.com']);
        $app = $this->makeAppRecord($this->workshopRun, $student, 'accepted', 'confirmed_present');

        // 1. Impersonation with forged/random token
        $forgedResponse = $this->post(route('public.reviews.store'), [
            'review_token' => 'completely_bogus_token_12345',
            'program_run_id' => $this->workshopRun->id,
            'rating' => 5,
            'comment' => 'Impersonation attempt with forged token.',
        ]);
        $forgedResponse->assertRedirect();
        $forgedResponse->assertSessionHasErrors('review_error');

        // 2. Wrong-purpose token
        $wrongPurposeToken = $this->tokenService->issueToken(
            purpose: 'draft_email_verification',
            expiresAt: now()->addHour(),
            studentId: $student->id,
            applicationId: $app->id,
        );
        $wrongPurposeResponse = $this->post(route('public.reviews.store'), [
            'review_token' => $wrongPurposeToken['plain_token'],
            'program_run_id' => $this->workshopRun->id,
            'rating' => 5,
            'comment' => 'Attempting submission with email verification token.',
        ]);
        $wrongPurposeResponse->assertRedirect();
        $wrongPurposeResponse->assertSessionHasErrors('review_error');

        // 3. Expired token
        $expiredToken = $this->tokenService->issueToken(
            purpose: 'student_verified_review',
            expiresAt: now()->subMinutes(10),
            studentId: $student->id,
            applicationId: $app->id,
        );
        $expiredResponse = $this->post(route('public.reviews.store'), [
            'review_token' => $expiredToken['plain_token'],
            'program_run_id' => $this->workshopRun->id,
            'rating' => 5,
            'comment' => 'Attempting submission with expired review token.',
        ]);
        $expiredResponse->assertRedirect();
        $expiredResponse->assertSessionHasErrors('review_error');

        // 4. Legitimate token request and submission
        $tokenReq = $this->post(route('public.reviews.request_token'), [
            'email' => 'grad@example.com',
            'program_run_id' => $this->workshopRun->id,
        ]);
        $tokenReq->assertRedirect();
        $tokenReq->assertSessionHas('review_token_sent');

        $outbox = AutomationOutbox::where('event_type', 'send_review_invitation_email')->latest('id')->firstOrFail();
        $validToken = $outbox->payload_json['review_token'];

        $validSubmit = $this->post(route('public.reviews.store'), [
            'review_token' => $validToken,
            'program_run_id' => $this->workshopRun->id,
            'rating' => 5,
            'comment' => 'Genuine verified review submission by attendee.',
        ]);
        $validSubmit->assertRedirect();
        $validSubmit->assertSessionHas('review_success');

        $this->assertDatabaseHas('reviews', [
            'student_id' => $student->id,
            'program_run_id' => $this->workshopRun->id,
            'rating' => 5,
            'moderation_status' => 'pending',
        ]);

        // 5. Replay attack: submitting again with the same consumed token fails
        $replaySubmit = $this->post(route('public.reviews.store'), [
            'review_token' => $validToken,
            'program_run_id' => $this->workshopRun->id,
            'rating' => 4,
            'comment' => 'Replaying the same token again.',
        ]);
        $replaySubmit->assertRedirect();
        $replaySubmit->assertSessionHasErrors('review_error');

        // 6. Duplicate prevention: requesting another token for the same student & program run
        $duplicateTokenReq = $this->post(route('public.reviews.request_token'), [
            'email' => 'grad@example.com',
            'program_run_id' => $this->workshopRun->id,
        ]);
        $duplicateTokenReq->assertRedirect();
        $duplicateTokenReq->assertSessionHasErrors('review_error');

        // 7. Duplicate submission directly using a newly issued token receives controlled conflict
        $secondToken = $this->tokenService->issueToken(
            purpose: 'student_verified_review',
            expiresAt: now()->addHour(),
            studentId: $student->id,
            applicationId: $app->id,
        );
        $duplicateSubmit = $this->post(route('public.reviews.store'), [
            'review_token' => $secondToken['plain_token'],
            'program_run_id' => $this->workshopRun->id,
            'rating' => 4,
            'comment' => 'Duplicate review for the exact same target.',
        ]);
        $duplicateSubmit->assertRedirect();
        $duplicateSubmit->assertSessionHasErrors('review_error');
    }

    // ──────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────

    private function makeAppRecord(
        ProgramRun $run,
        Student $student,
        string $status,
        string $attendanceStatus = 'unverified',
    ): Application {
        if (! $run->active_form_version_id) {
            $form = ProgramFormVersion::create([
                'program_run_id' => $run->id,
                'version_number' => 1,
                'schema_snapshot_json' => ['questions' => []],
                'created_by' => $this->admin->id,
            ]);
            $run->update(['active_form_version_id' => $form->id]);
            $run->refresh();
        }

        return Application::create([
            'program_run_id' => $run->id,
            'student_id' => $student->id,
            'form_version_id' => $run->active_form_version_id,
            'applicant_snapshot_json' => [
                'email' => $student->email,
                'full_name' => $student->full_name,
            ],
            'answers_json' => [],
            'email_verified_at' => now(),
            'status' => $status,
            'attendance_status' => $attendanceStatus,
        ]);
    }
}
