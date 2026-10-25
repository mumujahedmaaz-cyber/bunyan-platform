<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\EmailProviderException;
use App\Models\AccessToken;
use App\Models\Application;
use App\Models\AutomationOutbox;
use App\Models\NotificationDelivery;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\Student;
use App\Models\User;
use App\Services\Admissions\ApplicationScreeningService;
use App\Services\Automation\DecisionEmailConsumer;
use App\Services\Automation\ResendEmailProvider;
use App\Services\Automation\TransactionalOutboxService;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Resend\Client;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;
use Tests\TestCase;

class AdmissionNotificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        config(['services.resend.verification_consumer_enabled' => true, 'services.resend.key' => 'test-only-key', 'app.url' => 'https://bunyan.example.test']);
    }

    public static function decisions(): array
    {
        return [['accepted', 'يسعدنا'], ['rejected', 'نعتذر'], ['waitlisted', 'قائمة الانتظار']];
    }

    #[DataProvider('decisions')]
    public function test_individual_decision_sends_once_and_does_not_claim_inbox_delivery(string $status, string $text): void
    {
        [$admin, $run, $application] = $this->fixture();
        $this->actingAs($admin)->post(route('admin.applications.decision', $application), ['status' => $status])
            ->assertRedirect()->assertSessionHas('success_message', fn ($value) => str_contains($value, 'لم يُؤكد الإرسال'));
        $delivery = NotificationDelivery::sole();
        $this->assertSame('queued', $delivery->status);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->with(Mockery::on(function (array $request) use ($text, $status): bool {
                $this->assertStringContainsString($text, $request['text']);
                $this->assertStringContainsString('dir="rtl"', $request['html']);
                $this->assertSame('sending', NotificationDelivery::sole()->status);
                if ($status === 'accepted') {
                    $this->assertStringContainsString('https://bunyan.example.test/attend/', $request['text']);
                }

                return true;
            }), $delivery->idempotency_key)->andReturn('provider-id');
        $this->artisan('bunyan:consume-decision-emails')->assertSuccessful();
        $this->actingAs($admin)->post(route('admin.applications.decision', $application), ['status' => $status])->assertRedirect();
        $this->artisan('bunyan:consume-decision-emails')->assertSuccessful();
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertSame('accepted_by_provider', $delivery->refresh()->status);
        $this->assertSame('provider-id', $delivery->provider_message_id);
        $this->assertNull($delivery->delivered_at);
        $this->assertSame('completed', $delivery->outboxEvent->status);
    }

    public function test_bulk_apology_retries_only_failed_recipient_with_identical_request(): void
    {
        [$admin, $run, $application] = $this->fixture();
        $second = $this->application($run, 'second@example.test');
        $this->actingAs($admin)->post(route('admin.runs.bulk-reject', $run))->assertRedirect();
        $this->assertSame('rejected', $application->fresh()->status);
        $this->assertSame('rejected', $second->fresh()->status);
        $requests = [];
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->times(3)
            ->andReturnUsing(function (array $request, string $key) use (&$requests): string {
                $requests[$key][] = $request;
                if ($request['to'] === ['second@example.test'] && count($requests[$key]) === 1) {
                    throw new EmailProviderException(true, false);
                }

                return 'message-'.$key;
            });
        app(DecisionEmailConsumer::class)->consume();
        $failed = NotificationDelivery::where('application_id', $second->id)->sole();
        $this->assertSame('failed_retryable', $failed->status);
        $this->assertSame('accepted_by_provider', NotificationDelivery::where('application_id', $application->id)->sole()->status);
        $run->update(['cohort_title' => 'Changed title']);
        $this->travel(61)->seconds();
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame('accepted_by_provider', $failed->refresh()->status);
        $this->assertSame($requests[$failed->idempotency_key][0], $requests[$failed->idempotency_key][1]);
        $this->actingAs($admin)->post(route('admin.runs.bulk-reject', $run))->assertRedirect();
        $this->assertDatabaseCount('notification_deliveries', 2);
    }

    public function test_permanent_failure_is_visible_without_exposing_error_payloads(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andThrow(new EmailProviderException(false, false));
        app(DecisionEmailConsumer::class)->consume();
        $delivery = NotificationDelivery::sole();
        $this->assertSame('failed_permanent', $delivery->status);
        $this->assertSame('failed_permanent', $delivery->outboxEvent->status);
        $delivery->update(['last_error' => 'secret-provider-credential']);
        $this->actingAs($admin)->get(route('admin.screening.index', $run))->assertOk()
            ->assertSee('فشل الإرسال')->assertDontSee('secret-provider-credential');
        app(DecisionEmailConsumer::class)->consume();
    }

    public function test_ambiguous_failure_retries_safely_then_stops_outside_deduplication_window(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andThrow(new EmailProviderException(true, true));
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame('ambiguous_needs_review', NotificationDelivery::sole()->status);
        $this->travel(24)->hours();
        app(DecisionEmailConsumer::class)->consume();
        $delivery = NotificationDelivery::sole();
        $this->assertSame('email_manual_review_required', $delivery->last_error);
        $this->assertSame('failed_permanent', $delivery->outboxEvent->status);
    }

    public function test_expired_lease_replays_same_key_after_provider_acceptance_before_database_write(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $requests = [];
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->twice()->andReturnUsing(function (array $request, string $key) use (&$requests): string {
            $requests[] = [$request, $key];
            if (count($requests) === 1) {
                $this->travel(121)->seconds();
            }

            return 'same-provider-id';
        });
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame('sending', NotificationDelivery::sole()->status);
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame($requests[0], $requests[1]);
        $this->assertSame('accepted_by_provider', NotificationDelivery::sole()->status);
    }

    public function test_retry_limit_marks_delivery_failed(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->times(5)->andThrow(new EmailProviderException(true, false));
        for ($attempt = 0; $attempt < 5; $attempt++) {
            app(DecisionEmailConsumer::class)->consume();
            $this->travel(1)->hours();
        }
        $this->assertSame('failed_permanent', NotificationDelivery::sole()->status);
        app(DecisionEmailConsumer::class)->consume();
    }

    public function test_future_batch_waits_until_due_and_registered_schedule_processes_it(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        AutomationOutbox::where('event_type', 'dispatch_decision_batch')->update(['available_at' => now()->addHour()]);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturn('scheduled-id');
        $this->assertSame(0, app(DecisionEmailConsumer::class)->consume());
        $this->travel(1)->hours();
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'bunyan:consume-decision-emails'));
        $this->assertNotNull($event);
        $this->assertTrue($event->filtersPass($this->app));
        $this->artisan('bunyan:consume-decision-emails')->assertSuccessful();
        $this->assertSame('accepted_by_provider', NotificationDelivery::sole()->status);
    }

    public function test_changed_decision_does_not_send_stale_email(): void
    {
        [$admin, $run, $application] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $application->update(['status' => 'withdrawn']);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame('email_decision_superseded', NotificationDelivery::sole()->last_error);
    }

    public function test_bootcamp_acceptance_requires_confirmed_interview(): void
    {
        [$admin, $run, $application] = $this->fixture(type: 'bootcamp');
        $this->actingAs($admin)->post(route('admin.applications.decision', $application), ['status' => 'accepted'])->assertRedirect();
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->actingAs($admin)->post(route('admin.applications.decision', $application), ['status' => 'accepted', 'interview_confirmed' => true])->assertRedirect();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturn('bootcamp-id');
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame('accepted_by_provider', NotificationDelivery::sole()->status);
    }

    public static function closedRegistration(): array
    {
        return [
            ['registration_starts_at', '+1 day', 'لم يبدأ التسجيل بعد. يرجى العودة في موعد فتح التسجيل.'],
            ['registration_ends_at', '-1 second', 'انتهت فترة التسجيل لهذه الدفعة.'],
        ];
    }

    #[DataProvider('closedRegistration')]
    public function test_registration_outside_dates_returns_controlled_arabic_validation(string $field, string $offset, string $message): void
    {
        [, $run] = $this->fixture();
        $run->update([$field => now()->modify($offset)]);
        $url = route('public.runs.apply', [$run->program->slug, $run->run_code]);
        $this->postJson($url, ['full_name' => 'متقدم', 'email' => 'new@example.test', 'privacy_consent' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('registration')->assertJsonPath('errors.registration.0', $message);
        $this->assertDatabaseCount('application_drafts', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->get(route('public.runs.show', [$run->program->slug, $run->run_code]))->assertOk()->assertDontSee('انتقل إلى نموذج التقديم');
    }

    public function test_registration_at_exact_opening_boundary_succeeds(): void
    {
        [, $run] = $this->fixture();
        $run->update(['registration_starts_at' => now(), 'registration_ends_at' => now()->addDay()]);
        $this->post(route('public.runs.apply', [$run->program->slug, $run->run_code]), ['full_name' => 'متقدم', 'email' => 'new@example.test', 'privacy_consent' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('application_drafts', 1);
    }

    public function test_admin_can_edit_dates_without_changing_application_or_program_identity(): void
    {
        [$admin, $run, $application] = $this->fixture();
        $this->actingAs($admin)->patch(route('admin.runs.update', $run), [
            'cohort_title' => 'اسم محدث', 'registration_starts_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'registration_ends_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'program_id' => 999, 'active_form_version_id' => 999,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('اسم محدث', $run->fresh()->cohort_title);
        $this->assertSame($run->program_id, $run->fresh()->program_id);
        $this->assertSame($run->active_form_version_id, $run->fresh()->active_form_version_id);
        $this->assertSame('under_review', $application->fresh()->status);
        $this->actingAs($admin)->get(route('admin.runs.show', $run))->assertOk()->assertSee('تعديل بيانات الدفعة ومواعيد التسجيل');
        $this->actingAs($admin)->patch(route('admin.runs.update', $run), ['cohort_title' => 'invalid', 'registration_starts_at' => '2030-01-02', 'registration_ends_at' => '2030-01-01'])
            ->assertSessionHasErrors('registration_ends_at');
        $this->assertSame('اسم محدث', $run->fresh()->cohort_title);
    }

    public function test_run_edit_requires_program_management_permission(): void
    {
        [$admin, $run] = $this->fixture();
        $this->patch(route('admin.runs.update', $run), ['cohort_title' => 'unauthorized'])->assertRedirect();
        $admin->update(['role' => 'hr']);
        $this->actingAs($admin)->patch(route('admin.runs.update', $run), ['cohort_title' => 'unauthorized'])->assertForbidden();
        $this->assertSame('دفعة الاختبار', $run->fresh()->cohort_title);
    }

    public function test_old_unsent_acceptance_gets_a_valid_link_before_first_attempt(): void
    {
        [$admin, $run] = $this->fixture('accepted');
        $this->queue($run, $admin);
        $oldToken = AutomationOutbox::sole()->payload_json['action_links'][NotificationDelivery::sole()->application_id]['token'];
        $this->travel(8)->days();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->with(Mockery::on(function (array $request) use ($oldToken): bool {
            $this->assertStringNotContainsString($oldToken, $request['text']);
            preg_match('~/attend/([a-f0-9]{64})~', $request['text'], $matches);
            $token = AccessToken::where('token_hash', hash('sha256', $matches[1]))->sole();
            $this->assertTrue($token->expires_at->isFuture());

            return true;
        }), Mockery::type('string'))->andReturn('fresh-link-id');
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame('accepted_by_provider', NotificationDelivery::sole()->status);
    }

    public function test_expired_final_lease_requires_review_and_cannot_resend(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        app(DecisionEmailConsumer::class)->consume(1);
        $delivery = NotificationDelivery::sole();
        $delivery->update(['status' => 'sending']);
        $delivery->outboxEvent->update(['status' => 'processing', 'attempts' => 5, 'lease_token' => 'expired', 'lease_expires_at' => now()->subMinute()]);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame('ambiguous_needs_review', $delivery->refresh()->status);
        $this->assertSame('email_manual_review_required', $delivery->last_error);
    }

    public function test_disabled_consumer_does_not_claim_events(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        config(['services.resend.verification_consumer_enabled' => false]);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');
        $this->assertSame(0, app(DecisionEmailConsumer::class)->consume());
        $this->assertSame('pending', NotificationDelivery::sole()->outboxEvent->status);
    }

    public function test_partial_date_update_cannot_bypass_existing_closing_date(): void
    {
        [$admin, $run] = $this->fixture();
        $run->update(['registration_starts_at' => '2030-01-01', 'registration_ends_at' => '2030-01-02']);
        $this->actingAs($admin)->patch(route('admin.runs.update', $run), ['cohort_title' => $run->cohort_title, 'registration_starts_at' => '2030-01-03'])
            ->assertSessionHasErrors(['registration_ends_at' => 'يجب أن يكون إغلاق التسجيل بعد موعد فتحه أو مساوياً له.']);
        $this->assertSame('2030-01-01', $run->fresh()->registration_starts_at->format('Y-m-d'));
    }

    public static function providerOutcomes(): array
    {
        return [['delivered', 'delivered'], ['bounced', 'bounced'], ['failed', 'failed_permanent'], ['sent', 'accepted_by_provider']];
    }

    #[DataProvider('providerOutcomes')]
    public function test_real_resend_adapter_sends_idempotency_header_and_tracks_delivery_outcome(string $event, string $expected): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $history = [];
        $handler = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], '{"id":"provider-id"}'),
            new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'provider-id', 'last_event' => $event])),
        ]));
        $handler->push(Middleware::history($history));
        $this->app->instance(ResendEmailProvider::class, new ResendEmailProvider(new Client(new HttpTransporter(
            new \GuzzleHttp\Client(['handler' => $handler]), BaseUri::from('api.resend.com'),
            Headers::withAuthorization(ApiKey::from('test-only-key')),
        ))));
        $this->artisan('bunyan:consume-decision-emails')->assertSuccessful();
        $delivery = NotificationDelivery::sole();
        $this->assertSame($delivery->idempotency_key, $history[0]['request']->getHeaderLine('Idempotency-Key'));
        $this->assertSame('accepted_by_provider', $delivery->status);
        $this->travel(6)->minutes();
        $this->artisan('bunyan:consume-decision-emails')->assertSuccessful();
        $this->assertSame('GET', $history[1]['request']->getMethod());
        $this->assertSame('/emails/provider-id', $history[1]['request']->getUri()->getPath());
        $this->assertSame($expected, $delivery->refresh()->status);
        $this->assertSame(1, $delivery->attempts_count);
        $this->assertSame($expected === 'delivered', $delivery->delivered_at !== null);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('outboxSummary', fn (array $summary): bool => $summary['notification_failed'] === (in_array($expected, ['bounced', 'failed_permanent'], true) ? 1 : 0));
    }

    public function test_failed_status_lookup_does_not_resend_or_claim_delivery(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $mock = $this->mock(ResendEmailProvider::class);
        $mock->shouldReceive('send')->once()->andReturn('provider-id');
        $mock->shouldReceive('deliveryStatus')->once()->andThrow(new EmailProviderException(true, false));
        app(DecisionEmailConsumer::class)->consume();
        $this->travel(6)->minutes();
        app(DecisionEmailConsumer::class)->consume();
        $this->assertSame('accepted_by_provider', NotificationDelivery::sole()->status);
        $this->assertSame('email_delivery_status_unavailable', NotificationDelivery::sole()->last_error);
    }

    public function test_external_worker_cannot_claim_locally_owned_email_events(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $outbox = app(TransactionalOutboxService::class);
        $outbox->enqueueEvent('send_verification_email', 'test', 1, []);
        $other = $outbox->enqueueEvent('provision_drive_folders', 'program_run', $run->id, []);
        $this->automationRequest('outbox/claim', ['worker_id' => 'external-worker'])
            ->assertOk()->assertJsonPath('claimed_count', 1)->assertJsonPath('events.0.id', $other->id);
        $this->assertSame('pending', NotificationDelivery::sole()->outboxEvent->status);
    }

    public function test_authenticated_callback_requires_matching_provider_and_preserves_delivery_evidence(): void
    {
        [$admin, $run] = $this->fixture('rejected');
        $this->queue($run, $admin);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturn('provider-id');
        app(DecisionEmailConsumer::class)->consume();
        $delivery = NotificationDelivery::sole();
        $this->automationRequest("notifications/{$delivery->id}/status", ['status' => 'delivered', 'provider_name' => 'resend', 'provider_message_id' => 'wrong'])->assertUnprocessable();
        $this->automationRequest("notifications/{$delivery->id}/status", ['status' => 'delivered', 'provider_name' => 'resend', 'provider_message_id' => 'provider-id'])->assertOk();
        $this->assertSame('delivered', $delivery->refresh()->status);
        $this->assertSame(1, $delivery->attempts_count);
        $this->automationRequest("notifications/{$delivery->id}/status", ['status' => 'failed_permanent', 'provider_name' => 'resend', 'provider_message_id' => 'provider-id'])->assertOk();
        $this->assertSame('delivered', $delivery->refresh()->status);
    }

    private function automationRequest(string $path, array $data): TestResponse
    {
        config(['services.automation.token' => 'test-token', 'services.automation.hmac_secret' => 'test-secret']);
        $path = 'api/internal/automation/'.$path;
        $body = json_encode($data);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = hash_hmac('sha256', "v2.test.{$timestamp}.{$nonce}.{$nonce}.POST.{$path}.{$body}", 'test-secret');

        return $this->call('POST', '/'.$path, [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer test-token', 'HTTP_X_CLIENT_ID' => 'test',
            'HTTP_X_SIGNATURE_VERSION' => 'v2', 'HTTP_X_REQUEST_TIMESTAMP' => $timestamp,
            'HTTP_X_REQUEST_NONCE' => $nonce, 'HTTP_X_SIGNATURE' => $signature,
            'HTTP_IDEMPOTENCY_KEY' => $nonce, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], $body);
    }

    private function queue(ProgramRun $run, User $admin): void
    {
        app(ApplicationScreeningService::class)->dispatchPendingDecisionNotifications($run->id, $admin->id);
    }

    /** @return array{User, ProgramRun, Application} */
    private function fixture(string $status = 'under_review', string $type = 'workshop'): array
    {
        $admin = User::create(['name' => 'Admission Admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'super_admin', 'is_active' => true]);
        $program = Program::create(['type' => $type, 'slug' => 'admissions', 'title' => 'برنامج', 'short_description' => 'وصف', 'full_content' => 'المحتوى', 'created_by' => $admin->id, 'is_published_on_catalog' => true]);
        $run = ProgramRun::create(['program_id' => $program->id, 'program_type' => $type, 'run_code' => 'ADMISSIONS', 'cohort_title' => 'دفعة الاختبار', 'status' => 'registration_open']);
        $form = ProgramFormVersion::create(['program_run_id' => $run->id, 'version_number' => 1, 'schema_snapshot_json' => ['questions' => []], 'created_by' => $admin->id]);
        $run->update(['active_form_version_id' => $form->id]);

        return [$admin, $run, $this->application($run, 'first@example.test', $status)];
    }

    private function application(ProgramRun $run, string $email, string $status = 'under_review'): Application
    {
        $student = Student::create(['full_name' => 'متقدم', 'email' => $email, 'email_verified_at' => now()]);

        return Application::create(['program_run_id' => $run->id, 'student_id' => $student->id, 'form_version_id' => $run->active_form_version_id, 'status' => $status, 'email_verified_at' => now(), 'applicant_snapshot_json' => ['email' => $email], 'answers_json' => []]);
    }
}
