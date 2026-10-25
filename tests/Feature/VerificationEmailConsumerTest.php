<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\EmailProviderException;
use App\Models\AccessToken;
use App\Models\ApplicationDraft;
use App\Models\AutomationOutbox;
use App\Models\NotificationDelivery;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\User;
use App\Services\Admissions\SafeApplicationService;
use App\Services\Automation\ResendEmailProvider;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Automation\VerificationEmailConsumer;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Resend\Client;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;
use Tests\TestCase;

class VerificationEmailConsumerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        config([
            'services.resend.verification_consumer_enabled' => true,
            'services.resend.key' => 'test-only-key',
            'app.url' => 'https://bunyan.example.test',
        ]);
    }

    public function test_success_records_provider_acceptance_and_completes_only_email_events(): void
    {
        [$event, $delivery] = $this->createVerification();
        $outbox = app(TransactionalOutboxService::class);
        $telegram = $outbox->enqueueEvent('publish_weekly_leaderboard_to_telegram', 'test', 1, []);
        $drive = $outbox->enqueueEvent('provision_drive_folders', 'test', 1, []);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->with(Mockery::on(function (array $request) use ($event): bool {
                $this->assertSame('Bunyan <notifications@mail.bunyanteam.tech>', $request['from']);
                $this->assertSame(['learner@example.test'], $request['to']);
                $this->assertStringContainsString('dir="rtl"', $request['html']);
                $this->assertStringContainsString('تأكيد البريد الإلكتروني', $request['html']);
                $this->assertStringContainsString('ينتهي', $request['text']);
                $this->assertStringContainsString($event->payload_json['plain_token'], $request['text']);
                $this->assertSame('sending', NotificationDelivery::firstOrFail()->status);
                $this->assertSame('processing', $event->fresh()->status);

                return true;
            }), $delivery->idempotency_key)->andReturn('resend-message-id');

        $this->artisan('bunyan:consume-verification-emails')->assertSuccessful();

        $delivery->refresh();
        $this->assertSame('accepted_by_provider', $delivery->status);
        $this->assertSame('resend', $delivery->provider_name);
        $this->assertSame('resend-message-id', $delivery->provider_message_id);
        $this->assertNotNull($delivery->provider_accepted_at);
        $this->assertNull($delivery->delivered_at);
        $this->assertSame(1, $delivery->attempts_count);
        $this->assertSame('completed', $event->fresh()->status);
        $this->assertNull($event->fresh()->lease_token);
        $this->assertArrayNotHasKey('provider_request_json', $delivery->toArray());
        $this->assertStringNotContainsString($event->payload_json['plain_token'], DB::table('notification_deliveries')->where('id', $delivery->id)->value('provider_request_json'));
        foreach ([$telegram, $drive] as $other) {
            $other->refresh();
            $this->assertSame('pending', $other->status);
            $this->assertNull($other->lease_token);
            $this->assertSame(0, $other->attempts);
        }
    }

    public function test_retryable_rejection_reuses_the_exact_request_and_existing_key(): void
    {
        [$event, $delivery] = $this->createVerification();
        $requests = [];
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->twice()
            ->with(Mockery::on(function (array $request) use (&$requests): bool {
                $requests[] = $request;

                return true;
            }), $delivery->idempotency_key)
            ->andReturnUsing(function () use (&$requests): string {
                if (count($requests) === 1) {
                    throw new EmailProviderException(true, false);
                }

                return 'accepted-after-retry';
            });

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('pending', $event->fresh()->status);
        $this->assertSame('failed_retryable', $delivery->refresh()->status);
        $firstAttempt = $delivery->provider_first_attempt_at;
        config(['app.url' => 'https://changed.example.test']);
        $this->travel(61)->seconds();
        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame($requests[0], $requests[1]);
        $this->assertTrue($firstAttempt->eq($delivery->refresh()->provider_first_attempt_at));
        $this->assertSame(2, $delivery->attempts_count);
        $this->assertSame('completed', $event->fresh()->status);
    }

    public function test_permanent_rejection_is_not_retried(): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->andThrow(new EmailProviderException(false, false));

        app(VerificationEmailConsumer::class)->consume();
        $this->travel(1)->hours();
        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('failed_permanent', $delivery->fresh()->status);
        $this->assertNull($delivery->provider_message_id);
    }

    public function test_duplicate_processing_and_another_worker_do_not_send_again(): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturnUsing(function (): string {
            $this->assertCount(0, app(TransactionalOutboxService::class)->claimBatch('competing-worker', eventTypes: ['send_verification_email']));

            return 'single-message';
        });
        $consumer = app(VerificationEmailConsumer::class);
        $claimed = app(TransactionalOutboxService::class)->claimBatch('first-worker', eventTypes: ['send_verification_email'])->firstOrFail();

        $consumer->process($claimed);
        $consumer->process($claimed);
        $event->update(['status' => 'failed_permanent']);
        app(TransactionalOutboxService::class)->retryEvent($event->id);
        $consumer->consume();

        $this->assertSame('completed', $event->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts_count);
    }

    #[DataProvider('unactionableDrafts')]
    public function test_unactionable_verifications_are_not_sent(string $condition): void
    {
        [$event, $delivery, $draft] = $this->createVerification();
        if ($condition === 'expired_draft') {
            $draft->update(['expires_at' => now()]);
        } elseif ($condition === 'verified_draft') {
            app(SafeApplicationService::class)->verifyDraftAndCommit($event->payload_json['plain_token']);
        } elseif ($condition === 'expired_token') {
            AccessToken::where('draft_id', $draft->id)->update(['expires_at' => now()]);
        } elseif ($condition === 'revoked_token') {
            AccessToken::where('draft_id', $draft->id)->update(['revoked_at' => now()]);
        } else {
            AccessToken::where('draft_id', $draft->id)->update(['uses_count' => 1]);
        }
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('failed_permanent', $delivery->fresh()->status);
        $this->assertSame(0, $delivery->attempts_count);
        $this->assertNull($delivery->provider_first_attempt_at);
    }

    public static function unactionableDrafts(): array
    {
        return array_combine(
            ['expired_draft', 'verified_draft', 'expired_token', 'revoked_token', 'consumed_token'],
            [['expired_draft'], ['verified_draft'], ['expired_token'], ['revoked_token'], ['consumed_token']],
        );
    }

    public function test_ambiguous_request_can_be_recovered_within_the_safe_window(): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->andThrow(new EmailProviderException(true, true));
        app(VerificationEmailConsumer::class)->consume();
        $this->assertSame('ambiguous_needs_review', $delivery->refresh()->status);
        $request = $delivery->provider_request_json;
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->with($request, $delivery->idempotency_key)->andReturn('original-message-id');
        $this->travel(61)->seconds();

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('completed', $event->fresh()->status);
        $this->assertSame('original-message-id', $delivery->fresh()->provider_message_id);
    }

    #[DataProvider('expiredRetryWindows')]
    public function test_ambiguous_request_is_never_resent_after_the_safe_window_even_after_manual_retry(int $hours): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->andThrow(new EmailProviderException(true, true));
        app(VerificationEmailConsumer::class)->consume();
        $this->travel($hours)->hours();
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->consume();
        app(TransactionalOutboxService::class)->retryEvent($event->id);
        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('ambiguous_needs_review', $delivery->refresh()->status);
        $this->assertSame('email_manual_review_required', $delivery->last_error);
        $this->assertSame(1, $delivery->attempts_count);
    }

    public static function expiredRetryWindows(): array
    {
        return ['safe cutoff' => [23], 'provider retention cutoff' => [24], 'after provider retention' => [25]];
    }

    public function test_confirmed_rejection_remains_a_failure_after_the_retry_window(): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->andThrow(new EmailProviderException(true, false));
        app(VerificationEmailConsumer::class)->consume();
        $this->travel(23)->hours();
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('failed_permanent', $delivery->refresh()->status);
        $this->assertSame('email_retry_window_expired', $delivery->last_error);
        $this->assertNull($delivery->provider_accepted_at);
    }

    public function test_scheduler_uses_the_existing_foreground_minute_schedule_and_enable_gate(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains($event->command ?? '', 'bunyan:consume-verification-emails'));
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame('* * * * *', $event->expression);
        $this->assertFalse($event->runInBackground);
        $this->assertTrue($event->withoutOverlapping);
        config(['services.resend.verification_consumer_enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));
        config(['services.resend.verification_consumer_enabled' => true]);
        $this->assertTrue($event->filtersPass($this->app));
    }

    public function test_rollback_refuses_to_discard_email_deduplication_evidence(): void
    {
        [, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturn('accepted-before-rollback');
        app(VerificationEmailConsumer::class)->consume();
        $migration = require database_path('migrations/2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php');

        try {
            $migration->down();
            $this->fail('Rollback discarded provider request evidence.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Cannot remove email deduplication evidence', $exception->getMessage());
        }

        $this->assertNotNull($delivery->refresh()->provider_request_json);
        $this->assertNotNull($delivery->provider_first_attempt_at);
    }

    public function test_slow_batch_stops_claiming_more_work_for_the_minute_scheduler(): void
    {
        [$event] = $this->createVerification();
        $later = app(TransactionalOutboxService::class)->enqueueEvent('send_verification_email', 'application_draft', 999, []);
        $later->update(['available_at' => now()->addSecond()]);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturnUsing(function (): string {
            $this->travel(46)->seconds();

            return 'slow-accepted-message';
        });

        $this->assertSame(1, app(VerificationEmailConsumer::class)->consume());

        $this->assertSame('completed', $event->fresh()->status);
        $this->assertSame('pending', $later->fresh()->status);
        $this->assertSame(0, $later->refresh()->attempts);
    }

    #[DataProvider('idempotencyConflicts')]
    public function test_sdk_idempotency_conflicts_preserve_delivery_state(string $type, string $eventStatus): void
    {
        [$event, $delivery] = $this->createVerification();
        $provider = $this->providerWithHttpClient(new HttpClient(['handler' => new MockHandler([
            new Response(409, ['Content-Type' => 'application/json'], json_encode([
                'name' => $type, 'message' => 'conflict', 'statusCode' => 409,
            ], JSON_THROW_ON_ERROR)),
        ])]));
        $this->app->instance(ResendEmailProvider::class, $provider);

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame($eventStatus, $event->fresh()->status);
        $this->assertSame('ambiguous_needs_review', $delivery->refresh()->status);
        $this->assertNull($delivery->provider_accepted_at);
        $this->assertNull($delivery->delivered_at);
        $this->assertNull($delivery->provider_message_id);
    }

    public static function idempotencyConflicts(): array
    {
        return [
            'in-flight request retries the same key' => ['concurrent_idempotent_requests', 'pending'],
            'body mismatch requires review' => ['invalid_idempotent_request', 'failed_permanent'],
        ];
    }

    public function test_verification_template_escapes_attribute_and_text_values(): void
    {
        $html = view('emails.verify-registration', [
            'verificationUrl' => 'https://example.test/verify/test?x=" onclick="alert(1)',
            'expiresAt' => '<script>alert(2)</script>',
        ])->render();

        $this->assertStringNotContainsString(' onclick="alert(1)', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&quot;', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    #[DataProvider('changedVerifications')]
    public function test_verification_is_rechecked_after_request_preparation(string $condition): void
    {
        [$event, $delivery, $draft] = $this->createVerification();
        Event::listen('eloquent.saved: '.NotificationDelivery::class, function (NotificationDelivery $saved) use ($draft, $condition): void {
            if ($saved->status !== 'sending') {
                return;
            }
            if ($condition === 'revoked') {
                AccessToken::where('draft_id', $draft->id)->update(['revoked_at' => now()]);
            } else {
                $draft->update(['expires_at' => now()]);
            }
        });
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('failed_permanent', $delivery->refresh()->status);
        $this->assertSame('email_verification_no_longer_actionable', $delivery->last_error);
        $this->assertNull($delivery->provider_message_id);
    }

    public static function changedVerifications(): array
    {
        return ['token revoked during preparation' => ['revoked'], 'draft expires during preparation' => ['expired']];
    }

    public function test_stale_worker_cannot_send_or_overwrite_the_current_lease(): void
    {
        [$event, $delivery] = $this->createVerification();
        $outbox = app(TransactionalOutboxService::class);
        $old = $outbox->claimBatch('old', leaseSeconds: 10, eventTypes: ['send_verification_email'])->firstOrFail();
        $this->travel(11)->seconds();
        $current = $outbox->claimBatch('current', eventTypes: ['send_verification_email'])->firstOrFail();
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->process($old);

        $this->assertSame($current->lease_token, $event->fresh()->lease_token);
        $this->assertSame('queued', $delivery->fresh()->status);
        $this->assertSame(0, $delivery->attempts_count);
    }

    public function test_lost_lease_after_provider_acceptance_leaves_recoverable_intent(): void
    {
        [$event, $delivery] = $this->createVerification();
        $outbox = app(TransactionalOutboxService::class);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturnUsing(function () use ($outbox): string {
            $this->travel(121)->seconds();
            $outbox->claimBatch('new-owner', eventTypes: ['send_verification_email']);

            return 'accepted-but-stale';
        });
        app(VerificationEmailConsumer::class)->consume(limit: 1);

        $this->assertSame('processing', $event->fresh()->status);
        $this->assertSame('sending', $delivery->refresh()->status);
        $this->assertNull($delivery->provider_message_id);
        $this->assertNotNull($delivery->provider_first_attempt_at);
        $this->assertNotNull($delivery->provider_request_json);

        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->with($delivery->provider_request_json, $delivery->idempotency_key)->andReturn('accepted-but-stale');
        $this->travel(301)->seconds();
        app(VerificationEmailConsumer::class)->consume();
        $this->assertSame('completed', $event->fresh()->status);
        $this->assertSame('accepted-but-stale', $delivery->fresh()->provider_message_id);
    }

    public function test_crash_on_final_attempt_is_reconciled_as_ambiguous(): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->andThrow(new EmailProviderException(true, false));
        app(VerificationEmailConsumer::class)->consume();
        $event->update(['attempts' => 4]);
        $this->travel(61)->seconds();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturnUsing(function (): string {
            $this->travel(121)->seconds();

            return 'unrecorded-acceptance';
        });
        app(VerificationEmailConsumer::class)->consume(limit: 1);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('ambiguous_needs_review', $delivery->refresh()->status);
        $this->assertSame('email_manual_review_required', $delivery->last_error);
    }

    public function test_disabled_consumer_does_not_claim_or_send(): void
    {
        [$event, $delivery] = $this->createVerification();
        config(['services.resend.verification_consumer_enabled' => false]);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        $this->artisan('bunyan:consume-verification-emails')->expectsOutput('Verification email consumer is disabled.')->assertSuccessful();

        $this->assertSame('pending', $event->fresh()->status);
        $this->assertSame(0, $event->attempts);
        $this->assertSame('queued', $delivery->fresh()->status);
    }

    public function test_acceptance_and_completion_roll_back_together_when_completion_fails(): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->andReturn('accepted-before-database-failure');
        $this->partialMock(TransactionalOutboxService::class)->shouldReceive('completeEvent')->once()
            ->andThrow(new \RuntimeException('private provider context must not reach output'));

        $this->artisan('bunyan:consume-verification-emails')
            ->expectsOutput('Verification email consumer stopped safely. Inspect delivery states and infrastructure health before retrying.')
            ->assertFailed();

        $this->assertSame('processing', $event->fresh()->status);
        $this->assertSame('sending', $delivery->refresh()->status);
        $this->assertNull($delivery->provider_message_id);
        $this->assertNull($delivery->provider_accepted_at);
        $this->assertNotNull($delivery->provider_request_json);

        $request = $delivery->provider_request_json;
        $this->app->instance(TransactionalOutboxService::class, new TransactionalOutboxService);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->with($request, $delivery->idempotency_key)->andReturn('accepted-before-database-failure');
        $this->travel(121)->seconds();
        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('completed', $event->fresh()->status);
        $this->assertSame('accepted_by_provider', $delivery->refresh()->status);
        $this->assertSame('accepted-before-database-failure', $delivery->provider_message_id);
        $this->assertNull($delivery->delivered_at);
    }

    public function test_retry_limit_exhaustion_stops_confirmed_retryable_failures(): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->twice()
            ->andThrow(new EmailProviderException(true, false));
        app(VerificationEmailConsumer::class)->consume();
        $event->update(['attempts' => 4]);
        $this->travel(61)->seconds();

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame(5, $event->refresh()->attempts);
        $this->assertSame('failed_permanent', $delivery->fresh()->status);
    }

    public function test_later_rejection_does_not_erase_an_earlier_ambiguous_outcome(): void
    {
        [$event, $delivery] = $this->createVerification();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->andThrow(new EmailProviderException(true, true));
        app(VerificationEmailConsumer::class)->consume();
        $this->travel(61)->seconds();
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()
            ->andThrow(new EmailProviderException(false, false));

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('ambiguous_needs_review', $delivery->refresh()->status);
        $this->assertSame('email_manual_review_required', $delivery->last_error);
    }

    public function test_missing_tracking_and_invalid_payloads_cannot_send(): void
    {
        [$event, $delivery] = $this->createVerification();
        $event->update(['payload_json' => array_merge($event->payload_json, ['email' => 'other@example.test'])]);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $delivery->refresh()->status);
        $this->assertSame('email_verification_payload_invalid', $delivery->last_error);
        $untracked = app(TransactionalOutboxService::class)->enqueueEvent('send_verification_email', 'application_draft', 999, []);
        app(VerificationEmailConsumer::class)->consume();
        $this->assertSame('failed_permanent', $untracked->refresh()->status);
        $this->assertSame('email_delivery_tracking_invalid', $untracked->last_error);
    }

    public function test_missing_provider_configuration_fails_before_claiming(): void
    {
        [$event] = $this->createVerification();
        config(['services.resend.key' => null]);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        $this->artisan('bunyan:consume-verification-emails')->assertFailed();

        $this->assertSame('pending', $event->fresh()->status);
        $this->assertSame(0, $event->attempts);
    }

    public function test_legacy_attempt_without_deduplication_evidence_requires_review(): void
    {
        [$event, $delivery] = $this->createVerification();
        $delivery->update(['status' => 'sending', 'attempts_count' => 1]);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('ambiguous_needs_review', $delivery->fresh()->status);
    }

    public function test_previously_claimed_event_without_delivery_evidence_requires_review(): void
    {
        [$event, $delivery] = $this->createVerification();
        $event->update(['attempts' => 1]);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');

        app(VerificationEmailConsumer::class)->consume();

        $this->assertSame('failed_permanent', $event->fresh()->status);
        $this->assertSame('ambiguous_needs_review', $delivery->fresh()->status);
        $this->assertSame(0, $delivery->attempts_count);
    }

    public function test_sdk_sends_the_real_http_idempotency_header(): void
    {
        $history = [];
        $handler = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], '{"id":"sdk-message-id"}'),
        ]));
        $handler->push(Middleware::history($history));
        $provider = $this->providerWithHttpClient(new HttpClient(['handler' => $handler]));
        $request = ['from' => 'Bunyan <notifications@mail.bunyanteam.tech>', 'to' => ['learner@example.test'], 'subject' => 'Verification', 'html' => '<p>Verify</p>', 'text' => 'Verify'];

        $this->assertSame('sdk-message-id', $provider->send($request, 'draft_verify:42:1'));

        $this->assertCount(1, $history);
        $this->assertSame('https://api.resend.com/emails', (string) $history[0]['request']->getUri());
        $this->assertSame('draft_verify:42:1', $history[0]['request']->getHeaderLine('Idempotency-Key'));
        $this->assertSame($request, json_decode((string) $history[0]['request']->getBody(), true));
    }

    #[DataProvider('providerFailures')]
    public function test_provider_failures_are_classified_without_leaking_response_contents(int $status, string $type, bool $retryable, bool $ambiguous): void
    {
        $handler = new MockHandler([
            new Response($status, ['Content-Type' => 'application/json'], json_encode([
                'name' => $type, 'message' => 'secret-token https://example.test/verify/secret-token', 'statusCode' => $status,
            ], JSON_THROW_ON_ERROR)),
        ]);
        $provider = $this->providerWithHttpClient(new HttpClient(['handler' => $handler]));

        try {
            $provider->send(['from' => 'sender', 'to' => ['recipient'], 'subject' => 'Verify', 'html' => '', 'text' => ''], 'test-key');
            $this->fail('Expected a sanitized provider exception.');
        } catch (EmailProviderException $exception) {
            $this->assertSame($retryable, $exception->retryable);
            $this->assertSame($ambiguous, $exception->ambiguous);
            $this->assertStringNotContainsString('secret-token', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
    }

    public static function providerFailures(): array
    {
        return [
            'rate limit' => [429, 'rate_limit_exceeded', true, false],
            'invalid recipient' => [422, 'validation_error', false, false],
            'invalid key' => [401, 'invalid_api_key', false, false],
            'server failure' => [500, 'internal_server_error', true, true],
            'in flight duplicate' => [409, 'concurrent_idempotent_requests', true, true],
            'mismatched body' => [409, 'invalid_idempotent_request', false, true],
        ];
    }

    public function test_unreadable_provider_response_is_ambiguous(): void
    {
        $provider = $this->providerWithHttpClient(new HttpClient(['handler' => new MockHandler([
            new Response(502, ['Content-Type' => 'text/html'], 'secret response body'),
        ])]));

        try {
            $provider->send(['from' => 'sender', 'to' => ['recipient'], 'subject' => 'Verify', 'html' => '', 'text' => ''], 'test-key');
            $this->fail('Expected an ambiguous outcome.');
        } catch (EmailProviderException $exception) {
            $this->assertTrue($exception->ambiguous);
            $this->assertTrue($exception->retryable);
            $this->assertStringNotContainsString('secret', $exception->getMessage());
        }
    }

    public function test_unrecognized_sdk_error_is_not_treated_as_a_confirmed_rejection(): void
    {
        $provider = $this->providerWithHttpClient(new HttpClient(['handler' => new MockHandler([
            new Response(503, ['Content-Type' => 'application/json'], json_encode([
                'error' => ['name' => 'unrecognized_provider_error', 'message' => 'private provider context', 'statusCode' => 503],
            ], JSON_THROW_ON_ERROR)),
        ])]));

        try {
            $provider->send(['from' => 'sender', 'to' => ['recipient'], 'subject' => 'Verify', 'html' => '', 'text' => ''], 'test-key');
            $this->fail('Expected an ambiguous outcome.');
        } catch (EmailProviderException $exception) {
            $this->assertTrue($exception->retryable);
            $this->assertTrue($exception->ambiguous);
            $this->assertNull($exception->getPrevious());
            $this->assertStringNotContainsString('private', $exception->getMessage());
        }
    }

    private function providerWithHttpClient(HttpClient $http): ResendEmailProvider
    {
        return new ResendEmailProvider(new Client(new HttpTransporter(
            $http, BaseUri::from('api.resend.com'), Headers::withAuthorization(ApiKey::from('test-only-key')),
        )));
    }

    /** @return array{AutomationOutbox, NotificationDelivery, ApplicationDraft} */
    private function createVerification(): array
    {
        $admin = User::create([
            'name' => 'Email Test Admin', 'email' => 'email-admin@example.test',
            'password' => 'password', 'role' => 'super_admin', 'is_active' => true,
        ]);
        $program = Program::create([
            'type' => 'bootcamp', 'slug' => 'email-test', 'title' => 'Email Test',
            'short_description' => 'Test', 'full_content' => 'Test', 'created_by' => $admin->id,
        ]);
        $run = ProgramRun::create([
            'program_id' => $program->id, 'program_type' => 'bootcamp', 'run_code' => 'EMAIL-001',
            'cohort_title' => 'Email test cohort', 'status' => 'registration_open',
            'registration_starts_at' => now()->subDay(), 'registration_ends_at' => now()->addDays(30),
        ]);
        $form = ProgramFormVersion::create([
            'program_run_id' => $run->id, 'version_number' => 1,
            'schema_snapshot_json' => ['questions' => []], 'created_by' => $admin->id,
        ]);
        $run->update(['active_form_version_id' => $form->id]);
        $result = app(SafeApplicationService::class)->submitDraft($run->refresh(), [
            'email' => 'learner@example.test', 'full_name' => 'متعلم بُنيان',
        ], []);
        $delivery = NotificationDelivery::where('draft_id', $result['draft']->id)->firstOrFail();

        return [$delivery->outboxEvent, $delivery, $result['draft']];
    }
}
