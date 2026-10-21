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
CREATE TABLE stage_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    stage_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    scheduled_at TIMESTAMP NOT NULL,
    meeting_url VARCHAR(500) NULL DEFAULT NULL,
    recording_or_summary_url VARCHAR(500) NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_sessions_id_run (id, program_run_id),
    INDEX idx_sessions_stage_sched (stage_id, scheduled_at),
    CONSTRAINT fk_sessions_stage_run FOREIGN KEY (stage_id, program_run_id) REFERENCES bootcamp_stages(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stage_sessions DROP FOREIGN KEY fk_sessions_stage_run');
        DB::statement('DROP TABLE IF EXISTS stage_sessions');
    }
};
