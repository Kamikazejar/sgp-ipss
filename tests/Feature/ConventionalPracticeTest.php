<?php

use App\Models\PracticeApplication;
use App\Models\PracticeModality;
use App\Models\PracticeStatus;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PracticeCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->seed(PracticeCatalogSeeder::class);

    Storage::fake('local');
});

function conventionalStudent(string $role = 'student'): User
{
    $user = User::factory()->create([
        'name' => 'Estudiante de Prueba',
        'email' => 'convencional@estudiante.ipss.cl',
    ]);

    $user->roles()->attach(
        Role::where('name', $role)->firstOrFail()->id
    );

    return $user;
}

function conventionalData(): array
{
    return [
        'rut_estudiante' => '12345678-5',
        'carrera' => 'Ingeniería en Informática',
        'periodo_academico' => '2026-T3',
        'telefono' => '900000000',
        'direccion' => 'Calle Prueba 123',
        'comuna' => 'Santiago',

        'empresa_nombre' => 'Empresa Tecnológica Demo',
        'empresa_rut' => '76123456-0',
        'empresa_giro' => 'Desarrollo de software',
        'empresa_direccion' => 'Avenida Prueba 456',
        'empresa_region' => 'Metropolitana',
        'empresa_comuna' => 'Santiago',
        'empresa_telefono' => '220000000',

        'supervisor_nombre' => 'Supervisor de Prueba',
        'supervisor_cargo' => 'Jefe de Informática',
        'supervisor_departamento' => 'Tecnologías de la Información',
        'supervisor_telefono' => '900000001',
        'supervisor_celular' => null,
        'supervisor_correo' => 'supervisor@example.com',

        'cargo_practicante' => 'Desarrollador de software',
        'fecha_inicio' => '2026-12-01',
        'fecha_termino' => '2027-02-28',
        'horario' => 'Lunes a viernes de 09:00 a 18:00',
        'funciones' => 'Desarrollo y pruebas de aplicaciones web.',

        'ficha_inscripcion' => UploadedFile::fake()
            ->create('ficha.pdf', 100, 'application/pdf'),
    ];
}

test('student can submit a conventional practice application', function () {
    $user = conventionalStudent();

    $response = $this->actingAs($user)
        ->post(
            route('student.practices.conventional.store'),
            conventionalData()
        );

    $response->assertSessionHasNoErrors();

    $response->assertRedirect(
        route('student.practices.create', [
            'modality' => 'conventional',
        ])
    );

    $response->assertSessionHas('practice_success');

    $application = PracticeApplication::firstOrFail();

    expect($application->user_id)->toBe($user->id);

    $this->assertDatabaseHas('solicitudes_practica', [
        'id' => $application->id,
        'user_id' => $user->id,
        'nombre_estudiante' => $user->name,
        'correo_estudiante' => $user->email,
        'modalidad_id' => PracticeModality::where(
            'codigo', 'conventional'
        )->value('id'),
        'estado_id' => PracticeStatus::where(
            'codigo', 'received'
        )->value('id'),
    ]);

    $this->assertDatabaseHas('antecedentes_practica', [
        'solicitud_id' => $application->id,
        'empresa_nombre' => 'Empresa Tecnológica Demo',
    ]);

    $document = DB::table('documentos_solicitud')
        ->where('solicitud_id', $application->id)
        ->first();

    expect($document)->not->toBeNull();
    expect($document->tipo)->toBe('ficha_inscripcion');

    Storage::disk('local')->assertExists($document->ruta);
});

test('required fields cannot be omitted', function (string $field) {
    $user = conventionalStudent();

    $data = conventionalData();

    unset($data[$field]);

    $this->actingAs($user)
        ->post(
            route('student.practices.conventional.store'),
            $data
        )
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('solicitudes_practica', 0);
    $this->assertDatabaseCount('antecedentes_practica', 0);
    $this->assertDatabaseCount('documentos_solicitud', 0);

})->with([
    'rut_estudiante',
    'carrera',
    'empresa_nombre',
    'supervisor_nombre',
    'funciones',
    'ficha_inscripcion',
]);

test('invalid practice dates are rejected', function () {
    $user = conventionalStudent();

    $data = conventionalData();
    $data['fecha_termino'] = '2026-11-01';

    $this->actingAs($user)
        ->post(
            route('student.practices.conventional.store'),
            $data
        )
        ->assertSessionHasErrors('fecha_termino');

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('documents other than PDF are rejected', function () {
    $user = conventionalStudent();

    $data = conventionalData();

    $data['ficha_inscripcion'] = UploadedFile::fake()
        ->create('archivo.txt', 100, 'text/plain');

    $this->actingAs($user)
        ->post(
            route('student.practices.conventional.store'),
            $data
        )
        ->assertSessionHasErrors('ficha_inscripcion');

    $this->assertDatabaseCount('solicitudes_practica', 0);
    $this->assertDatabaseCount('documentos_solicitud', 0);
});

test('oversized PDF documents are rejected', function () {
    $user = conventionalStudent();

    $data = conventionalData();

    $data['ficha_inscripcion'] = UploadedFile::fake()
        ->create('archivo.pdf', 6000, 'application/pdf');

    $this->actingAs($user)
        ->post(
            route('student.practices.conventional.store'),
            $data
        )
        ->assertSessionHasErrors('ficha_inscripcion');

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('other roles cannot submit practice applications', function (string $role) {
    $user = conventionalStudent($role);

    $this->actingAs($user)
        ->post(
            route('student.practices.conventional.store'),
            conventionalData()
        )
        ->assertForbidden();

    $this->assertDatabaseCount('solicitudes_practica', 0);

})->with([
    'coordinator',
    'director',
]);

test('guests cannot submit practice applications', function () {
    $this->post(
        route('student.practices.conventional.store'),
        conventionalData()
    )->assertRedirect(route('login'));

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('inactive conventional modality cannot receive applications', function () {
    $user = conventionalStudent();

    PracticeModality::where('codigo', 'conventional')
        ->update(['activa' => false]);

    $this->actingAs($user)
        ->post(
            route('student.practices.conventional.store'),
            conventionalData()
        )
        ->assertNotFound();

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('student identity cannot be modified through submitted data', function () {
    $user = conventionalStudent();

    $data = conventionalData();

    $data['nombre_estudiante'] = 'Otro estudiante';
    $data['correo_estudiante'] = 'otro@example.com';

    $this->actingAs($user)
        ->post(
            route('student.practices.conventional.store'),
            $data
        )
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('solicitudes_practica', [
        'user_id' => $user->id,
        'nombre_estudiante' => $user->name,
        'correo_estudiante' => $user->email,
    ]);
});
