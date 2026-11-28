<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PracticeBackground extends Model
{
    protected $table = 'antecedentes_practica';

    protected $fillable = [
        'solicitud_id',
        'empresa_nombre',
        'empresa_rut',
        'empresa_giro',
        'empresa_direccion',
        'empresa_region',
        'empresa_comuna',
        'empresa_telefono',
        'supervisor_nombre',
        'supervisor_cargo',
        'supervisor_departamento',
        'supervisor_telefono',
        'supervisor_celular',
        'supervisor_correo',
        'cargo_practicante',
        'fecha_inicio',
        'fecha_termino',
        'contrato_indefinido',
        'horario',
        'funciones',
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_termino' => 'date',
            'contrato_indefinido' => 'boolean',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(
            PracticeApplication::class,
            'solicitud_id'
        );
    }
}
