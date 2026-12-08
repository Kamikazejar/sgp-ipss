<?php

use App\Http\Controllers\AcademicPeriodController;
use App\Http\Controllers\AccountStatusController;
use App\Http\Controllers\InstitutionalSettingsController;
use App\Http\Controllers\PracticeApplicationController;
use App\Http\Controllers\PracticeLookupController;
use App\Http\Controllers\PracticeReviewController;
use App\Http\Controllers\PracticeStatusController;
use App\Http\Controllers\PracticeTrackingController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\StaffMemberController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TemplateController;
use App\Models\Permiso;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::view('/', 'welcome');

// Sesión expirada (config/session.php: 30 minutos sin actividad). Llegan aquí el formulario
// enviado con la sesión vencida (bootstrap/app.php), Livewire (partials/sesion-expirada) y
// la cuenta regresiva de la ventana "¿Sigues ahí?" (partials/sesion-activa).
Route::get('/sesion-expirada', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login')->with('status', 'Tu sesión se cerró tras '.config('session.lifetime')
        .' minutos sin actividad. Ingresa de nuevo.');
})->name('session.expired');

Route::middleware('auth')->group(function () {

    Route::get('/dashboard', function () {
        if (Gate::allows('access-staff-panel')) {
            return redirect()->route('staff.dashboard');
        }

        if (Gate::allows('access-student-panel')) {
            return redirect()->route('student.dashboard');
        }

        abort(403);
    })->name('dashboard');

    // Mantiene viva la sesión mientras la persona escribe o hace clic en una página abierta
    // (partials/sesion-activa). Sin actividad, la sesión se cierra igual a los 30 minutos.
    Route::get('/sesion/mantener', fn () => response()->noContent())->name('session.keep-alive');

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

            // Comprobante de inscripción (HU-01): se imprime o se guarda como PDF desde el navegador.
            Route::get('/mis-solicitudes/{solicitud}/comprobante', [PracticeTrackingController::class, 'comprobante'])
                ->whereNumber('solicitud')
                ->name('student.practices.receipt');

            // Carta de presentación con el seguro escolar: se guarda al aprobar una convencional.
            Route::get('/mis-solicitudes/{solicitud}/carta', [PracticeTrackingController::class, 'carta'])
                ->whereNumber('solicitud')
                ->name('student.practices.letter');

            // Respuesta a las correcciones: documentos corregidos y/o comentario.
            // La solicitud vuelve sola a «En revisión».
            Route::post('/mis-solicitudes/{solicitud}/respuesta', [PracticeTrackingController::class, 'responder'])
                ->whereNumber('solicitud')
                ->name('student.practices.respond');

            Route::get('/mis-solicitudes/{solicitud}/documentos/{documento}', [PracticeTrackingController::class, 'download'])
                ->whereNumber(['solicitud', 'documento'])
                ->name('student.practices.documents.download');

            // Archivos que el revisor adjuntó a una observación.
            Route::get('/mis-solicitudes/{solicitud}/adjuntos/{adjunto}', [PracticeTrackingController::class, 'downloadAttachment'])
                ->whereNumber(['solicitud', 'adjunto'])
                ->name('student.practices.attachments.download');
        });
    });

    // Panel de funcionarios: director, coordinador y administrador. Es el mismo para
    // todos; cada tarjeta y cada pantalla aparece según los permisos de sus roles.

    Route::view('/dashboard/funcionarios', 'dashboards.panel', [
        'title' => 'Panel de gestión',
        'description' => 'Revisa las solicitudes de práctica, la documentación y el historial de los estudiantes.',
    ])->middleware('can:access-staff-panel')
        ->name('staff.dashboard');

    // Revisión de solicitudes. Se protege con el permiso, no con el nombre del rol:
    // quien tenga un rol con la casilla "solicitudes.ver" marcada, entra.

    Route::middleware('can:'.Permiso::SOLICITUDES_VER)
        ->name('staff.')
        ->group(function () {

            Route::get('/solicitudes', [PracticeReviewController::class, 'index'])
                ->name('practices.index');

            Route::get('/solicitudes/{solicitud}', [PracticeReviewController::class, 'show'])
                ->whereNumber('solicitud')
                ->name('practices.show');

            Route::get('/solicitudes/{solicitud}/documentos/{documento}', [PracticeReviewController::class, 'download'])
                ->whereNumber(['solicitud', 'documento'])
                ->name('practices.documents.download');

            Route::get('/solicitudes/{solicitud}/adjuntos/{adjunto}', [PracticeReviewController::class, 'downloadAttachment'])
                ->whereNumber(['solicitud', 'adjunto'])
                ->name('practices.attachments.download');

            Route::get('/solicitudes/{solicitud}/carta', [PracticeReviewController::class, 'carta'])
                ->whereNumber('solicitud')
                ->name('practices.letter');

            // Cambios de estado (recuadro "Estado" de la solicitud). Además de "ver",
            // cada uno exige su casilla: revisar (tomar, pedir corrección) o resolver
            // (aprobar, rechazar).
            Route::controller(PracticeStatusController::class)
                ->prefix('/solicitudes/{solicitud}')
                ->whereNumber('solicitud')
                ->name('practices.')
                ->group(function () {
                    Route::middleware('can:'.Permiso::SOLICITUDES_REVISAR)->group(function () {
                        Route::post('/revision', 'tomar')->name('take');
                        Route::post('/correccion', 'corregir')->name('request-correction');
                    });

                    Route::middleware('can:'.Permiso::SOLICITUDES_RESOLVER)->group(function () {
                        Route::post('/aprobacion', 'aprobar')->name('approve');
                        Route::post('/rechazo', 'rechazar')->name('reject');
                    });
                });

        });

    // Funcionarios: casilla "funcionarios.gestionar" (de inicio, Dirección) y el administrador.
    // Qué ve y cambia cada uno: App\Support\AlcanceFuncionarios.

    Route::middleware('can:'.Permiso::FUNCIONARIOS_GESTIONAR)
        ->name('staff.members.')
        ->controller(StaffMemberController::class)
        ->group(function () {
            Route::get('/funcionarios', 'index')->name('index');
            Route::get('/funcionarios/nuevo', 'create')->name('create');
            Route::post('/funcionarios', 'store')->name('store');
            Route::get('/funcionarios/{funcionario}/editar', 'edit')->whereNumber('funcionario')->name('edit');
            Route::put('/funcionarios/{funcionario}', 'update')->whereNumber('funcionario')->name('update');
        });

    // Estudiantes: casilla "estudiantes.editar" (de inicio, Dirección y Coordinación) y el
    // administrador. Qué estudiantes ve cada uno: App\Support\AlcanceEstudiantes.

    Route::middleware('can:'.Permiso::ESTUDIANTES_EDITAR)
        ->name('staff.students.')
        ->controller(StudentController::class)
        ->group(function () {
            Route::get('/estudiantes', 'index')->name('index');
            Route::get('/estudiantes/{estudiante}/editar', 'edit')->whereNumber('estudiante')->name('edit');
            Route::put('/estudiantes/{estudiante}', 'update')->whereNumber('estudiante')->name('update');
        });

    // Plantillas descargables (ficha de inscripción, RTM): casilla "plantillas.gestionar"
    // (de inicio, Dirección y Coordinación) y el administrador. Una por tipo de documento.

    Route::middleware('can:'.Permiso::PLANTILLAS_GESTIONAR)
        ->name('staff.templates.')
        ->controller(TemplateController::class)
        ->group(function () {
            Route::get('/plantillas', 'index')->name('index');
            Route::post('/plantillas', 'store')->name('store');
            Route::put('/plantillas/{tipo:codigo}', 'update')->name('update');
            Route::delete('/plantillas/{tipo:codigo}', 'destroy')->name('destroy');
        });

    // Periodos académicos (fechas de inscripción y del trimestre): casilla "periodos.gestionar"
    // (de inicio, Dirección y Coordinación) y el administrador. Comunes a todas las carreras.

    Route::middleware('can:'.Permiso::PERIODOS_GESTIONAR)
        ->name('staff.periods.')
        ->controller(AcademicPeriodController::class)
        ->group(function () {
            Route::get('/periodos', 'index')->name('index');
            Route::get('/periodos/nuevo', 'create')->name('create');
            Route::post('/periodos', 'store')->name('store');
            Route::get('/periodos/{periodo}/editar', 'edit')->whereNumber('periodo')->name('edit');
            Route::put('/periodos/{periodo}', 'update')->whereNumber('periodo')->name('update');

            // Eliminar (un periodo que nadie usa): solo el administrador.
            Route::delete('/periodos/{periodo}', 'destroy')->whereNumber('periodo')
                ->middleware('can:administrar-sistema')->name('destroy');
        });

    // La descarga es para cualquier persona con sesión (el estudiante, desde el formulario
    // de inscripción o su panel).
    Route::get('/plantillas/{tipo:codigo}/descargar', [TemplateController::class, 'download'])
        ->name('templates.download');

    // Administración del sistema: solo el administrador (gate administrar-sistema),
    // fijo en el código y no como casilla, para que nadie se dé más acceso a sí mismo.

    Route::middleware('can:administrar-sistema')
        ->name('admin.')
        ->controller(RolePermissionController::class)
        ->group(function () {
            Route::get('/roles', 'index')->name('roles.index');
            Route::put('/roles/permisos', 'updatePermissions')->name('roles.permissions');
            Route::post('/roles', 'store')->name('roles.store');
            Route::delete('/roles/{rol}', 'destroy')->whereNumber('rol')->name('roles.destroy');
        });

    // Configuración institucional: datos, logo y firmas de la carta de presentación, y EVA.
    Route::middleware('can:administrar-sistema')
        ->name('admin.settings.')
        ->controller(InstitutionalSettingsController::class)
        ->group(function () {
            Route::get('/configuracion', 'edit')->name('edit');
            Route::put('/configuracion', 'update')->name('update');
        });

    Route::middleware('can:administrar-sistema')
        ->name('admin.accounts.')
        ->controller(AccountStatusController::class)
        ->group(function () {
            Route::patch('/usuarios/{usuario}/desactivar', 'deactivate')->whereNumber('usuario')->name('deactivate');
            Route::patch('/usuarios/{usuario}/reactivar', 'reactivate')->whereNumber('usuario')->name('reactivate');
        });

});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
