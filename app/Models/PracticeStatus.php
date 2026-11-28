<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PracticeStatus extends Model
{
    protected $table = 'estados_solicitud';

    public $timestamps = false;

    protected $fillable = [
        'codigo',
        'nombre',
        'orden',
        'es_final',
    ];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'es_final' => 'boolean',
        ];
    }
}
