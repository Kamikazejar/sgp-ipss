<?php

use App\Models\Carrera;
use App\Models\Rol;
use App\Support\AlcanceEstudiantes;

/*
| Qué estudiantes ve cada persona en «Estudiantes» (app/Support/AlcanceEstudiantes; RF_17):
| el administrador, todos; los demás, los activos de las carreras a su cargo.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->informatica = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();
    $this->logistica = Carrera::where('nombre', 'Técnico en Logística')->firstOrFail();
});

test('el administrador ve a todos los estudiantes, también los desactivados y los que no completan su perfil', function () {
    $activo = crearEstudiante()->usuario;
    $desactivado = crearEstudiante('Técnico en Logística')->usuario;
    $desactivado->update(['activo' => false]);
    $sinPerfil = usuarioConRol(Rol::ESTUDIANTE);
    $funcionario = coordinadorDe('Ingeniería en Informática');

    $alcance = new AlcanceEstudiantes(usuarioConRol(Rol::ADMINISTRADOR));

    expect($alcance->esAdministrador())->toBeTrue()
        ->and($alcance->consulta()->orderBy('id')->pluck('id')->all())->toBe([$activo->id, $desactivado->id, $sinPerfil->id])
        ->and($alcance->puedeVer($funcionario))->toBeFalse()
        ->and($alcance->carrerasDelFiltro()->pluck('nombre')->all())->toBe(Carrera::orderBy('nombre')->pluck('nombre')->all())
        ->and($alcance->esDeSusCarreras($this->logistica->id))->toBeTrue();
});

test('quien edita estudiantes ve a los activos de sus carreras y filtra solo por ellas', function () {
    $deInformatica = crearEstudiante()->usuario;
    $deLogistica = crearEstudiante('Técnico en Logística')->usuario;
    $desactivado = crearEstudiante()->usuario;
    $desactivado->update(['activo' => false]);
    $sinPerfil = usuarioConRol(Rol::ESTUDIANTE);

    $alcance = new AlcanceEstudiantes(coordinadorDe('Técnico en Marketing Digital', 'Ingeniería en Informática'));

    expect($alcance->esAdministrador())->toBeFalse()
        ->and($alcance->consulta()->pluck('id')->all())->toBe([$deInformatica->id])
        ->and($alcance->puedeVer($deInformatica))->toBeTrue()
        ->and($alcance->puedeVer($deLogistica))->toBeFalse()
        ->and($alcance->puedeVer($desactivado))->toBeFalse()
        ->and($alcance->puedeVer($sinPerfil))->toBeFalse()
        ->and($alcance->carrerasDelFiltro()->pluck('nombre')->all())->toBe(['Ingeniería en Informática', 'Técnico en Marketing Digital'])
        ->and($alcance->esDeSusCarreras($this->informatica->id))->toBeTrue()
        ->and($alcance->esDeSusCarreras($this->logistica->id))->toBeFalse();
});
