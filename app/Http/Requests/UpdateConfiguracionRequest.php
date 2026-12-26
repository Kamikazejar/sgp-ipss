<?php

namespace App\Http\Requests;

use App\Models\ConfiguracionInstitucional;
use App\Rules\RutChileno;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Configuración institucional (solo el administrador): los textos e imágenes que usan la carta
 * de presentación y los avisos de EVA. Las reglas salen de ConfiguracionInstitucional::CLAVES:
 * una clave nueva se valida sin cambiar esta clase.
 */
class UpdateConfiguracionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // La ruta ya exige el gate administrar-sistema.
    }

    /** El RUT se acepta con o sin puntos y se guarda sin ellos. */
    protected function prepareForValidation(): void
    {
        $rut = $this->input('valores.rut_institucion');

        if (is_string($rut) && $rut !== '') {
            $this->merge(['valores' => ['rut_institucion' => RutChileno::normalizar($rut)] + $this->input('valores', [])]);
        }
    }

    public function rules(): array
    {
        $reglas = [];

        foreach (ConfiguracionInstitucional::CLAVES as $clave => $definicion) {
            if ($definicion['tipo'] === ConfiguracionInstitucional::IMAGEN) {
                $reglas['imagenes.'.$clave] = ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:'.ConfiguracionInstitucional::IMAGEN_MAX_KB];
                $reglas['quitar.'.$clave] = ['nullable', 'boolean'];

                continue;
            }

            $reglas['valores.'.$clave] = [
                ($definicion['obligatorio'] ?? false) ? 'required' : 'nullable',
                'string',
                ($definicion['largo'] ?? false) ? 'max:2000' : 'max:255',
            ];
        }

        $reglas['valores.rut_institucion'][] = new RutChileno;
        $reglas['valores.eva_url'][] = 'url:http,https';

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'required' => 'Debes completar el campo :attribute.',
            'max' => [
                'string' => 'El campo :attribute no puede superar :max caracteres.',
                'file' => 'La imagen :attribute no puede pesar más de 2 MB.',
            ],
            'url' => 'El campo :attribute debe ser una dirección web completa (https://...).',
            'image' => 'El archivo de :attribute debe ser una imagen PNG o JPG.',
            'mimes' => 'El archivo de :attribute debe ser una imagen PNG o JPG.',
        ];
    }

    public function attributes(): array
    {
        $atributos = [];

        foreach (ConfiguracionInstitucional::CLAVES as $clave => $definicion) {
            // En las firmas, el mensaje dice de cuál se trata: "Firma (segunda firma)".
            $nombre = $definicion['etiqueta'].(str_starts_with($clave, 'firmante_') ? ' ('.(str_starts_with($clave, 'firmante_1') ? 'firma principal' : 'segunda firma').')' : '');
            $campo = $definicion['tipo'] === ConfiguracionInstitucional::IMAGEN ? 'imagenes.'.$clave : 'valores.'.$clave;
            $atributos[$campo] = $nombre;
        }

        return $atributos;
    }
}
