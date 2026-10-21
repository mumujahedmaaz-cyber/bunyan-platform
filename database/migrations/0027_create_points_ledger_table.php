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
CREATE TABLE points_ledger (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    program_run_id BIGINT UNSIGNED NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    idempotency_grant_key VARCHAR(150) NOT NULL,
    points_delta INT NOT NULL,
    reason_type ENUM('task_base_approved', 'task_improvement_approved', 'stage_project_approved', 'peer_help_verified', 'weekly_streak_bonus', 'manual_reversal_or_adjustment') NOT NULL,
    task_id BIGINT UNSIGNED NULL DEFAULT NULL,
    submission_id BIGINT UNSIGNED NULL DEFAULT NULL,
    reverses_ledger_id BIGINT UNSIGNED NULL DEFAULT NULL,
    note_or_justification VARCHAR(500) NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    effective_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ledger_grant_key (idempotency_grant_key),
    UNIQUE KEY uq_ledger_id_enroll (id, enrollment_id),
    UNIQUE KEY uq_ledger_one_reversal_per_entry (reverses_ledger_id),
    INDEX idx_ledger_weekly_leaderboard (program_run_id, effective_at, enrollment_id, points_delta),
    INDEX idx_ledger_enroll_history (enrollment_id, created_at),
    CONSTRAINT chk_ledger_nonzero CHECK (points_delta <> 0),
    CONSTRAINT chk_ledger_task_sub_required CHECK (
        (reason_type IN ('task_base_approved', 'task_improvement_approved', 'stage_project_approved') AND task_id IS NOT NULL AND submission_id IS NOT NULL)
        OR (reason_type NOT IN ('task_base_approved', 'task_improvement_approved', 'stage_project_approved'))
    ),
    CONSTRAINT fk_ledger_enroll_run FOREIGN KEY (enrollment_id, program_run_id) REFERENCES bootcamp_enrollments(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ledger_task_run FOREIGN KEY (task_id, program_run_id) REFERENCES stage_tasks(id, program_run_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ledger_sub_exact_match FOREIGN KEY (submission_id, program_run_id, enrollment_id, task_id) REFERENCES task_submissions(id, program_run_id, enrollment_id, task_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ledger_reversal_same_enroll FOREIGN KEY (reverses_ledger_id, enrollment_id) REFERENCES points_ledger(id, enrollment_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ledger_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=__BUNYAN_COLLATION__
SQL;

        DB::statement(str_replace('__BUNYAN_COLLATION__', $collation, $sql));
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE points_ledger DROP FOREIGN KEY fk_ledger_reversal_same_enroll');
        DB::statement('ALTER TABLE points_ledger DROP FOREIGN KEY fk_ledger_sub_exact_match');
        DB::statement('ALTER TABLE points_ledger DROP FOREIGN KEY fk_ledger_task_run');
        DB::statement('ALTER TABLE points_ledger DROP FOREIGN KEY fk_ledger_enroll_run');
        DB::statement('ALTER TABLE points_ledger DROP FOREIGN KEY fk_ledger_actor');
        DB::statement('ALTER TABLE points_ledger DROP CHECK chk_ledger_nonzero');
        DB::statement('ALTER TABLE points_ledger DROP CHECK chk_ledger_task_sub_required');
        DB::statement('DROP TABLE IF EXISTS points_ledger');
    }
};
