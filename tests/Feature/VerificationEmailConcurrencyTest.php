<?php

namespace Tests\Feature;

use App\Services\Automation\TransactionalOutboxService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VerificationEmailConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_another_mysql_connection_skips_an_email_locked_by_a_competing_worker(): void
    {
        $this->freezeTime();
        $outbox = app(TransactionalOutboxService::class);
        $event = $outbox->enqueueEvent('send_verification_email', 'test', 1, []);
        $telegram = $outbox->enqueueEvent('publish_weekly_leaderboard_to_telegram', 'test', 1, []);
        $primary = DB::getDefaultConnection();
        config(['database.connections.email_competitor' => config('database.connections.'.$primary)]);
        $originalConnection = DB::connection($primary);
        $originalConnection->beginTransaction();

        try {
            $first = $outbox->claimBatch('first-worker', eventTypes: ['send_verification_email']);
            $this->assertSame([$event->id], $first->pluck('id')->all());

            DB::setDefaultConnection('email_competitor');
            $competing = $outbox->claimBatch('competing-worker', eventTypes: ['send_verification_email']);

            $this->assertCount(0, $competing);
            $originalConnection->commit();
            $this->assertCount(0, $outbox->claimBatch('competing-worker', eventTypes: ['send_verification_email']));
            $this->assertSame('first-worker', $event->fresh()->locked_by);
            $this->assertSame('pending', $telegram->fresh()->status);
            $this->assertNull($telegram->fresh()->lease_token);
        } finally {
            DB::setDefaultConnection($primary);
            if ($originalConnection->transactionLevel() > 0) {
                $originalConnection->rollBack();
            }
            DB::purge('email_competitor');
        }
    }
}
