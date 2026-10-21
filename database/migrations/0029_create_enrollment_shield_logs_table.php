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
CREATE TABLE enrollment_shield_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    stage_id BIGINT UNSIGNED NOT NULL,
    action_type ENUM('stage_start_refill', 'shield_consumed', 'exam_leave_granted', 'admin_manual_grant') NOT NULL,
    covered_start_date DATE NULL DEFAULT NULL,
    covered_end_date DATE NULL DEFAULT NULL,
    shields_delta TINYINT NOT NULL,
    reason VARCHAR(500) NULL DEFAULT NULL,
    approved_by BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_shield_logs_enroll_dates (enrollment_id, covered_start_date, covered_end_date),
    CONSTRAINT chk_shield_covered_dates CHECK (covered_end_date IS NULL OR covered_start_date IS NULL OR covered_end_date >= covered_start_date),
    CONSTRAINT fk_shield_logs_enroll_run FOREIGN KEY (enrollment_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_shield_logs_stage_run FOREIGN KEY (stage_id, program_run_id) REFERENCES bootcamp_stages(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_shield_logs_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE enrollment_shield_logs DROP FOREIGN KEY fk_shield_logs_enroll_run');
        DB::statement('ALTER TABLE enrollment_shield_logs DROP FOREIGN KEY fk_shield_logs_stage_run');
        DB::statement('ALTER TABLE enrollment_shield_logs DROP FOREIGN KEY fk_shield_logs_approver');
        DB::statement('ALTER TABLE enrollment_shield_logs DROP CHECK chk_shield_covered_dates');
        DB::statement('DROP TABLE IF EXISTS enrollment_shield_logs');
    }
};
