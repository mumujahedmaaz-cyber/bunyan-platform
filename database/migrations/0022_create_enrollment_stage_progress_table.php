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
CREATE TABLE enrollment_stage_progress (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    stage_id BIGINT UNSIGNED NOT NULL,
    status ENUM('in_progress', 'passed', 'failed_eliminated', 'waived_with_plan') NOT NULL DEFAULT 'in_progress',
    entered_at TIMESTAMP NOT NULL,
    decided_at TIMESTAMP NULL DEFAULT NULL,
    decided_by BIGINT UNSIGNED NULL DEFAULT NULL,
    decision_reason TEXT NULL DEFAULT NULL,
    active_stage_guard TINYINT GENERATED ALWAYS AS (CASE WHEN status = 'in_progress' THEN 1 ELSE NULL END) VIRTUAL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_prog_enroll_stage (enrollment_id, stage_id),
    UNIQUE KEY uq_prog_one_active_stage (enrollment_id, active_stage_guard),
    INDEX idx_prog_stage_status (stage_id, status),
    CONSTRAINT fk_prog_enroll_run FOREIGN KEY (enrollment_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_prog_stage_run FOREIGN KEY (stage_id, program_run_id) REFERENCES bootcamp_stages(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_prog_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE enrollment_stage_progress DROP FOREIGN KEY fk_prog_enroll_run');
        DB::statement('ALTER TABLE enrollment_stage_progress DROP FOREIGN KEY fk_prog_stage_run');
        DB::statement('ALTER TABLE enrollment_stage_progress DROP FOREIGN KEY fk_prog_decider');
        DB::statement('DROP TABLE IF EXISTS enrollment_stage_progress');
    }
};
