<?php

namespace App\Http\Requests;

use App\Models\Solicitud;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Botones del recuadro «Estado» de la solicitud (PracticeStatusController). Antes de validar
 * nada, busca la solicitud entre las de las carreras a cargo de quien pide: las demás dan 404,
 * igual que al verlas. «Tomar en revisión» no pide datos; las ventanas de corrección, rechazo
 * y aprobación agregan sus reglas en las clases hijas.
 */
class SolicitudACargoRequest extends FormRequest
{
    private ?Solicitud $solicitud = null;

    public function authorize(): bool
    {
        return true; // La ruta ya exige la casilla; la carrera se revisa al buscar la solicitud.
    }

    public function solicitud(): Solicitud
    {
        return $this->solicitud ??= Solicitud::aCargoDe($this->user())
            ->with(['estudiante.usuario', 'modalidad'])
            ->findOrFail($this->route('solicitud'));
    }

    protected function prepareForValidation(): void
    {
        $this->solicitud();
    }

    public function rules(): array
    {
        return [];
    }
}
