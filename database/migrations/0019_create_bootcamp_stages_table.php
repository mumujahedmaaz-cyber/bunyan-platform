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
CREATE TABLE bootcamp_stages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    stage_number INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NULL DEFAULT NULL,
    starts_at TIMESTAMP NOT NULL,
    ends_at TIMESTAMP NOT NULL,
    shield_refill_quota TINYINT UNSIGNED NOT NULL DEFAULT 0,
    is_published BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_stages_run_number (program_run_id, stage_number),
    UNIQUE KEY uq_stages_id_run (id, program_run_id),
    CONSTRAINT chk_stages_dates CHECK (ends_at > starts_at),
    CONSTRAINT chk_stages_num_pos CHECK (stage_number >= 1),
    CONSTRAINT fk_stages_run FOREIGN KEY (program_run_id) REFERENCES program_runs(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bootcamp_stages DROP FOREIGN KEY fk_stages_run');
        DB::statement('ALTER TABLE bootcamp_stages DROP CHECK chk_stages_dates');
        DB::statement('ALTER TABLE bootcamp_stages DROP CHECK chk_stages_num_pos');
        DB::statement('DROP TABLE IF EXISTS bootcamp_stages');
    }
};
