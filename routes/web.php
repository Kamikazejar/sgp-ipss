<?php

use App\Http\Controllers\PracticeApplicationController;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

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

    Route::view('/dashboard/estudiante', 'dashboards.panel', [
        'title' => 'Panel del estudiante',
        'description' => 'Gestiona tu inscripción, documentación y seguimiento de práctica profesional.',
    ])->middleware('can:access-student-panel')
        ->name('student.dashboard');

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

    Route::get('/practicas/nueva', [PracticeApplicationController::class, 'create'])
        ->middleware('can:access-student-panel')
        ->name('student.practices.create');

    Route::post('/practicas/convencional', [PracticeApplicationController::class, 'storeConventional'])
        ->middleware('can:access-student-panel')
        ->name('student.practices.conventional.store');

    Route::post('/practicas/experiencia-profesional', [PracticeApplicationController::class, 'storeEmployment'])
        ->middleware('can:access-student-panel')
        ->name('student.practices.employment.store');
    Route::post('/practicas/emprendimiento', [PracticeApplicationController::class, 'storeEntrepreneurship'])
    ->middleware('can:access-student-panel')
    ->name('student.practices.entrepreneurship.store');
    Route::post('/practicas/clinica-tecnologica', [PracticeApplicationController::class, 'storeClinic'])
    ->middleware('can:access-student-panel')
    ->name('student.practices.clinic.store');    

});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
