<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRolRequest;
use App\Http\Requests\UpdatePermisosRequest;
use App\Models\BitacoraAuditoria;
use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pantalla "Roles y permisos" (solo el administrador): una tabla con una casilla por
 * rol y permiso. Marcar o desmarcar cambia el acceso de todas las personas con ese
 * rol apenas se guarda. También se crean roles nuevos (secretaría, tutoría...) y se
 * eliminan los que nadie tiene. Cada cambio queda en la bitácora.
 *
 * Estudiante no tiene casillas (su panel se protege por rol) y administrador tiene
 * todos los permisos fijos en el código: nunca pierde el acceso.
 */
class RolePermissionController extends Controller
{
    public function index(): View
    {
        $orden = array_flip(array_keys(Permiso::CATALOGO));

        return view('admin.roles', [
            'permisos' => Permiso::whereIn('nombre', array_keys(Permiso::CATALOGO))->get()
                ->sortBy(fn (Permiso $permiso) => $orden[$permiso->nombre])
                ->values(),
            // Los roles con casillas, por antigüedad, y el administrador al final.
            'roles' => Rol::where('nombre', '!=', Rol::ESTUDIANTE)
                ->with('permisos')
                ->withCount('usuarios')
                ->orderByRaw('nombre = ?', [Rol::ADMINISTRADOR])
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function updatePermissions(UpdatePermisosRequest $request): RedirectResponse
    {
        $roles = $request->roles();
        $idsPermisos = Permiso::pluck('id', 'nombre');
        $cambios = [];

        DB::transaction(function () use ($request, $roles, $idsPermisos, &$cambios) {
            foreach ($roles as $rol) {
                $antes = $rol->permisos->pluck('nombre')->sort()->values()->all();
                $despues = collect($request->marcados($rol))->intersect($idsPermisos->keys())->sort()->values()->all();

                if ($antes === $despues) {
                    continue;
                }

                $rol->permisos()->sync($idsPermisos->only($despues)->values());

                BitacoraAuditoria::registrar('cambiar_permisos_rol', $rol, [
                    'rol' => $rol->nombre,
                    'antes' => $antes,
                    'despues' => $despues,
                ]);

                $cambios[] = $this->describirCambio($rol, $antes, $despues);
            }
        });

        return redirect()->route('admin.roles.index')->with('roles_resultado', $cambios === []
            ? ['titulo' => 'No había cambios que guardar.', 'detalle' => []]
            : ['titulo' => 'Cambios guardados. Ya rigen para todas las personas con esos roles.', 'detalle' => $cambios]);
    }

    public function store(StoreRolRequest $request): RedirectResponse
    {
        $nombre = $request->nombre();
        $codigo = $request->codigo();

        $rol = Rol::create(['nombre' => $codigo, 'descripcion' => $nombre]);

        BitacoraAuditoria::registrar('crear_rol', $rol, ['rol' => $codigo, 'nombre' => $nombre]);

        return redirect()->route('admin.roles.index')->with('roles_resultado', [
            'titulo' => "Se creó el rol «{$nombre}», sin casillas marcadas.",
            'detalle' => ['Marca lo que puede hacer y presiona «Guardar cambios».'],
        ]);
    }

    public function destroy(int $rol): RedirectResponse
    {
        $rol = Rol::findOrFail($rol);

        if ($rol->esDelSistema()) {
            throw ValidationException::withMessages(['eliminar' => "El rol «{$rol->descripcion}» es del sistema y no se puede eliminar."]);
        }

        $personas = $rol->usuarios()->count();

        if ($personas > 0) {
            throw ValidationException::withMessages(['eliminar' => "No se puede eliminar el rol «{$rol->descripcion}»: "
                .($personas === 1 ? 'una persona lo tiene' : "{$personas} personas lo tienen")
                .'. Primero quítaselo a cada una.']);
        }

        DB::transaction(function () use ($rol) {
            BitacoraAuditoria::registrar('eliminar_rol', $rol, [
                'rol' => $rol->nombre,
                'nombre' => $rol->descripcion,
                'permisos' => $rol->permisos()->pluck('nombre')->all(),
            ]);

            $rol->permisos()->detach();
            $rol->delete();
        });

        return redirect()->route('admin.roles.index')->with('roles_resultado', [
            'titulo' => "Se eliminó el rol «{$rol->descripcion}».",
            'detalle' => [],
        ]);
    }

    /** «Coordinación académica: se agregó «…»; se quitó «…».» */
    private function describirCambio(Rol $rol, array $antes, array $despues): string
    {
        $nombres = fn (array $permisos) => Arr::join(
            array_map(fn (string $permiso) => '«'.(Permiso::CATALOGO[$permiso] ?? $permiso).'»', array_values($permisos)),
            ', ',
            ' y ',
        );

        $partes = array_filter([
            ($agregados = array_diff($despues, $antes)) ? 'se agregó '.$nombres($agregados) : null,
            ($quitados = array_diff($antes, $despues)) ? 'se quitó '.$nombres($quitados) : null,
        ]);

        return $rol->descripcion.': '.implode('; ', $partes).'.';
    }
}
