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
CREATE TABLE notification_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idempotency_key VARCHAR(190) NOT NULL,
    outbox_event_id BIGINT UNSIGNED NULL DEFAULT NULL,
    student_id BIGINT UNSIGNED NULL DEFAULT NULL,
    application_id BIGINT UNSIGNED NULL DEFAULT NULL,
    draft_id BIGINT UNSIGNED NULL DEFAULT NULL,
    channel ENUM('email', 'telegram') NOT NULL,
    recipient_address VARCHAR(255) NOT NULL,
    message_type ENUM('email_verification', 'application_received', 'decision_accepted', 'decision_waitlisted', 'decision_rejected', 'workshop_reminder', 'post_event_survey', 'stage_result', 'certificate_issued') NOT NULL,
    status ENUM('queued', 'sending', 'accepted_by_provider', 'delivered', 'bounced', 'failed_retryable', 'failed_permanent', 'ambiguous_needs_review') NOT NULL DEFAULT 'queued',
    provider_name VARCHAR(50) NULL DEFAULT NULL,
    provider_message_id VARCHAR(255) NULL DEFAULT NULL,
    attempts_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_attempt_at TIMESTAMP NULL DEFAULT NULL,
    provider_accepted_at TIMESTAMP NULL DEFAULT NULL,
    delivered_at TIMESTAMP NULL DEFAULT NULL,
    last_error TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_notif_idempotency (idempotency_key),
    INDEX idx_notif_status_channel (status, channel, created_at),
    INDEX idx_notif_provider_msg (provider_name, provider_message_id),
    INDEX idx_notif_app (application_id, message_type),
    CONSTRAINT fk_notif_outbox FOREIGN KEY (outbox_event_id) REFERENCES automation_outbox(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_notif_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_notif_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_notif_draft FOREIGN KEY (draft_id) REFERENCES application_drafts(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;
        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE notification_deliveries DROP FOREIGN KEY fk_notif_outbox');
        DB::statement('ALTER TABLE notification_deliveries DROP FOREIGN KEY fk_notif_student');
        DB::statement('ALTER TABLE notification_deliveries DROP FOREIGN KEY fk_notif_application');
        DB::statement('ALTER TABLE notification_deliveries DROP FOREIGN KEY fk_notif_draft');
        DB::statement('DROP TABLE IF EXISTS notification_deliveries');
    }
};
