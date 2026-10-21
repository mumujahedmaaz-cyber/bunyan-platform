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
CREATE TABLE reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    application_id BIGINT UNSIGNED NOT NULL,
    program_run_id BIGINT UNSIGNED NULL DEFAULT NULL,
    review_target_key VARCHAR(64) GENERATED ALWAYS AS (IFNULL(CONCAT('run:', program_run_id), 'general_organization')) STORED NOT NULL,
    verified_badge_type ENUM('bootcamp_graduate', 'bootcamp_participant', 'workshop_attendee') NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    moderation_status ENUM('pending', 'approved', 'rejected', 'hidden') NOT NULL DEFAULT 'pending',
    is_featured_on_home BOOLEAN NOT NULL DEFAULT FALSE,
    moderated_by BIGINT UNSIGNED NULL DEFAULT NULL,
    moderated_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_reviews_one_per_target (student_id, review_target_key),
    INDEX idx_reviews_public_run (program_run_id, moderation_status, created_at),
    INDEX idx_reviews_home_featured (moderation_status, is_featured_on_home, created_at),
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_reviews_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_reviews_app_student_match FOREIGN KEY (application_id, student_id) REFERENCES applications(id, student_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_reviews_app_run_match FOREIGN KEY (application_id, program_run_id, student_id) REFERENCES applications(id, program_run_id, student_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_reviews_moderator FOREIGN KEY (moderated_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;
        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reviews DROP FOREIGN KEY fk_reviews_student');
        DB::statement('ALTER TABLE reviews DROP FOREIGN KEY fk_reviews_app_student_match');
        DB::statement('ALTER TABLE reviews DROP FOREIGN KEY fk_reviews_app_run_match');
        DB::statement('ALTER TABLE reviews DROP FOREIGN KEY fk_reviews_moderator');
        DB::statement('ALTER TABLE reviews DROP CHECK chk_reviews_rating');
        DB::statement('DROP TABLE IF EXISTS reviews');
    }
};
