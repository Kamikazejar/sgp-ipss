
<?php

use App\Http\Controllers\CoordinationPracticeController;
use App\Http\Controllers\PracticeApplicationController;
use App\Http\Controllers\PracticeLookupController;
use App\Http\Controllers\PracticeTrackingController;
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

            // Inscripción de prácticas

            Route::get('/practicas/nueva', [PracticeApplicationController::class, 'create'])
                ->name('student.practices.create');

            // Autocompletado por RUT (empresa y supervisor): 30 consultas por minuto por estudiante,
            // sumando ambas. El prefijo le da un contador propio (sin él, lo compartiría con
            // las demás rutas con throttle, como la verificación de correo).
            Route::middleware('throttle:30,1,consulta-rut')->controller(PracticeLookupController::class)->group(function () {
                Route::get('/practicas/consulta/empresa', 'empresa')->name('student.practices.lookup.company');
                Route::get('/practicas/consulta/supervisor', 'supervisor')->name('student.practices.lookup.supervisor');
            });

            // Una sola ruta de envío: las reglas dependen de la modalidad (StoreSolicitudRequest).
            Route::post('/practicas/{modalidad:codigo}', [PracticeApplicationController::class, 'store'])
                ->name('student.practices.store');

            // Seguimiento de solicitudes del estudiante

            Route::get('/mis-solicitudes', [PracticeTrackingController::class, 'index'])
                ->name('student.practices.index');

            Route::get('/mis-solicitudes/{solicitud}', [PracticeTrackingController::class, 'show'])
                ->whereNumber('solicitud')
                ->name('student.practices.show');

            Route::get('/mis-solicitudes/{solicitud}/documentos/{documento}', [PracticeTrackingController::class, 'download'])
                ->whereNumber(['solicitud', 'documento'])
                ->name('student.practices.documents.download');
        });
    });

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

    // Gestión de solicitudes de coordinación

    Route::middleware('can:access-coordinator-panel')
        ->prefix('coordinacion')
        ->name('coordinator.')
        ->group(function () {

            Route::get('/solicitudes', [CoordinationPracticeController::class, 'index'])
                ->name('practices.index');

            Route::get('/solicitudes/{solicitud}', [CoordinationPracticeController::class, 'show'])
                ->whereNumber('solicitud')
                ->name('practices.show');

            Route::get('/solicitudes/{solicitud}/documentos/{documento}', [CoordinationPracticeController::class, 'download'])
                ->whereNumber(['solicitud', 'documento'])
                ->name('practices.documents.download');

        });

});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
