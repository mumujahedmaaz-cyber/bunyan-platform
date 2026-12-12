<?php

namespace Tests\Feature;

use App\Services\Telegram\SaddadAiRouter;
use App\Services\Telegram\SaddadProviderCapacity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SaddadAiRouterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        config(['saddad.ai_enabled' => true, 'saddad.providers.ollama.enabled' => true]);
        Http::preventStrayRequests();
    }

    public function test_default_disabled_ai_and_unconfirmed_cloud_credentials_make_no_calls(): void
    {
        $this->enable('gemini');
        config(['saddad.providers.gemini.nonbillable_confirmed' => false, 'saddad.providers.ollama.enabled' => false]);
        $this->assertSame('busy', $this->ask()['status']);
        config(['saddad.ai_enabled' => false, 'saddad.providers.gemini.nonbillable_confirmed' => true]);
        $this->assertSame('failed', $this->ask()['status']);
        Http::assertNothingSent();
    }

    public function test_highest_priority_provider_handles_every_request_while_it_has_capacity(): void
    {
        $this->enable('gemini', 'groq', 'openrouter');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->gemini())]);
        $this->assertSame('gemini', $this->ask()['provider']);
        $this->assertSame('gemini', $this->ask()['provider']);
        Http::assertSentCount(2);
        $this->assertSame(2, $this->state('gemini')['minute_requests']);
        $this->assertSame([], $this->state('gemini')['leases']);
        $this->assertSame([], $this->state('groq'));
    }

    public function test_overlapping_requests_fill_gemini_capacity_then_use_groq_without_round_robin(): void
    {
        $this->enable('gemini', 'groq');
        $depth = 0;
        $nested = [];
        Http::fake([
            'generativelanguage.googleapis.com/*' => function () use (&$depth, &$nested) {
                $depth++;
                if ($depth <= 2) {
                    $nested[] = $this->ask()['provider'];
                }
                $depth--;

                return Http::response($this->gemini());
            },
            'api.groq.com/*' => function () {
                $this->assertCount(2, $this->state('gemini')['leases']);
                $this->assertCount(1, $this->state('groq')['leases']);
                $this->assertSame('busy', $this->ask()['status']);

                return Http::response($this->chat());
            },
        ]);
        $this->assertSame('gemini', $this->ask()['provider']);
        $this->assertSame(['groq', 'gemini'], $nested);
        Http::assertSentCount(3);
    }

    public function test_priority_configuration_changes_cloud_order_but_ollama_is_always_last(): void
    {
        $this->enable('gemini', 'groq');
        config(['saddad.providers.groq.priority' => 1, 'saddad.providers.ollama.priority' => -1]);
        Http::fake(['api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        Http::assertSentCount(1);
    }

    public function test_429_falls_back_and_priority_recovers_after_retry_after_without_probes(): void
    {
        $this->enable('gemini', 'groq');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()->push([], 429, ['Retry-After' => '2'])->push($this->gemini()),
            'api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame('groq', $this->ask()['provider']);
        Http::assertSentCount(3);
        $this->travel(3)->seconds();
        $this->assertSame('gemini', $this->ask()['provider']);
        Http::assertSentCount(4);
        Http::assertNotSent(fn (Request $r): bool => $r->method() === 'GET');
    }

    public function test_expired_higher_priority_is_reconsidered_after_lower_priority_failure_in_same_route(): void
    {
        $this->enable('gemini', 'groq', 'openrouter');
        DB::table('saddad_ai_providers')->where('name', 'gemini')->update(['state' => json_encode(['cooldown_until' => now()->timestamp + 2])]);
        Http::fake(['api.groq.com/*' => function () {
            $this->travel(3)->seconds();

            return Http::response([], 429);
        }, 'generativelanguage.googleapis.com/*' => Http::response($this->gemini())]);
        $this->assertSame('gemini', $this->ask()['provider']);
        Http::assertSentCount(2);
    }

    public function test_429_chain_reaches_local_final_fallback_with_identical_public_context(): void
    {
        $this->enable('gemini', 'groq', 'openrouter');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 429),
            'api.groq.com/*' => Http::response([], 429), 'openrouter.ai/*' => Http::response([], 429),
            'saddad-ai:11434/*' => Http::response(['done' => true, 'message' => ['content' => '{"source_ids":[1]}']])]);
        $this->assertSame('ollama', $this->ask()['provider']);
        $contexts = [];
        foreach (Http::recorded() as [$request]) {
            $contexts[] = str_contains($request->url(), 'googleapis') ? $request['contents'][0]['parts'][0]['text'] : $request['messages'][1]['content'];
        }
        $this->assertCount(4, $contexts);
        $this->assertCount(1, array_unique($contexts));
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'saddad-ai') && $r['think'] === false);
    }

    public function test_cloud_prompt_projection_never_sends_private_student_fields_or_api_keys(): void
    {
        $this->enable('gemini');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->gemini())]);
        $sources = $this->sources();
        $sources[0]['student'] = ['name' => 'PRIVATE STUDENT', 'email' => 'private@example.test', 'stage' => 3];
        $this->assertSame('ok', app(SaddadAiRouter::class)->select('ما التعلّم بالمشاريع؟', $sources)['status']);
        Http::assertSent(fn (Request $r): bool => ! str_contains($r->body(), 'PRIVATE STUDENT') && ! str_contains($r->body(), 'private@example.test')
            && ! str_contains($r->body(), 'test-gemini-key') && ! isset($r['tools']) && $r->hasHeader('x-goog-api-key', 'test-gemini-key')
            && ! str_contains($r->url(), 'key='));
    }

    public function test_paid_or_automatic_model_choices_are_rejected_before_any_cloud_call(): void
    {
        $this->enable('gemini', 'groq', 'openrouter');
        config(['saddad.providers.gemini.model' => 'gemini-2.5-pro', 'saddad.providers.groq.model' => 'paid-model',
            'saddad.providers.openrouter.model' => 'openrouter/auto', 'saddad.providers.ollama.enabled' => false]);
        $this->assertSame('busy', $this->ask()['status']);
        config(['saddad.providers.openrouter.model' => 'vendor/model']);
        $this->assertSame('busy', $this->ask()['status']);
        Http::assertNothingSent();
    }

    public function test_openrouter_request_is_free_only_and_forbids_provider_paid_fallbacks(): void
    {
        $this->enable('openrouter');
        Http::fake(['openrouter.ai/*' => Http::response($this->chat())]);
        $this->assertSame('openrouter', $this->ask()['provider']);
        Http::assertSent(fn (Request $r): bool => $r['model'] === 'verified/model:free' && $r['provider']['allow_fallbacks'] === false
            && $r['provider']['max_price'] === ['prompt' => 0, 'completion' => 0, 'request' => 0, 'image' => 0] && ! isset($r['models']));
    }

    public function test_local_mutex_and_local_cooldown_never_block_eligible_cloud_requests(): void
    {
        $this->enable('gemini');
        $lock = Cache::store('database')->lock('saddad:inference', 180);
        $this->assertTrue($lock->get());
        Cache::store('database')->put('saddad:cooldown', true, 180);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->gemini())]);
        $this->assertSame('gemini', $this->ask()['provider']);
        $lock->release();
        Http::assertSentCount(1);
    }

    public function test_rpm_rpd_and_token_reservations_reject_before_network_and_reset_conservatively(): void
    {
        $this->enable('gemini', 'groq');
        config(['saddad.providers.gemini.rpm' => 1]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->gemini()), 'api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('gemini', $this->ask()['provider']);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->travel(61)->seconds();
        $this->assertSame('gemini', $this->ask()['provider']);
        config(['saddad.providers.gemini.rpd' => 2]);
        $this->travel(61)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
        config(['saddad.providers.gemini.rpd' => 10, 'saddad.providers.gemini.tpm' => 1]);
        $this->assertSame('groq', $this->ask()['provider']);
        config(['saddad.providers.gemini.tpm' => 60000, 'saddad.providers.gemini.tpd' => 1]);
        $this->assertSame('groq', $this->ask()['provider']);
        Http::assertSentCount(6);
    }

    public function test_gemini_daily_quota_resets_at_pacific_midnight_across_dst_change(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01T06:59:58Z'));
        $this->enable('gemini', 'groq');
        config(['saddad.providers.gemini.rpd' => 1]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->gemini()), 'api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('gemini', $this->ask()['provider']);
        $this->assertSame(Carbon::parse('2026-11-01T07:00:00Z')->timestamp, $this->state('gemini')['day_until']);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->travel(3)->seconds();
        $this->assertSame('gemini', $this->ask()['provider']);
        $this->assertSame(Carbon::parse('2026-11-02T08:00:00Z')->timestamp, $this->state('gemini')['day_until']);
    }

    public function test_groq_daily_header_is_not_mistaken_for_minute_limit_and_duration_is_honored(): void
    {
        $this->enable('groq');
        config(['saddad.providers.ollama.enabled' => false]);
        Http::fake(['api.groq.com/*' => Http::sequence()->push($this->chat(), 200, [
            'x-ratelimit-remaining-requests' => '0', 'x-ratelimit-reset-requests' => '2m59.56s',
            'x-ratelimit-remaining-tokens' => '5000', 'x-ratelimit-reset-tokens' => '7.66s',
        ])->push($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame(now()->timestamp + 180, $this->state('groq')['hints']['requests']['until']);
        $this->travel(61)->seconds();
        $this->assertSame('busy', $this->ask()['status']);
        $this->travel(120)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
        Http::assertSentCount(2);
    }

    public function test_missing_headers_use_local_budgets_and_missing_429_reset_uses_bounded_cooldown(): void
    {
        $this->enable('groq');
        config(['saddad.providers.ollama.enabled' => false]);
        Http::fake(['api.groq.com/*' => Http::sequence()->push([], 429)->push($this->chat())]);
        $this->assertSame('failed', $this->ask()['status']);
        $this->assertSame('busy', $this->ask()['status']);
        $this->travel(61)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame(2, $this->state('groq')['day_requests']);
        Http::assertSentCount(2);
    }

    public function test_gemini_daily_exhaustion_uses_quota_violation_and_not_short_retry_hint(): void
    {
        $this->enable('gemini', 'groq');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['details' => [
            ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '3s'],
            ['@type' => 'type.googleapis.com/google.rpc.QuotaFailure', 'violations' => [['quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier']]],
        ]]], 429), 'api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $state = $this->state('gemini');
        $this->assertSame($state['day_until'], $state['cooldown_until']);
        $this->travel(61)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
        Http::assertSentCount(3);
    }

    public function test_openrouter_epoch_reset_without_retry_after_is_honored(): void
    {
        $this->enable('openrouter');
        config(['saddad.providers.ollama.enabled' => false]);
        $until = now()->timestamp + 120;
        Http::fake(['openrouter.ai/*' => Http::sequence()->push([], 429, ['x-ratelimit-remaining' => '0', 'x-ratelimit-reset' => (string) ($until * 1000)])->push($this->chat())]);
        $this->assertSame('failed', $this->ask()['status']);
        $this->assertSame($until, $this->state('openrouter')['cooldown_until']);
        $this->travel(121)->seconds();
        $this->assertSame('openrouter', $this->ask()['provider']);
    }

    public function test_gemini_retry_info_recovers_without_waiting_for_the_default_cooldown(): void
    {
        $this->enable('gemini', 'groq');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()->push(['error' => ['details' => [
            ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '3.5s'],
        ]]], 429)->push($this->gemini()), 'api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame(now()->timestamp + 4, $this->state('gemini')['cooldown_until']);
        $this->travel(5)->seconds();
        $this->assertSame('gemini', $this->ask()['provider']);
    }

    public function test_daily_exhaustion_just_before_pacific_midnight_recovers_at_the_actual_reset(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01T06:59:58Z'));
        $this->enable('gemini', 'groq');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()->push(['error' => ['details' => [
            ['violations' => [['quotaId' => 'RequestsPerDay']]],
        ]]], 429)->push($this->gemini()), 'api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame(now()->timestamp + 2, $this->state('gemini')['cooldown_until']);
        $this->travel(3)->seconds();
        $this->assertSame('gemini', $this->ask()['provider']);
    }

    public function test_daily_budget_for_unknown_provider_day_boundary_uses_a_full_rolling_day(): void
    {
        $this->enable('groq');
        config(['saddad.providers.groq.rpd' => 1, 'saddad.providers.ollama.enabled' => false]);
        Http::fake(['api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame(now()->timestamp + 86400, $this->state('groq')['day_until']);
        $this->travel(86399)->seconds();
        $this->assertSame('busy', $this->ask()['status']);
        $this->travel(2)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
    }

    public function test_sliding_minute_budget_does_not_allow_a_burst_across_the_first_reservation_boundary(): void
    {
        $this->enable('groq');
        config(['saddad.providers.groq.rpm' => 2, 'saddad.providers.ollama.enabled' => false]);
        Http::fake(['api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->travel(59)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
        $this->travel(2)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame('busy', $this->ask()['status']);
        Http::assertSentCount(3);
    }

    public function test_sliding_daily_budget_preserves_late_day_reservations_after_the_first_expires(): void
    {
        $this->enable('groq');
        config(['saddad.providers.groq.rpd' => 2, 'saddad.providers.ollama.enabled' => false]);
        Http::fake(['api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->travel(86399)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
        $this->travel(2)->seconds();
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame('busy', $this->ask()['status']);
        $this->assertSame(2, $this->state('groq')['day_requests']);
        Http::assertSentCount(3);
    }

    public function test_ambiguous_timeout_reserves_capacity_until_lease_expiry_and_falls_back_without_retry(): void
    {
        $this->enable('gemini', 'groq');
        Log::spy();
        Http::fake(['generativelanguage.googleapis.com/*' => fn () => throw new ConnectionException('test-gemini-key private provider body'),
            'api.groq.com/*' => Http::response($this->chat())]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertCount(1, $this->state('gemini')['leases']);
        $this->assertSame(now()->timestamp + 180, $this->state('gemini')['cooldown_until']);
        $this->assertSame('groq', $this->ask()['provider']);
        Log::shouldHaveReceived('warning')->once()->with('Saddad provider unavailable.', ['provider' => 'gemini']);
        $this->assertSame(1, $this->state('gemini')['day_requests']);
    }

    public function test_malformed_response_unknown_sources_and_unauthorized_provider_fall_back_without_leaking_text(): void
    {
        $this->enable('gemini', 'groq', 'openrouter');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->gemini('{"source_ids":[999]}')),
            'api.groq.com/*' => Http::response([], 401), 'openrouter.ai/*' => Http::response($this->chat('invented prose')),
            'saddad-ai:11434/*' => Http::response(['done' => true, 'message' => ['content' => '{"source_ids":[]}']])]);
        $result = $this->ask();
        $this->assertSame('ollama', $result['provider']);
        $this->assertSame([], $result['ids']);
        $this->assertSame(now()->timestamp + 86400, $this->state('groq')['cooldown_until']);
        Http::assertSentCount(4);
    }

    public function test_concurrent_header_responses_cannot_replenish_known_remaining_quota(): void
    {
        $this->enable('groq');
        $capacity = app(SaddadProviderCapacity::class);
        $providers = array_intersect_key(app(SaddadAiRouter::class)->eligibleConfiguration(), ['groq' => true]);
        $a = $capacity->reserve($providers, [], 100);
        $b = $capacity->reserve($providers, [], 100);
        $capacity->finish('groq', $b['lease'], hints: [['dimension' => 'requests', 'remaining' => 0, 'until' => now()->timestamp + 120]]);
        $capacity->finish('groq', $a['lease'], hints: [['dimension' => 'requests', 'remaining' => 50, 'until' => now()->timestamp + 120]]);
        $this->assertNull($capacity->reserve($providers, [], 100));
        $this->assertSame(0, $this->state('groq')['hints']['requests']['remaining']);
        Http::assertNothingSent();
    }

    public function test_dead_worker_leases_expire_without_resetting_reserved_daily_quota(): void
    {
        $this->enable('gemini');
        $capacity = app(SaddadProviderCapacity::class);
        $providers = array_intersect_key(app(SaddadAiRouter::class)->eligibleConfiguration(), ['gemini' => true]);
        $a = $capacity->reserve($providers, [], 100);
        $capacity->reserve($providers, [], 100);
        $this->assertNull($capacity->reserve($providers, [], 100));
        $this->travel(181)->seconds();
        $c = $capacity->reserve($providers, [], 100);
        $this->assertNotNull($c);
        $capacity->finish('gemini', $a['lease']);
        $this->assertCount(1, $this->state('gemini')['leases']);
        $this->assertSame(3, $this->state('gemini')['day_requests']);
    }

    public function test_total_deadline_prevents_a_new_fallback_after_budget_is_consumed(): void
    {
        $this->enable('gemini', 'groq');
        config(['saddad.route_budget_seconds' => 1]);
        Http::fake(['generativelanguage.googleapis.com/*' => function () {
            usleep(1050000);

            return Http::response([], 503);
        }]);
        $this->assertSame('failed', $this->ask()['status']);
        Http::assertSentCount(1);
    }

    public static function resets(): array
    {
        return [['2m59.56s', 'duration', 180], ['7.66s', 'duration', 8], ['2', 'retry', 2], ['bad', 'retry', null], ['', 'duration', null], ['999999999s', 'duration', 604800]];
    }

    #[DataProvider('resets')]
    public function test_reset_parser_is_explicit_and_bounded(string $header, string $semantics, ?int $delta): void
    {
        $this->assertSame($delta === null ? null : now()->timestamp + $delta, app(SaddadAiRouter::class)->resetAt($header, $semantics));
    }

    public function test_http_date_retry_after_and_remaining_without_reset_fail_conservatively(): void
    {
        $this->assertSame(now()->timestamp + 20, app(SaddadAiRouter::class)->resetAt(gmdate('D, d M Y H:i:s \G\M\T', now()->timestamp + 20), 'retry'));
        $this->assertSame(now()->timestamp + 20, app(SaddadAiRouter::class)->resetAt(gmdate('Y-m-d\TH:i:s\Z', now()->timestamp + 20), 'epoch'));
        $this->enable('groq');
        config(['saddad.providers.ollama.enabled' => false]);
        Http::fake(['api.groq.com/*' => Http::response($this->chat(), 200, ['x-ratelimit-remaining-requests' => '0'])]);
        $this->assertSame('groq', $this->ask()['provider']);
        $this->assertSame('busy', $this->ask()['status']);
        $this->assertSame($this->state('groq')['day_until'], $this->state('groq')['hints']['requests']['until']);
    }

    public function test_router_check_is_offline_and_explicit_provider_probe_is_scoped_and_quota_tracked(): void
    {
        $this->enable('gemini', 'groq');
        config(['saddad.ai_enabled' => false]);
        $this->artisan('bunyan:saddad-check', ['--router' => true])->expectsOutputToContain('gemini, groq, ollama')->assertSuccessful();
        Http::assertNothingSent();
        $this->artisan('bunyan:saddad-check', ['--provider' => 'gemini'])->assertFailed();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->gemini())]);
        $this->artisan('bunyan:saddad-check', ['--provider' => 'gemini', '--probe' => true])->expectsOutputToContain('Provider probe passed: gemini')->assertSuccessful();
        $this->assertSame(1, $this->state('gemini')['day_requests']);
        Http::assertSentCount(1);
    }

    private function enable(string ...$names): void
    {
        foreach ($names as $name) {
            config(['saddad.providers.'.$name.'.enabled' => true, 'saddad.providers.'.$name.'.api_key' => 'test-'.$name.'-key',
                'saddad.providers.'.$name.'.nonbillable_confirmed' => true, 'saddad.providers.'.$name.'.rpm' => 10,
                'saddad.providers.'.$name.'.rpd' => 100, 'saddad.providers.'.$name.'.tpm' => 60000, 'saddad.providers.'.$name.'.tpd' => 600000]);
        }
        config(['saddad.providers.openrouter.model' => 'verified/model:free']);
    }

    private function sources(): array
    {
        return [['id' => 1, 'title' => 'التعلّم بالمشاريع', 'text' => 'تعلّم بُنيان بالمشاريع والتطبيق العملي.', 'url' => 'https://bunyanteam.tech/']];
    }

    private function ask(): array
    {
        return app(SaddadAiRouter::class)->select('ما التعلّم بالمشاريع؟', $this->sources());
    }

    private function gemini(string $content = '{"source_ids":[1]}'): array
    {
        return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $content]]]]]];
    }

    private function chat(string $content = '{"source_ids":[1]}'): array
    {
        return ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => $content]]]];
    }

    private function state(string $name): array
    {
        return json_decode(DB::table('saddad_ai_providers')->where('name', $name)->value('state'), true);
    }
}
