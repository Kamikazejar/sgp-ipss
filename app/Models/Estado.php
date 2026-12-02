<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Estado extends Model
{
    public const PENDIENTE_VALIDACION = 'pendiente_validacion';

    public const EN_REVISION = 'en_revision';

    public const REQUIERE_CORRECCION = 'requiere_correccion';

    public const APROBADA = 'aprobada';

    public const RECHAZADA = 'rechazada';

    protected $table = 'estados';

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

    public static function porCodigo(string $codigo): self
    {
        return static::where('codigo', $codigo)->firstOrFail();
    }
}
