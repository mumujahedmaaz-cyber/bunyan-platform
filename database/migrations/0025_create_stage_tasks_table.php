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
CREATE TABLE stage_tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    stage_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    acceptance_criteria TEXT NOT NULL,
    is_mandatory_stage_project BOOLEAN NOT NULL DEFAULT FALSE,
    base_points_reward INT UNSIGNED NOT NULL DEFAULT 10,
    improvement_points_reward INT UNSIGNED NOT NULL DEFAULT 5,
    deadline_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_tasks_id_run (id, program_run_id),
    INDEX idx_tasks_stage_deadline (stage_id, deadline_at),
    CONSTRAINT fk_tasks_stage_run FOREIGN KEY (stage_id, program_run_id) REFERENCES bootcamp_stages(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stage_tasks DROP FOREIGN KEY fk_tasks_stage_run');
        DB::statement('DROP TABLE IF EXISTS stage_tasks');
    }
};
