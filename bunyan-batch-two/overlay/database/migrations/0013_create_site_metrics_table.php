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
CREATE TABLE site_metrics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    metric_key ENUM('page_views_total', 'total_applications_submitted', 'unique_applicants_count', 'total_accepted_seats', 'unique_beneficiaries_count', 'bootcamp_graduates_count', 'verified_workshop_attendances', 'completed_bootcamp_runs', 'completed_workshop_runs') NOT NULL,
    label_ar VARCHAR(150) NOT NULL,
    historical_base_value BIGINT UNSIGNED NOT NULL DEFAULT 0,
    cached_live_value BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_visible_on_home BOOLEAN NOT NULL DEFAULT TRUE,
    display_order TINYINT UNSIGNED NOT NULL DEFAULT 1,
    updated_by BIGINT UNSIGNED NULL DEFAULT NULL,
    last_recalculated_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_site_metrics_key (metric_key),
    INDEX idx_site_metrics_home (is_visible_on_home, display_order),
    CONSTRAINT fk_site_metrics_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;
        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE site_metrics DROP FOREIGN KEY fk_site_metrics_updater');
        DB::statement('DROP TABLE IF EXISTS site_metrics');
    }
};
