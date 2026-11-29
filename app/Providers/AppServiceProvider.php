<?php

namespace App\Providers;

use App\Models\Usuario;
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
        Gate::define('access-student-panel', function (Usuario $usuario): bool {
            return $usuario->tieneRol('estudiante');
        });

        Gate::define('access-coordinator-panel', function (Usuario $usuario): bool {
            return $usuario->tieneRol('coordinador');
        });

        Gate::define('access-director-panel', function (Usuario $usuario): bool {
            return $usuario->tieneRol('director');
        });
    }
}
