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
CREATE TABLE buddy_pairs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    enrollment_low_id BIGINT UNSIGNED NOT NULL,
    enrollment_high_id BIGINT UNSIGNED NOT NULL,
    status ENUM('active', 'ended') NOT NULL DEFAULT 'active',
    active_pair_guard TINYINT GENERATED ALWAYS AS (CASE WHEN status = 'active' THEN 1 ELSE NULL END) VIRTUAL,
    shared_streak_days INT UNSIGNED NOT NULL DEFAULT 0,
    started_at TIMESTAMP NOT NULL,
    ended_at TIMESTAMP NULL DEFAULT NULL,
    ended_reason VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT chk_buddy_ordered_no_self CHECK (enrollment_low_id < enrollment_high_id),
    CONSTRAINT chk_buddy_ended_at CHECK ((status = 'active' AND ended_at IS NULL) OR (status = 'ended' AND ended_at IS NOT NULL)),
    UNIQUE KEY uq_buddy_only_one_active_per_pair (program_run_id, enrollment_low_id, enrollment_high_id, active_pair_guard),
    UNIQUE KEY uq_buddy_id_run_low (id, program_run_id, enrollment_low_id),
    UNIQUE KEY uq_buddy_id_run_high (id, program_run_id, enrollment_high_id),
    CONSTRAINT fk_buddy_low_enroll_run FOREIGN KEY (enrollment_low_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_buddy_high_enroll_run FOREIGN KEY (enrollment_high_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE buddy_pairs DROP FOREIGN KEY fk_buddy_low_enroll_run');
        DB::statement('ALTER TABLE buddy_pairs DROP FOREIGN KEY fk_buddy_high_enroll_run');
        DB::statement('ALTER TABLE buddy_pairs DROP CHECK chk_buddy_ordered_no_self');
        DB::statement('ALTER TABLE buddy_pairs DROP CHECK chk_buddy_ended_at');
        DB::statement('DROP TABLE IF EXISTS buddy_pairs');
    }
};
