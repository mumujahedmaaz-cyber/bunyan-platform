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
CREATE TABLE knowledge_base_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_id BIGINT UNSIGNED NULL DEFAULT NULL,
    program_run_id BIGINT UNSIGNED NULL DEFAULT NULL,
    category ENUM('general_faq', 'policy_and_commitment', 'technical_qa', 'troubleshooting', 'resource_guide') NOT NULL DEFAULT 'general_faq',
    question_or_title VARCHAR(300) NOT NULL,
    answer_markdown LONGTEXT NOT NULL,
    source_reference_url VARCHAR(500) NULL DEFAULT NULL,
    visibility_scope ENUM('public_bot_and_web', 'enrolled_students_only', 'internal_staff_only') NOT NULL DEFAULT 'public_bot_and_web',
    status ENUM('draft_from_telegram', 'under_review', 'approved_published', 'archived') NOT NULL DEFAULT 'draft_from_telegram',
    version_number INT UNSIGNED NOT NULL DEFAULT 1,
    owner_user_id BIGINT UNSIGNED NOT NULL,
    documented_by BIGINT UNSIGNED NOT NULL,
    approved_by BIGINT UNSIGNED NULL DEFAULT NULL,
    last_reviewed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_kb_lookup (status, visibility_scope, program_id, category),
    FULLTEXT KEY ft_kb_search (question_or_title, answer_markdown),
    CONSTRAINT fk_kb_program FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_kb_run_program FOREIGN KEY (program_run_id, program_id) REFERENCES program_runs(id, program_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_kb_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_kb_documenter FOREIGN KEY (documented_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_kb_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE knowledge_base_items DROP FOREIGN KEY fk_kb_program');
        DB::statement('ALTER TABLE knowledge_base_items DROP FOREIGN KEY fk_kb_run_program');
        DB::statement('ALTER TABLE knowledge_base_items DROP FOREIGN KEY fk_kb_owner');
        DB::statement('ALTER TABLE knowledge_base_items DROP FOREIGN KEY fk_kb_documenter');
        DB::statement('ALTER TABLE knowledge_base_items DROP FOREIGN KEY fk_kb_approver');
        DB::statement('DROP TABLE IF EXISTS knowledge_base_items');
    }
};
