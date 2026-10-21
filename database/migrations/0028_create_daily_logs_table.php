<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $parent = DB::selectOne(<<<'SQL'
SELECT COLLATION_NAME AS collation_name
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'program_runs' AND COLUMN_NAME = 'program_type'
SQL);
        $collation = $parent?->collation_name ?? 'utf8mb4_unicode_ci';

        $sql = <<<'SQL'
CREATE TABLE daily_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    log_date DATE NOT NULL,
    hours_studied DECIMAL(4,2) NOT NULL,
    accomplishment_summary TEXT NOT NULL,
    has_blocker BOOLEAN NOT NULL DEFAULT FALSE,
    blocker_details TEXT NULL DEFAULT NULL,
    blocker_status ENUM('none', 'open', 'in_progress', 'resolved') NOT NULL DEFAULT 'none',
    is_late_backfill BOOLEAN NOT NULL DEFAULT FALSE,
    approved_by_follow_up_id BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_daily_log_enroll_date (enrollment_id, log_date),
    INDEX idx_daily_log_blockers (program_run_id, has_blocker, blocker_status),
    CONSTRAINT chk_daily_log_hours CHECK (hours_studied > 0 AND hours_studied <= 24),
    CONSTRAINT fk_daily_log_enroll_run FOREIGN KEY (enrollment_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_daily_log_approver FOREIGN KEY (approved_by_follow_up_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE daily_logs DROP FOREIGN KEY fk_daily_log_enroll_run');
        DB::statement('ALTER TABLE daily_logs DROP FOREIGN KEY fk_daily_log_approver');
        DB::statement('ALTER TABLE daily_logs DROP CHECK chk_daily_log_hours');
        DB::statement('DROP TABLE IF EXISTS daily_logs');
    }
};
