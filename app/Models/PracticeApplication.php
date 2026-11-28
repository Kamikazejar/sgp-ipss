<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PracticeApplication extends Model
{
    protected $table = 'solicitudes_practica';

    protected $fillable = [
        'user_id',
        'modalidad_id',
        'estado_id',
        'nombre_estudiante',
        'rut_estudiante',
        'correo_estudiante',
        'carrera',
        'periodo_academico',
        'telefono',
        'direccion',
        'comuna',
        'fecha_envio',
    ];

    protected function casts(): array
    {
        return [
            'fecha_envio' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function modality(): BelongsTo
    {
        return $this->belongsTo(
            PracticeModality::class,
            'modalidad_id'
        );
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(
            PracticeStatus::class,
            'estado_id'
        );
    }

    public function background(): HasOne
    {
        return $this->hasOne(
            PracticeBackground::class,
            'solicitud_id'
        );
    }
}
