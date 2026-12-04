<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Standard Laravel services are bound automatically.
    }

    public function boot(): void
    {
        // Simplified 2-role authorization: active admins have full panel access;
        // students only access the student portal.
        Gate::before(function (User $user): ?bool {
            if (! $user->is_active || $user->deactivated_at !== null) {
                return false;
            }

            return $user->isAdmin() ? true : false;
        });
    }
}
