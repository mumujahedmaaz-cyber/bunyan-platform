<?php

namespace Tests\Feature;

use App\Models\NotificationDelivery;
use App\Services\Automation\ResendEmailProvider;
use App\Services\Automation\TransactionalOutboxService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmailOutboxMigrationReadinessTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = '2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table';

    protected function tearDown(): void
    {
        try {
            /** Remove only this isolated test's fixtures before migration rollback. */
            DB::table('notification_deliveries')->delete();
        } finally {
            parent::tearDown();
        }
    }

    public function test_populated_table_upgrades_once_and_preserves_legacy_writes_and_encrypted_evidence(): void
    {
        $this->freezeTime();
        $this->assertStringStartsWith('8.4.', DB::selectOne('SELECT VERSION() AS version')->version);
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $delivery = NotificationDelivery::create([
            'idempotency_key' => 'migration-readiness', 'channel' => 'email',
            'recipient_address' => 'migration@example.test', 'message_type' => 'email_verification', 'status' => 'queued',
        ]);
        $before = (array) DB::table('notification_deliveries')->where('id', $delivery->id)->first();
        $indexes = Schema::getIndexes('notification_deliveries');
        $foreignKeys = Schema::getForeignKeys('notification_deliveries');
        $lockWait = DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
        $alterStatements = [];
        DB::listen(function (QueryExecuted $query) use (&$alterStatements): void {
            if (str_starts_with(strtolower($query->sql), 'alter table')) {
                $alterStatements[] = $query->sql;
            }
        });

        $this->artisan('migrate', ['--path' => 'database/migrations/'.self::MIGRATION.'.php', '--force' => true, '--no-interaction' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/migrations/'.self::MIGRATION.'.php', '--force' => true, '--no-interaction' => true])->assertSuccessful();

        $after = (array) DB::table('notification_deliveries')->where('id', $delivery->id)->first();
        $this->assertSame($before, array_diff_key($after, array_flip(['provider_request_json', 'provider_first_attempt_at'])));
        $this->assertNull($after['provider_request_json']);
        $this->assertNull($after['provider_first_attempt_at']);
        $this->assertSame($indexes, Schema::getIndexes('notification_deliveries'));
        $this->assertSame($foreignKeys, Schema::getForeignKeys('notification_deliveries'));
        $this->assertSame(1, DB::table('migrations')->where('migration', self::MIGRATION)->count());
        $this->assertCount(1, $alterStatements);
        $this->assertStringContainsString('ALGORITHM=INSTANT', $alterStatements[0]);
        $this->assertSame($lockWait, DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds);
        $columns = array_column(Schema::getColumns('notification_deliveries'), null, 'name');
        $this->assertSame('longtext', $columns['provider_request_json']['type_name']);
        $this->assertSame('timestamp', $columns['provider_first_attempt_at']['type_name']);
        $this->assertTrue($columns['provider_request_json']['nullable']);
        $this->assertTrue($columns['provider_first_attempt_at']['nullable']);
        $this->assertNull($columns['provider_first_attempt_at']['default']);

        $snapshot = ['text' => 'SYNTHETIC_VERIFICATION_SECRET'];
        $delivery->update(['provider_request_json' => $snapshot, 'provider_first_attempt_at' => now()]);
        $raw = DB::table('notification_deliveries')->where('id', $delivery->id)->value('provider_request_json');
        $this->assertStringNotContainsString('SYNTHETIC_VERIFICATION_SECRET', $raw);
        $this->assertSame($snapshot, $delivery->fresh()->provider_request_json);
        $this->assertArrayNotHasKey('provider_request_json', $delivery->fresh()->toArray());

        DB::table('notification_deliveries')->where('id', $delivery->id)->update(['status' => 'failed_retryable', 'last_error' => 'legacy named-column update']);
        $this->assertSame('failed_retryable', $delivery->fresh()->status);
        $this->assertSame($snapshot, $delivery->fresh()->provider_request_json);
        $this->assertSame($raw, DB::table('notification_deliveries')->where('id', $delivery->id)->value('provider_request_json'));
    }

    public function test_disabled_consumer_does_not_require_the_new_columns_or_provider_credentials(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        config(['services.resend.verification_consumer_enabled' => false, 'services.resend.key' => null]);
        $this->mock(ResendEmailProvider::class)->shouldNotReceive('send');
        $event = app(TransactionalOutboxService::class)->enqueueEvent('send_verification_email', 'application_draft', 1, []);

        try {
            $this->artisan('bunyan:consume-verification-emails')->expectsOutput('Verification email consumer is disabled.')->assertSuccessful();

            $this->assertFalse(Schema::hasColumn('notification_deliveries', 'provider_request_json'));
            $this->assertSame('pending', $event->fresh()->status);
            $this->assertSame(0, $event->fresh()->attempts);
        } finally {
            $migration->up();
        }
    }

    public function test_a_conflicting_column_fails_without_partially_adding_the_other_column(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        Schema::table('notification_deliveries', function (Blueprint $table): void {
            $table->timestamp('provider_first_attempt_at')->nullable();
        });
        $lockWait = DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;

        try {
            try {
                $migration->up();
                $this->fail('Conflicting schema should stop the migration.');
            } catch (QueryException $exception) {
                $this->assertSame(1060, (int) $exception->errorInfo[1]);
            }

            $this->assertFalse(Schema::hasColumn('notification_deliveries', 'provider_request_json'));
            $this->assertTrue(Schema::hasColumn('notification_deliveries', 'provider_first_attempt_at'));
            $this->assertSame($lockWait, DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds);
        } finally {
            Schema::table('notification_deliveries', function (Blueprint $table): void {
                $table->dropColumn('provider_first_attempt_at');
            });
            $migration->up();
        }
    }
}
