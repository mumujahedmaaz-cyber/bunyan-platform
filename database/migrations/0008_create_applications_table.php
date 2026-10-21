<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE applications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    form_version_id BIGINT UNSIGNED NOT NULL,
    applicant_snapshot_json JSON NOT NULL,
    answers_json JSON NOT NULL,
    email_verified_at TIMESTAMP NOT NULL,
    status ENUM('under_review', 'accepted', 'waitlisted', 'rejected', 'withdrawn') NOT NULL DEFAULT 'under_review',
    interview_confirmed BOOLEAN NOT NULL DEFAULT FALSE,
    reviewed_by BIGINT UNSIGNED NULL DEFAULT NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    decision_reason TEXT NULL DEFAULT NULL,
    traffic_source VARCHAR(100) NULL DEFAULT NULL,
    meeting_link_opened_at TIMESTAMP NULL DEFAULT NULL,
    meeting_link_open_count INT UNSIGNED NOT NULL DEFAULT 0,
    attendance_status ENUM('unverified', 'confirmed_present', 'confirmed_absent', 'excused') NOT NULL DEFAULT 'unverified',
    attendance_evidence_source ENUM('none', 'live_check_in_code', 'platform_duration_log', 'manual_moderator_verify') NOT NULL DEFAULT 'none',
    attendance_confirmed_by BIGINT UNSIGNED NULL DEFAULT NULL,
    attendance_confirmed_at TIMESTAMP NULL DEFAULT NULL,
    joined_telegram_group_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_app_one_per_student_run (program_run_id, student_id),
    UNIQUE KEY uq_app_id_run (id, program_run_id),
    UNIQUE KEY uq_app_id_student (id, student_id),
    UNIQUE KEY uq_app_id_run_student (id, program_run_id, student_id),
    INDEX idx_app_screening (program_run_id, status, created_at),
    INDEX idx_app_student_lookup (student_id, status),
    CONSTRAINT fk_app_run FOREIGN KEY (program_run_id) REFERENCES program_runs(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_app_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_app_form_ver_same_run FOREIGN KEY (program_run_id, form_version_id) REFERENCES program_form_versions(program_run_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_app_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_app_attendance_confirmer FOREIGN KEY (attendance_confirmed_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE applications DROP FOREIGN KEY fk_app_run');
        DB::statement('ALTER TABLE applications DROP FOREIGN KEY fk_app_student');
        DB::statement('ALTER TABLE applications DROP FOREIGN KEY fk_app_form_ver_same_run');
        DB::statement('ALTER TABLE applications DROP FOREIGN KEY fk_app_reviewer');
        DB::statement('ALTER TABLE applications DROP FOREIGN KEY fk_app_attendance_confirmer');
        DB::statement('DROP TABLE IF EXISTS applications');
    }
};
