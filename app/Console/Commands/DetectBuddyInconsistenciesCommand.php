<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DetectBuddyInconsistenciesCommand extends Command
{
    protected $signature = 'bunyan:detect-buddy-inconsistencies';

    protected $description = 'Read-only detection of active buddy membership relational inconsistencies';

    public function handle(): int
    {
        $this->info('Scanning active_buddy_memberships for relational inconsistencies...');

        $inconsistencies = DB::select(<<<'SQL'
SELECT
    abm.enrollment_id,
    abm.program_run_id AS membership_program_run_id,
    abm.buddy_pair_id,
    abm.member_slot,
    bp.program_run_id AS pair_program_run_id,
    bp.enrollment_low_id,
    bp.enrollment_high_id,
    bp.status AS pair_status,
    CASE
        WHEN bp.id IS NULL THEN 'Missing parent buddy_pair'
        WHEN abm.program_run_id != bp.program_run_id THEN 'Cohort / program_run_id mismatch'
        WHEN abm.member_slot = 'low' AND abm.enrollment_id != bp.enrollment_low_id THEN 'Wrong low slot enrollment'
        WHEN abm.member_slot = 'high' AND abm.enrollment_id != bp.enrollment_high_id THEN 'Wrong high slot enrollment'
        WHEN bp.status != 'active' THEN 'Parent pair is not active'
        ELSE 'Unknown inconsistency'
    END AS inconsistency_type
FROM active_buddy_memberships abm
LEFT JOIN buddy_pairs bp ON bp.id = abm.buddy_pair_id
WHERE bp.id IS NULL
   OR abm.program_run_id != bp.program_run_id
   OR (abm.member_slot = 'low' AND abm.enrollment_id != bp.enrollment_low_id)
   OR (abm.member_slot = 'high' AND abm.enrollment_id != bp.enrollment_high_id)
   OR bp.status != 'active'
SQL);

        if (empty($inconsistencies)) {
            $this->info('No inconsistencies found. All active buddy memberships are valid.');

            return self::SUCCESS;
        }

        $this->warn(sprintf('Found %d inconsistent membership record(s):', count($inconsistencies)));

        $rows = array_map(function ($row): array {
            return [
                'Enrollment ID' => $row->enrollment_id,
                'Pair ID' => $row->buddy_pair_id,
                'Slot' => $row->member_slot,
                'Membership Run' => $row->membership_program_run_id,
                'Pair Run' => $row->pair_program_run_id,
                'Low/High' => "{$row->enrollment_low_id} / {$row->enrollment_high_id}",
                'Pair Status' => $row->pair_status,
                'Inconsistency' => $row->inconsistency_type,
            ];
        }, $inconsistencies);

        $this->table(array_keys($rows[0]), $rows);

        return self::FAILURE;
    }
}
