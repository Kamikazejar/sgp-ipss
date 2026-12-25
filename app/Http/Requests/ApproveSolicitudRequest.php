<?php

namespace App\Http\Requests;

use App\Actions\EmitirCartaPresentacion;

/**
 * Ventana «Aprobar». La convencional emite su carta al aprobar, y la carta ya no cambia: quien
 * aprueba declara que revisó los datos del estudiante y escribe el área de la práctica. Si falta
 * algo, se vuelve a abrir la ventana con los errores. Las demás modalidades no piden datos.
 */
class ApproveSolicitudRequest extends SolicitudACargoRequest
{
    public function emiteCarta(): bool
    {
        return $this->solicitud()->modalidad->requiere_seguro;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->emiteCarta()) {
            $this->merge(['area' => EmitirCartaPresentacion::limpiarArea($this->input('area'))]);
        }
    }

    public function rules(): array
    {
        if (! $this->emiteCarta()) {
            return [];
        }

        return [
            'datos_revisados' => ['accepted'],
            'area' => ['required', 'string', 'max:'.EmitirCartaPresentacion::AREA_MAX],
        ];
    }

    public function messages(): array
    {
        return [
            'datos_revisados.accepted' => 'Para aprobar, marca la casilla que declara que revisaste los datos del estudiante.',
            'area.required' => 'Escribe el área en que se realizará la práctica: aparece en la carta.',
            'area.max' => 'El área no puede superar '.EmitirCartaPresentacion::AREA_MAX.' caracteres.',
        ];
    }

    /** El área que dirá la carta; null si la modalidad no emite carta. */
    public function areaCarta(): ?string
    {
        return $this->emiteCarta() ? $this->validated('area') : null;
    }
}
