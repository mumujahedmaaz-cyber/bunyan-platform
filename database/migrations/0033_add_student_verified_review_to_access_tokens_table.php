<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE access_tokens DROP CHECK chk_tokens_single_use_tg');

        DB::statement(<<<'SQL'
ALTER TABLE access_tokens MODIFY COLUMN purpose ENUM(
    'draft_email_verification',
    'telegram_link_onboarding',
    'telegram_relink',
    'workshop_meeting_entry',
    'live_attendance_checkin',
    'student_verified_review'
) NOT NULL
SQL);

        DB::statement(<<<'SQL'
ALTER TABLE access_tokens ADD CONSTRAINT chk_tokens_single_use_tg CHECK (
    purpose NOT IN ('telegram_link_onboarding', 'telegram_relink', 'draft_email_verification', 'student_verified_review')
    OR (max_uses IS NOT NULL AND max_uses = 1)
)
SQL);
    }

    public function down(): void
    {
        if (DB::table('access_tokens')->where('purpose', 'student_verified_review')->exists()) {
            throw new RuntimeException('Cannot remove the review token purpose while review token records exist. Preserve those records and use a forward migration.');
        }

        DB::statement('ALTER TABLE access_tokens DROP CHECK chk_tokens_single_use_tg');

        DB::statement(<<<'SQL'
ALTER TABLE access_tokens MODIFY COLUMN purpose ENUM(
    'draft_email_verification',
    'telegram_link_onboarding',
    'telegram_relink',
    'workshop_meeting_entry',
    'live_attendance_checkin'
) NOT NULL
SQL);

        DB::statement(<<<'SQL'
ALTER TABLE access_tokens ADD CONSTRAINT chk_tokens_single_use_tg CHECK (
    purpose NOT IN ('telegram_link_onboarding', 'telegram_relink', 'draft_email_verification')
    OR (max_uses IS NOT NULL AND max_uses = 1)
)
SQL);
    }
};
