<?php

namespace App\Models;

use Database\Factories\UsuarioFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'microsoft_id',
    'password',
    'email',
    'nombre',
    'apellido_paterno',
    'apellido_materno',
    'activo',
    'ultimo_acceso',
])]
#[Hidden(['microsoft_id', 'password'])]
class Usuario extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, Notifiable;

    /** Correo de los funcionarios. El de estudiantes (@estudiante.ipss.cl) no termina así. */
    public const DOMINIO_FUNCIONARIOS = '@ipss.cl';

    protected $table = 'usuarios';

    /**
     * La tabla no tiene columna remember_token (login con Entra ID).
     */
    protected $rememberTokenName = '';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activo' => 'boolean',
            'ultimo_acceso' => 'datetime',
        ];
    }

    /**
     * Idioma de los correos (avisos, recuperar contraseña): los textos de la plantilla
     * de Laravel se traducen en lang/es.json.
     */
    public function preferredLocale(): string
    {
        return 'es';
    }

    /**
     * Nombre y apellidos, como se muestra en solicitudes y listados.
     */
    protected function nombreCompleto(): Attribute
    {
        return Attribute::get(fn () => trim(implode(' ', array_filter([
            $this->nombre,
            $this->apellido_paterno,
            $this->apellido_materno,
        ]))));
    }

    /**
     * Si el usuario entra con correo y contraseña (login local de la demo).
     * Los que entren con Microsoft (Entra ID) tendrán password NULL, y para
     * ellos se ocultan las opciones de contraseña, como "Cambiar contraseña".
     */
    public function tieneContrasenaLocal(): bool
    {
        return $this->password !== null;
    }

    /**
     * Si la persona nunca entró (ultimo_acceso se marca en cada ingreso). Mientras
     * tanto se puede corregir su nombre y su contraseña inicial, por si quedaron mal.
     */
    public function nuncaHaIngresado(): bool
    {
        return $this->ultimo_acceso === null;
    }

    /** Cuentas con algún rol que no es el de estudiante: director, coordinador, administrador... */
    public function scopeFuncionarios(Builder $query): Builder
    {
        return $query->whereHas('roles', fn (Builder $roles) => $roles->where('nombre', '!=', Rol::ESTUDIANTE));
    }

    /** Cuentas con el rol de estudiante (hayan completado o no su perfil). */
    public function scopeEstudiantes(Builder $query): Builder
    {
        return $query->whereHas('roles', fn (Builder $roles) => $roles->where('nombre', Rol::ESTUDIANTE));
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_usuario', 'usuario_id', 'rol_id')
            ->withPivot('asignado_en');
    }

    /**
     * Roles con sus permisos, cargados una sola vez por petición: las vistas y las
     * rutas preguntan varias veces por el mismo usuario.
     */
    private function rolesConPermisos(): Collection
    {
        return $this->loadMissing('roles.permisos')->roles;
    }

    public function tieneRol(string $rol): bool
    {
        return $this->rolesConPermisos()->contains('nombre', $rol);
    }

    public function esAdministrador(): bool
    {
        return $this->tieneRol(Rol::ADMINISTRADOR);
    }

    /** Director, coordinador, administrador o cualquier rol que no sea el de estudiante. */
    public function esFuncionario(): bool
    {
        return $this->rolesConPermisos()->contains(fn (Rol $rol) => $rol->nombre !== Rol::ESTUDIANTE);
    }

    /**
     * Si alguno de sus roles tiene el permiso (usuario → rol_usuario → roles →
     * permiso_rol → permisos). El administrador los tiene todos, fijos aquí y no
     * en la tabla: así nunca se queda sin acceso por desmarcar una casilla.
     */
    public function tienePermiso(string $permiso): bool
    {
        if ($this->esAdministrador()) {
            return true;
        }

        return $this->rolesConPermisos()
            ->contains(fn (Rol $rol) => $rol->permisos->contains('nombre', $permiso));
    }

    /**
     * Nombres de los permisos de todos sus roles. El administrador, todos.
     *
     * @return list<string>
     */
    public function nombresDePermisos(): array
    {
        if ($this->esAdministrador()) {
            return array_keys(Permiso::CATALOGO);
        }

        return $this->rolesConPermisos()
            ->flatMap(fn (Rol $rol) => $rol->permisos->pluck('nombre'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Ficha académica. Es null mientras el estudiante no complete su perfil.
     */
    public function estudiante(): HasOne
    {
        return $this->hasOne(Estudiante::class, 'usuario_id');
    }

    /**
     * Carreras de las que el usuario es director o coordinador (responsables_carrera).
     */
    public function carrerasACargo(): BelongsToMany
    {
        return $this->belongsToMany(Carrera::class, 'responsables_carrera', 'usuario_id', 'carrera_id')
            ->withPivot('cargo');
    }
}
