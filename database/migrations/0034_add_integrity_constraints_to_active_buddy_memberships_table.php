<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $invalid = DB::table('active_buddy_memberships as membership')
            ->leftJoin('buddy_pairs as pair', 'pair.id', '=', 'membership.buddy_pair_id')
            ->where(function ($query): void {
                $query->whereNull('pair.id')
                    ->orWhereColumn('membership.program_run_id', '!=', 'pair.program_run_id')
                    ->orWhereRaw("(membership.member_slot = 'low' AND membership.enrollment_id != pair.enrollment_low_id)")
                    ->orWhereRaw("(membership.member_slot = 'high' AND membership.enrollment_id != pair.enrollment_high_id)");
            })->exists();

        if ($invalid) {
            throw new RuntimeException('Buddy memberships are inconsistent. Run bunyan:detect-buddy-inconsistencies and review repairs before migrating.');
        }

        DB::statement(<<<'SQL'
ALTER TABLE active_buddy_memberships
    ADD COLUMN enrollment_low_guard BIGINT UNSIGNED GENERATED ALWAYS AS (
        CASE WHEN member_slot = 'low' THEN enrollment_id ELSE NULL END
    ) STORED,
    ADD COLUMN enrollment_high_guard BIGINT UNSIGNED GENERATED ALWAYS AS (
        CASE WHEN member_slot = 'high' THEN enrollment_id ELSE NULL END
    ) STORED
SQL);

        DB::statement(<<<'SQL'
ALTER TABLE active_buddy_memberships
    ADD CONSTRAINT fk_active_member_low FOREIGN KEY (buddy_pair_id, program_run_id, enrollment_low_guard)
        REFERENCES buddy_pairs(id, program_run_id, enrollment_low_id)
        ON DELETE CASCADE ON UPDATE RESTRICT,
    ADD CONSTRAINT fk_active_member_high FOREIGN KEY (buddy_pair_id, program_run_id, enrollment_high_guard)
        REFERENCES buddy_pairs(id, program_run_id, enrollment_high_id)
        ON DELETE CASCADE ON UPDATE RESTRICT
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE active_buddy_memberships DROP FOREIGN KEY fk_active_member_low');
        DB::statement('ALTER TABLE active_buddy_memberships DROP FOREIGN KEY fk_active_member_high');
        DB::statement('ALTER TABLE active_buddy_memberships DROP COLUMN enrollment_low_guard');
        DB::statement('ALTER TABLE active_buddy_memberships DROP COLUMN enrollment_high_guard');
    }
};
