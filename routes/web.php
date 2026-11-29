
<?php

use App\Http\Controllers\PracticeApplicationController;
use App\Http\Controllers\PracticeTrackingController;
use App\Http\Controllers\CoordinationPracticeController;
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

    // Panel del estudiante

    Route::view('/dashboard/estudiante', 'dashboards.panel', [
        'title' => 'Panel del estudiante',
        'description' => 'Gestiona tu inscripción, documentación y seguimiento de práctica profesional.',
    ])->middleware('can:access-student-panel')
        ->name('student.dashboard');

    // Panel de coordinación

    Route::view('/dashboard/coordinacion', 'dashboards.panel', [
        'title' => 'Panel de coordinación académica',
        'description' => 'Revisa solicitudes, documentación y observaciones de los estudiantes.',
    ])->middleware('can:access-coordinator-panel')
        ->name('coordinator.dashboard');

    // Panel de dirección

    Route::view('/dashboard/direccion', 'dashboards.panel', [
        'title' => 'Panel de dirección de carrera',
        'description' => 'Gestiona la aprobación y resolución de las solicitudes de práctica profesional.',
    ])->middleware('can:access-director-panel')
        ->name('director.dashboard');

    // Inscripción de prácticas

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

    // Seguimiento de solicitudes del estudiante

    Route::get('/mis-solicitudes', [PracticeTrackingController::class, 'index'])
        ->middleware('can:access-student-panel')
        ->name('student.practices.index');

    Route::get('/mis-solicitudes/{application}', [PracticeTrackingController::class, 'show'])
        ->middleware('can:access-student-panel')
        ->whereNumber('application')
        ->name('student.practices.show');

    Route::get('/mis-solicitudes/{application}/documentos/{document}', [PracticeTrackingController::class, 'download'])
        ->middleware('can:access-student-panel')
        ->whereNumber(['application', 'document'])
        ->name('student.practices.documents.download');

    // Gestión de solicitudes de coordinación

    Route::middleware('can:access-coordinator-panel')
        ->prefix('coordinacion')
        ->name('coordinator.')
        ->group(function () {

            Route::get('/solicitudes', [CoordinationPracticeController::class, 'index'])
                ->name('practices.index');

            Route::get('/solicitudes/{application}', [CoordinationPracticeController::class, 'show'])
                ->whereNumber('application')
                ->name('practices.show');

            Route::get('/solicitudes/{application}/documentos/{document}', [CoordinationPracticeController::class, 'download'])
                ->whereNumber(['application', 'document'])
                ->name('practices.documents.download');

        });

});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
