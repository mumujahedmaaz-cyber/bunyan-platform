<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE programs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('bootcamp', 'workshop') NOT NULL,
    slug VARCHAR(150) NOT NULL,
    title VARCHAR(200) NOT NULL,
    short_description TEXT NOT NULL,
    full_content LONGTEXT NOT NULL,
    cover_image_path VARCHAR(255) NULL DEFAULT NULL,
    is_published_on_catalog BOOLEAN NOT NULL DEFAULT FALSE,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_programs_slug (slug),
    UNIQUE KEY uq_programs_id_type (id, type),
    INDEX idx_programs_catalog (is_published_on_catalog, type),
    CONSTRAINT fk_programs_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE programs DROP FOREIGN KEY fk_programs_creator');
        DB::statement('DROP TABLE IF EXISTS programs');
    }
};
