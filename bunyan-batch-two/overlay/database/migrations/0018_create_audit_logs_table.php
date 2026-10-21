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
CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_type ENUM('user', 'system_automation', 'student_self') NOT NULL,
    actor_id BIGINT UNSIGNED NULL DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    target_type VARCHAR(50) NOT NULL,
    target_id BIGINT UNSIGNED NOT NULL,
    old_values_json JSON NULL DEFAULT NULL,
    new_values_json JSON NULL DEFAULT NULL,
    reason TEXT NULL DEFAULT NULL,
    ip_address VARCHAR(45) NULL DEFAULT NULL,
    request_id VARCHAR(64) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_target (target_type, target_id, created_at),
    INDEX idx_audit_action_date (action, created_at),
    INDEX idx_audit_actor (actor_type, actor_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;
        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS audit_logs');
    }
};
