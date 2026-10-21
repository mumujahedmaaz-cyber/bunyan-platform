<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE application_drafts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    form_version_id BIGINT UNSIGNED NOT NULL,
    submitted_email VARCHAR(255) NOT NULL,
    submitted_email_normalized VARCHAR(255) GENERATED ALWAYS AS (LOWER(TRIM(submitted_email))) STORED NOT NULL,
    applicant_snapshot_json JSON NOT NULL,
    answers_json JSON NOT NULL,
    traffic_source VARCHAR(100) NULL DEFAULT NULL,
    status ENUM('pending_verification', 'converted_to_application', 'superseded', 'expired') NOT NULL DEFAULT 'pending_verification',
    verification_send_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_verification_sent_at TIMESTAMP NULL DEFAULT NULL,
    expires_at TIMESTAMP NOT NULL,
    converted_application_id BIGINT UNSIGNED NULL DEFAULT NULL,
    submitter_ip VARCHAR(45) NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_drafts_lookup (program_run_id, submitted_email_normalized, status, expires_at),
    CONSTRAINT fk_drafts_form_run FOREIGN KEY (program_run_id, form_version_id) REFERENCES program_form_versions(program_run_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE application_drafts DROP FOREIGN KEY fk_drafts_form_run');
        DB::statement('DROP TABLE IF EXISTS application_drafts');
    }
};
