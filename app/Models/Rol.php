<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Rol del sistema (RBAC). Los permisos se asignan al rol (permiso_rol), no a la
 * persona: todos los usuarios con un rol reciben sus permisos.
 *
 * `nombre` es el código (director, secretaria_academica); `descripcion` es el nombre
 * que se muestra en pantalla (Dirección de carrera, Secretaría académica).
 */
class Rol extends Model
{
    public const ESTUDIANTE = 'estudiante';

    public const COORDINADOR = 'coordinador';

    public const DIRECTOR = 'director';

    /** Soporte: tiene todos los permisos, fijos en el código (Usuario::tienePermiso). */
    public const ADMINISTRADOR = 'administrador';

    /**
     * Roles que el código conoce por su nombre: no se pueden eliminar. Los demás los
     * crea el administrador desde "Roles y permisos" (p. ej. secretaría o tutoría).
     */
    public const DEL_SISTEMA = [self::ESTUDIANTE, self::COORDINADOR, self::DIRECTOR, self::ADMINISTRADOR];

    protected $table = 'roles';

    protected $fillable = [
        'nombre',
        'descripcion',
    ];

    public function esDelSistema(): bool
    {
        return in_array($this->nombre, self::DEL_SISTEMA, true);
    }

    /**
     * Roles cuyas casillas se pueden marcar: todos menos estudiante (es una identidad,
     * su panel se protege por rol) y administrador (tiene todo, fijo en el código).
     */
    public function scopeConCasillas(Builder $query): Builder
    {
        return $query->whereNotIn('nombre', [self::ESTUDIANTE, self::ADMINISTRADOR]);
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'rol_usuario', 'rol_id', 'usuario_id')
            ->withPivot('asignado_en');
    }

    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'permiso_rol', 'rol_id', 'permiso_id');
    }
}
