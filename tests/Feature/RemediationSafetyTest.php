<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\EnforcePersistentApiIdempotency;
use App\Models\ApiIdempotencyKey;
use App\Models\ProgramFormVersion;
use App\Models\User;
use App\Services\Admissions\SafeApplicationService;
use App\Services\Automation\TransactionalOutboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RemediationSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivery_payloads_are_encrypted_on_disk_but_available_to_workers(): void
    {
        $payload = ['plain_token' => 'secret-delivery-token', 'email' => 'participant@example.test'];
        $event = app(TransactionalOutboxService::class)->enqueueEvent('send_verification_email', 'application_draft', 1, $payload);
        $raw = DB::table('automation_outbox')->where('id', $event->id)->value('payload_json');
        $this->assertStringNotContainsString('secret-delivery-token', $raw);
        $this->assertSame($payload, $event->fresh()->payload_json);
        $claimed = app(TransactionalOutboxService::class)->claimBatch('test-worker');
        $this->assertSame($payload, $claimed->first()->toArray()['payload_json']);
    }

    public function test_historical_plain_json_remains_readable_and_new_writes_encrypt_it(): void
    {
        $event = app(TransactionalOutboxService::class)->enqueueEvent('historical', 'application', 1, []);
        DB::table('automation_outbox')->where('id', $event->id)->update(['payload_json' => json_encode(['old' => 'value'])]);
        $event->refresh();
        $this->assertSame(['old' => 'value'], $event->payload_json);
        $event->update(['payload_json' => $event->payload_json]);
        $this->assertStringNotContainsString('value', DB::table('automation_outbox')->where('id', $event->id)->value('payload_json'));
    }

    public function test_idempotent_responses_are_encrypted_and_replayed(): void
    {
        $request = Request::create('/api/internal/example', 'POST', [], [], [], ['HTTP_X_CLIENT_ID' => 'test', 'HTTP_IDEMPOTENCY_KEY' => 'encrypted-result'], '{}');
        $middleware = app(EnforcePersistentApiIdempotency::class);
        $response = $middleware->handle($request, fn () => response()->json(['token' => 'private-response-token']));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringNotContainsString('private-response-token', DB::table('api_idempotency_keys')->value('response_body_json'));
        $replay = $middleware->handle($request, function () {
            $this->fail('Duplicate execution');
        });
        $this->assertSame(['token' => 'private-response-token'], json_decode($replay->getContent(), true));
    }

    public function test_historical_protection_command_is_read_only_by_default_and_idempotent_when_applied(): void
    {
        $event = app(TransactionalOutboxService::class)->enqueueEvent('historical', 'application', 1, []);
        $legacy = json_encode(['plain_token' => 'historical-private-token']);
        DB::table('automation_outbox')->where('id', $event->id)->update(['payload_json' => $legacy]);
        $legacy = DB::table('automation_outbox')->where('id', $event->id)->value('payload_json');
        $this->artisan('bunyan:protect-automation-payloads')->assertSuccessful();
        $this->assertSame($legacy, DB::table('automation_outbox')->where('id', $event->id)->value('payload_json'));
        $this->artisan('bunyan:protect-automation-payloads', ['--apply' => true])->assertSuccessful();
        $encrypted = DB::table('automation_outbox')->where('id', $event->id)->value('payload_json');
        $this->assertStringNotContainsString('historical-private-token', $encrypted);
        $this->assertSame(['plain_token' => 'historical-private-token'], $event->fresh()->payload_json);
        $this->artisan('bunyan:protect-automation-payloads', ['--apply' => true])->assertSuccessful();
        $this->assertSame($encrypted, DB::table('automation_outbox')->where('id', $event->id)->value('payload_json'));
    }

    public function test_stale_execution_cannot_overwrite_a_new_lease_with_the_same_deadline(): void
    {
        $this->freezeTime();
        $request = Request::create('/api/internal/example', 'POST', [], [], [], ['HTTP_X_CLIENT_ID' => 'test', 'HTTP_IDEMPOTENCY_KEY' => 'lease-result'], '{}');
        app(EnforcePersistentApiIdempotency::class)->handle($request, function () {
            ApiIdempotencyKey::firstOrFail()->update(['lease_token' => (string) Str::uuid(), 'status' => 'completed', 'response_body_json' => ['owner' => 'new']]);

            return response()->json(['owner' => 'stale']);
        });
        $this->assertSame(['owner' => 'new'], ApiIdempotencyKey::firstOrFail()->response_body_json);
    }

    public function test_legacy_and_unknown_signature_versions_are_rejected(): void
    {
        config(['services.automation.token' => 'test-service', 'services.automation.hmac_secret' => 'test-secret']);
        foreach (['v1', 'unknown', ''] as $version) {
            $timestamp = (string) time();
            $nonce = Str::random(32);
            $signature = hash_hmac('sha256', "{$timestamp}.{$nonce}.POST.api/internal/automation/outbox/claim.{}", 'test-secret');
            $this->call('POST', '/api/internal/automation/outbox/claim', [], [], [], [
                'HTTP_AUTHORIZATION' => 'Bearer test-service', 'HTTP_X_CLIENT_ID' => 'worker',
                'HTTP_X_REQUEST_TIMESTAMP' => $timestamp, 'HTTP_X_REQUEST_NONCE' => $nonce,
                'HTTP_X_SIGNATURE' => $signature, 'HTTP_X_SIGNATURE_VERSION' => $version,
                'HTTP_IDEMPOTENCY_KEY' => Str::random(20), 'CONTENT_TYPE' => 'application/json',
            ], '{}')->assertStatus(401)->assertJson(['error' => 'Unauthorized: Signature version v2 is required']);
        }
    }

    public function test_disabled_super_admin_is_denied_by_gates(): void
    {
        $user = new User(['role' => 'super_admin', 'is_active' => true, 'deactivated_at' => now()]);
        $this->assertFalse(Gate::forUser($user)->allows('manage-programs'));
    }

    public function test_operator_retry_cannot_reset_an_active_event(): void
    {
        $event = app(TransactionalOutboxService::class)->enqueueEvent('active', 'application', 1, []);
        try {
            app(TransactionalOutboxService::class)->retryEvent($event->id);
            $this->fail('Active event was reset.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('Only permanently failed', $exception->getMessage());
        }
        $this->assertSame('pending', $event->fresh()->status);
    }

    public function test_nested_multi_select_and_fractional_rating_are_validation_errors(): void
    {
        $form = new ProgramFormVersion(['schema_snapshot_json' => ['questions' => [
            ['question_uid' => 'select', 'type' => 'multi_select', 'options' => ['yes']],
            ['question_uid' => 'rating', 'type' => 'rating_1_5'],
        ]]]);
        try {
            app(SafeApplicationService::class)->validateAnswersAgainstSchema($form, ['select' => [['yes']], 'rating' => '2.5']);
            $this->fail('Malformed answers were accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('select', $exception->errors());
            $this->assertArrayHasKey('rating', $exception->errors());
        }
        $this->assertSame(['select' => ['yes'], 'rating' => 5], app(SafeApplicationService::class)->validateAnswersAgainstSchema($form, ['select' => ['yes'], 'rating' => '5']));
    }

    public function test_review_rollback_refuses_existing_records_before_ddl(): void
    {
        DB::table('access_tokens')->insert(['token_hash' => hash('sha256', 'rollback-test'), 'purpose' => 'student_verified_review', 'max_uses' => 1, 'uses_count' => 0, 'expires_at' => now()->addHour()]);
        $migration = require database_path('migrations/0033_add_student_verified_review_to_access_tokens_table.php');
        try {
            $migration->down();
            $this->fail('Unsafe rollback was allowed.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('while review token records exist', $exception->getMessage());
        }
        $this->assertDatabaseHas('access_tokens', ['purpose' => 'student_verified_review']);
    }
}
