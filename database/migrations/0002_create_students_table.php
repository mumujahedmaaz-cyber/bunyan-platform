<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE students (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NOT NULL,
    email_normalized VARCHAR(255) GENERATED ALWAYS AS (LOWER(TRIM(email))) STORED NOT NULL,
    email_verified_at TIMESTAMP NULL DEFAULT NULL,
    phone VARCHAR(30) NULL DEFAULT NULL,
    telegram_chat_id BIGINT NULL DEFAULT NULL,
    telegram_username_cached VARCHAR(100) NULL DEFAULT NULL,
    telegram_linked_at TIMESTAMP NULL DEFAULT NULL,
    github_url VARCHAR(255) NULL DEFAULT NULL,
    linkedin_url VARCHAR(255) NULL DEFAULT NULL,
    is_bot_blocked BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_students_email_norm (email_normalized),
    UNIQUE KEY uq_students_tg_chat (telegram_chat_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS students');
    }
};
