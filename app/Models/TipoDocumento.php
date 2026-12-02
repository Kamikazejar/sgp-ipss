<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TipoDocumento extends Model
{
    protected $table = 'tipos_documentos';

    protected $fillable = [
        'codigo',
        'nombre',
        'extension_permitida',
        'tamano_max_kb',
        'generado_por_sistema',
        'plantilla_ruta',
        'plantilla_nombre',
        'plantilla_actualizada_en',
        'plantilla_actualizada_por',
    ];

    protected function casts(): array
    {
        return [
            'tamano_max_kb' => 'integer',
            'generado_por_sistema' => 'boolean',
            'plantilla_actualizada_en' => 'datetime',
        ];
    }

    public function modalidades(): BelongsToMany
    {
        return $this->belongsToMany(Modalidad::class, 'modalidad_tipo_documento', 'tipo_documento_id', 'modalidad_id')
            ->withPivot('obligatorio', 'grupo_alternativo', 'orden', 'instrucciones');
    }

    public function plantillaActualizadaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'plantilla_actualizada_por');
    }
}
