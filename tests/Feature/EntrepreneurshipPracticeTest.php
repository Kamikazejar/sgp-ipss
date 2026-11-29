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

function entrepreneurshipStudent(string $role = 'student'): User
{
    $user = User::factory()->create([
        'name' => 'Estudiante Emprendedor',
        'email' => 'emprendimiento@estudiante.ipss.cl',
    ]);

    $user->roles()->attach(
        Role::where('name', $role)->firstOrFail()->id
    );

    return $user;
}

function entrepreneurshipPdf(string $name): UploadedFile
{
    return UploadedFile::fake()
        ->create($name, 100, 'application/pdf');
}

function entrepreneurshipData(): array
{
    return [
        'rut_estudiante' => '12345678-5',
        'carrera' => 'Ingeniería en Informática',
        'periodo_academico' => '2026-T3',
        'telefono' => '900000000',
        'direccion' => 'Calle Prueba 123',
        'comuna' => 'Santiago',

        'empresa_nombre' => 'Soluciones Digitales Demo',
        'empresa_rut' => '76123456-0',
        'empresa_giro' => 'Desarrollo de software',
        'empresa_direccion' => 'Avenida Prueba 123',
        'empresa_region' => 'Metropolitana',
        'empresa_comuna' => 'Santiago',
        'empresa_telefono' => '900000000',

        'fecha_inicio' => '2024-03-01',
        'cargo_practicante' => 'Propietario y desarrollador',
        'funciones' => 'Desarrollo de sitios web y sistemas informáticos.',

        'ficha_inscripcion' => entrepreneurshipPdf('ficha.pdf'),
        'rtm_inicial' => entrepreneurshipPdf('rtm.pdf'),
        'carpeta_tributaria' => entrepreneurshipPdf('carpeta.pdf'),
        'antecedentes_emprendimiento' => entrepreneurshipPdf('antecedentes.pdf'),
    ];
}

test('student can submit an entrepreneurship application', function () {
    $user = entrepreneurshipStudent();

    $this->actingAs($user)
        ->post(
            route('student.practices.entrepreneurship.store'),
            entrepreneurshipData()
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('student.practices.create', [
                'modality' => 'entrepreneurship',
            ])
        )
        ->assertSessionHas('practice_success');

    $application = PracticeApplication::firstOrFail();

    $this->assertDatabaseHas('solicitudes_practica', [
        'id' => $application->id,
        'user_id' => $user->id,
        'modalidad_id' => PracticeModality::where(
            'codigo', 'entrepreneurship'
        )->value('id'),
        'estado_id' => PracticeStatus::where(
            'codigo', 'received'
        )->value('id'),
    ]);

    $this->assertDatabaseHas('antecedentes_practica', [
        'solicitud_id' => $application->id,
        'empresa_nombre' => 'Soluciones Digitales Demo',
        'supervisor_nombre' => null,
        'fecha_termino' => null,
    ]);

    $documents = DB::table('documentos_solicitud')
        ->where('solicitud_id', $application->id)
        ->get();

    expect($documents)->toHaveCount(4);

    foreach ([
        'ficha_inscripcion',
        'rtm_inicial',
        'carpeta_tributaria',
        'antecedentes_emprendimiento',
    ] as $type) {
        $this->assertDatabaseHas('documentos_solicitud', [
            'solicitud_id' => $application->id,
            'tipo' => $type,
        ]);
    }

    foreach ($documents as $document) {
        Storage::disk('local')->assertExists($document->ruta);
    }
});

test('entrepreneurship requires all mandatory documents', function (string $field) {
    $user = entrepreneurshipStudent();

    $data = entrepreneurshipData();

    unset($data[$field]);

    $this->actingAs($user)
        ->post(
            route('student.practices.entrepreneurship.store'),
            $data
        )
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('solicitudes_practica', 0);
    $this->assertDatabaseCount('antecedentes_practica', 0);
    $this->assertDatabaseCount('documentos_solicitud', 0);

})->with([
    'ficha_inscripcion',
    'rtm_inicial',
    'carpeta_tributaria',
    'antecedentes_emprendimiento',
]);

test('entrepreneurship rejects future activity start dates', function () {
    $user = entrepreneurshipStudent();

    $data = entrepreneurshipData();

    $data['fecha_inicio'] = now()->addDay()->format('Y-m-d');

    $this->actingAs($user)
        ->post(
            route('student.practices.entrepreneurship.store'),
            $data
        )
        ->assertSessionHasErrors('fecha_inicio');

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('entrepreneurship rejects documents other than PDF', function () {
    $user = entrepreneurshipStudent();

    $data = entrepreneurshipData();

    $data['carpeta_tributaria'] = UploadedFile::fake()
        ->create('carpeta.txt', 100, 'text/plain');

    $this->actingAs($user)
        ->post(
            route('student.practices.entrepreneurship.store'),
            $data
        )
        ->assertSessionHasErrors('carpeta_tributaria');

    $this->assertDatabaseCount('solicitudes_practica', 0);
    $this->assertDatabaseCount('documentos_solicitud', 0);
});

test('entrepreneurship applications are restricted to students', function (string $role) {
    $user = entrepreneurshipStudent($role);

    $this->actingAs($user)
        ->post(
            route('student.practices.entrepreneurship.store'),
            entrepreneurshipData()
        )
        ->assertForbidden();

    $this->assertDatabaseCount('solicitudes_practica', 0);

})->with([
    'coordinator',
    'director',
]);

test('guests cannot submit entrepreneurship applications', function () {
    $this->post(
        route('student.practices.entrepreneurship.store'),
        entrepreneurshipData()
    )->assertRedirect(route('login'));

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('inactive entrepreneurship modality cannot receive applications', function () {
    $user = entrepreneurshipStudent();

    PracticeModality::where('codigo', 'entrepreneurship')
        ->update(['activa' => false]);

    $this->actingAs($user)
        ->post(
            route('student.practices.entrepreneurship.store'),
            entrepreneurshipData()
        )
        ->assertNotFound();

    $this->assertDatabaseCount('solicitudes_practica', 0);
});
