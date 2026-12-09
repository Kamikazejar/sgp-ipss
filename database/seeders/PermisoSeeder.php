<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;

/**
 * Copia el catálogo de permisos (Permiso::CATALOGO) a la tabla `permisos`.
 *
 * Las casillas por defecto se marcan SOLO cuando el permiso se crea. Si el seeder
 * se vuelve a correr (por ejemplo, al llegar un permiso nuevo en otra versión), no
 * vuelve a marcar lo que alguien desmarcó a propósito.
 *
 * El administrador no aparece aquí: tiene todos los permisos, fijos en el código.
 */
class PermisoSeeder extends Seeder
{
    /**
     * Demo: director y coordinador con los mismos permisos. En la versión oficial
     * el cliente puede repartirlos distinto marcando o desmarcando casillas.
     */
    private const ROLES_POR_DEFECTO = [
        Permiso::SOLICITUDES_VER => [Rol::DIRECTOR, Rol::COORDINADOR],
        Permiso::SOLICITUDES_REVISAR => [Rol::DIRECTOR, Rol::COORDINADOR],
        Permiso::SOLICITUDES_RESOLVER => [Rol::DIRECTOR, Rol::COORDINADOR],
        Permiso::FUNCIONARIOS_GESTIONAR => [Rol::DIRECTOR],
        Permiso::ESTUDIANTES_EDITAR => [Rol::DIRECTOR, Rol::COORDINADOR],
        // También Dirección: un director solo asigna roles cuyos permisos tiene
        // (AlcanceFuncionarios), así que sin esta casilla no podría registrar coordinadores.
        Permiso::PLANTILLAS_GESTIONAR => [Rol::DIRECTOR, Rol::COORDINADOR],
        Permiso::PERIODOS_GESTIONAR => [Rol::DIRECTOR, Rol::COORDINADOR],
        Permiso::EQUIPOS_GESTIONAR => [Rol::DIRECTOR, Rol::COORDINADOR],
    ];

    public function run(): void
    {
        foreach (Permiso::CATALOGO as $nombre => $descripcion) {
            $permiso = Permiso::updateOrCreate(
                ['nombre' => $nombre],
                ['descripcion' => $descripcion]
            );

            if ($permiso->wasRecentlyCreated) {
                $permiso->roles()->attach(
                    Rol::whereIn('nombre', self::ROLES_POR_DEFECTO[$nombre] ?? [])->pluck('id')
                );
            }
        }
    }
}
