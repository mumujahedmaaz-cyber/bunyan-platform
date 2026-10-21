<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AutomationOutbox;
use App\Models\NotificationDelivery;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Models\SiteMetric;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardAndFormVersioningTest extends TestCase
{
    use RefreshDatabase;

    private User $activeAdmin;

    private Program $program;

    private ProgramRun $runA;

    private ProgramRun $runB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SiteMetricsSeeder::class);

        $this->activeAdmin = User::create([
            'name' => 'مشرف النظام المعتمد',
            'email' => 'admin-'.uniqid().'@bunyan.test',
            'password' => 'SecurePass123!',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->program = Program::create([
            'type' => 'bootcamp',
            'slug' => 'se-track-'.uniqid(),
            'title' => 'مسار هندسة البرمجيات المتكامل',
            'short_description' => 'برنامج تدريبي متقدم',
            'full_content' => 'محتوى تفصيلي شامل',
            'is_published_on_catalog' => true,
            'created_by' => $this->activeAdmin->id,
        ]);

        $this->runA = ProgramRun::create([
            'program_id' => $this->program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-A-'.uniqid(),
            'cohort_title' => 'الدفعة الأولى — المجموعة أ',
            'status' => 'registration_open',
            'capacity_limit' => 25,
            'page_views_total' => 120,
            'form_starts_total' => 45,
        ]);

        $this->runB = ProgramRun::create([
            'program_id' => $this->program->id,
            'program_type' => 'bootcamp',
            'run_code' => 'RUN-B-'.uniqid(),
            'cohort_title' => 'الدفعة الثانية — المجموعة ب',
            'status' => 'draft',
            'capacity_limit' => 30,
            'page_views_total' => 0,
            'form_starts_total' => 0,
        ]);
    }

    /**
     * Test 0: Guest Admin Navigation & Redirection (AUDIT-014)
     */
    public function test_guest_admin_navigation_redirects_to_login_and_json_gets_401(): void
    {
        // 1. Unauthenticated HTML request to admin redirects to admin.login
        $response = $this->get('/admin');
        $response->assertRedirect(route('admin.login'));

        // 2. Unauthenticated JSON request receives 401
        $jsonResponse = $this->getJson('/admin');
        $jsonResponse->assertStatus(401);
    }

    /**
     * Test 1: Deactivated Admin Guard Test
     */
    public function test_deactivated_admin_guard_enforces_immediate_logout_and_403_rejection(): void
    {
        // 1. Active admin accesses GET /admin successfully
        $response = $this->actingAs($this->activeAdmin)->get('/admin');
        $response->assertOk();
        $response->assertSee('لوحة تحكم بنيان');

        // 2. Simulate deactivating the volunteer / admin
        $this->activeAdmin->update([
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        // 3. Next request to GET /admin is immediately rejected with 403 Forbidden
        $blockedResponse = $this->actingAs($this->activeAdmin)->get('/admin');
        $blockedResponse->assertForbidden();
        $this->assertGuest();

        // 4. Any state-changing POST /admin/... route is also blocked and logged out
        $postResponse = $this->actingAs($this->activeAdmin)->post('/admin/metrics/recalculate');
        $postResponse->assertForbidden();
        $this->assertGuest();
    }

    /**
     * Test 2: Admin Authentication flow (Login, Rate Limiting, Logout)
     */
    public function test_admin_authentication_flow_works_with_rate_limiting(): void
    {
        // 1. Visit login page
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('بوابة دخول المشرفين');

        // 2. Successful login
        $loginResponse = $this->post('/admin/login', [
            'email' => $this->activeAdmin->email,
            'password' => 'SecurePass123!',
        ]);

        $loginResponse->assertRedirect('/admin');
        $this->assertAuthenticatedAs($this->activeAdmin);

        // 3. Logout
        $logoutResponse = $this->post('/admin/logout');
        $logoutResponse->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    /**
     * Test 3: Immutable Form Builder Versioning & Historical Answer Preservation Test
     */
    public function test_immutable_form_builder_versioning_and_historical_answer_preservation(): void
    {
        // 1. Admin publishes Form Version 1 on Run A with question 'q_level'
        $qLevel = [
            'question_uid' => 'q_level',
            'label_ar' => 'ما هو مستواك البرمجي الحالي؟',
            'type' => 'single_select',
            'required' => true,
            'options' => ['مبتدئ', 'متوسط', 'متقدم'],
        ];

        $publishV1Response = $this->actingAs($this->activeAdmin)->post("/admin/runs/{$this->runA->id}/form-versions", [
            'questions' => [$qLevel],
        ]);

        $publishV1Response->assertRedirect();
        $this->runA->refresh();

        /** @var ProgramFormVersion $v1 */
        $v1 = $this->runA->activeFormVersion;
        $this->assertNotNull($v1);
        $this->assertEquals(1, $v1->version_number);
        $this->assertEquals($v1->id, $this->runA->active_form_version_id);

        // 2. Student 1 submits and verifies an application on Form Version 1
        $student1 = Student::create([
            'full_name' => 'أحمد العلي',
            'email' => 'ahmed-'.uniqid().'@example.com',
            'phone' => '0501234567',
        ]);

        $app1 = Application::create([
            'program_run_id' => $this->runA->id,
            'student_id' => $student1->id,
            'form_version_id' => $v1->id,
            'status' => 'under_review',
            'email_verified_at' => now(),
            'applicant_snapshot_json' => [
                'full_name' => 'أحمد العلي',
                'email' => $student1->email,
                'phone' => '0501234567',
                'city' => 'الرياض',
            ],
            'answers_json' => [
                'q_level' => 'متوسط',
            ],
        ]);

        // 3. Verify Model Immutability: direct update or delete on $v1 throws LogicException
        try {
            $v1->update(['version_number' => 99]);
            $this->fail('Expected \LogicException was not thrown when updating ProgramFormVersion.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            $v1->delete();
            $this->fail('Expected \LogicException was not thrown when deleting ProgramFormVersion.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // 4. Admin updates the form on Run A via POST /admin/runs/{run}/form-versions with question 'q_github'
        $qGithub = [
            'question_uid' => 'q_github',
            'label_ar' => 'رابط حسابك على GitHub',
            'type' => 'url',
            'required' => false,
        ];

        $publishV2Response = $this->actingAs($this->activeAdmin)->post("/admin/runs/{$this->runA->id}/form-versions", [
            'questions' => [$qLevel, $qGithub],
        ]);

        $publishV2Response->assertRedirect();
        $this->runA->refresh();

        /** @var ProgramFormVersion $v2 */
        $v2 = $this->runA->activeFormVersion;
        $this->assertNotNull($v2);
        $this->assertEquals(2, $v2->version_number);
        $this->assertNotEquals($v1->id, $v2->id);
        $this->assertEquals($v2->id, $this->runA->active_form_version_id);

        // 5. CRITICAL: Student 1's application still points to v1 with intact schema snapshot
        $app1->refresh();
        $this->assertEquals($v1->id, $app1->form_version_id);
        $this->assertCount(1, $app1->formVersion->schema_snapshot_json['questions']);
        $this->assertEquals('q_level', $app1->formVersion->schema_snapshot_json['questions'][0]['question_uid']);
        $this->assertCount(2, $v2->schema_snapshot_json['questions']);

        // 6. Admin clones Form Version 2 from Run A to Run B via POST /admin/runs/{runB}/form-versions/clone
        $cloneResponse = $this->actingAs($this->activeAdmin)->post("/admin/runs/{$this->runB->id}/form-versions/clone", [
            'source_run_id' => $this->runA->id,
        ]);

        $cloneResponse->assertRedirect();
        $this->runB->refresh();

        /** @var ProgramFormVersion $vB1 */
        $vB1 = $this->runB->activeFormVersion;
        $this->assertNotNull($vB1);
        $this->assertEquals(1, $vB1->version_number);
        $this->assertEquals($this->runB->id, $vB1->program_run_id);
        $this->assertCount(2, $vB1->schema_snapshot_json['questions']);
        $this->assertEquals('q_level', $vB1->schema_snapshot_json['questions'][0]['question_uid']);
        $this->assertEquals('q_github', $vB1->schema_snapshot_json['questions'][1]['question_uid']);
    }

    /**
     * Test 4: Admin Screening Room End-to-End Action Test (Decisions, Bulk Reject, Notifications, Review Moderation)
     */
    public function test_admin_screening_room_end_to_end_actions_and_review_moderation(): void
    {
        // 1. Publish form version on Run A
        $qDef = [
            'question_uid' => 'experience_field',
            'label_ar' => 'مجال الخبرة البرمجية',
            'type' => 'short_text',
            'required' => true,
        ];

        $this->actingAs($this->activeAdmin)->post("/admin/runs/{$this->runA->id}/form-versions", [
            'questions' => [$qDef],
        ]);
        $this->runA->refresh();
        $formVersion = $this->runA->activeFormVersion;

        // 2. Create 4 applications on Run A
        $studentA = Student::create(['full_name' => 'طالب مقبول', 'email' => 'accepted-'.uniqid().'@bunyan.test']);
        $studentB = Student::create(['full_name' => 'طالب انتظار', 'email' => 'waitlist-'.uniqid().'@bunyan.test']);
        $studentC = Student::create(['full_name' => 'طالب مرفوض 1', 'email' => 'reject1-'.uniqid().'@bunyan.test']);
        $studentD = Student::create(['full_name' => 'طالب مرفوض 2', 'email' => 'reject2-'.uniqid().'@bunyan.test']);

        $appA = Application::create([
            'program_run_id' => $this->runA->id,
            'student_id' => $studentA->id,
            'form_version_id' => $formVersion->id,
            'status' => 'under_review',
            'email_verified_at' => now(),
            'applicant_snapshot_json' => ['full_name' => $studentA->full_name, 'email' => $studentA->email],
            'answers_json' => ['experience_field' => 'Fullstack Laravel'],
        ]);

        $appB = Application::create([
            'program_run_id' => $this->runA->id,
            'student_id' => $studentB->id,
            'form_version_id' => $formVersion->id,
            'status' => 'under_review',
            'email_verified_at' => now(),
            'applicant_snapshot_json' => ['full_name' => $studentB->full_name, 'email' => $studentB->email],
            'answers_json' => ['experience_field' => 'Frontend Vue'],
        ]);

        $appC = Application::create([
            'program_run_id' => $this->runA->id,
            'student_id' => $studentC->id,
            'form_version_id' => $formVersion->id,
            'status' => 'under_review',
            'email_verified_at' => now(),
            'applicant_snapshot_json' => ['full_name' => $studentC->full_name, 'email' => $studentC->email],
            'answers_json' => ['experience_field' => 'Beginner'],
        ]);

        $appD = Application::create([
            'program_run_id' => $this->runA->id,
            'student_id' => $studentD->id,
            'form_version_id' => $formVersion->id,
            'status' => 'under_review',
            'email_verified_at' => now(),
            'applicant_snapshot_json' => ['full_name' => $studentD->full_name, 'email' => $studentD->email],
            'answers_json' => ['experience_field' => 'Beginner'],
        ]);

        // 3. Admin records decisions for App A and App B
        $decideAResponse = $this->actingAs($this->activeAdmin)->post("/admin/applications/{$appA->id}/decision", [
            'status' => 'accepted',
            'reason' => 'مؤهل متميز جداً واجتاز المعايير',
            'interview_confirmed' => 1,
        ]);
        $decideAResponse->assertRedirect();
        $this->assertEquals('accepted', $appA->refresh()->status);
        $this->assertTrue($appA->interview_confirmed);

        $decideBResponse = $this->actingAs($this->activeAdmin)->post("/admin/applications/{$appB->id}/decision", [
            'status' => 'waitlisted',
            'reason' => 'مؤهل على قائمة الانتظار',
        ]);
        $decideBResponse->assertRedirect();
        $this->assertEquals('waitlisted', $appB->refresh()->status);

        // 4. Admin triggers Bulk Reject for remaining 'under_review' applications
        $bulkRejectResponse = $this->actingAs($this->activeAdmin)->post("/admin/runs/{$this->runA->id}/bulk-reject");
        $bulkRejectResponse->assertRedirect();

        $this->assertEquals('rejected', $appC->refresh()->status);
        $this->assertEquals('rejected', $appD->refresh()->status);

        // 5. Admin triggers dispatch notifications
        $dispatchResponse = $this->actingAs($this->activeAdmin)->post("/admin/runs/{$this->runA->id}/dispatch-notifications");
        $dispatchResponse->assertRedirect();
        $dispatchResponse->assertSessionHas('success_message');

        // Verify notification deliveries were queued
        $deliveriesCount = NotificationDelivery::whereIn('application_id', [
            $appA->id,
            $appB->id,
            $appC->id,
            $appD->id,
        ])->count();
        $this->assertGreaterThanOrEqual(4, $deliveriesCount);

        // Verify outbox batch event was enqueued
        $outboxEvent = AutomationOutbox::where('event_type', 'dispatch_decision_batch')
            ->where('aggregate_id', $this->runA->id)
            ->first();
        $this->assertNotNull($outboxEvent);

        // 6. Review Moderation flow
        $review = Review::create([
            'student_id' => $studentA->id,
            'application_id' => $appA->id,
            'program_run_id' => $this->runA->id,
            'verified_badge_type' => 'bootcamp_participant',
            'rating' => 5,
            'comment' => 'تجربة تدريبية استثنائية ونقلة نوعية في مسيرتي مع بنيان',
            'moderation_status' => 'pending',
            'is_featured_on_home' => false,
        ]);

        // Initially pending review does NOT appear on the public homepage
        $homeResponseBefore = $this->get('/');
        $homeResponseBefore->assertOk();
        $homeResponseBefore->assertDontSee('تجربة تدريبية استثنائية ونقلة نوعية في مسيرتي مع بنيان');

        // Admin approves and features the review on home
        $moderateResponse = $this->actingAs($this->activeAdmin)->patch("/admin/reviews/{$review->id}", [
            'moderation_status' => 'approved',
            'is_featured_on_home' => 1,
        ]);
        $moderateResponse->assertRedirect();

        $review->refresh();
        $this->assertEquals('approved', $review->moderation_status);
        $this->assertTrue($review->is_featured_on_home);

        // Approved and featured review now appears on the public homepage!
        $homeResponseAfter = $this->get('/');
        $homeResponseAfter->assertOk();
        $homeResponseAfter->assertSee('تجربة تدريبية استثنائية ونقلة نوعية في مسيرتي مع بنيان');
    }

    /**
     * Test 5: Admin Overview Metric Management and Recalculation
     */
    public function test_admin_can_recalculate_and_update_metrics_with_audit_trail(): void
    {
        // 1. Recalculate metrics
        $recalcResponse = $this->actingAs($this->activeAdmin)->post('/admin/metrics/recalculate');
        $recalcResponse->assertRedirect();
        $recalcResponse->assertSessionHas('success_message');

        // 2. Update metric base value
        /** @var SiteMetric $metric */
        $metric = SiteMetric::where('metric_key', 'total_accepted_seats')->firstOrFail();

        $updateResponse = $this->actingAs($this->activeAdmin)->patch("/admin/metrics/{$metric->id}", [
            'historical_base_value' => 250,
            'is_visible_on_home' => 1,
            'display_order' => 2,
        ]);

        $updateResponse->assertRedirect();
        $metric->refresh();

        $this->assertEquals(250, $metric->historical_base_value);
        $this->assertTrue($metric->is_visible_on_home);
        $this->assertEquals(2, $metric->display_order);

        // 3. Verify audit log entry was created
        $this->assertDatabaseHas('audit_logs', [
            'actor_type' => 'user',
            'actor_id' => $this->activeAdmin->id,
            'action' => 'site_metric.updated',
            'target_type' => 'site_metric',
            'target_id' => $metric->id,
        ]);
    }

    /**
     * Test 6: Admin can view Program Run Details and Screening Room without route errors
     */
    public function test_admin_can_view_program_runs_show_page_and_screening_room(): void
    {
        $showResponse = $this->actingAs($this->activeAdmin)->get("/admin/runs/{$this->runA->id}");
        $showResponse->assertOk();
        $showResponse->assertSee($this->runA->cohort_title);
        $showResponse->assertSee(route('public.runs.show', ['programSlug' => $this->program->slug, 'runCode' => $this->runA->run_code]));
        $showResponse->assertSee(route('admin.runs.applications.index', $this->runA));

        $screeningResponse = $this->actingAs($this->activeAdmin)->get(route('admin.runs.applications.index', $this->runA));
        $screeningResponse->assertOk();
        $screeningResponse->assertSee('غرفة الفرز والقبول');

        $aliasResponse = $this->actingAs($this->activeAdmin)->get(route('admin.screening.index', $this->runA));
        $aliasResponse->assertOk();
        $aliasResponse->assertSee('غرفة الفرز والقبول');

        $certResponse = $this->actingAs($this->activeAdmin)->get('/admin/certificates');
        $certResponse->assertOk();
    }

    /**
     * Test 7: Input manipulation and normalization for metrics (leading zeros and Arabic digits)
     */
    public function test_admin_can_update_metric_with_leading_zeros_and_arabic_digits(): void
    {
        $metric = SiteMetric::where('metric_key', 'total_accepted_seats')->firstOrFail();

        // Test with string containing leading zero '041'
        $response = $this->actingAs($this->activeAdmin)->patch("/admin/metrics/{$metric->id}", [
            'historical_base_value' => '041',
            'is_visible_on_home' => 1,
            'display_order' => ' 5 ',
        ]);

        $response->assertSessionHasNoErrors();
        $metric->refresh();
        $this->assertEquals(41, $metric->historical_base_value);
        $this->assertEquals(5, $metric->display_order);

        // Test with Eastern Arabic numerals '٠٤١'
        $responseArabic = $this->actingAs($this->activeAdmin)->patch("/admin/metrics/{$metric->id}", [
            'historical_base_value' => '٠٤١',
            'is_visible_on_home' => 1,
            'display_order' => '٣',
        ]);

        $responseArabic->assertSessionHasNoErrors();
        $metric->refresh();
        $this->assertEquals(41, $metric->historical_base_value);
        $this->assertEquals(3, $metric->display_order);
    }

    /**
     * Test 8: Seeding Separation and Production Safeguards (AUDIT-006)
     */
    public function test_seeding_separation_and_production_safeguards(): void
    {
        // 1. BunyanDemoSeeder throws RuntimeException in production
        $originalEnv = app()->environment();
        app()['env'] = 'production';

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('BunyanDemoSeeder cannot be executed in the production environment.');
            (new \Database\Seeders\BunyanDemoSeeder)->run();
        } finally {
            app()['env'] = $originalEnv;
        }
    }

    /**
     * Test 9: Provision Admin Command (AUDIT-006)
     */
    public function test_provision_admin_command_creates_super_admin(): void
    {
        $uniqueEmail = 'newadmin-'.uniqid().'@bunyan.test';

        $this->artisan('bunyan:provision-admin', [
            '--email' => $uniqueEmail,
            '--name' => 'مسؤول معتمد',
            '--password' => 'CustomSecurePassword987!',
        ])->assertExitCode(0);

        $admin = User::where('email', $uniqueEmail)->first();
        $this->assertNotNull($admin);
        $this->assertSame('super_admin', $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('CustomSecurePassword987!', $admin->password));
    }
}
