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
CREATE TABLE bootcamp_enrollments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    application_id BIGINT UNSIGNED NOT NULL,
    current_stage_id BIGINT UNSIGNED NOT NULL,
    academic_status ENUM('active', 'at_risk', 'eliminated', 'completed_graduated', 'withdrawn') NOT NULL DEFAULT 'active',
    leave_status ENUM('none', 'shield_active', 'approved_exam_leave') NOT NULL DEFAULT 'none',
    shield_or_leave_until_date DATE NULL DEFAULT NULL,
    shields_remaining_in_stage TINYINT UNSIGNED NOT NULL DEFAULT 0,
    cached_total_points INT NOT NULL DEFAULT 0,
    current_streak_days INT UNSIGNED NOT NULL DEFAULT 0,
    longest_streak_days INT UNSIGNED NOT NULL DEFAULT 0,
    last_counted_study_date DATE NULL DEFAULT NULL,
    assigned_mentor_id BIGINT UNSIGNED NULL DEFAULT NULL,
    graduated_at TIMESTAMP NULL DEFAULT NULL,
    eliminated_at TIMESTAMP NULL DEFAULT NULL,
    withdrawn_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_enroll_application (application_id),
    UNIQUE KEY uq_enroll_id_run (id, program_run_id),
    UNIQUE KEY uq_enroll_id_run_app (id, program_run_id, application_id),
    INDEX idx_enroll_run_status (program_run_id, academic_status),
    INDEX idx_enroll_mentor (assigned_mentor_id, academic_status),
    CONSTRAINT fk_enroll_app_run FOREIGN KEY (application_id, program_run_id) REFERENCES applications(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_enroll_current_stage_run FOREIGN KEY (current_stage_id, program_run_id) REFERENCES bootcamp_stages(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_enroll_mentor FOREIGN KEY (assigned_mentor_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bootcamp_enrollments DROP FOREIGN KEY fk_enroll_app_run');
        DB::statement('ALTER TABLE bootcamp_enrollments DROP FOREIGN KEY fk_enroll_current_stage_run');
        DB::statement('ALTER TABLE bootcamp_enrollments DROP FOREIGN KEY fk_enroll_mentor');
        DB::statement('DROP TABLE IF EXISTS bootcamp_enrollments');
    }
};
