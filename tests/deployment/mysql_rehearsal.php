<?php

use App\Models\NotificationDelivery;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$application = require getcwd().'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();
$connection = DB::connection();
if (getenv('GITHUB_ACTIONS') !== 'true'
    || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted'
    || ! $application->environment('testing')
    || $application->configurationIsCached()
    || $connection->getDatabaseName() !== 'bunyan_audit_disposable_testing'
    || $connection->selectOne('SELECT DATABASE() AS name')->name !== 'bunyan_audit_disposable_testing'
    || config('services.resend.verification_consumer_enabled') !== false) {
    throw new RuntimeException('Isolated CI database and disabled sending required.');
}

if (($argv[1] ?? '') === 'baseline') {
    if ($connection->selectOne('SELECT COUNT(*) AS count FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->count !== 0) {
        throw new RuntimeException('Baseline fixture requires an empty database.');
    }
    if (Artisan::call('migrate', ['--path' => $argv[2], '--realpath' => true, '--force' => true, '--no-interaction' => true]) !== 0) {
        throw new RuntimeException('Baseline fixture migration failed.');
    }
    DB::table('notification_deliveries')->insert([
        'idempotency_key' => 'ci-synthetic-verification',
        'channel' => 'email',
        'recipient_address' => 'fixture@example.test',
        'message_type' => 'email_verification',
        'status' => 'queued',
    ]);
} elseif (($argv[1] ?? '') === 'migration') {
    if (Artisan::call('migrate', ['--path' => 'database/migrations/2026_10_25_002949_add_provider_request_snapshot_to_notification_deliveries_table.php', '--force' => true, '--no-interaction' => true]) !== 0) {
        throw new RuntimeException('Reviewed migration failed.');
    }
} elseif (($argv[1] ?? '') === 'evidence') {
    $delivery = NotificationDelivery::where('idempotency_key', 'ci-synthetic-verification')->firstOrFail();
    $delivery->update([
        'provider_request_json' => ['text' => 'CI_SYNTHETIC_VERIFICATION_ONLY'],
        'provider_first_attempt_at' => now(),
        'status' => 'ambiguous_needs_review',
    ]);
    if (str_contains((string) DB::table('notification_deliveries')->where('id', $delivery->id)->value('provider_request_json'), 'CI_SYNTHETIC_VERIFICATION_ONLY')
        || $delivery->fresh()->provider_request_json !== ['text' => 'CI_SYNTHETIC_VERIFICATION_ONLY']) {
        throw new RuntimeException('Encrypted evidence round trip failed.');
    }
} elseif (($argv[1] ?? '') === 'evidence-checksum') {
    echo hash('sha256', (string) DB::table('notification_deliveries')->where('idempotency_key', 'ci-synthetic-verification')->value('provider_request_json'));

    exit;
} else {
    throw new RuntimeException('Unknown fixture operation.');
}

echo "Isolated fixture operation passed.\n";
