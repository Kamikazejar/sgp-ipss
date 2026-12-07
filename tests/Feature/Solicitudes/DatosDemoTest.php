<?php

use App\Models\Comuna;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Observacion;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Usuario;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    Comuna::factory()->create(['nombre' => 'Santiago']);
    Usuario::factory()->create(['email' => 'coordinacion.prueba@ipss.cl']);
    app()->detectEnvironment(fn () => 'local');

    $this->artisan('db:seed', ['--class' => DemoPracticeSeeder::class])->assertSuccessful();
});

test('los datos demo traen solicitudes de dos carreras', function () {
    $porCarrera = Solicitud::with('estudiante.carrera')->get()->countBy(fn (Solicitud $s) => $s->estudiante->carrera->nombre);

    expect($porCarrera->all())->toEqual(['Ingeniería en Informática' => 6, 'Técnico en Logística' => 2]);

    // Dirección de Informática no ve las de Logística; el administrador ve todas.
    $logistica = Solicitud::whereHas('estudiante.carrera', fn ($c) => $c->where('nombre', 'Técnico en Logística'))->first();

    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))
        ->get(route('staff.practices.show', $logistica))
        ->assertNotFound();

    $this->actingAs(usuarioConRol(Rol::ADMINISTRADOR))
        ->get(route('staff.practices.index'))
        ->assertSee('Solicitudes registradas (8)')
        ->assertSee($logistica->folio);
});

test('las clínicas demo no tienen cargo, horario ni funciones', function () {
    $clinicas = Solicitud::whereHas('modalidad', fn ($m) => $m->where('codigo', Modalidad::CLINICA))->get();

    expect($clinicas)->toHaveCount(2);

    foreach ($clinicas as $clinica) {
        expect($clinica->cargo)->toBeNull()
            ->and($clinica->horario)->toBeNull()
            ->and($clinica->descripcion_funciones)->toBeNull();
    }
});

test('las solicitudes corregidas y rechazadas traen su observación', function () {
    $observaciones = Observacion::with('solicitud.ultimoHistorial.estado')->get();

    expect($observaciones)->toHaveCount(2)
        ->and($observaciones->mapWithKeys(fn (Observacion $o) => [$o->solicitud->estado_actual->codigo => $o->tipo])->all())
        ->toEqual([
            Estado::REQUIERE_CORRECCION => Observacion::TIPO_CORRECCION,
            Estado::RECHAZADA => Observacion::TIPO_MOTIVO_RECHAZO,
        ]);
});
