<?php

namespace App\Http\Requests;

use App\Http\Controllers\TemplateController;
use App\Models\Modalidad;
use App\Models\TipoDocumento;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Recuadro «Agregar otra plantilla»: para otro documento del formulario oficial o para uno
 * nuevo (se escribe su nombre), con las modalidades en que se pide. Las modalidades de un
 * documento del formulario oficial no se cambian aquí: esos campos no se reciben.
 */
class StorePlantillaRequest extends PlantillaRequest
{
    protected function recuadro(): string
    {
        return TemplateController::RECUADRO_AGREGAR;
    }

    public function esDelFormularioOficial(): bool
    {
        return in_array($this->input('documento'), TipoDocumento::DEL_FORMULARIO_OFICIAL, true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nombre' => Str::squish((string) $this->input('nombre')),
            'instrucciones' => Str::squish((string) $this->input('instrucciones')),
        ]);
    }

    public function rules(): array
    {
        $elegibles = TipoDocumento::paraAgregarPlantilla()->pluck('codigo')->all();
        $oficial = $this->esDelFormularioOficial();

        return [
            'documento' => ['required', 'string', Rule::in([...$elegibles, TemplateController::DOCUMENTO_NUEVO])],
            'nombre' => ['exclude_unless:documento,'.TemplateController::DOCUMENTO_NUEVO, 'required', 'string', 'max:100'],
            'modalidades' => [Rule::excludeIf($oficial), 'nullable', 'array'],
            'modalidades.*' => [Rule::excludeIf($oficial), 'string', 'distinct', Rule::in(Modalidad::activas()->pluck('codigo')->all())],
            'obligatorio' => [Rule::excludeIf($oficial), 'nullable', 'boolean'],
            'instrucciones' => [Rule::excludeIf($oficial), 'nullable', 'string', 'max:500'],
            'plantilla' => $this->reglasDelArchivo(),
        ];
    }

    public function messages(): array
    {
        return [
            'documento.required' => 'Elige para qué documento es la plantilla.',
            'documento.in' => 'Ese documento ya tiene su recuadro en esta página. Recarga la página y revísalo.',
            'nombre.required' => 'Escribe el nombre del documento.',
            'nombre.max' => 'El nombre no puede superar 100 caracteres.',
            'modalidades.*.in' => 'Una de las modalidades marcadas ya no está disponible. Recarga la página.',
            'instrucciones.max' => 'Las indicaciones no pueden superar 500 caracteres.',
        ] + parent::messages();
    }

    /**
     * Pasadas las reglas, el nombre de un documento nuevo no puede ser el de otro que ya existe.
     * La excepción es uno sin plantilla que se quitó antes: AgregarPlantilla lo reutiliza.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || $this->input('documento') !== TemplateController::DOCUMENTO_NUEVO) {
                    return;
                }

                $existente = TipoDocumento::conNombre($this->input('nombre'))->first();

                $error = match (true) {
                    $existente === null => null,
                    $existente->generado_por_sistema => 'Ese nombre es de un documento que genera la plataforma. Usa otro.',
                    $existente->tieneRecuadroFijo() || $existente->tienePlantilla() => '«'.$existente->nombre.'» ya tiene su recuadro en esta página: reemplaza ahí su plantilla.',
                    $existente->esDelFormularioOficial() => '«'.$existente->nombre.'» ya se pide en la inscripción: elígelo en «¿Para qué documento?».',
                    default => null,
                };

                if ($error) {
                    $validator->errors()->add('nombre', $error);
                }
            },
        ];
    }
}
