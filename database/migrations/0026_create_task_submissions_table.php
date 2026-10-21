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
CREATE TABLE task_submissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    task_id BIGINT UNSIGNED NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    github_repo_url VARCHAR(500) NOT NULL,
    commit_sha VARCHAR(64) NULL DEFAULT NULL,
    explanation_text TEXT NULL DEFAULT NULL,
    explanation_voice_telegram_file_id VARCHAR(255) NULL DEFAULT NULL,
    status ENUM('pending_review', 'approved', 'approved_distinction', 'changes_requested') NOT NULL DEFAULT 'pending_review',
    reviewer_id BIGINT UNSIGNED NULL DEFAULT NULL,
    reviewer_feedback_text TEXT NULL DEFAULT NULL,
    reviewer_feedback_voice_telegram_file_id VARCHAR(255) NULL DEFAULT NULL,
    submitted_at TIMESTAMP NOT NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_sub_task_enroll_ver (task_id, enrollment_id, version_number),
    UNIQUE KEY uq_sub_identity_tuple (id, program_run_id, enrollment_id, task_id),
    INDEX idx_sub_review_queue (program_run_id, status, submitted_at),
    INDEX idx_sub_enrollment (enrollment_id, task_id),
    CONSTRAINT chk_sub_ver_pos CHECK (version_number >= 1),
    CONSTRAINT fk_sub_task_run FOREIGN KEY (task_id, program_run_id) REFERENCES stage_tasks(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_sub_enroll_run FOREIGN KEY (enrollment_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_sub_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE task_submissions DROP FOREIGN KEY fk_sub_task_run');
        DB::statement('ALTER TABLE task_submissions DROP FOREIGN KEY fk_sub_enroll_run');
        DB::statement('ALTER TABLE task_submissions DROP FOREIGN KEY fk_sub_reviewer');
        DB::statement('ALTER TABLE task_submissions DROP CHECK chk_sub_ver_pos');
        DB::statement('DROP TABLE IF EXISTS task_submissions');
    }
};
