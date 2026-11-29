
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

function employmentStudent(string $role = 'student'): User
{
    $user = User::factory()->create([
        'name' => 'Estudiante Experiencia Laboral',
        'email' => 'experiencia@estudiante.ipss.cl',
    ]);

    $user->roles()->attach(
        Role::where('name', $role)->firstOrFail()->id
    );

    return $user;
}

function employmentPdf(string $name): UploadedFile
{
    return UploadedFile::fake()
        ->create($name, 100, 'application/pdf');
}

function employmentData(): array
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
        'fecha_inicio' => '2024-10-01',
        'contrato_indefinido' => true,
        'horario' => 'Lunes a viernes de 09:00 a 18:00',
        'funciones' => 'Desarrollo y mantenimiento de aplicaciones web.',

        'ficha_inscripcion' => employmentPdf('ficha.pdf'),
        'rtm_inicial' => employmentPdf('rtm.pdf'),
        'certificado_antiguedad' => employmentPdf('antiguedad.pdf'),
    ];
}

test('employment application accepts either experience certificate', function (string $certificate) {
    $user = employmentStudent();

    $data = employmentData();

    unset($data['certificado_antiguedad']);

    $data[$certificate] = employmentPdf('certificado.pdf');

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            $data
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('student.practices.create', [
                'modality' => 'employment',
            ])
        )
        ->assertSessionHas('practice_success');

    $application = PracticeApplication::firstOrFail();

    $this->assertDatabaseHas('solicitudes_practica', [
        'id' => $application->id,
        'user_id' => $user->id,
        'modalidad_id' => PracticeModality::where(
            'codigo', 'employment'
        )->value('id'),
        'estado_id' => PracticeStatus::where(
            'codigo', 'received'
        )->value('id'),
    ]);

    $this->assertDatabaseHas('antecedentes_practica', [
        'solicitud_id' => $application->id,
        'contrato_indefinido' => true,
        'fecha_termino' => null,
    ]);

    $documents = DB::table('documentos_solicitud')
        ->where('solicitud_id', $application->id)
        ->get();

    expect($documents)->toHaveCount(3);

    $this->assertDatabaseHas('documentos_solicitud', [
        'solicitud_id' => $application->id,
        'tipo' => $certificate,
    ]);

    foreach ($documents as $document) {
        Storage::disk('local')->assertExists($document->ruta);
    }

})->with([
    'certificado_antiguedad',
    'certificado_cotizaciones',
]);

test('employment application accepts both certificates', function () {
    $user = employmentStudent();

    $data = employmentData();

    $data['certificado_cotizaciones'] =
        employmentPdf('cotizaciones.pdf');

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            $data
        )
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('solicitudes_practica', 1);
    $this->assertDatabaseCount('documentos_solicitud', 4);
});

test('employment application requires an experience certificate', function () {
    $user = employmentStudent();

    $data = employmentData();

    unset($data['certificado_antiguedad']);

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            $data
        )
        ->assertSessionHasErrors([
            'certificado_antiguedad',
            'certificado_cotizaciones',
        ]);

    $this->assertDatabaseCount('solicitudes_practica', 0);
    $this->assertDatabaseCount('documentos_solicitud', 0);
});

test('employment application requires mandatory documents', function (string $field) {
    $user = employmentStudent();

    $data = employmentData();

    unset($data[$field]);

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            $data
        )
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('solicitudes_practica', 0);
    $this->assertDatabaseCount('documentos_solicitud', 0);

})->with([
    'ficha_inscripcion',
    'rtm_inicial',
]);

test('employment application accepts a fixed term contract', function () {
    $user = employmentStudent();

    $data = employmentData();

    $data['contrato_indefinido'] = false;
    $data['fecha_termino'] = '2027-12-31';

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            $data
        )
        ->assertSessionHasNoErrors();

    $application = PracticeApplication::firstOrFail();

    $background = $application->background;

    expect($background->contrato_indefinido)->toBeFalse();

    expect($background->fecha_termino->format('Y-m-d'))
        ->toBe('2027-12-31');
});

test('fixed term contracts require an end date', function () {
    $user = employmentStudent();

    $data = employmentData();

    $data['contrato_indefinido'] = false;

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            $data
        )
        ->assertSessionHasErrors('fecha_termino');

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('employment application rejects invalid contract dates', function () {
    $user = employmentStudent();

    $data = employmentData();

    $data['contrato_indefinido'] = false;
    $data['fecha_termino'] = '2023-01-01';

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            $data
        )
        ->assertSessionHasErrors('fecha_termino');

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('employment application rejects non PDF certificates', function () {
    $user = employmentStudent();

    $data = employmentData();

    $data['certificado_antiguedad'] = UploadedFile::fake()
        ->create('certificado.txt', 100, 'text/plain');

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            $data
        )
        ->assertSessionHasErrors('certificado_antiguedad');

    $this->assertDatabaseCount('solicitudes_practica', 0);
    $this->assertDatabaseCount('documentos_solicitud', 0);
});

test('employment applications are restricted to students', function (string $role) {
    $user = employmentStudent($role);

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            employmentData()
        )
        ->assertForbidden();

    $this->assertDatabaseCount('solicitudes_practica', 0);

})->with([
    'coordinator',
    'director',
]);

test('guests cannot submit employment applications', function () {
    $this->post(
        route('student.practices.employment.store'),
        employmentData()
    )->assertRedirect(route('login'));

    $this->assertDatabaseCount('solicitudes_practica', 0);
});

test('inactive employment modality cannot receive applications', function () {
    $user = employmentStudent();

    PracticeModality::where('codigo', 'employment')
        ->update(['activa' => false]);

    $this->actingAs($user)
        ->post(
            route('student.practices.employment.store'),
            employmentData()
        )
        ->assertNotFound();

    $this->assertDatabaseCount('solicitudes_practica', 0);
});
