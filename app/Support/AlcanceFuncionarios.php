<?php

namespace App\Support;

use App\Models\Carrera;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\ValidationException;

/**
 * Qué funcionarios ve y cambia cada persona en la pantalla "Funcionarios".
 *
 * - El administrador ve a todos, también los desactivados. Asigna cualquier rol
 *   (incluido el de administrador) y cualquier carrera activa.
 * - Quien tiene la casilla funcionarios.gestionar (de inicio, Dirección) ve a los
 *   funcionarios activos de sus carreras, sin los administradores. Asigna solo sus
 *   carreras y solo roles cuyos permisos ya tiene, y no cambia a quien tenga
 *   permisos que él no tiene: nadie da más acceso del que tiene.
 * - Nadie cambia sus propios roles ni carreras: así nadie se da más acceso ni se
 *   lo quita por error.
 * - Los roles valen para todas las carreras de la persona (no hay roles por
 *   carrera). Si la persona también está a cargo de carreras ajenas, quien no es
 *   administrador no le cambia los roles, porque el cambio también valdría allí;
 *   sí le cambia sus propias carreras.
 */
final class AlcanceFuncionarios
{
    /** @var Collection<int, Rol>|null */
    private ?Collection $roles = null;

    /** @var Collection<int, Carrera>|null */
    private ?Collection $carreras = null;

    /** @var SupportCollection<int, int>|null */
    private ?SupportCollection $idsDeSusCarreras = null;

    public function __construct(private readonly Usuario $gestor) {}

    public function esAdministrador(): bool
    {
        return $this->gestor->esAdministrador();
    }

    /**
     * Roles que puede marcar, en el orden en que se muestran (el de administrador al final).
     *
     * @return Collection<int, Rol>
     */
    public function rolesAsignables(): Collection
    {
        if ($this->roles !== null) {
            return $this->roles;
        }

        if ($this->esAdministrador()) {
            return $this->roles = Rol::where('nombre', '!=', Rol::ESTUDIANTE)
                ->orderByRaw('nombre = ?', [Rol::ADMINISTRADOR])
                ->orderBy('id')
                ->get();
        }

        $suyos = $this->gestor->nombresDePermisos();

        return $this->roles = Rol::conCasillas()->with('permisos')->orderBy('id')->get()
            ->filter(fn (Rol $rol) => $rol->permisos->pluck('nombre')->diff($suyos)->isEmpty())
            ->values();
    }

    /**
     * Carreras que puede marcar: todas las activas o, si no es administrador, las suyas.
     *
     * @return Collection<int, Carrera>
     */
    public function carrerasAsignables(): Collection
    {
        if ($this->carreras !== null) {
            return $this->carreras;
        }

        $consulta = $this->esAdministrador() ? Carrera::query() : $this->gestor->carrerasACargo();

        return $this->carreras = $consulta->where('carreras.activa', true)->orderBy('carreras.nombre')->get();
    }

    /** Funcionarios de la lista. */
    public function consulta(): Builder
    {
        $consulta = Usuario::funcionarios();

        if ($this->esAdministrador()) {
            return $consulta;
        }

        return $consulta->where('activo', true)
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('nombre', Rol::ADMINISTRADOR))
            ->whereHas('carrerasACargo', fn (Builder $carreras) => $carreras->whereIn('carreras.id', $this->idsDeSusCarreras()));
    }

    public function puedeVer(Usuario $persona): bool
    {
        return $this->consulta()->whereKey($persona->getKey())->exists();
    }

    /** Si puede cambiar sus roles y carreras (siempre que lo vea en la lista). */
    public function puedeEditar(Usuario $persona): bool
    {
        return $this->motivoSinEdicion($persona) === null;
    }

    /** Para editarlo: a quien no ve, 404 (no se revela que existe); a quien no puede cambiar, 403 con el motivo. */
    public function exigirEditable(Usuario $persona): void
    {
        abort_unless($this->puedeVer($persona), 404);
        abort_unless($this->puedeEditar($persona), 403, $this->motivoSinEdicion($persona) ?? '');
    }

    /** Por qué no puede cambiarlo, para mostrarlo en la lista; null si puede. */
    public function motivoSinEdicion(Usuario $persona): ?string
    {
        if ($persona->is($this->gestor)) {
            return 'Tu cuenta: tus roles y carreras los cambia otra persona.';
        }

        if ($this->esAdministrador()) {
            return null;
        }

        return array_diff($persona->nombresDePermisos(), $this->gestor->nombresDePermisos()) === []
            ? null
            : 'Tiene permisos que tú no tienes.';
    }

    /**
     * Carreras de la persona que no están a cargo de quien edita (para el administrador,
     * ninguna). Si hay alguna, quien edita no le cambia los roles: ver la nota de la clase.
     *
     * @return Collection<int, Carrera>
     */
    public function carrerasAjenas(Usuario $persona): Collection
    {
        if ($this->esAdministrador() || ! $persona->exists) {
            return new Collection;
        }

        $persona->loadMissing('carrerasACargo');

        return $persona->carrerasACargo
            ->reject(fn (Carrera $carrera) => $this->idsDeSusCarreras()->contains($carrera->id))
            ->sortBy('nombre')
            ->values();
    }

    public function puedeCambiarRoles(Usuario $persona): bool
    {
        return $this->carrerasAjenas($persona)->isEmpty();
    }

    /**
     * Ids de las carreras a cargo de quien edita, también las inactivas.
     *
     * @return SupportCollection<int, int>
     */
    private function idsDeSusCarreras(): SupportCollection
    {
        return $this->idsDeSusCarreras ??= $this->gestor->carrerasACargo()->pluck('carreras.id');
    }

    /**
     * Siempre debe quedar al menos un administrador activo. Se llama dentro de la
     * transacción que desactiva a un administrador o le quita el rol. Bloquea a todos
     * los administradores activos, en orden: si dos se desactivan el uno al otro a la
     * vez, el segundo espera al primero y ve que ya no queda otro.
     */
    public static function exigirOtroAdministradorActivo(Usuario $persona, string $campo): void
    {
        $activos = Usuario::where('activo', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('nombre', Rol::ADMINISTRADOR))
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($activos->reject(fn ($id) => (int) $id === (int) $persona->getKey())->isEmpty()) {
            throw ValidationException::withMessages([$campo => "No se puede: {$persona->nombre_completo} es el único "
                .'administrador activo y siempre debe quedar al menos uno. Primero dale el rol de administrador a otra persona.']);
        }
    }
}
