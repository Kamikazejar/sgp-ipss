<?php

namespace App\Support;

use App\Models\Carrera;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Qué estudiantes ve cada persona en la pantalla "Estudiantes".
 *
 * - El administrador ve a todos: también las cuentas desactivadas y a quienes aún
 *   no completan su perfil.
 * - Quien tiene la casilla estudiantes.editar (de inicio, Dirección y Coordinación)
 *   ve a los estudiantes activos de las carreras a su cargo, como sus solicitudes.
 *
 * Cualquiera de ellos puede pasar a un estudiante a otra carrera (también a una que
 * no tiene a cargo): sus solicitudes se van con él, porque se ven por su carrera.
 */
final class AlcanceEstudiantes
{
    /** @var SupportCollection<int, int>|null */
    private ?SupportCollection $idsDeSusCarreras = null;

    public function __construct(private readonly Usuario $gestor) {}

    public function esAdministrador(): bool
    {
        return $this->gestor->esAdministrador();
    }

    /**
     * Carreras del filtro de la lista: todas o las suyas.
     *
     * @return Collection<int, Carrera>
     */
    public function carrerasDelFiltro(): Collection
    {
        return $this->esAdministrador()
            ? Carrera::orderBy('nombre')->get()
            : $this->gestor->carrerasACargo()->orderBy('carreras.nombre')->get();
    }

    /** Estudiantes de la lista. */
    public function consulta(): Builder
    {
        $consulta = Usuario::estudiantes();

        if ($this->esAdministrador()) {
            return $consulta;
        }

        return $consulta->where('activo', true)
            ->whereHas('estudiante', fn (Builder $ficha) => $ficha->whereIn('carrera_id', $this->idsDeSusCarreras()));
    }

    public function puedeVer(Usuario $persona): bool
    {
        return $this->consulta()->whereKey($persona->getKey())->exists();
    }

    /** Si la carrera está a su cargo (el administrador las ve todas). */
    public function esDeSusCarreras(int $carreraId): bool
    {
        return $this->esAdministrador() || $this->idsDeSusCarreras()->contains($carreraId);
    }

    /** @return SupportCollection<int, int> */
    private function idsDeSusCarreras(): SupportCollection
    {
        return $this->idsDeSusCarreras ??= $this->gestor->carrerasACargo()->pluck('carreras.id');
    }
}
