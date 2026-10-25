<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ConsumeTelegramOutbox;
use App\Models\AccessToken;
use App\Models\Application;
use App\Models\AutomationOutbox;
use App\Models\BootcampEnrollment;
use App\Models\BootcampStage;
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
use App\Services\Security\AccessTokenService;
use App\Services\Telegram\SaddadTelegramIntegration;
use App\Services\Telegram\TelegramOutboxConsumer;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SaddadTelegramIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '123456:test-only-bot-token';

    private const SECRET = 'test-webhook-secret-abcdefghijklmnopqrstuvwxyz';

    private const API = 'https://api.telegram.org/bot'.self::TOKEN.'/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        config([
            'services.telegram.enabled' => true, 'services.telegram.bot_token' => self::TOKEN,
            'services.telegram.webhook_secret' => self::SECRET, 'services.telegram.bot_username' => 'SaddadTestBot',
            'app.url' => 'https://bunyanteam.tech', 'queue.default' => 'sync',
        ]);
        Http::preventStrayRequests();
    }

    public static function commands(): array
    {
        return [
            'start' => ['/start', 'مرحباً بك في سداد'],
            'help' => ['/help', 'أوامر سداد'],
            'unknown command' => ['/delete_all', 'لم أتعرف على هذا الأمر'],
            'unknown text' => ['مرحبا', 'لم أتعرف على هذا الأمر'],
            'unlinked home' => ['/home', 'غير مربوط'],
            'unlinked invite' => ['/invite', 'غير مربوط'],
        ];
    }

    #[DataProvider('commands')]
    public function test_private_commands_send_arabic_replies_and_inline_menu(string $command, string $expected): void
    {
        $this->fakeTelegram();
        $this->webhook($this->message($command))->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame(1, AutomationOutbox::where('event_type', SaddadTelegramIntegration::UPDATE)->count());
        $this->assertSame(0, AutomationOutbox::where('event_type', SaddadTelegramIntegration::CALL)->count());

        (new ConsumeTelegramOutbox)->handle(app(TelegramOutboxConsumer::class));

        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'sendMessage'
            && $request['chat_id'] === 555001 && str_contains($request['text'], $expected)
            && $request['reply_markup']['inline_keyboard'][0][0]['callback_data'] === 'saddad:home');
        $this->assertSame(0, AutomationOutbox::where('status', '!=', 'completed')->count());
        $this->webhook($this->message($command))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSentCount(1);
    }

    public function test_complete_onboarding_saves_identity_enrolls_once_and_authorizes_group_join(): void
    {
        [$student, $application, $token] = $this->fixture();
        $this->fakeTelegram();
        $update = $this->message('/start '.$token['plain_token']);
        $this->webhook($update)->assertOk()->assertDontSee($token['plain_token']);
        $stored = DB::table('automation_outbox')->where('event_type', SaddadTelegramIntegration::UPDATE)->value('payload_json');
        $this->assertStringNotContainsString($token['plain_token'], $stored);

        app(TelegramOutboxConsumer::class)->consume();

        $this->assertSame(555001, $student->refresh()->telegram_chat_id);
        $this->assertSame('learner_test', $student->telegram_username_cached);
        $this->assertNotNull($student->telegram_linked_at);
        $this->assertNull($application->refresh()->joined_telegram_group_at);
        $this->assertSame(1, $token['model']->fresh()->uses_count);
        $this->assertDatabaseCount('bootcamp_enrollments', 1);
        $this->assertSame('active', BootcampEnrollment::sole()->academic_status);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'sendMessage'
            && str_contains($request['text'], 'دفعة سداد') && str_contains($request['text'], 'المرحلة الأولى')
            && ! str_contains($request['text'], $student->email));
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'createChatInviteLink'
            && $request['chat_id'] === -100123456 && $request['creates_join_request'] === true && ! isset($request['member_limit']));
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'sendMessage'
            && ($request['reply_markup']['inline_keyboard'][0][0]['url'] ?? null) === 'https://t.me/+test-invite');
        $sentBefore = Http::recorded()->count();
        $this->webhook($update)->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSentCount($sentBefore);
        $this->assertDatabaseCount('bootcamp_enrollments', 1);

        $this->webhook(['update_id' => 20, 'callback_query' => [
            'id' => 'home-callback', 'from' => ['id' => 555001, 'is_bot' => false],
            'message' => ['chat' => ['id' => 555001, 'type' => 'private']], 'data' => 'saddad:home',
        ]])->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'answerCallbackQuery' && $request['callback_query_id'] === 'home-callback');

        $join = $this->joinRequest(555001, 2);
        $this->webhook($join)->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'approveChatJoinRequest' && $request['user_id'] === 555001 && $request['chat_id'] === -100123456);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'revokeChatInviteLink' && $request['invite_link'] === 'https://t.me/+test-invite');
        $this->assertNotNull($application->refresh()->joined_telegram_group_at);
        $afterJoin = Http::recorded()->count();
        $this->webhook($join)->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSentCount($afterJoin);

        $this->webhook($this->message('/start '.$token['plain_token'], 3))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'sendMessage' && str_contains($request['text'], 'استُخدم رمز الربط من قبل'));
        $this->assertDatabaseCount('bootcamp_enrollments', 1);
    }

    public static function unusableTokens(): array
    {
        return [['expired', 'انتهت صلاحية'], ['revoked', 'أُلغي'], ['used', 'استُخدم'], ['invalid', 'غير صالح']];
    }

    #[DataProvider('unusableTokens')]
    public function test_invalid_expired_revoked_or_used_token_does_not_link(string $state, string $expected): void
    {
        [$student, , $token] = $this->fixture();
        if ($state === 'expired') {
            $token['model']->update(['expires_at' => now()->subMinute()]);
        } elseif ($state === 'revoked') {
            $token['model']->update(['revoked_at' => now()]);
        } elseif ($state === 'used') {
            $token['model']->update(['uses_count' => 1]);
        } else {
            $token['plain_token'] = 'invalid-token';
        }
        $this->fakeTelegram();
        $this->webhook($this->message('/start '.$token['plain_token']))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();

        $this->assertNull($student->fresh()->telegram_chat_id);
        $this->assertDatabaseCount('bootcamp_enrollments', 0);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'sendMessage' && str_contains($request['text'], $expected));
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::API.'createChatInviteLink');
    }

    public static function ineligibleStudents(): array
    {
        return [['rejected'], ['interview_unconfirmed'], ['cancelled'], ['blocked'], ['eliminated']];
    }

    #[DataProvider('ineligibleStudents')]
    public function test_ineligible_student_cannot_consume_token_or_receive_invite(string $condition): void
    {
        [$student, $application, $token] = $this->fixture();
        match ($condition) {
            'rejected' => $application->update(['status' => 'rejected']),
            'interview_unconfirmed' => $application->update(['interview_confirmed' => false]),
            'cancelled' => $application->programRun->update(['status' => 'cancelled']),
            'blocked' => $student->update(['is_bot_blocked' => true]),
            'eliminated' => BootcampEnrollment::create(['program_run_id' => $application->program_run_id, 'application_id' => $application->id, 'current_stage_id' => BootcampStage::sole()->id, 'academic_status' => 'eliminated']),
        };
        $this->fakeTelegram();
        $this->webhook($this->message('/start '.$token['plain_token']))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();

        $this->assertNull($student->fresh()->telegram_chat_id);
        $this->assertSame(0, $token['model']->fresh()->uses_count);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'sendMessage' && str_contains($request['text'], 'لا يمكن إتمام الربط'));
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::API.'createChatInviteLink');
    }

    public function test_onboarding_cannot_replace_existing_identity_or_take_another_student_chat(): void
    {
        [$student, , $token] = $this->fixture();
        $student->update(['telegram_chat_id' => 777001]);
        $this->fakeTelegram();
        $this->webhook($this->message('/start '.$token['plain_token']))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $this->assertSame(777001, $student->fresh()->telegram_chat_id);
        $this->assertSame(0, $token['model']->fresh()->uses_count);
        $student->update(['telegram_chat_id' => null]);
        Student::create(['full_name' => 'Other', 'email' => 'other@example.test', 'email_verified_at' => now(), 'telegram_chat_id' => 555001]);
        $this->webhook($this->message('/start '.$token['plain_token'], 2))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $this->assertNull($student->fresh()->telegram_chat_id);
        $this->assertSame(0, $token['model']->fresh()->uses_count);
        Http::assertSentCount(2);
    }

    public function test_forwarded_invite_cannot_admit_an_unlinked_user(): void
    {
        [, , $token] = $this->fixture();
        $this->fakeTelegram();
        $this->webhook($this->message('/start '.$token['plain_token']))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $this->webhook($this->joinRequest(999001, 2))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();

        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'declineChatJoinRequest' && $request['user_id'] === 999001);
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::API.'approveChatJoinRequest');
        $this->assertNull(Application::sole()->joined_telegram_group_at);
    }

    public function test_linked_student_can_request_another_invite_and_expired_link_is_rejected(): void
    {
        [, , $token] = $this->fixture();
        $this->fakeTelegram();
        $this->webhook($this->message('/start '.$token['plain_token']))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $this->webhook($this->message('/invite', 2))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $this->assertCount(2, Http::recorded(fn (Request $request): bool => $request->url() === self::API.'createChatInviteLink'));
        $this->assertDatabaseCount('bootcamp_enrollments', 1);
        $this->travel(25)->hours();
        $this->webhook($this->joinRequest(555001, 3))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'declineChatJoinRequest');
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::API.'approveChatJoinRequest');
        $this->assertNull(Application::sole()->joined_telegram_group_at);
    }

    public function test_revoked_admission_cannot_receive_queued_invite(): void
    {
        [, $application, $token] = $this->fixture();
        $this->fakeTelegram();
        $this->webhook($this->message('/start '.$token['plain_token']))->assertOk();
        app(TelegramOutboxConsumer::class)->consume(1);
        $application->update(['status' => 'withdrawn']);
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::API.'createChatInviteLink');
    }

    public function test_join_requests_using_other_administrators_links_are_left_for_them(): void
    {
        $this->fixture();
        $update = $this->joinRequest(555001, 1);
        $update['chat_join_request']['invite_link'] = ['invite_link' => 'https://t.me/+staff-link', 'name' => 'staff-invite'];
        $this->webhook($update)->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertNothingSent();
        $this->assertSame('completed', AutomationOutbox::sole()->status);
    }

    public function test_callback_menu_is_allowlisted_and_acknowledged(): void
    {
        $this->fakeTelegram();
        $this->webhook(['update_id' => 1, 'callback_query' => [
            'id' => 'callback-1', 'from' => ['id' => 555001, 'is_bot' => false],
            'message' => ['chat' => ['id' => 555001, 'type' => 'private']], 'data' => 'delete_student:1',
        ]])->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'answerCallbackQuery' && $request['callback_query_id'] === 'callback-1');
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'sendMessage' && str_contains($request['text'], 'لم أتعرف'));
        Http::assertSentCount(2);
    }

    public function test_webhook_requires_correct_secret_and_enabled_configuration(): void
    {
        $this->postJson(route('telegram.saddad.webhook'), $this->message('/start'))->assertForbidden();
        $this->postJson(route('telegram.saddad.webhook'), $this->message('/start'), ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertForbidden();
        config(['services.telegram.enabled' => false]);
        $this->webhook($this->message('/start'))->assertStatus(503);
        $this->assertDatabaseCount('automation_outbox', 0);
        Http::assertNothingSent();
    }

    public static function invalidIdentities(): array
    {
        return [
            'group chat' => ['chat', ['id' => -1001, 'type' => 'group']],
            'another private chat' => ['chat', ['id' => 888001, 'type' => 'private']],
            'bot sender' => ['from', ['id' => 555001, 'is_bot' => true]],
            'string identity' => ['from', ['id' => '555001', 'is_bot' => false]],
        ];
    }

    #[DataProvider('invalidIdentities')]
    public function test_non_private_or_mismatched_identity_is_ignored_without_actions(string $field, array $value): void
    {
        $update = $this->message('/start '.str_repeat('a', 64));
        $update['message'][$field] = $value;
        $this->webhook($update)->assertOk();
        $this->assertDatabaseCount('automation_outbox', 0);
        Http::assertNothingSent();
    }

    public function test_rate_limit_and_duplicate_checks_do_not_enqueue_unbounded_work(): void
    {
        for ($id = 1; $id <= 31; $id++) {
            $this->webhook($this->message('/start', $id))->assertOk();
        }
        $this->assertDatabaseCount('automation_outbox', 30);
        $this->webhook($this->message('/start', 1))->assertOk();
        $this->assertDatabaseCount('automation_outbox', 30);
        Http::assertNothingSent();
    }

    public function test_mismatched_callback_and_unsupported_payload_are_ignored(): void
    {
        $this->webhook(['update_id' => 1, 'callback_query' => [
            'id' => 'bad-callback', 'from' => ['id' => 555001, 'is_bot' => false],
            'message' => ['chat' => ['id' => 888001, 'type' => 'private']], 'data' => 'saddad:home',
        ]])->assertOk();
        $this->webhook(['update_id' => 2, 'action' => 'link_onboarding', 'plain_token' => str_repeat('a', 64)])->assertOk();
        $this->assertDatabaseCount('automation_outbox', 0);
        Http::assertNothingSent();
    }

    public function test_internal_automation_cannot_claim_telegram_updates_or_outgoing_calls(): void
    {
        $this->webhook($this->message('/start'))->assertOk();
        $consumer = app(TelegramOutboxConsumer::class);
        $consumer->consume(1);
        $other = app(TransactionalOutboxService::class)->enqueueEvent('provision_drive_folders', 'test', 1, []);
        config(['services.automation.token' => 'test-token', 'services.automation.hmac_secret' => 'test-secret']);
        $path = 'api/internal/automation/outbox/claim';
        $body = json_encode(['worker_id' => 'external-worker']);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', "v2.test.{$timestamp}.telegram-test-nonce.telegram-test-key.POST.{$path}.{$body}", 'test-secret');
        $this->call('POST', '/'.$path, [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer test-token', 'HTTP_X_CLIENT_ID' => 'test', 'HTTP_X_SIGNATURE_VERSION' => 'v2',
            'HTTP_X_REQUEST_TIMESTAMP' => $timestamp, 'HTTP_X_REQUEST_NONCE' => 'telegram-test-nonce',
            'HTTP_X_SIGNATURE' => $signature, 'HTTP_IDEMPOTENCY_KEY' => 'telegram-test-key', 'CONTENT_TYPE' => 'application/json',
        ], $body)->assertOk()->assertJsonPath('claimed_count', 1)->assertJsonPath('events.0.id', $other->id);
        $this->assertSame('pending', AutomationOutbox::where('event_type', SaddadTelegramIntegration::CALL)->sole()->status);
        Http::assertNothingSent();
    }

    public function test_confirmed_api_rate_limit_retries_after_provider_delay(): void
    {
        Http::fake([self::API.'sendMessage' => Http::sequence()
            ->push(['ok' => false, 'error_code' => 429, 'parameters' => ['retry_after' => 120]], 429)
            ->push(['ok' => true, 'result' => ['message_id' => 5]])]);
        $this->webhook($this->message('/start'))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $call = AutomationOutbox::where('event_type', SaddadTelegramIntegration::CALL)->sole();
        $this->assertSame('pending', $call->status);
        $this->assertSame('telegram_transient_failure', $call->last_error);
        $this->travel(61)->seconds();
        app(TelegramOutboxConsumer::class)->consume();
        Http::assertSentCount(1);
        $this->travel(60)->seconds();
        app(TelegramOutboxConsumer::class)->consume();
        $this->assertSame('completed', $call->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_timeout_is_recorded_without_unsafe_resend_or_secret_logs(): void
    {
        Log::spy();
        $attempts = 0;
        Http::fake([self::API.'sendMessage' => function () use (&$attempts): never {
            $attempts++;
            throw new ConnectionException('private provider body '.self::TOKEN);
        }]);
        $this->webhook($this->message('/start'))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $call = AutomationOutbox::where('event_type', SaddadTelegramIntegration::CALL)->sole();
        $this->assertSame('failed_permanent', $call->status);
        $this->assertSame('telegram_outcome_unknown', $call->last_error);
        app(TransactionalOutboxService::class)->retryEvent($call->id);
        app(TelegramOutboxConsumer::class)->consume();
        Log::shouldHaveReceived('error')->with('Saddad Telegram operation requires attention.', \Mockery::on(fn (array $context): bool => $context['outbox_id'] === $call->id && ! str_contains(json_encode($context), self::TOKEN)))->atLeast()->once();
        $this->assertSame('failed_permanent', $call->fresh()->status);
        $this->assertSame(1, $attempts);
    }

    public function test_group_api_failure_keeps_linked_account_and_reports_invite_problem(): void
    {
        [$student, , $token] = $this->fixture();
        Http::fake([
            self::API.'sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
            self::API.'createChatInviteLink' => Http::response(['ok' => false, 'error_code' => 403], 403),
        ]);
        $this->webhook($this->message('/start '.$token['plain_token']))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();

        $this->assertSame(555001, $student->fresh()->telegram_chat_id);
        $this->assertSame(1, $token['model']->fresh()->uses_count);
        $this->assertDatabaseCount('bootcamp_enrollments', 1);
        $this->assertSame(1, AutomationOutbox::where('status', 'failed_permanent')->count());
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'sendMessage' && str_contains($request['text'], 'تعذر تأكيد تجهيز دعوة'));
        Http::assertSentCount(3);
    }

    public function test_admission_email_deep_link_uses_the_existing_secure_onboarding_token(): void
    {
        [, $application] = $this->fixture();
        config(['services.resend.verification_consumer_enabled' => true, 'services.resend.key' => 'test-key']);
        app(ApplicationScreeningService::class)->dispatchPendingDecisionNotifications($application->program_run_id, User::sole()->id);
        $this->mock(ResendEmailProvider::class)->shouldReceive('send')->once()->with(\Mockery::on(function (array $request): bool {
            $this->assertStringContainsString('https://t.me/SaddadTestBot?start=', $request['text']);
            preg_match('/https:\/\/t.me\/SaddadTestBot\?start=([a-f0-9]{64})/', $request['text'], $matches);
            $token = AccessToken::where('token_hash', hash('sha256', $matches[1]))->sole();
            $this->assertSame('telegram_link_onboarding', $token->purpose);
            $this->assertSame(1, $token->max_uses);

            return true;
        }), \Mockery::type('string'))->andReturn('acceptance-id');

        app(DecisionEmailConsumer::class)->consume();

        $this->assertSame('accepted_by_provider', NotificationDelivery::sole()->status);
        Http::assertNothingSent();
    }

    public function test_permanent_api_failure_does_not_retry(): void
    {
        Http::fake([self::API.'sendMessage' => Http::response(['ok' => false, 'error_code' => 403, 'description' => 'private provider description'], 403)]);
        $this->webhook($this->message('/start'))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $this->travel(1)->hours();
        app(TelegramOutboxConsumer::class)->consume();
        $this->assertSame('failed_permanent', AutomationOutbox::where('event_type', SaddadTelegramIntegration::CALL)->sole()->status);
        Http::assertSentCount(1);
    }

    public function test_expired_lease_after_api_call_does_not_repeat_message(): void
    {
        Http::fake([self::API.'sendMessage' => function (): PromiseInterface {
            $this->travel(121)->seconds();

            return Http::response(['ok' => true, 'result' => ['message_id' => 5]]);
        }]);
        $this->webhook($this->message('/start'))->assertOk();
        app(TelegramOutboxConsumer::class)->consume();
        $call = AutomationOutbox::where('event_type', SaddadTelegramIntegration::CALL)->sole();
        $this->assertSame('telegram_outcome_unknown', $call->last_error);
        app(TelegramOutboxConsumer::class)->consume();
        $this->assertSame('telegram_outcome_unknown', $call->fresh()->last_error);
        Http::assertSentCount(1);
    }

    public function test_webhook_queues_worker_job_and_scheduler_provides_recovery(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake([ConsumeTelegramOutbox::class]);
        $this->webhook($this->message('/start'))->assertOk();
        $this->webhook($this->message('/start'))->assertOk();
        Queue::assertPushed(ConsumeTelegramOutbox::class, 1);
        $scheduled = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains($event->command ?? '', 'bunyan:consume-telegram'));
        $this->assertNotNull($scheduled);
        $this->assertTrue($scheduled->filtersPass($this->app));
        $this->fakeTelegram();
        $this->artisan('bunyan:consume-telegram')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_registration_command_uses_https_secret_and_preserves_pending_updates(): void
    {
        Http::fake([
            self::API.'getMe' => Http::response(['ok' => true, 'result' => ['id' => 123456, 'is_bot' => true, 'username' => 'SaddadTestBot']]),
            self::API.'setWebhook' => Http::response(['ok' => true, 'result' => true]),
            self::API.'getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => 'https://bunyanteam.tech/api/telegram/saddad/webhook', 'pending_update_count' => 2, 'last_error_date' => 1, 'last_error_message' => self::TOKEN]]),
        ]);
        $this->artisan('bunyan:telegram-webhook register')->expectsOutputToContain('pending updates were preserved')->assertSuccessful();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'setWebhook'
            && $request['url'] === 'https://bunyanteam.tech/api/telegram/saddad/webhook' && $request['secret_token'] === self::SECRET
            && $request['drop_pending_updates'] === false && $request['allowed_updates'] === ['message', 'callback_query', 'chat_join_request']);
        $this->artisan('bunyan:telegram-webhook status')->expectsOutputToContain('Pending updates: 2')
            ->doesntExpectOutputToContain(self::TOKEN)->doesntExpectOutputToContain(self::SECRET)->assertSuccessful();
    }

    public function test_registration_command_refuses_wrong_origin_or_weak_secret_before_api_call(): void
    {
        config(['app.url' => 'http://localhost']);
        $this->artisan('bunyan:telegram-webhook register')->assertExitCode(2);
        config(['app.url' => 'https://bunyanteam.tech', 'services.telegram.webhook_secret' => 'weak']);
        $this->artisan('bunyan:telegram-webhook register')->assertExitCode(2);
        Http::assertNothingSent();
    }

    private function fakeTelegram(): void
    {
        Http::fake([
            self::API.'sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 10]]),
            self::API.'answerCallbackQuery' => Http::response(['ok' => true, 'result' => true]),
            self::API.'createChatInviteLink' => Http::response(['ok' => true, 'result' => ['invite_link' => 'https://t.me/+test-invite']]),
            self::API.'approveChatJoinRequest' => Http::response(['ok' => true, 'result' => true]),
            self::API.'declineChatJoinRequest' => Http::response(['ok' => true, 'result' => true]),
            self::API.'revokeChatInviteLink' => Http::response(['ok' => true, 'result' => ['invite_link' => 'https://t.me/+test-invite', 'is_revoked' => true]]),
        ]);
    }

    private function webhook(array $update): TestResponse
    {
        return $this->postJson(route('telegram.saddad.webhook'), $update, ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET]);
    }

    private function message(string $text, int $updateId = 1): array
    {
        return ['update_id' => $updateId, 'message' => [
            'message_id' => $updateId, 'from' => ['id' => 555001, 'is_bot' => false, 'username' => 'learner_test'],
            'chat' => ['id' => 555001, 'type' => 'private'], 'text' => $text,
        ]];
    }

    private function joinRequest(int $userId, int $updateId): array
    {
        return ['update_id' => $updateId, 'chat_join_request' => [
            'chat' => ['id' => -100123456, 'type' => 'supergroup'], 'from' => ['id' => $userId, 'is_bot' => false],
            'invite_link' => ['invite_link' => 'https://t.me/+test-invite', 'name' => 'bunyan-'.AutomationOutbox::where('event_type', SaddadTelegramIntegration::INVITE)->oldest('id')->value('id')],
        ]];
    }

    /** @return array{Student, Application, array{plain_token: string, model: AccessToken}} */
    private function fixture(): array
    {
        $admin = User::create(['name' => 'Test Admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'super_admin', 'is_active' => true]);
        $program = Program::create(['type' => 'bootcamp', 'slug' => 'saddad-test', 'title' => 'معسكر بُنيان', 'short_description' => 'Test', 'full_content' => 'Test', 'is_published_on_catalog' => true, 'created_by' => $admin->id]);
        $run = ProgramRun::create(['program_id' => $program->id, 'program_type' => 'bootcamp', 'run_code' => 'SADDAD-TEST', 'cohort_title' => 'دفعة سداد', 'status' => 'ongoing', 'telegram_group_id' => -100123456]);
        $form = ProgramFormVersion::create(['program_run_id' => $run->id, 'version_number' => 1, 'schema_snapshot_json' => ['questions' => []], 'created_by' => $admin->id]);
        $run->update(['active_form_version_id' => $form->id]);
        BootcampStage::create(['program_run_id' => $run->id, 'stage_number' => 1, 'title' => 'المرحلة الأولى', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(30), 'shield_refill_quota' => 2, 'is_published' => true]);
        $student = Student::create(['full_name' => 'طالب سداد', 'email' => 'learner@example.test', 'email_verified_at' => now()]);
        $application = Application::create(['program_run_id' => $run->id, 'student_id' => $student->id, 'form_version_id' => $form->id, 'status' => 'accepted', 'interview_confirmed' => true, 'email_verified_at' => now(), 'applicant_snapshot_json' => ['full_name' => $student->full_name, 'email' => $student->email], 'answers_json' => []]);
        $token = app(AccessTokenService::class)->issueToken('telegram_link_onboarding', now()->addHours(48), studentId: $student->id, applicationId: $application->id);

        return [$student, $application, $token];
    }
}
