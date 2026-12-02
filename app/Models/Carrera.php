<?php

namespace App\Models;

use Database\Factories\CarreraFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Carrera extends Model
{
    /** @use HasFactory<CarreraFactory> */
    use HasFactory;

    protected $table = 'carreras';

    protected $fillable = [
        'codigo',
        'nombre',
        'activa',
        'otorga_titulo_intermedio',
    ];

    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
            'otorga_titulo_intermedio' => 'boolean',
        ];
    }

    public function estudiantes(): HasMany
    {
        return $this->hasMany(Estudiante::class, 'carrera_id');
    }

    /**
     * Directores y coordinadores a cargo de la carrera.
     */
    public function responsables(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'responsables_carrera', 'carrera_id', 'usuario_id')
            ->withPivot('cargo');
    }
}
