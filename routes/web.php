<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::view('/', 'welcome');

Route::middleware(['auth', 'verified'])->group(function () {

    Route::get('/dashboard', function () {
        if (Gate::allows('access-director-panel')) {
            return redirect()->route('director.dashboard');
        }

        if (Gate::allows('access-coordinator-panel')) {
            return redirect()->route('coordinator.dashboard');
        }

        if (Gate::allows('access-student-panel')) {
            return redirect()->route('student.dashboard');
        }

        abort(403);
    })->name('dashboard');

    Route::middleware('can:access-student-panel')->group(function () {

        // Segundo paso del registro: datos académicos del estudiante.
        Volt::route('/dashboard/estudiante/completar-perfil', 'pages.estudiante.completar-perfil')
            ->name('student.complete-profile');

        // Las pantallas del estudiante exigen el perfil completo.
        // Las rutas futuras del estudiante (solicitudes, documentos) van dentro de este grupo.
        Route::middleware('perfil.estudiante')->group(function () {
            Route::view('/dashboard/estudiante', 'dashboards.panel', [
                'title' => 'Panel del estudiante',
                'description' => 'Gestiona tu inscripción, documentación y seguimiento de práctica profesional.',
            ])->name('student.dashboard');
        });
    });

    Route::view('/dashboard/coordinacion', 'dashboards.panel', [
        'title' => 'Panel de coordinación académica',
        'description' => 'Revisa solicitudes, documentación y observaciones de los estudiantes.',
    ])->middleware('can:access-coordinator-panel')
        ->name('coordinator.dashboard');

    Route::view('/dashboard/direccion', 'dashboards.panel', [
        'title' => 'Panel de dirección de carrera',
        'description' => 'Gestiona la aprobación y resolución de las solicitudes de práctica profesional.',
    ])->middleware('can:access-director-panel')
        ->name('director.dashboard');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
