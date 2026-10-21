<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationDraft;
use App\Models\AuditLog;
use App\Models\AutomationOutbox;
use App\Models\Certificate;
use App\Models\NotificationDelivery;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Models\SiteMetric;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\SiteMetricsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DatabaseBatchTwoIntegrityTest extends TestCase
{
    private static bool $migrated = false;

    private bool $transactionStarted = false;

    private ?User $manager = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Destructive test preparation is restricted BEFORE running migrate:fresh.
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $server = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS db, @@session.time_zone AS tz');
        $this->assertStringNotContainsString('MariaDB', $server->version);
        $this->assertStringEndsWith('_testing', $server->db);
        $this->assertSame('+00:00', $server->tz);
        $this->assertSame('UTC', config('app.timezone'));
        if (! self::$migrated) {
            // Explicit seeder avoids the Laravel skeleton's incompatible demo User factory.
            $this->artisan('migrate:fresh', [
                '--seed' => true, '--seeder' => SiteMetricsSeeder::class, '--force' => true,
            ])->assertExitCode(0);
            self::$migrated = true;
        }
        DB::beginTransaction();
        $this->transactionStarted = true;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->transactionStarted) {
                while (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function assertMysqlViolation(callable $operation, int $errno, string $constraint): void
    {
        try {
            $operation();
        } catch (QueryException $e) {
            $this->assertSame($errno, (int) $e->errorInfo[1]);
            $this->assertStringContainsString($constraint, $e->getMessage());

            return;
        }
        $this->fail("Expected MySQL constraint {$constraint} to reject this write.");
    }

    private function manager(): User
    {
        return $this->manager ??= User::create([
            'name' => 'Test Manager', 'email' => 'manager@example.test',
            'password' => 'local-test-password', 'role' => 'program_manager',
        ]);
    }

    private function student(): Student
    {
        return Student::create(['full_name' => 'طالب تجريبي', 'email' => Str::uuid().'@example.test']);
    }

    private function application(string $type = 'workshop', ?Student $student = null, ?ProgramRun $run = null): Application
    {
        $manager = $this->manager();
        if ($run === null) {
            $program = Program::create([
                'type' => $type, 'slug' => (string) Str::uuid(), 'title' => 'برنامج تجريبي',
                'short_description' => 'Test', 'full_content' => 'Test', 'created_by' => $manager->id,
            ]);
            $run = ProgramRun::create([
                'program_id' => $program->id, 'program_type' => $type,
                'run_code' => (string) Str::uuid(), 'cohort_title' => 'Test cohort',
            ]);
            $form = ProgramFormVersion::create([
                'program_run_id' => $run->id, 'version_number' => 1,
                'schema_snapshot_json' => ['fields' => []], 'created_by' => $manager->id,
            ]);
            $run->update(['active_form_version_id' => $form->id]);
        }
        $student ??= $this->student();

        return Application::create([
            'program_run_id' => $run->id, 'student_id' => $student->id,
            'form_version_id' => $run->active_form_version_id,
            'applicant_snapshot_json' => ['full_name' => $student->full_name],
            'answers_json' => [], 'email_verified_at' => now(), 'status' => 'accepted',
            'attendance_status' => 'confirmed_present',
            'attendance_evidence_source' => 'manual_moderator_verify',
            'attendance_confirmed_by' => $manager->id, 'attendance_confirmed_at' => now(),
        ]);
    }

    private function reviewData(Application $app, array $overrides = []): array
    {
        return array_replace([
            'student_id' => $app->student_id, 'application_id' => $app->id,
            'program_run_id' => $app->program_run_id, 'verified_badge_type' => 'workshop_attendee',
            'rating' => 5, 'comment' => 'تجربة مفيدة',
        ], $overrides);
    }

    private function certificateData(Application $app, array $overrides = []): array
    {
        return array_replace([
            'verification_code' => bin2hex(random_bytes(32)),
            'program_run_id' => $app->program_run_id, 'student_id' => $app->student_id,
            'application_id' => $app->id, 'certificate_type' => 'workshop_attendance',
            'status' => 'active', 'recipient_name_on_certificate' => $app->student->full_name,
            'issued_by' => $this->manager()->id, 'issued_at' => now(),
        ], $overrides);
    }

    public function test_review_for_another_students_application_is_rejected(): void
    {
        $appB = $this->application();
        $studentA = $this->student();
        // NULL run deliberately disables only the nullable 3-column FK, isolating the 2-column FK.
        $this->assertMysqlViolation(fn () => Review::create($this->reviewData($appB, [
            'student_id' => $studentA->id, 'program_run_id' => null,
        ])), 1452, 'fk_reviews_app_student_match');
    }

    public function test_general_review_is_unique_even_with_null_run(): void
    {
        $app = $this->application();
        $data = $this->reviewData($app, ['program_run_id' => null]);
        $review = Review::create($data)->fresh();
        $this->assertSame('general_organization', $review->review_target_key);
        $this->assertSame($app->student_id, $review->application->student_id);
        $this->assertMysqlViolation(fn () => Review::create($data), 1062, 'uq_reviews_one_per_target');
    }

    public function test_run_review_is_unique_and_can_coexist_with_general_review(): void
    {
        $app = $this->application();
        Review::create($this->reviewData($app, ['program_run_id' => null]));
        $review = Review::create($this->reviewData($app))->fresh();
        $this->assertSame('run:'.$app->program_run_id, $review->review_target_key);
        $this->assertMysqlViolation(fn () => Review::create($this->reviewData($app)), 1062, 'uq_reviews_one_per_target');
    }

    public function test_review_cannot_point_to_another_run_of_the_same_student(): void
    {
        $app = $this->application();
        $other = $this->application(student: $app->student);
        $this->assertMysqlViolation(fn () => Review::create($this->reviewData($app, [
            'program_run_id' => $other->program_run_id,
        ])), 1452, 'fk_reviews_app_run_match');
    }

    public function test_review_rating_is_checked_by_mysql(): void
    {
        $app = $this->application();
        $this->assertMysqlViolation(fn () => Review::create($this->reviewData($app, [
            'rating' => 6,
        ])), 3819, 'chk_reviews_rating');
    }

    public function test_bootcamp_certificate_for_workshop_run_is_rejected(): void
    {
        $app = $this->application('workshop');
        // Phase 2 FK intentionally absent. Non-null enrollment satisfies the CHECK so the type FK fails.
        $this->assertMysqlViolation(fn () => Certificate::create($this->certificateData($app, [
            'certificate_type' => 'bootcamp_completion', 'enrollment_id' => 1,
        ])), 1452, 'fk_cert_run_type_match');
    }

    public function test_certificate_revocation_and_reissue_flow(): void
    {
        $app = $this->application();
        $first = Certificate::create($this->certificateData($app))->fresh();
        $this->assertSame('workshop', $first->expected_program_type);
        $this->assertSame(1, $first->active_cert_guard);
        $this->assertMysqlViolation(fn () => Certificate::create($this->certificateData($app)), 1062, 'uq_cert_one_active');

        $replacement = DB::transaction(function () use ($first, $app): Certificate {
            $locked = Certificate::query()->lockForUpdate()->findOrFail($first->id);
            $locked->update([
                'status' => 'revoked', 'revoked_by' => $this->manager()->id,
                'revoked_at' => now(), 'revocation_reason' => 'تصحيح الاسم',
            ]);

            return Certificate::create($this->certificateData($app, ['replaces_certificate_id' => $locked->id]));
        });
        $this->assertNull($first->fresh()->active_cert_guard);
        $this->assertSame('revoked', $first->fresh()->status);
        $this->assertSame($first->id, $replacement->replacedCertificate->id);
        $this->assertSame('active', $replacement->fresh()->status);
        $this->assertSame(1, $replacement->fresh()->active_cert_guard);
        $this->assertCount(1, $first->replacements);
        $this->assertSame(1, Certificate::query()->where('student_id', $app->student_id)->where('status', 'active')->count());
    }

    public function test_replacement_cannot_reference_another_students_certificate(): void
    {
        $appA = $this->application();
        $first = Certificate::create($this->certificateData($appA));
        $appB = $this->application(run: $appA->programRun);
        // Same run and type, valid B application, no existing B certificate: owner is the only mismatch.
        $this->assertMysqlViolation(fn () => Certificate::create($this->certificateData($appB, [
            'replaces_certificate_id' => $first->id,
        ])), 1452, 'fk_cert_replaces_same_owner');
    }

    public function test_revocation_requires_actor_timestamp_and_reason(): void
    {
        $certificate = Certificate::create($this->certificateData($this->application()));
        $this->assertMysqlViolation(fn () => $certificate->update([
            'status' => 'revoked',
        ]), 3819, 'chk_cert_revocation_fields');
        $this->assertSame('active', $certificate->fresh()->status);
    }

    public function test_bootcamp_certificate_requires_non_null_enrollment(): void
    {
        $app = $this->application('bootcamp');
        $this->assertMysqlViolation(fn () => Certificate::create($this->certificateData($app, [
            'certificate_type' => 'bootcamp_completion', 'enrollment_id' => null,
        ])), 3819, 'chk_cert_enrollment_required');
    }

    public function test_workshop_certificate_rejects_enrollment(): void
    {
        $app = $this->application();
        $this->assertMysqlViolation(fn () => Certificate::create($this->certificateData($app, [
            'enrollment_id' => 1,
        ])), 3819, 'chk_cert_enrollment_required');
    }

    public function test_metrics_seeder_creates_nine_rows_without_resetting_existing_values(): void
    {
        $this->assertSame(9, SiteMetric::count());
        foreach (SiteMetricsSeeder::METRICS as $key => $label) {
            $this->assertSame($label, SiteMetric::where('metric_key', $key)->firstOrFail()->label_ar);
        }
        $metric = SiteMetric::where('metric_key', 'page_views_total')->firstOrFail();
        $metric->update([
            'historical_base_value' => 50, 'cached_live_value' => 12,
            'label_ar' => 'عنوان مخصص', 'display_order' => 9, 'is_visible_on_home' => false,
        ]);
        $this->seed(SiteMetricsSeeder::class);
        $this->assertSame(9, SiteMetric::count());
        $metric->refresh();
        $this->assertSame(50, $metric->historical_base_value);
        $this->assertSame(12, $metric->cached_live_value);
        $this->assertSame('عنوان مخصص', $metric->label_ar);
        $this->assertSame(9, $metric->display_order);
        $this->assertFalse($metric->is_visible_on_home);
    }

    public function test_notification_history_survives_outbox_and_draft_deletion(): void
    {
        $app = $this->application();
        $draft = ApplicationDraft::create([
            'program_run_id' => $app->program_run_id, 'form_version_id' => $app->form_version_id,
            'submitted_email' => $app->student->email,
            'applicant_snapshot_json' => [], 'answers_json' => [], 'expires_at' => now()->addHour(),
        ]);
        $event = AutomationOutbox::create([
            'event_id' => (string) Str::uuid(), 'event_type' => 'application.received',
            'aggregate_type' => 'application', 'aggregate_id' => $app->id,
            'payload_json' => ['application_id' => $app->id],
        ]);
        $notification = NotificationDelivery::create([
            'idempotency_key' => (string) Str::uuid(), 'outbox_event_id' => $event->id,
            'student_id' => $app->student_id, 'application_id' => $app->id, 'draft_id' => $draft->id,
            'channel' => 'email', 'recipient_address' => $app->student->email,
            'message_type' => 'application_received',
        ]);
        $this->assertSame(['application_id' => $app->id], $event->fresh()->payload_json);
        $event->delete();
        $draft->delete();
        $notification->refresh();
        $this->assertNull($notification->outbox_event_id);
        $this->assertNull($notification->draft_id);
        $this->assertSame($app->id, $notification->application->id);
    }

    public function test_audit_actor_resolution_respects_actor_type(): void
    {
        $app = $this->application();
        $data = [
            'action' => 'application.viewed', 'target_type' => 'application', 'target_id' => $app->id,
            'old_values_json' => null, 'new_values_json' => ['status' => 'accepted'],
        ];
        $userLog = AuditLog::create($data + ['actor_type' => 'user', 'actor_id' => $this->manager()->id]);
        $studentLog = AuditLog::create($data + ['actor_type' => 'student_self', 'actor_id' => $app->student_id]);
        $systemLog = AuditLog::create($data + ['actor_type' => 'system_automation', 'actor_id' => null]);
        $this->assertInstanceOf(User::class, $userLog->resolveActor());
        $this->assertInstanceOf(Student::class, $studentLog->resolveActor());
        $this->assertNull($systemLog->resolveActor());
        $this->assertNotNull($systemLog->fresh()->created_at);
        $this->assertSame(['status' => 'accepted'], $systemLog->fresh()->new_values_json);
    }
}
