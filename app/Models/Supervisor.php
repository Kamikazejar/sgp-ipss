<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supervisor extends Model
{
    protected $table = 'supervisores';

    protected $fillable = [
        'centro_practica_id',
        'rut',
        'nombre',
        'cargo',
        'departamento',
        'email',
        'telefono',
        'celular',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function centroPractica(): BelongsTo
    {
        return $this->belongsTo(CentroPractica::class, 'centro_practica_id');
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'supervisor_id');
    }
}
