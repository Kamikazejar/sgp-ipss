<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PracticeModality extends Model
{
    protected $table = 'modalidades_practica';

    public $timestamps = false;

    protected $fillable = [
        'codigo',
        'nombre',
        'horas_requeridas',
        'activa',
    ];

    protected function casts(): array
    {
        return [
            'horas_requeridas' => 'integer',
            'activa' => 'boolean',
        ];
    }
}
