<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::define('access-student-panel', function (User $user): bool {
            return $user->hasRole('student');
        });

        Gate::define('access-coordinator-panel', function (User $user): bool {
            return $user->hasRole('coordinator');
        });

        Gate::define('access-director-panel', function (User $user): bool {
            return $user->hasRole('director');
        });
    }
}
