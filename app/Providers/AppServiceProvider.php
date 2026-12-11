<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\DailyLog;
use App\Models\ProgramRun;
use App\Models\TaskSubmission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::before(function (User $user): ?bool {
            if (! $user->is_active || $user->deactivated_at !== null) {
                return false;
            }

            return $user->isAdmin() ? true : null;
        });

        $coordinator = static fn (User $user): bool => $user->hasStaffResponsibility('coordinator');
        foreach ([
            'manage-overview', 'manage-programs', 'screen-applications', 'decide-applications',
            'issue-workshop-certificates', 'manage-reviews', 'manage-certificates', 'revoke-certificates',
            'manage-inquiries', 'view-bootcamp', 'manage-bootcamp-structure', 'transition-stages',
            'reverse-points', 'grant-shields-leave', 'backfill-daily-logs', 'manage-buddies',
            'issue-bootcamp-certificates',
        ] as $ability) {
            Gate::define($ability, $coordinator);
        }

        Gate::define('mentor-dashboard', fn (User $user): bool => $user->hasStaffResponsibility('mentor'));
        Gate::define('mentor-run', fn (User $user, ProgramRun $run): bool => $user->canMentorRun($run->id));
        Gate::define('review-submissions', fn (User $user, TaskSubmission $submission): bool =>
            $coordinator($user) || $user->canMentorRun($submission->program_run_id));
        Gate::define('resolve-blocker', fn (User $user, DailyLog $dailyLog): bool =>
            $coordinator($user) || $user->canMentorRun($dailyLog->program_run_id));
    }
}
