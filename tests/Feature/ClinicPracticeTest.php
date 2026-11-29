<?php

use App\Models\PracticeApplication;
use App\Models\PracticeModality;
use App\Models\PracticeStatus;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PracticeCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->seed(PracticeCatalogSeeder::class);

    Storage::fake('local');
});

function clinicStudent(string $role = 'student'): User
{
    $user = User::factory()->create([
        'name' => 'Estudiante Clinica Tecnologica',
        'email' => 'clinica@estudiante.ipss.cl',
    ]);

    $user->roles()->attach(
        Role::where('name', $role)->firstOrFail()->id
    );

    return $user;
}

function clinicData(): array
{
    return [
        'rut_estudiante' => '12345678-5',
        'carrera' => 'Ingeniería en Informática',
        'periodo_academico' => '2026-T3',
        'telefono' => '900000000',
        'direccion' => 'Calle Prueba 123',
        'comuna' => 'Santiago',
    ];
}

test('student can submit a simplified clinic application', function () {
    $user = clinicStudent();

    $this->actingAs($user)
        ->post(
            route('student.practices.clinic.store'),
            clinicData()
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('student.practices.create', [
                'modality' => 'clinic',
            ])
        )
        ->assertSessionHas('practice_success');

    $application = PracticeApplication::firstOrFail();

    $this->assertDatabaseHas('solicitudes_practica', [
        'id' => $application->id,
        'user_id' => $user->id,
        'modalidad_id' => PracticeModality::where(
            'codigo', 'clinic'
        )->value('id'),
        'estado_id' => PracticeStatus::where(
            'codigo', 'received'
        )->value('id'),
    ]);

    $this->assertDatabaseCount('solicitudes_practica', 1);
    $this->assertDatabaseCount('antecedentes_practica', 0);
    $this->assertDatabaseCount('documentos_solicitud', 0);
});

test('clinic form does not display employment fields', function () {
    $user = clinicStudent();

    $this->actingAs($user)
        ->get(route('student.practices.create', [
            'modality' => 'clinic',
        ]))
        ->assertOk()
        ->assertSee('Inscripción en Clínica Tecnológica')
        ->assertDontSee('name="empresa_nombre"', false)
        ->assertDontSee('name="supervisor_nombre"', false)
        ->assertDontSee('name="funciones"', false);
});

test('clinic application requires general student data', function (string $field) {
    $user = clinicStudent();

    $data = clinicData();

    unset($data[$field]);

    $this->actingAs($user)
        ->post(
            route('student.practices.clinic.store'),
            $data
        )
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('solicitudes_practica', 0);

})->with([
    'rut_estudiante',
    'carrera',
    'periodo_academico',
    'telefono',
    'direccion',
    'comuna',
]);

test('clinic ignores unrelated employment data', function () {
    $user = clinicStudent();

    $data = clinicData();

    $data['empresa_nombre'] = 'Empresa no solicitada';
    $data['supervisor_nombre'] = 'Supervisor no solicitado';
    $data['funciones'] = 'Funciones no solicitadas';

    $this->actingAs($user)
        ->post(
            route('student.practices.clinic.store'),
            $data
        )
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('solicitudes_practica', 1);
    $this->assertDatabaseCount('antecedentes_practica', 0);
});

test('clinic applications are restricted to students', function (string $role) {
    $user = clinicStudent($role);

    $this->actingAs($user)
        ->post(
            route('student.practices.clinic.store'),
            clinicData()
        )
        ->assertForbidden();

    $this->assertDatabaseCount('solicitudes_practica', 0);

})->with([
    'coordinator',
    'director',
]);

test('guests cannot submit clinic applications', function () {
    $this->post(
        route('student.practices.clinic.store'),
        clinicData()
    )->assertRedirect(route('login'));

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('inactive clinic modality cannot receive applications', function () {
    $user = clinicStudent();

    PracticeModality::where('codigo', 'clinic')
        ->update(['activa' => false]);

    $this->actingAs($user)
        ->post(
            route('student.practices.clinic.store'),
            clinicData()
        )
        ->assertNotFound();

    $this->assertDatabaseCount('solicitudes_practica', 0);
});
