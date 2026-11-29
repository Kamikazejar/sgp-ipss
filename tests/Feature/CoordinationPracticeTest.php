
<?php

use App\Models\PracticeApplication;
use App\Models\PracticeModality;
use App\Models\PracticeStatus;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PracticeCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->seed(PracticeCatalogSeeder::class);

    Storage::fake('local');
});

function coordinationUser(string $role = 'student'): User
{
    $user = User::factory()->create();

    $user->roles()->attach(
        Role::where('name', $role)->firstOrFail()->id
    );

    return $user;
}

function coordinationApplication(
    User $student,
    string $modality = 'conventional',
    string $status = 'received'
): PracticeApplication {
    return PracticeApplication::create([
        'user_id' => $student->id,
        'modalidad_id' => PracticeModality::where(
            'codigo', $modality
        )->firstOrFail()->id,
        'estado_id' => PracticeStatus::where(
            'codigo', $status
        )->firstOrFail()->id,
        'nombre_estudiante' => $student->name,
        'correo_estudiante' => $student->email,
        'rut_estudiante' => '12345678-5',
        'carrera' => 'Ingeniería en Informática',
        'periodo_academico' => '2026-T3',
        'telefono' => '900000000',
        'direccion' => 'Calle Demostración 123',
        'comuna' => 'Santiago',
        'fecha_envio' => now(),
    ]);
}

function coordinationDocument(
    PracticeApplication $application,
    bool $createFile = true
): int {
    $path = 'practice-documents/coordinacion-'
        .$application->id.'.pdf';

    $content = '%PDF-1.4 Documento de prueba coordinacion';

    if ($createFile) {
        Storage::disk('local')->put($path, $content);
    }

    return DB::table('documentos_solicitud')->insertGetId([
        'solicitud_id' => $application->id,
        'tipo' => 'ficha_inscripcion',
        'nombre_original' => 'Ficha_inscripcion_original.pdf',
        'ruta' => $path,
        'mime' => 'application/pdf',
        'tamano_bytes' => strlen($content),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('coordinator can list applications from different students', function () {

    $coordinator = coordinationUser('coordinator');

    $first = coordinationApplication(
        coordinationUser(), 'conventional', 'received'
    );

    $second = coordinationApplication(
        coordinationUser(), 'employment', 'under_review'
    );

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.index'))
        ->assertOk()
        ->assertSee('Gestión de solicitudes de práctica')
        ->assertSee($first->nombre_estudiante)
        ->assertSee($second->nombre_estudiante)
        ->assertViewHas('applications', function ($applications) {
            return $applications->total() === 2;
        });
});

test('coordinator can filter applications by modality', function () {

    $coordinator = coordinationUser('coordinator');

    $expected = coordinationApplication(
        coordinationUser(), 'clinic'
    );

    coordinationApplication(
        coordinationUser(), 'conventional'
    );

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.index', [
            'modality' => 'clinic',
        ]))
        ->assertOk()
        ->assertViewHas('applications', function ($applications) use ($expected) {
            return $applications->total() === 1
                && $applications->first()->id === $expected->id;
        });
});

test('coordinator can filter applications by status', function () {

    $coordinator = coordinationUser('coordinator');

    $expected = coordinationApplication(
        coordinationUser(), 'employment', 'observed'
    );

    coordinationApplication(
        coordinationUser(), 'clinic', 'approved'
    );

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.index', [
            'status' => 'observed',
        ]))
        ->assertOk()
        ->assertViewHas('applications', function ($applications) use ($expected) {
            return $applications->total() === 1
                && $applications->first()->id === $expected->id;
        });
});

test('coordinator can combine modality and status filters', function () {

    $coordinator = coordinationUser('coordinator');

    $expected = coordinationApplication(
        coordinationUser(), 'employment', 'received'
    );

    coordinationApplication(
        coordinationUser(), 'employment', 'approved'
    );

    coordinationApplication(
        coordinationUser(), 'conventional', 'received'
    );

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.index', [
            'modality' => 'employment',
            'status' => 'received',
        ]))
        ->assertOk()
        ->assertViewHas('applications', function ($applications) use ($expected) {
            return $applications->total() === 1
                && $applications->first()->id === $expected->id;
        });
});

test('coordinator sees empty results when no applications match', function () {

    $coordinator = coordinationUser('coordinator');

    coordinationApplication(
        coordinationUser(), 'conventional', 'received'
    );

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.index', [
            'modality' => 'clinic',
        ]))
        ->assertOk()
        ->assertSee('No se encontraron solicitudes');
});

