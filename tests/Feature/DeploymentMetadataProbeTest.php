<?php

namespace Tests\Feature;

use App\Models\NotificationDelivery;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DeploymentMetadataProbeTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        try {
            DB::table('notification_deliveries')->delete();
        } finally {
            parent::tearDown();
        }
    }

    public function test_metadata_probe_is_read_only_and_omits_encrypted_request_contents_and_keys(): void
    {
        $delivery = NotificationDelivery::create([
            'idempotency_key' => 'deployment-probe-fixture',
            'channel' => 'email',
            'recipient_address' => 'probe@example.test',
            'message_type' => 'email_verification',
            'status' => 'sending',
            'provider_request_json' => ['text' => 'SYNTHETIC_PROBE_VERIFICATION_SECRET'],
            'provider_first_attempt_at' => now(),
        ]);
        $before = (array) DB::table('notification_deliveries')->where('id', $delivery->id)->first();
        $ledger = DB::table('migrations')->orderBy('id')->get()->toJson();
        $database = config('database.connections.mysql');
        $process = new Process([PHP_BINARY, base_path('docker/deploy/probe.php')], base_path(), [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_KEY' => (string) config('app.key'),
            'EMAIL_OUTBOX_ENABLED' => 'false',
            'RESEND_API_KEY' => 'synthetic-probe-provider-key',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) $database['host'],
            'DB_PORT' => (string) $database['port'],
            'DB_DATABASE' => 'bunyan_audit_disposable_testing',
            'DB_USERNAME' => (string) $database['username'],
            'DB_PASSWORD' => (string) $database['password'],
        ]);
        $process->setTimeout(45);
        $process->mustRun();
        $output = $process->getOutput();
        $probe = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('bunyan_audit_disposable_testing', $probe['identity']['name']);
        $this->assertStringStartsWith('8.4.', $probe['identity']['version']);
        $this->assertCount(2, $probe['new_columns']);
        $this->assertSame(1, $probe['evidence_rows']);
        $this->assertFalse($probe['runtime']['flag']);
        $this->assertSame('false', $probe['runtime']['environment_flag']);
        $this->assertSame(hash('sha256', (string) config('app.key')), $probe['runtime']['key_digest']);
        $this->assertNotEmpty($probe['metadata']['indexes']);
        $this->assertNotEmpty($probe['metadata']['references']);
        $this->assertSame($before, (array) DB::table('notification_deliveries')->where('id', $delivery->id)->first());
        $this->assertSame($ledger, DB::table('migrations')->orderBy('id')->get()->toJson());
        foreach (['SYNTHETIC_PROBE_VERIFICATION_SECRET', 'synthetic-probe-provider-key', (string) config('app.key')] as $secret) {
            $this->assertStringNotContainsString($secret, $output);
        }
    }
}
