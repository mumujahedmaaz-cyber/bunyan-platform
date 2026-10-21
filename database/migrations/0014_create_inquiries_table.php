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
CREATE TABLE inquiries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inquiry_type ENUM('volunteer', 'mentor', 'sponsor') NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NOT NULL,
    email_normalized VARCHAR(255) GENERATED ALWAYS AS (LOWER(TRIM(email))) STORED NOT NULL,
    phone_or_telegram VARCHAR(100) NOT NULL,
    organization_name VARCHAR(150) NULL DEFAULT NULL,
    role_or_specialty VARCHAR(150) NULL DEFAULT NULL,
    weekly_availability_hours SMALLINT UNSIGNED NULL DEFAULT NULL,
    portfolio_or_linkedin_url VARCHAR(500) NULL DEFAULT NULL,
    message_or_proposal TEXT NOT NULL,
    extra_payload_json JSON NULL DEFAULT NULL,
    status ENUM('new', 'under_review', 'contacted', 'accepted_onboarded', 'declined', 'archived') NOT NULL DEFAULT 'new',
    assigned_to BIGINT UNSIGNED NULL DEFAULT NULL,
    internal_notes TEXT NULL DEFAULT NULL,
    next_follow_up_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_inquiries_type_status (inquiry_type, status, created_at),
    INDEX idx_inquiries_assignee (assigned_to, status),
    CONSTRAINT fk_inquiries_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;
        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inquiries DROP FOREIGN KEY fk_inquiries_assignee');
        DB::statement('DROP TABLE IF EXISTS inquiries');
    }
};
