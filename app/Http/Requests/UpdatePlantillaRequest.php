<?php

namespace App\Http\Requests;

/** Subir o reemplazar la plantilla desde el recuadro de un documento. */
class UpdatePlantillaRequest extends PlantillaRequest
{
    protected function recuadro(): string
    {
        return $this->route('tipo')->codigo;
    }

    /** La carta y los demás documentos que genera la plataforma no tienen plantilla. */
    protected function prepareForValidation(): void
    {
        abort_if($this->route('tipo')->generado_por_sistema, 404);
    }

    public function rules(): array
    {
        return ['plantilla' => $this->reglasDelArchivo()];
    }
}