test('invalid coordination filters are rejected', function (string $field) {

    $coordinator = coordinationUser('coordinator');

    $this->actingAs($coordinator)
        ->from(route('coordinator.practices.index'))
        ->get(route('coordinator.practices.index', [
            $field => 'invalid-value',
        ]))
        ->assertRedirect(route('coordinator.practices.index'))
        ->assertSessionHasErrors($field);

})->with([
    'modality',
    'status',
]);

test('coordinator can review student details and documentation', function () {

    $coordinator = coordinationUser('coordinator');

    $student = coordinationUser();

    $application = coordinationApplication(
        $student, 'conventional', 'received'
    );

    $application->background()->create([
        'empresa_nombre' => 'Empresa de Demostración',
        'funciones' => 'Desarrollo de software.',
    ]);

    coordinationDocument($application);

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.show', $application->id))
        ->assertOk()
        ->assertSee($student->name)
        ->assertSee('Empresa de Demostración')
        ->assertSee('Ficha_inscripcion_original.pdf')
        ->assertSee('Volver a solicitudes recibidas');
});

test('coordinator downloads documents with their original filename', function () {

    $coordinator = coordinationUser('coordinator');

    $application = coordinationApplication(coordinationUser());

    $document = coordinationDocument($application);

    $response = $this->actingAs($coordinator)
        ->get(route('coordinator.practices.documents.download', [
            'application' => $application->id,
            'document' => $document,
        ]));

    $response->assertOk()
        ->assertDownload('Ficha_inscripcion_original.pdf')
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->streamedContent())
        ->toBe('%PDF-1.4 Documento de prueba coordinacion');
});

test('coordinator cannot download a document from an unrelated application', function () {

    $coordinator = coordinationUser('coordinator');

    $first = coordinationApplication(coordinationUser());

    $second = coordinationApplication(coordinationUser());

    $document = coordinationDocument($second);

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.documents.download', [
            'application' => $first->id,
            'document' => $document,
        ]))
        ->assertNotFound();
});

test('missing physical documents return not found for coordination', function () {

    $coordinator = coordinationUser('coordinator');

    $application = coordinationApplication(coordinationUser());

    $document = coordinationDocument($application, false);

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.documents.download', [
            'application' => $application->id,
            'document' => $document,
        ]))
        ->assertNotFound();
});

test('nonexistent applications and documents return not found', function () {

    $coordinator = coordinationUser('coordinator');

    $application = coordinationApplication(coordinationUser());

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.show', 999999))
        ->assertNotFound();

    $this->actingAs($coordinator)
        ->get(route('coordinator.practices.documents.download', [
            'application' => $application->id,
            'document' => 999999,
        ]))
        ->assertNotFound();
});

test('unauthorized roles cannot access coordination routes', function (string $role) {

    $user = coordinationUser($role);

    $application = coordinationApplication(coordinationUser());

    $document = coordinationDocument($application);

    $this->actingAs($user)
        ->get(route('coordinator.practices.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('coordinator.practices.show', $application->id))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('coordinator.practices.documents.download', [
            'application' => $application->id,
            'document' => $document,
        ]))
        ->assertForbidden();

})->with([
    'student',
    'director',
]);

test('guests cannot access coordination routes', function () {

    $this->get(route('coordinator.practices.index'))
        ->assertRedirect(route('login'));

    $this->get(route('coordinator.practices.show', 1))
        ->assertRedirect(route('login'));

    $this->get(route('coordinator.practices.documents.download', [
        'application' => 1,
        'document' => 1,
    ]))
        ->assertRedirect(route('login'));
});

test('coordination prototype is blocked in production environment', function () {

    $coordinator = coordinationUser('coordinator');

    $application = coordinationApplication(coordinationUser());

    $document = coordinationDocument($application);

    $originalEnvironment = app()->environment();

    app()->instance('env', 'production');

    try {

        $this->actingAs($coordinator)
            ->get(route('coordinator.practices.index'))
            ->assertForbidden();

        $this->actingAs($coordinator)
            ->get(route('coordinator.practices.show', $application->id))
            ->assertForbidden();

        $this->actingAs($coordinator)
            ->get(route('coordinator.practices.documents.download', [
                'application' => $application->id,
                'document' => $document,
            ]))
            ->assertForbidden();

    } finally {

        app()->instance('env', $originalEnvironment);
    }
});
