<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
    private const CASILLAS_NO_VALIDAS = 'Las casillas enviadas no son válidas. Recarga la página e inténtalo de nuevo.';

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

    public function updatePermissions(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'roles' => ['required', 'array'],
            'roles.*' => ['integer'],
            'permisos' => ['nullable', 'array'],
            'permisos.*' => ['array'],
            'permisos.*.*' => ['string', Rule::in(array_keys(Permiso::CATALOGO))],
        ], [
            // Solo pasa si alguien altera el formulario: un único aviso general.
            'required' => self::CASILLAS_NO_VALIDAS,
            'array' => self::CASILLAS_NO_VALIDAS,
            'integer' => self::CASILLAS_NO_VALIDAS,
            'string' => self::CASILLAS_NO_VALIDAS,
            'in' => self::CASILLAS_NO_VALIDAS,
        ]);

        // Solo los roles que estaban en la pantalla: si otro administrador creó uno
        // mientras tanto, sus casillas no se tocan.
        $roles = Rol::conCasillas()->with('permisos')->whereIn('id', $datos['roles'])->orderBy('id')->get();
        $marcados = $roles->mapWithKeys(fn (Rol $rol) => [
            $rol->id => array_values(array_unique($datos['permisos'][$rol->id] ?? [])),
        ]);

        $this->exigirNecesarios($roles, $marcados);

        $idsPermisos = Permiso::pluck('id', 'nombre');
        $cambios = [];

        DB::transaction(function () use ($roles, $marcados, $idsPermisos, &$cambios) {
            foreach ($roles as $rol) {
                $antes = $rol->permisos->pluck('nombre')->sort()->values()->all();
                $despues = collect($marcados[$rol->id])->intersect($idsPermisos->keys())->sort()->values()->all();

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

    public function store(Request $request): RedirectResponse
    {
        $request->validate(
            ['nombre' => ['required', 'string', 'max:60']],
            [
                'nombre.required' => 'Escribe el nombre del rol.',
                'nombre.string' => 'Escribe el nombre del rol.',
                'nombre.max' => 'El nombre del rol no puede superar 60 caracteres.',
            ],
        );

        $nombre = Str::squish($request->input('nombre'));
        // Código interno: «Secretaría académica» → secretaria_academica.
        $codigo = Str::slug($nombre, '_');

        if ($codigo === '') {
            throw ValidationException::withMessages(['nombre' => 'El nombre del rol debe tener letras o números.']);
        }

        if (Rol::where('nombre', $codigo)->orWhere('descripcion', $nombre)->exists()) {
            throw ValidationException::withMessages(['nombre' => "Ya existe un rol llamado «{$nombre}»."]);
        }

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

    /**
     * Un permiso que solo sirve junto con otro (Permiso::REQUIERE) no se guarda solo.
     *
     * @param  Collection<int, Rol>  $roles
     * @param  Collection<int, list<string>>  $marcados
     */
    private function exigirNecesarios(Collection $roles, Collection $marcados): void
    {
        $errores = [];

        foreach ($roles as $rol) {
            foreach (Permiso::REQUIERE as $permiso => $necesario) {
                if (in_array($permiso, $marcados[$rol->id], true) && ! in_array($necesario, $marcados[$rol->id], true)) {
                    $errores[] = "«{$rol->descripcion}»: «".Permiso::CATALOGO[$permiso]
                        .'» necesita también «'.Permiso::CATALOGO[$necesario].'».';
                }
            }
        }

        if ($errores !== []) {
            throw ValidationException::withMessages(['permisos' => $errores]);
        }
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
