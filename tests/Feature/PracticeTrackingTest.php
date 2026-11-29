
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

function trackingUser(string $role = 'student'): User
{
    $user = User::factory()->create();

    $user->roles()->attach(
        Role::where('name', $role)->firstOrFail()->id
    );

    return $user;
}

function trackingApplication(
    User $user,
    string $modality = 'conventional',
    string $status = 'received'
): PracticeApplication {
    return PracticeApplication::create([
        'user_id' => $user->id,
        'modalidad_id' => PracticeModality::where(
            'codigo', $modality
        )->firstOrFail()->id,
        'estado_id' => PracticeStatus::where(
            'codigo', $status
        )->firstOrFail()->id,
        'nombre_estudiante' => $user->name,
        'correo_estudiante' => $user->email,
        'rut_estudiante' => '12345678-5',
        'carrera' => 'Ingeniería en Informática',
        'periodo_academico' => '2026-T3',
        'telefono' => '900000000',
        'direccion' => 'Calle Prueba 123',
        'comuna' => 'Santiago',
        'fecha_envio' => now(),
    ]);
}

function trackingDocument(
    PracticeApplication $application,
    bool $createFile = true
): int {
    $path = 'practice-documents/prueba-'.$application->id.'.pdf';

    $content = '%PDF-1.4 Documento ficticio de prueba';

    if ($createFile) {
        Storage::disk('local')->put($path, $content);
    }

    return DB::table('documentos_solicitud')->insertGetId([
        'solicitud_id' => $application->id,
        'tipo' => 'ficha_inscripcion',
        'nombre_original' => 'ficha-prueba.pdf',
        'ruta' => $path,
        'mime' => 'application/pdf',
        'tamano_bytes' => strlen($content),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('student can only list their own applications', function () {
    $student = trackingUser();
    $other = trackingUser();

    $first = trackingApplication($student);
    $second = trackingApplication(
        $student, 'clinic', 'rejected'
    );

    trackingApplication($other, 'employment');

    $this->actingAs($student)
        ->get(route('student.practices.index'))
        ->assertOk()
        ->assertSee('Mis solicitudes')
        ->assertSee('Recepcionado')
        ->assertSee('Rechazado')
        ->assertViewHas('applications', function ($applications) use ($first, $second) {
            return $applications->getCollection()
                ->pluck('id')
                ->sort()
                ->values()
                ->all() === [$first->id, $second->id];
        });
});

test('student without applications sees an empty state', function () {
    $student = trackingUser();

    $this->actingAs($student)
        ->get(route('student.practices.index'))
        ->assertOk()
        ->assertSee('No tienes solicitudes registradas');
});

test('student can view their application details', function () {
    $student = trackingUser();

    $application = trackingApplication(
        $student, 'conventional', 'under_review'
    );

    $application->background()->create([
        'empresa_nombre' => 'Empresa Tecnológica Demo',
        'funciones' => 'Desarrollo de software.',
    ]);

    trackingDocument($application);

    $this->actingAs($student)
        ->get(route('student.practices.show', $application->id))
        ->assertOk()
        ->assertSee($student->name)
        ->assertSee('En revisión')
        ->assertSee('Empresa Tecnológica Demo')
        ->assertSee('Desarrollo de software.')
        ->assertSee('ficha-prueba.pdf');
});

test('clinic application can be viewed without employment data', function () {
    $student = trackingUser();

    $application = trackingApplication($student, 'clinic');

    $this->actingAs($student)
        ->get(route('student.practices.show', $application->id))
        ->assertOk()
        ->assertSee('Clínica Tecnológica')
        ->assertSee('No hay documentos adjuntos')
        ->assertDontSee('Antecedentes de la práctica o actividad laboral');
});

test('student can download their own document', function () {
    $student = trackingUser();

    $application = trackingApplication($student);

    $document = trackingDocument($application);

    $response = $this->actingAs($student)
        ->get(route('student.practices.documents.download', [
            'application' => $application->id,
            'document' => $document,
        ]));

    $response->assertOk()
        ->assertDownload('documento-'.$document.'.pdf')
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->streamedContent())
        ->toBe('%PDF-1.4 Documento ficticio de prueba');
});

test('student cannot access another student application or documents', function () {
    $student = trackingUser();
    $other = trackingUser();

    $application = trackingApplication($other);

    $document = trackingDocument($application);

    $this->actingAs($student)
        ->get(route('student.practices.show', $application->id))
        ->assertNotFound();

    $this->actingAs($student)
        ->get(route('student.practices.documents.download', [
            'application' => $application->id,
            'document' => $document,
        ]))
        ->assertNotFound();
});

test('document must belong to the requested application', function () {
    $student = trackingUser();

    $first = trackingApplication($student);
    $second = trackingApplication($student);

    $document = trackingDocument($second);

    $this->actingAs($student)
        ->get(route('student.practices.documents.download', [
            'application' => $first->id,
            'document' => $document,
        ]))
        ->assertNotFound();
});

test('missing physical documents return not found', function () {
    $student = trackingUser();

    $application = trackingApplication($student);

    $document = trackingDocument($application, false);

    $this->actingAs($student)
        ->get(route('student.practices.documents.download', [
            'application' => $application->id,
            'document' => $document,
        ]))
        ->assertNotFound();
});

test('nonexistent document returns not found', function () {
    $student = trackingUser();

    $application = trackingApplication($student);

    $this->actingAs($student)
        ->get(route('student.practices.documents.download', [
            'application' => $application->id,
            'document' => 999999,
        ]))
        ->assertNotFound();
});

test('nonexistent application returns not found', function () {
    $student = trackingUser();

    $this->actingAs($student)
        ->get(route('student.practices.show', 999999))
        ->assertNotFound();
});

test('other roles cannot access student tracking routes', function (string $role) {
    $user = trackingUser($role);

    $student = trackingUser();

    $application = trackingApplication($student);

    $document = trackingDocument($application);

    $this->actingAs($user)
        ->get(route('student.practices.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('student.practices.show', $application->id))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('student.practices.documents.download', [
            'application' => $application->id,
            'document' => $document,
        ]))
        ->assertForbidden();

})->with([
    'coordinator',
    'director',
]);

test('guests cannot access student tracking routes', function () {
    $this->get(route('student.practices.index'))
        ->assertRedirect(route('login'));

    $this->get(route('student.practices.show', 1))
        ->assertRedirect(route('login'));

    $this->get(route('student.practices.documents.download', [
        'application' => 1,
        'document' => 1,
    ]))
        ->assertRedirect(route('login'));
});
