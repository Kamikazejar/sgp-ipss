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

function restrictionStudent(): User
{
    $user = User::factory()->create();

    $user->roles()->attach(
        Role::where('name', 'student')->firstOrFail()->id
    );

    return $user;
}

function restrictionData(): array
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

function restrictionApplication(
    User $user,
    string $status = 'received',
    string $modality = 'conventional'
): PracticeApplication {
    return PracticeApplication::create([
        ...restrictionData(),
        'user_id' => $user->id,
        'nombre_estudiante' => $user->name,
        'correo_estudiante' => $user->email,
        'modalidad_id' => PracticeModality::where(
            'codigo', $modality
        )->firstOrFail()->id,
        'estado_id' => PracticeStatus::where(
            'codigo', $status
        )->firstOrFail()->id,
        'fecha_envio' => now(),
    ]);
}

test('existing application blocks new submissions depending on status', function (string $status) {
    $user = restrictionStudent();

    restrictionApplication($user, $status);

    $this->actingAs($user)
        ->post(
            route('student.practices.clinic.store'),
            restrictionData()
        )
        ->assertSessionHasErrors('solicitud');

    $this->assertDatabaseCount('solicitudes_practica', 1);
    $this->assertDatabaseCount('documentos_solicitud', 0);

})->with([
    'received',
    'under_review',
    'observed',
    'preapproved',
    'approved',
]);

test('existing application blocks all four modalities', function (string $modality) {
    $user = restrictionStudent();

    restrictionApplication($user);

    $this->actingAs($user)
        ->post(
            route('student.practices.'.$modality.'.store'),
            restrictionData()
        )
        ->assertSessionHasErrors('solicitud');

    $this->assertDatabaseCount('solicitudes_practica', 1);

})->with([
    'conventional',
    'employment',
    'entrepreneurship',
    'clinic',
]);

test('student can submit a new application after previous rejections', function () {
    $user = restrictionStudent();

    restrictionApplication($user, 'rejected', 'conventional');
    restrictionApplication($user, 'rejected', 'employment');

    $this->actingAs($user)
        ->get(route('student.practices.create', [
            'modality' => 'clinic',
        ]))
        ->assertOk()
        ->assertViewHas('hasBlockingApplication', false)
        ->assertSee('Inscripción en Clínica Tecnológica');

    $this->actingAs($user)
        ->post(
            route('student.practices.clinic.store'),
            restrictionData()
        )
        ->assertSessionHasNoErrors()
        ->assertSessionHas('practice_success');

    $this->assertDatabaseCount('solicitudes_practica', 3);

    $this->assertDatabaseHas('solicitudes_practica', [
        'user_id' => $user->id,
        'modalidad_id' => PracticeModality::where(
            'codigo', 'clinic'
        )->value('id'),
        'estado_id' => PracticeStatus::where(
            'codigo', 'received'
        )->value('id'),
    ]);
});

test('applications belonging to other students do not block enrollment', function () {
    $firstStudent = restrictionStudent();
    $secondStudent = restrictionStudent();

    restrictionApplication($firstStudent);

    $this->actingAs($secondStudent)
        ->post(
            route('student.practices.clinic.store'),
            restrictionData()
        )
        ->assertSessionHasNoErrors()
        ->assertSessionHas('practice_success');

    $this->assertDatabaseCount('solicitudes_practica', 2);

    $this->assertDatabaseHas('solicitudes_practica', [
        'user_id' => $secondStudent->id,
    ]);
});

test('a rejected application does not override an active application', function () {
    $user = restrictionStudent();

    restrictionApplication($user, 'rejected');
    restrictionApplication($user, 'under_review');

    $this->actingAs($user)
        ->post(
            route('student.practices.clinic.store'),
            restrictionData()
        )
        ->assertSessionHasErrors('solicitud');

    $this->assertDatabaseCount('solicitudes_practica', 2);
});

test('student with active application cannot see a new enrollment form', function () {
    $user = restrictionStudent();

    restrictionApplication($user);

    $this->actingAs($user)
        ->get(route('student.practices.create', [
            'modality' => 'clinic',
        ]))
        ->assertOk()
        ->assertViewHas('hasBlockingApplication', true)
        ->assertSee('Ya tienes una solicitud registrada')
        ->assertDontSee('Enviar solicitud');
});
