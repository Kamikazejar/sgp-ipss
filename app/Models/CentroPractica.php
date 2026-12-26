<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CentroPractica extends Model
{
    protected $table = 'centros_practica';

    protected $fillable = [
        'rut_empresa',
        'razon_social',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function supervisores(): HasMany
    {
        return $this->hasMany(Supervisor::class, 'centro_practica_id');
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'centro_practica_id');
    }
}
