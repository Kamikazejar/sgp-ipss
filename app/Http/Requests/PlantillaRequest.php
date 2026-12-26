<?php

namespace App\Http\Requests;

use App\Models\TipoDocumento;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Formularios de la pantalla Plantillas (TemplateController). Cada recuadro tiene su propia
 * bolsa de errores (plantilla_{código}) y, si algo falla, se vuelve a ese recuadro y no al
 * inicio de la página.
 */
abstract class PlantillaRequest extends FormRequest
{
    private const FORMATO_INVALIDO = 'La plantilla debe ser un archivo Word (.docx), Excel (.xlsx) o PDF.';

    /** El recuadro del formulario: el código del documento, o «agregar» (TemplateController::RECUADRO_AGREGAR). */
    abstract protected function recuadro(): string;

    public function authorize(): bool
    {
        return true; // La ruta ya exige la casilla plantillas.gestionar.
    }

    public function messages(): array
    {
        return [
            'plantilla.required' => 'Elige el archivo de la plantilla.',
            'plantilla.uploaded' => 'No se pudo subir el archivo. Revisa que no pese más de 10 MB.',
            'plantilla.extensions' => self::FORMATO_INVALIDO,
            'plantilla.mimes' => self::FORMATO_INVALIDO,
            'plantilla.max' => 'La plantilla no puede pesar más de 10 MB.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw (new ValidationException($validator))
            ->errorBag('plantilla_'.$this->recuadro())
            ->redirectTo(route('staff.templates.index').'#plantilla-'.$this->recuadro());
    }

    protected function reglasDelArchivo(): array
    {
        $formatos = implode(',', array_keys(TipoDocumento::PLANTILLA_FORMATOS));

        return [
            'bail', 'required', 'file', 'max:'.TipoDocumento::PLANTILLA_MAX_KB,
            'extensions:'.$formatos, 'mimes:'.$formatos,
            // El contenido debe ser lo que dice la extensión: un PDF con nombre .docx se
            // descargaría como Word y no abriría.
            function (string $atributo, mixed $archivo, Closure $falla) {
                if ($archivo->guessExtension() !== strtolower($archivo->getClientOriginalExtension())) {
                    $falla(self::FORMATO_INVALIDO);
                }
            },
        ];
    }
}
