<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/** Read-only metadata probe. Output is private deployment evidence, never a log. */
require getcwd().'/vendor/autoload.php';
$application = require getcwd().'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();
$connection = DB::connection();
$identity = (array) $connection->selectOne('SELECT DATABASE() AS name, @@server_uuid AS server_uuid, VERSION() AS version');
$database = $identity['name'];
$select = static fn (string $sql): array => array_map(static fn (object $row): array => (array) $row, $connection->select($sql, [$database]));
$columns = $select('SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLLATION_NAME, GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION');
$newColumns = array_values(array_filter($columns, static fn (array $column): bool => $column['TABLE_NAME'] === 'notification_deliveries' && in_array($column['COLUMN_NAME'], ['provider_request_json', 'provider_first_attempt_at'], true)));
$oldColumns = array_values(array_filter($columns, static fn (array $column): bool => ! ($column['TABLE_NAME'] === 'notification_deliveries' && in_array($column['COLUMN_NAME'], ['provider_request_json', 'provider_first_attempt_at'], true))));
$evidenceRows = count($newColumns) === 2
    ? (int) $connection->selectOne('SELECT COUNT(*) AS count FROM notification_deliveries WHERE provider_request_json IS NOT NULL OR provider_first_attempt_at IS NOT NULL')->count
    : null;
$metadata = [
    'tables' => $select('SELECT TABLE_NAME, TABLE_TYPE, ENGINE, ROW_FORMAT, TABLE_COLLATION, CREATE_OPTIONS FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME'),
    'columns' => $oldColumns,
    'indexes' => $select('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, COLLATION, SUB_PART, NULLABLE, INDEX_TYPE, IS_VISIBLE, EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX'),
    'constraints' => $select('SELECT TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE, ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? ORDER BY TABLE_NAME, CONSTRAINT_NAME'),
    'keys' => $select('SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME, ORDINAL_POSITION, POSITION_IN_UNIQUE_CONSTRAINT, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA = ? ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION'),
    'references' => $select('SELECT TABLE_NAME, CONSTRAINT_NAME, UNIQUE_CONSTRAINT_NAME, MATCH_OPTION, UPDATE_RULE, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? ORDER BY TABLE_NAME, CONSTRAINT_NAME'),
    'checks' => $select('SELECT CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? ORDER BY CONSTRAINT_NAME'),
    'triggers' => $select('SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_TIMING, SHA2(ACTION_STATEMENT, 256) AS definition_hash FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY TRIGGER_NAME'),
];
$tableRows = [];
foreach ($metadata['tables'] as $table) {
    if ($table['TABLE_TYPE'] === 'BASE TABLE') {
        $tableRows[$table['TABLE_NAME']] = $connection->table($table['TABLE_NAME'])->count();
    }
}
$saddadTables = array_values(array_filter($metadata['tables'], static fn (array $table): bool => in_array($table['TABLE_NAME'], ['saddad_ai_gate', 'saddad_ai_providers'], true)));
$saddadState = ['gate' => null, 'providers' => null];
if (count($saddadTables) === 2) {
    $saddadState['gate'] = array_map(static fn (object $row): array => ['id' => (int) $row->id, 'window' => (int) $row->window, 'admitted' => (int) $row->admitted],
        $connection->select('SELECT id, window, admitted FROM saddad_ai_gate ORDER BY id'));
    $saddadState['providers'] = array_map(static fn (object $row): array => (array) $row,
        $connection->select('SELECT name, SHA2(state, 256) AS state_sha256 FROM saddad_ai_providers ORDER BY name'));
}
$result = [
    'saddad_state' => $saddadState,
    'identity' => $identity,
    'metadata' => $metadata,
    'new_columns' => $newColumns,
    'ledger' => array_map(static fn (object $row): array => (array) $row, $connection->select('SELECT id, migration, batch FROM migrations ORDER BY id')),
    'notification_rows' => (int) $connection->selectOne('SELECT COUNT(*) AS count FROM notification_deliveries')->count,
    'table_rows' => $tableRows,
    'evidence_rows' => $evidenceRows,
    'runtime' => [
        'environment' => $application->environment(),
        'debug' => config('app.debug'),
        'flag' => config('services.resend.verification_consumer_enabled'),
        'environment_flag' => getenv('EMAIL_OUTBOX_ENABLED'),
        'ai_environment_flag' => getenv('SADDAD_AI_ENABLED'),
        'ai_enabled' => config('saddad.ai_enabled'),
        'consumer_present' => is_file(getcwd().'/app/Services/Automation/VerificationEmailConsumer.php'),
        'saddad_present' => is_file(getcwd().'/app/Services/Telegram/SaddadAiRouter.php'),
        'key_digest' => hash('sha256', (string) config('app.key')),
        'has_key' => (string) config('app.key') !== '',
        'previous_key_digests' => array_map(static fn (string $key): string => hash('sha256', $key), config('app.previous_keys', [])),
        'maintenance' => $application->isDownForMaintenance(),
    ],
];
echo json_encode($result, JSON_THROW_ON_ERROR);
