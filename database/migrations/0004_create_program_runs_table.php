<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE program_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_id BIGINT UNSIGNED NOT NULL,
    program_type ENUM('bootcamp', 'workshop') NOT NULL,
    run_code VARCHAR(50) NOT NULL,
    cohort_title VARCHAR(200) NOT NULL,
    status ENUM('draft', 'registration_open', 'registration_closed', 'ongoing', 'completed', 'cancelled') NOT NULL DEFAULT 'draft',
    instructor_or_lead_name VARCHAR(150) NULL DEFAULT NULL,
    registration_starts_at TIMESTAMP NULL DEFAULT NULL,
    registration_ends_at TIMESTAMP NULL DEFAULT NULL,
    starts_at TIMESTAMP NULL DEFAULT NULL,
    ends_at TIMESTAMP NULL DEFAULT NULL,
    timezone_name VARCHAR(64) NOT NULL DEFAULT 'Asia/Damascus',
    study_day_cutoff_hour TINYINT UNSIGNED NOT NULL DEFAULT 0,
    capacity_limit INT UNSIGNED NULL DEFAULT NULL,
    active_form_version_id BIGINT UNSIGNED NULL DEFAULT NULL,
    email_templates_json JSON NULL DEFAULT NULL,
    live_meeting_url VARCHAR(500) NULL DEFAULT NULL,
    recorded_video_url VARCHAR(500) NULL DEFAULT NULL,
    telegram_channel_post_url VARCHAR(500) NULL DEFAULT NULL,
    telegram_group_id BIGINT NULL DEFAULT NULL,
    google_drive_folder_id VARCHAR(150) NULL DEFAULT NULL,
    page_views_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
    form_starts_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_runs_code (run_code),
    UNIQUE KEY uq_runs_id_program (id, program_id),
    UNIQUE KEY uq_runs_id_type (id, program_type),
    INDEX idx_runs_status_dates (status, registration_starts_at, registration_ends_at),
    CONSTRAINT chk_runs_dates CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at >= starts_at),
    CONSTRAINT chk_runs_reg_dates CHECK (registration_ends_at IS NULL OR registration_starts_at IS NULL OR registration_ends_at >= registration_starts_at),
    CONSTRAINT chk_runs_cutoff_hour CHECK (study_day_cutoff_hour <= 23),
    CONSTRAINT fk_runs_program_type FOREIGN KEY (program_id, program_type) REFERENCES programs(id, type) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE program_runs DROP CHECK chk_runs_dates');
        DB::statement('ALTER TABLE program_runs DROP CHECK chk_runs_reg_dates');
        DB::statement('ALTER TABLE program_runs DROP CHECK chk_runs_cutoff_hour');
        DB::statement('ALTER TABLE program_runs DROP FOREIGN KEY fk_runs_program_type');
        DB::statement('DROP TABLE IF EXISTS program_runs');
    }
};
