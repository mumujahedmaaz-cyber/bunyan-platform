<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE program_form_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    schema_snapshot_json JSON NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_form_ver_run_num (program_run_id, version_number),
    UNIQUE KEY uq_form_ver_run_id_pair (program_run_id, id),
    CONSTRAINT chk_form_ver_pos CHECK (version_number >= 1),
    CONSTRAINT fk_form_ver_run FOREIGN KEY (program_run_id) REFERENCES program_runs(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_form_ver_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE program_form_versions DROP CHECK chk_form_ver_pos');
        DB::statement('ALTER TABLE program_form_versions DROP FOREIGN KEY fk_form_ver_run');
        DB::statement('ALTER TABLE program_form_versions DROP FOREIGN KEY fk_form_ver_creator');
        DB::statement('DROP TABLE IF EXISTS program_form_versions');
    }
};
