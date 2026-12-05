<?php

namespace App\Models;

use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, Notifiable;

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

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_usuario', 'usuario_id', 'rol_id')
            ->withPivot('asignado_en');
    }

    public function tieneRol(string $rol): bool
    {
        return $this->roles()
            ->where('roles.nombre', $rol)
            ->exists();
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
