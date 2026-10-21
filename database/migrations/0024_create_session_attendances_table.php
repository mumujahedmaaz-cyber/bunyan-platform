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
CREATE TABLE session_attendances (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    session_id BIGINT UNSIGNED NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    meeting_link_opened_at TIMESTAMP NULL DEFAULT NULL,
    status ENUM('unverified', 'present_live', 'excused_completed_summary', 'absent') NOT NULL DEFAULT 'unverified',
    evidence_source ENUM('none', 'bot_checkin', 'moderator_manual', 'summary_submission') NOT NULL DEFAULT 'none',
    verified_by BIGINT UNSIGNED NULL DEFAULT NULL,
    verified_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_sess_att_unique (session_id, enrollment_id),
    INDEX idx_sess_att_enroll (enrollment_id, status),
    CONSTRAINT fk_sess_att_session_run FOREIGN KEY (session_id, program_run_id) REFERENCES stage_sessions(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_sess_att_enroll_run FOREIGN KEY (enrollment_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_sess_att_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE session_attendances DROP FOREIGN KEY fk_sess_att_session_run');
        DB::statement('ALTER TABLE session_attendances DROP FOREIGN KEY fk_sess_att_enroll_run');
        DB::statement('ALTER TABLE session_attendances DROP FOREIGN KEY fk_sess_att_verifier');
        DB::statement('DROP TABLE IF EXISTS session_attendances');
    }
};
