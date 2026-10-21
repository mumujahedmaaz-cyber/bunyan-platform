<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE access_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL,
    purpose ENUM('draft_email_verification', 'telegram_link_onboarding', 'telegram_relink', 'workshop_meeting_entry', 'live_attendance_checkin') NOT NULL,
    draft_id BIGINT UNSIGNED NULL DEFAULT NULL,
    student_id BIGINT UNSIGNED NULL DEFAULT NULL,
    application_id BIGINT UNSIGNED NULL DEFAULT NULL,
    max_uses INT UNSIGNED NULL DEFAULT NULL,
    uses_count INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at TIMESTAMP NOT NULL,
    first_used_at TIMESTAMP NULL DEFAULT NULL,
    last_used_at TIMESTAMP NULL DEFAULT NULL,
    revoked_at TIMESTAMP NULL DEFAULT NULL,
    revoked_by BIGINT UNSIGNED NULL DEFAULT NULL,
    revoke_reason VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tokens_hash (token_hash),
    INDEX idx_tokens_student_purpose (student_id, purpose, expires_at),
    INDEX idx_tokens_app_purpose (application_id, purpose, expires_at),
    INDEX idx_tokens_draft (draft_id, purpose),
    CONSTRAINT chk_tokens_single_use_tg CHECK (purpose NOT IN ('telegram_link_onboarding', 'telegram_relink', 'draft_email_verification') OR (max_uses IS NOT NULL AND max_uses = 1)),
    CONSTRAINT chk_tokens_uses_limit CHECK (max_uses IS NULL OR uses_count <= max_uses),
    CONSTRAINT fk_tokens_draft FOREIGN KEY (draft_id) REFERENCES application_drafts(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_tokens_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_tokens_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_tokens_revoker FOREIGN KEY (revoked_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE access_tokens DROP CHECK chk_tokens_single_use_tg');
        DB::statement('ALTER TABLE access_tokens DROP CHECK chk_tokens_uses_limit');
        DB::statement('ALTER TABLE access_tokens DROP FOREIGN KEY fk_tokens_draft');
        DB::statement('ALTER TABLE access_tokens DROP FOREIGN KEY fk_tokens_student');
        DB::statement('ALTER TABLE access_tokens DROP FOREIGN KEY fk_tokens_application');
        DB::statement('ALTER TABLE access_tokens DROP FOREIGN KEY fk_tokens_revoker');
        DB::statement('DROP TABLE IF EXISTS access_tokens');
    }
};
