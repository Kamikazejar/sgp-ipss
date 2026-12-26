<?php

use App\Models\Carrera;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\AlcanceFuncionarios;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
| Qué funcionarios ve y cambia cada persona en «Funcionarios» (app/Support/AlcanceFuncionarios;
| RF_15, RF_16): nadie da más acceso del que tiene ni cambia sus propios roles.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
});

/** Funcionario con un rol hecho a la medida (con esas casillas), a cargo de esas carreras. */
function funcionarioConCasillas(string $rol, array $permisos, string ...$carreras): Usuario
{
    $personalizado = Rol::firstOrCreate(['nombre' => $rol], ['descripcion' => 'Rol de prueba']);
    $personalizado->permisos()->sync(Permiso::whereIn('nombre', $permisos)->pluck('id'));

    $funcionario = funcionarioDe(Rol::COORDINADOR, ...$carreras);
    $funcionario->roles()->sync([$personalizado->id]);

    return $funcionario->fresh();
}

function nombresDeRoles(AlcanceFuncionarios $alcance): array
{
    return $alcance->rolesAsignables()->pluck('nombre')->all();
}

test('el administrador asigna cualquier rol menos el de estudiante, con el de administrador al final', function () {
    funcionarioConCasillas('apoyo', [Permiso::SOLICITUDES_VER], 'Ingeniería en Informática');
    $alcance = new AlcanceFuncionarios(usuarioConRol(Rol::ADMINISTRADOR));

    expect($alcance->esAdministrador())->toBeTrue()
        ->and(nombresDeRoles($alcance))->toBe([Rol::COORDINADOR, Rol::DIRECTOR, 'apoyo', Rol::ADMINISTRADOR])
        // La segunda vez no vuelve a consultar.
        ->and($alcance->rolesAsignables())->toBe($alcance->rolesAsignables());
});

