<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Resend\Client;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Client::class, function (): Client {
            return new Client(new HttpTransporter(
                new \GuzzleHttp\Client(['timeout' => 20, 'connect_timeout' => 5, 'allow_redirects' => false]),
                BaseUri::from('api.resend.com'),
                Headers::withAuthorization(
                    ApiKey::from((string) config('services.resend.key'))
                ),
            ));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Preserves super-admin access across all abilities
        Gate::before(function (User $user): ?bool {
            if (! $user->is_active || $user->deactivated_at !== null) {
                return false;
            }

            return $user->isSuperAdmin() ? true : null;
        });

        // Overview & System Analytics
        Gate::define('manage-overview', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager'])
        );

        // Programs & Program Runs
        Gate::define('manage-programs', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager'])
        );

        // Screening Room & Admissions Actions
        Gate::define('screen-applications', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'hr'])
        );
        Gate::define('decide-applications', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'hr'])
        );
        Gate::define('issue-workshop-certificates', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager'])
        );

        // Moderation
        Gate::define('manage-reviews', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'community'])
        );
        Gate::define('manage-certificates', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager'])
        );
        Gate::define('revoke-certificates', fn (User $user): bool => $user->isSuperAdmin()
        );
        Gate::define('manage-inquiries', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'community', 'documentation', 'follow_up'])
        );

        // Bootcamp Operations
        Gate::define('view-bootcamp', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'mentor', 'tech_assistant'])
        );
        Gate::define('manage-bootcamp-structure', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager'])
        );
        Gate::define('transition-stages', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'mentor'])
        );
        Gate::define('grant-stage-waiver', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager'])
        );
        Gate::define('review-submissions', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'mentor', 'tech_assistant'])
        );
        Gate::define('reverse-points', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager'])
        );
        Gate::define('grant-shields-leave', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'mentor'])
        );
        Gate::define('backfill-daily-logs', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'mentor'])
        );
        Gate::define('manage-buddies', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'community'])
        );
        Gate::define('issue-bootcamp-certificates', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager'])
        );
        Gate::define('approve-knowledge-base', fn (User $user): bool => $user->hasRole(['super_admin', 'program_manager', 'mentor', 'documentation'])
        );
    }
}
