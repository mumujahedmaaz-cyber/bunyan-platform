<?php

namespace Tests\Feature;

use App\Services\Telegram\SaddadAiRouter;
use App\Services\Telegram\SaddadProviderCapacity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaddadProviderConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_competing_mysql_worker_cannot_read_stale_capacity_while_another_worker_is_reserving(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        foreach (['gemini', 'groq'] as $provider) {
            config(['saddad.providers.'.$provider.'.enabled' => true, 'saddad.providers.'.$provider.'.api_key' => 'test-only',
                'saddad.providers.'.$provider.'.nonbillable_confirmed' => true]);
        }
        $capacity = app(SaddadProviderCapacity::class);
        $providers = app(SaddadAiRouter::class)->eligibleConfiguration();
        $primary = DB::getDefaultConnection();
        config(['database.connections.saddad_competitor' => config('database.connections.'.$primary)]);
        $original = DB::connection($primary);
        $original->beginTransaction();
        try {
            $this->assertSame('gemini', $capacity->reserve($providers, [], 100)['provider']);
            $this->assertSame('gemini', $capacity->reserve($providers, [], 100)['provider']);
            DB::setDefaultConnection('saddad_competitor');
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                $capacity->reserve($providers, [], 100);
                $this->fail('The competing connection must wait for the provider row lock.');
            } catch (QueryException $exception) {
                $this->assertSame(1205, $exception->errorInfo[1]);
            }
            $original->commit();
            $this->assertSame('groq', $capacity->reserve($providers, [], 100)['provider']);
            $this->assertNull($capacity->reserve($providers, [], 100));
            Http::assertNothingSent();
        } finally {
            DB::setDefaultConnection($primary);
            if ($original->transactionLevel() > 0) {
                $original->rollBack();
            }
            DB::purge('saddad_competitor');
        }
    }
}