test('quien no es administrador asigna solo roles cuyas casillas ya tiene', function () {
    funcionarioConCasillas('apoyo', [Permiso::SOLICITUDES_VER], 'Ingeniería en Informática');
    funcionarioConCasillas('plantillas', [Permiso::SOLICITUDES_VER, Permiso::PLANTILLAS_GESTIONAR], 'Ingeniería en Informática');

    $director = new AlcanceFuncionarios(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'));
    $coordinador = new AlcanceFuncionarios(coordinadorDe('Ingeniería en Informática'));
    $jefa = new AlcanceFuncionarios(funcionarioConCasillas('jefa', [Permiso::FUNCIONARIOS_GESTIONAR, Permiso::SOLICITUDES_VER], 'Ingeniería en Informática'));

    expect(nombresDeRoles($director))->toBe([Rol::COORDINADOR, Rol::DIRECTOR, 'apoyo', 'plantillas', 'jefa'])
        // Coordinación no tiene «funcionarios.gestionar»: no puede dar el rol de Dirección ni el de «jefa».
        ->and(nombresDeRoles($coordinador))->toBe([Rol::COORDINADOR, 'apoyo', 'plantillas'])
        ->and(nombresDeRoles($jefa))->toBe(['apoyo', 'jefa']);
});

test('el administrador asigna cualquier carrera activa; los demás, solo las suyas activas', function () {
    Carrera::where('nombre', 'Técnico en Logística')->update(['activa' => false]);
    $admin = new AlcanceFuncionarios(usuarioConRol(Rol::ADMINISTRADOR));
    $director = new AlcanceFuncionarios(funcionarioDe(Rol::DIRECTOR, 'Técnico en Logística', 'Técnico en Ciberseguridad', 'Ingeniería en Informática'));

    expect($admin->carrerasAsignables()->pluck('nombre'))->toHaveCount(Carrera::count() - 1)->not->toContain('Técnico en Logística')
        ->and($admin->carrerasAsignables()->pluck('nombre')->all())->toBe(Carrera::where('activa', true)->orderBy('nombre')->pluck('nombre')->all())
        ->and($director->carrerasAsignables()->pluck('nombre')->all())->toBe(['Ingeniería en Informática', 'Técnico en Ciberseguridad'])
        ->and($director->carrerasAsignables())->toBe($director->carrerasAsignables());
});

test('quien no es administrador ve a los funcionarios activos de sus carreras, sin los administradores', function () {
    $admin = usuarioConRol(Rol::ADMINISTRADOR);
    $directora = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática', 'Técnico en Logística');
    $deInformatica = coordinadorDe('Ingeniería en Informática');
    $deLogistica = coordinadorDe('Técnico en Logística', 'Técnico en Ciberseguridad');
    $deOtraCarrera = coordinadorDe('Técnico en Ciberseguridad');
    $desactivado = coordinadorDe('Ingeniería en Informática');
    $desactivado->update(['activo' => false]);
    $adminConCarrera = funcionarioDe(Rol::ADMINISTRADOR, 'Ingeniería en Informática');
    $estudiante = crearEstudiante()->usuario;

    $deLaDirectora = new AlcanceFuncionarios($directora);
    $delAdmin = new AlcanceFuncionarios($admin);

    expect($deLaDirectora->consulta()->orderBy('id')->pluck('id')->all())->toBe([$directora->id, $deInformatica->id, $deLogistica->id])
        ->and($deLaDirectora->puedeVer($deInformatica))->toBeTrue()
        ->and($deLaDirectora->puedeVer($deOtraCarrera))->toBeFalse()
        ->and($deLaDirectora->puedeVer($desactivado))->toBeFalse()
        ->and($deLaDirectora->puedeVer($adminConCarrera))->toBeFalse()
        // El administrador ve a todos los funcionarios, también los desactivados y los administradores.
        ->and($delAdmin->consulta()->orderBy('id')->pluck('id')->all())
        ->toBe([$admin->id, $directora->id, $deInformatica->id, $deLogistica->id, $deOtraCarrera->id, $desactivado->id, $adminConCarrera->id])
        ->and($delAdmin->puedeVer($estudiante))->toBeFalse();
});

test('nadie cambia sus propios roles ni a quien tiene casillas que él no tiene', function () {
    $admin = usuarioConRol(Rol::ADMINISTRADOR);
    $directora = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
    $otroDirector = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $jefa = funcionarioConCasillas('jefa', [Permiso::FUNCIONARIOS_GESTIONAR, Permiso::SOLICITUDES_VER], 'Ingeniería en Informática');
    $otraJefa = funcionarioConCasillas('jefa', [Permiso::FUNCIONARIOS_GESTIONAR, Permiso::SOLICITUDES_VER], 'Ingeniería en Informática');

    $suCuenta = 'Tu cuenta: tus roles y carreras los cambia otra persona.';
    $masCasillas = 'Tiene permisos que tú no tienes.';

    expect((new AlcanceFuncionarios($admin))->motivoSinEdicion($admin))->toBe($suCuenta)
        ->and((new AlcanceFuncionarios($admin))->motivoSinEdicion($directora))->toBeNull()
        ->and((new AlcanceFuncionarios($directora))->motivoSinEdicion($directora))->toBe($suCuenta)
        ->and((new AlcanceFuncionarios($directora))->puedeEditar($otroDirector))->toBeTrue()
        ->and((new AlcanceFuncionarios($directora))->puedeEditar($coordinador))->toBeTrue()
        ->and((new AlcanceFuncionarios($jefa))->motivoSinEdicion($coordinador))->toBe($masCasillas)
        ->and((new AlcanceFuncionarios($jefa))->motivoSinEdicion($otraJefa))->toBeNull()
        ->and((new AlcanceFuncionarios($coordinador))->puedeEditar($directora))->toBeFalse();
});

test('al editar: a quien no ve, 404 (no revela que existe); a quien no puede cambiar, 403 con el motivo', function () {
    $jefa = new AlcanceFuncionarios(funcionarioConCasillas('jefa', [Permiso::FUNCIONARIOS_GESTIONAR, Permiso::SOLICITUDES_VER], 'Ingeniería en Informática'));
    $deOtraCarrera = coordinadorDe('Técnico en Logística');
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $apoyo = funcionarioConCasillas('apoyo', [Permiso::SOLICITUDES_VER], 'Ingeniería en Informática');

    expect(fn () => $jefa->exigirEditable($deOtraCarrera))->toThrow(NotFoundHttpException::class);

    try {
        $jefa->exigirEditable($coordinador);
        $this->fail('Debió responder 403.');
    } catch (HttpException $error) {
        expect($error->getStatusCode())->toBe(403)
            ->and($error->getMessage())->toBe('Tiene permisos que tú no tienes.');
    }

    $jefa->exigirEditable($apoyo);
});

test('a quien también está a cargo de carreras ajenas solo le cambia las carreras, no los roles', function () {
    $directora = new AlcanceFuncionarios(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática', 'Técnico en Logística'));
    $admin = new AlcanceFuncionarios(usuarioConRol(Rol::ADMINISTRADOR));
    $conAjenas = coordinadorDe('Técnico en Marketing Digital', 'Ingeniería en Informática', 'Técnico en Ciberseguridad');
    $soloSuyas = coordinadorDe('Técnico en Logística');

    expect($directora->carrerasAjenas($conAjenas)->pluck('nombre')->all())->toBe(['Técnico en Ciberseguridad', 'Técnico en Marketing Digital'])
        ->and($directora->puedeCambiarRoles($conAjenas))->toBeFalse()
        ->and($directora->puedeCambiarRoles($soloSuyas))->toBeTrue()
        // Una persona nueva todavía no tiene carreras.
        ->and($directora->carrerasAjenas(new Usuario))->toBeEmpty()
        ->and($admin->puedeCambiarRoles($conAjenas))->toBeTrue();
});

test('siempre queda al menos un administrador activo', function () {
    $admin = usuarioConRol(Rol::ADMINISTRADOR);
    $admin->update(['nombre' => 'Rosa', 'apellido_paterno' => 'Díaz', 'apellido_materno' => 'Mora']);
    $unico = 'No se puede: Rosa Díaz Mora es el único administrador activo y siempre debe quedar al menos uno. Primero dale el rol de administrador a otra persona.';

    expect(errorDeValidacion('activo', fn () => AlcanceFuncionarios::exigirOtroAdministradorActivo($admin, 'activo')))->toBe($unico);

    $otro = usuarioConRol(Rol::ADMINISTRADOR);
    AlcanceFuncionarios::exigirOtroAdministradorActivo($admin, 'activo');
    AlcanceFuncionarios::exigirOtroAdministradorActivo($otro, 'roles');

    $otro->update(['activo' => false]);

    expect(errorDeValidacion('roles', fn () => AlcanceFuncionarios::exigirOtroAdministradorActivo($admin, 'roles')))->toBe($unico);
});
