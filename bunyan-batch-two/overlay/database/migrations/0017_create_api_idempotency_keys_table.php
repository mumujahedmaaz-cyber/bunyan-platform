<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Inherit the real Batch 1 ENUM collation to keep composite string FKs compatible.
        $parent = DB::selectOne(<<<'SQL'
SELECT COLLATION_NAME AS collation_name
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'program_runs' AND COLUMN_NAME = 'program_type'
SQL);
        $collation = $parent?->collation_name;
        if (! in_array($collation, ['utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci'], true)) {
            throw new RuntimeException('Batch 1 must exist with a supported utf8mb4 collation before Batch 2.');
        }
        $sql = <<<'SQL'
CREATE TABLE api_idempotency_keys (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idempotency_key VARCHAR(190) NOT NULL,
    client_identifier VARCHAR(100) NOT NULL,
    endpoint_path VARCHAR(255) NOT NULL,
    request_hash CHAR(64) NOT NULL,
    status ENUM('in_progress', 'completed', 'failed_retryable') NOT NULL DEFAULT 'in_progress',
    response_status_code SMALLINT UNSIGNED NULL DEFAULT NULL,
    response_body_json JSON NULL DEFAULT NULL,
    locked_until TIMESTAMP NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_api_idemp_client_key (client_identifier, idempotency_key),
    INDEX idx_api_idemp_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;
        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS api_idempotency_keys');
    }
};
