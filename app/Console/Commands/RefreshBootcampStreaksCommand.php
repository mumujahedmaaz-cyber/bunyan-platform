<?php

namespace App\Console\Commands;

use App\Models\BootcampEnrollment;
use App\Services\Bootcamp\DailyLogAndStreakService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('bunyan:refresh-streaks')]
#[Description('Refresh current streaks for active bootcamp enrollments using cohort cutoffs.')]
class RefreshBootcampStreaksCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(DailyLogAndStreakService $streakService): int
    {
        BootcampEnrollment::whereIn('academic_status', ['active', 'at_risk'])
            ->select('id')->chunkById(100, function ($enrollments) use ($streakService): void {
                foreach ($enrollments as $enrollment) {
                    DB::transaction(function () use ($enrollment, $streakService): void {
                        $locked = BootcampEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
                        $streakService->recalculateStreak($locked);
                    });
                }
            });

        return self::SUCCESS;
    }
}
