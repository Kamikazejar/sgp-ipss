<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFuncionarioRequest;
use App\Http\Requests\UpdateFuncionarioRequest;
use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\AlcanceFuncionarios;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pantalla "Funcionarios" (casilla funcionarios.gestionar; el administrador, siempre):
 * lista, registro con correo, roles, carreras y contraseña inicial (solo con
 * INGRESO_LOCAL=true), y edición de roles y carreras. Qué ve y cambia cada uno lo
 * decide App\Support\AlcanceFuncionarios. Desactivar y reactivar cuentas es solo del
 * administrador (AccountStatusController). Cada cambio queda en la bitácora.
 */
class StaffMemberController extends Controller
{
    private const POR_PAGINA = 20;

    private const ESTADOS = [
        'activos' => 'Activos',
        'desactivados' => 'Desactivados',
        'todos' => 'Todos',
    ];

    public function index(Request $request): View
    {
        $alcance = new AlcanceFuncionarios($request->user());
        $esAdministrador = $alcance->esAdministrador();

        $roles = $esAdministrador ? $alcance->rolesAsignables() : Rol::conCasillas()->orderBy('id')->get();
        $carreras = $esAdministrador
            ? Carrera::orderBy('nombre')->get()
            : $request->user()->carrerasACargo()->orderBy('carreras.nombre')->get();

        // Un filtro que no corresponde a las opciones de la pantalla se ignora.
        $filtros = [
            'buscar' => Str::limit(Str::squish((string) $request->query('buscar')), 100, ''),
            'rol' => $roles->firstWhere('id', (int) $request->query('rol'))?->id,
            'carrera' => $carreras->firstWhere('id', (int) $request->query('carrera'))?->id,
            'estado' => $esAdministrador && array_key_exists((string) $request->query('estado'), self::ESTADOS)
                ? (string) $request->query('estado')
                : 'activos',
        ];

        $funcionarios = $alcance->consulta()
            ->with(['roles.permisos', 'carrerasACargo' => fn ($consulta) => $consulta->orderBy('carreras.nombre')])
            ->when($filtros['buscar'] !== '', function (Builder $consulta) use ($filtros) {
                // Cada palabra debe aparecer en el nombre, en un apellido o en el correo.
                foreach (explode(' ', $filtros['buscar']) as $palabra) {
                    $consulta->where(fn (Builder $donde) => $donde
                        ->where('nombre', 'like', "%{$palabra}%")
                        ->orWhere('apellido_paterno', 'like', "%{$palabra}%")
                        ->orWhere('apellido_materno', 'like', "%{$palabra}%")
                        ->orWhere('email', 'like', "%{$palabra}%"));
                }
            })
            ->when($filtros['rol'], fn (Builder $consulta, int $rol) => $consulta
                ->whereHas('roles', fn (Builder $roles) => $roles->whereKey($rol)))
            ->when($filtros['carrera'], fn (Builder $consulta, int $carrera) => $consulta
                ->whereHas('carrerasACargo', fn (Builder $carreras) => $carreras->whereKey($carrera)))
            ->when($filtros['estado'] !== 'todos', fn (Builder $consulta) => $consulta
                ->where('activo', $filtros['estado'] === 'activos'))
            ->orderBy('nombre')
            ->orderBy('apellido_paterno')
            ->orderBy('id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        return view('funcionarios.index', [
            'alcance' => $alcance,
            'esAdministrador' => $esAdministrador,
            'funcionarios' => $funcionarios,
            'filtros' => $filtros,
            'roles' => $roles,
            'carreras' => $carreras,
            'estados' => self::ESTADOS,
        ]);
    }

    public function create(Request $request): View
    {
        return $this->formulario($request, new Usuario(['activo' => true]));
    }

    public function store(StoreFuncionarioRequest $request): RedirectResponse
    {
        $alcance = $request->alcance();
        $ingresoLocal = (bool) config('sgp.ingreso_local');
        $datos = $request->validated();

        $roles = $alcance->rolesAsignables()->whereIn('id', $datos['roles']);
        $carreras = $alcance->carrerasAsignables()->whereIn('id', $datos['carreras'] ?? []);

        $persona = DB::transaction(function () use ($datos, $roles, $carreras, $ingresoLocal) {
            $persona = Usuario::create([
                'email' => $datos['email'],
                ...$this->nombreNormalizado($datos),
                'password' => $ingresoLocal ? Hash::make($datos['password']) : null,
                'activo' => true,
            ]);

            $persona->roles()->attach($roles->pluck('id'));
            $persona->carrerasACargo()->attach($carreras->mapWithKeys(fn (Carrera $carrera) => [
                $carrera->id => ['cargo' => $this->cargo($roles)],
            ]));

            BitacoraAuditoria::registrar('registrar_funcionario', $persona, [
                'correo' => $persona->email,
                'roles' => $roles->pluck('nombre')->values()->all(),
                'carreras' => $carreras->pluck('nombre')->values()->all(),
            ]);

            return $persona;
        });

        return redirect()->route('staff.members.index')->with('funcionarios_resultado', [
            'titulo' => "Se registró a {$persona->nombre_completo}.",
            'detalle' => [$ingresoLocal
                ? "Ya puede ingresar con {$persona->email} y la contraseña inicial que escribiste. Podrá cambiarla en «Mi perfil»."
                : "Ingresará con su cuenta de Microsoft ({$persona->email})."],
        ]);
    }

    public function edit(Request $request, Usuario $funcionario): View
    {
        (new AlcanceFuncionarios($request->user()))->exigirEditable($funcionario);

        return $this->formulario($request, $funcionario);
    }

    /** UpdateFuncionarioRequest revisa antes que pueda editarlo (404 o 403) y valida el formulario. */
    public function update(UpdateFuncionarioRequest $request, Usuario $funcionario): RedirectResponse
    {
        $alcance = $request->alcance();
        $nombreEditable = $request->nombreEditable();
        $cambiaContrasena = $request->cambiaContrasena();
        $cambiaRoles = $request->cambiaRoles();
        $datos = $request->validated();

        // Lo que no puede asignar (roles con más permisos, carreras ajenas) se conserva.
        $roles = $cambiaRoles
            ? $funcionario->roles->diff($alcance->rolesAsignables())
                ->merge($alcance->rolesAsignables()->whereIn('id', $datos['roles'] ?? []))->sortBy('id')->values()
            : $funcionario->roles->sortBy('id')->values();
        $carrerasFijas = $funcionario->carrerasACargo->diff($alcance->carrerasAsignables());
        $carreras = $carrerasFijas->merge($alcance->carrerasAsignables()->whereIn('id', $datos['carreras'] ?? []))->sortBy('nombre')->values();

        // Contando lo que se conserva, le queda al menos un rol y, si no es administrador, una carrera.
        if ($roles->isEmpty()) {
            throw ValidationException::withMessages(['roles' => 'Marca al menos un rol.']);
        }

        if ($carreras->isEmpty() && ! $roles->contains('nombre', Rol::ADMINISTRADOR)) {
            throw ValidationException::withMessages(['carreras' => 'Marca al menos una carrera: sin carreras no verá ninguna solicitud.']);
        }

        $antes = [
            'nombre' => $funcionario->nombre_completo,
            'roles' => $funcionario->roles->sortBy('id')->pluck('descripcion')->values()->all(),
            'carreras' => $funcionario->carrerasACargo->sortBy('nombre')->pluck('nombre')->values()->all(),
        ];

        $detalle = DB::transaction(function () use ($funcionario, $datos, $roles, $carreras, $nombreEditable, $cambiaContrasena, $antes) {
            $pierdeAdministrador = $funcionario->tieneRol(Rol::ADMINISTRADOR) && ! $roles->contains('nombre', Rol::ADMINISTRADOR);

            if ($pierdeAdministrador && $funcionario->activo) {
                AlcanceFuncionarios::exigirOtroAdministradorActivo($funcionario, 'roles');
            }

            if ($nombreEditable) {
                $funcionario->fill($this->nombreNormalizado($datos));
            }

            if ($cambiaContrasena) {
                $funcionario->password = Hash::make($datos['password']);
            }

            $funcionario->save();
            $funcionario->roles()->sync($roles->pluck('id'));
            $funcionario->carrerasACargo()->sync($carreras->mapWithKeys(fn (Carrera $carrera) => [
                $carrera->id => ['cargo' => $this->cargo($roles)],
            ]));

            $despues = [
                'nombre' => $funcionario->nombre_completo,
                'roles' => $roles->pluck('descripcion')->all(),
                'carreras' => $carreras->pluck('nombre')->all(),
            ];

            $cambios = array_filter([
                'nombre' => $antes['nombre'] !== $despues['nombre'] ? ['antes' => $antes['nombre'], 'despues' => $despues['nombre']] : null,
                'roles' => $antes['roles'] !== $despues['roles'] ? ['antes' => $antes['roles'], 'despues' => $despues['roles']] : null,
                'carreras' => $antes['carreras'] !== $despues['carreras'] ? ['antes' => $antes['carreras'], 'despues' => $despues['carreras']] : null,
                'contrasena' => $cambiaContrasena ? 'contraseña inicial cambiada' : null,
            ]);

            if ($cambios !== []) {
                BitacoraAuditoria::registrar('editar_funcionario', $funcionario, ['correo' => $funcionario->email, ...$cambios]);
            }

            return $this->describirCambios($cambios);
        });

        $sigueEnLaLista = $alcance->puedeVer($funcionario);

        return redirect()->route($sigueEnLaLista ? 'staff.members.edit' : 'staff.members.index', $sigueEnLaLista ? $funcionario : [])
            ->with('funcionarios_resultado', [
                'titulo' => $detalle === []
                    ? 'No había cambios que guardar.'
                    : "Se guardaron los cambios de {$funcionario->nombre_completo}.",
                'detalle' => [
                    ...$detalle,
                    ...($sigueEnLaLista ? [] : ['Ya no está a cargo de tus carreras, así que deja de aparecer en tu lista.']),
                ],
            ]);
    }

    private function formulario(Request $request, Usuario $persona): View
    {
        $alcance = new AlcanceFuncionarios($request->user());
        $persona->loadMissing(['roles', 'carrerasACargo']);

        return view('funcionarios.formulario', [
            'persona' => $persona,
            'esAdministrador' => $alcance->esAdministrador(),
            'roles' => $alcance->rolesAsignables(),
            'carreras' => $alcance->carrerasAsignables(),
            'rolesFijos' => $persona->roles->diff($alcance->rolesAsignables()),
            'carrerasFijas' => $persona->carrerasACargo->diff($alcance->carrerasAsignables()),
            'carrerasAjenas' => $alcance->carrerasAjenas($persona),
            'ingresoLocal' => (bool) config('sgp.ingreso_local'),
        ]);
    }

    /** @return array{nombre: string, apellido_paterno: ?string, apellido_materno: ?string} */
    private function nombreNormalizado(array $datos): array
    {
        return [
            'nombre' => Str::squish($datos['nombre']),
            'apellido_paterno' => filled($datos['apellido_paterno'] ?? null) ? Str::squish($datos['apellido_paterno']) : null,
            'apellido_materno' => filled($datos['apellido_materno'] ?? null) ? Str::squish($datos['apellido_materno']) : null,
        ];
    }

    /**
     * responsables_carrera.cargo: los códigos de sus roles (sin el de administrador).
     * Hoy no decide permisos: los permisos vienen de los roles.
     */
    private function cargo($roles): string
    {
        $codigos = collect($roles)->pluck('nombre')->reject(fn (string $codigo) => $codigo === Rol::ADMINISTRADOR);

        return Str::limit($codigos->isEmpty() ? Rol::ADMINISTRADOR : $codigos->implode(', '), 255, '');
    }

    /**
     * «Roles: se agregó «…»; se quitó «…».», «Carreras: …», «Nombre corregido: …».
     *
     * @return list<string>
     */
    private function describirCambios(array $cambios): array
    {
        $nombres = fn (array $lista) => Arr::join(array_map(fn (string $valor) => "«{$valor}»", array_values($lista)), ', ', ' y ');
        $diferencia = function (string $titulo, array $cambio) use ($nombres): string {
            $partes = array_filter([
                ($agregados = array_diff($cambio['despues'], $cambio['antes'])) ? 'se agregó '.$nombres($agregados) : null,
                ($quitados = array_diff($cambio['antes'], $cambio['despues'])) ? 'se quitó '.$nombres($quitados) : null,
            ]);

            return "{$titulo}: ".implode('; ', $partes).'.';
        };

        return array_values(array_filter([
            isset($cambios['nombre']) ? "Nombre corregido: antes «{$cambios['nombre']['antes']}»." : null,
            isset($cambios['roles']) ? $diferencia('Roles', $cambios['roles']) : null,
            isset($cambios['carreras']) ? $diferencia('Carreras', $cambios['carreras']) : null,
            isset($cambios['contrasena']) ? 'Se cambió la contraseña inicial.' : null,
        ]));
    }
}
