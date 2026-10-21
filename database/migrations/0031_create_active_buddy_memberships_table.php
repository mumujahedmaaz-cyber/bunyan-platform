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
CREATE TABLE active_buddy_memberships (
    enrollment_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    buddy_pair_id BIGINT UNSIGNED NOT NULL,
    member_slot ENUM('low', 'high') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_active_buddy_pair_slot (buddy_pair_id, member_slot),
    CONSTRAINT fk_active_member_enroll_run FOREIGN KEY (enrollment_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_active_member_pair FOREIGN KEY (buddy_pair_id) REFERENCES buddy_pairs(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE active_buddy_memberships DROP FOREIGN KEY fk_active_member_enroll_run');
        DB::statement('ALTER TABLE active_buddy_memberships DROP FOREIGN KEY fk_active_member_pair');
        DB::statement('DROP TABLE IF EXISTS active_buddy_memberships');
    }
};
