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
CREATE TABLE certificates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    verification_code VARCHAR(64) NOT NULL,
    program_run_id BIGINT UNSIGNED NOT NULL,
    expected_program_type ENUM('bootcamp', 'workshop') GENERATED ALWAYS AS (CASE WHEN certificate_type = 'bootcamp_completion' THEN 'bootcamp' ELSE 'workshop' END) STORED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    application_id BIGINT UNSIGNED NOT NULL,
    enrollment_id BIGINT UNSIGNED NULL DEFAULT NULL,
    certificate_type ENUM('bootcamp_completion', 'workshop_attendance') NOT NULL,
    status ENUM('active', 'revoked') NOT NULL DEFAULT 'active',
    active_cert_guard TINYINT GENERATED ALWAYS AS (CASE WHEN status = 'active' THEN 1 ELSE NULL END) VIRTUAL,
    recipient_name_on_certificate VARCHAR(150) NOT NULL,
    final_project_github_url VARCHAR(500) NULL DEFAULT NULL,
    is_project_url_public BOOLEAN NOT NULL DEFAULT FALSE,
    issued_by BIGINT UNSIGNED NOT NULL,
    issued_at TIMESTAMP NOT NULL,
    revoked_by BIGINT UNSIGNED NULL DEFAULT NULL,
    revoked_at TIMESTAMP NULL DEFAULT NULL,
    revocation_reason TEXT NULL DEFAULT NULL,
    replaces_certificate_id BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_cert_verification_code (verification_code),
    UNIQUE KEY uq_cert_one_active (student_id, program_run_id, certificate_type, active_cert_guard),
    UNIQUE KEY uq_cert_identity_tuple (id, student_id, program_run_id, certificate_type),
    CONSTRAINT chk_cert_enrollment_required CHECK ((certificate_type = 'bootcamp_completion' AND enrollment_id IS NOT NULL) OR (certificate_type = 'workshop_attendance' AND enrollment_id IS NULL)),
    CONSTRAINT chk_cert_revocation_fields CHECK ((status = 'active' AND revoked_at IS NULL AND revoked_by IS NULL) OR (status = 'revoked' AND revoked_at IS NOT NULL AND revoked_by IS NOT NULL AND revocation_reason IS NOT NULL)),
    CONSTRAINT fk_cert_run_type_match FOREIGN KEY (program_run_id, expected_program_type) REFERENCES program_runs(id, program_type) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cert_app_run_student FOREIGN KEY (application_id, program_run_id, student_id) REFERENCES applications(id, program_run_id, student_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cert_replaces_same_owner FOREIGN KEY (replaces_certificate_id, student_id, program_run_id, certificate_type) REFERENCES certificates(id, student_id, program_run_id, certificate_type) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cert_issuer FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cert_revoker FOREIGN KEY (revoked_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;
        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE certificates DROP FOREIGN KEY fk_cert_run_type_match');
        DB::statement('ALTER TABLE certificates DROP FOREIGN KEY fk_cert_app_run_student');
        DB::statement('ALTER TABLE certificates DROP FOREIGN KEY fk_cert_replaces_same_owner');
        DB::statement('ALTER TABLE certificates DROP FOREIGN KEY fk_cert_issuer');
        DB::statement('ALTER TABLE certificates DROP FOREIGN KEY fk_cert_revoker');
        DB::statement('ALTER TABLE certificates DROP CHECK chk_cert_enrollment_required');
        DB::statement('ALTER TABLE certificates DROP CHECK chk_cert_revocation_fields');
        DB::statement('DROP TABLE IF EXISTS certificates');
    }
};
