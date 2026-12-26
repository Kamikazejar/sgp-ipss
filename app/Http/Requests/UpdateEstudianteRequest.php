<?php

namespace App\Http\Requests;

use App\Models\Estudiante;
use App\Models\Usuario;
use App\Rules\RutChileno;
use App\Support\AlcanceEstudiantes;
use App\Support\DatosEstudiante;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * Corrección de los datos de un estudiante en la pantalla «Estudiantes»: RUT, carrera, año de
 * ingreso, teléfono y domicilio, con las mismas reglas que al completar el perfil
 * (DatosEstudiante). Cambiar la carrera se confirma antes de guardar.
 */
class UpdateEstudianteRequest extends FormRequest
{
    private ?AlcanceEstudiantes $alcance = null;

    public function authorize(): bool
    {
        return true; // La ruta ya exige la casilla estudiantes.editar.
    }

    public function alcance(): AlcanceEstudiantes
    {
        return $this->alcance ??= new AlcanceEstudiantes($this->user());
    }

    public function estudiante(): Usuario
    {
        return $this->route('estudiante');
    }

    public function ficha(): Estudiante
    {
        return $this->estudiante()->estudiante;
    }

    /**
     * Antes de validar: a quien no ve, 404. Sin perfil completo no hay datos que corregir (el
     * formulario no aparece). El RUT se acepta con o sin puntos.
     */
    protected function prepareForValidation(): void
    {
        abort_unless($this->alcance()->puedeVer($this->estudiante()), 404);
        abort_if($this->estudiante()->estudiante === null, 404);

        $this->merge(['rut' => RutChileno::normalizar((string) $this->input('rut'))]);
    }

    public function rules(): array
    {
        $reglas = Arr::only(DatosEstudiante::reglas($this->ficha()), DatosEstudiante::CORREGIBLES);

        // Ficha básica (de la lista del Taller): los datos de contacto los completa el estudiante.
        if (! $this->ficha()->perfilCompleto()) {
            foreach (Estudiante::DATOS_DEL_PERFIL as $campo) {
                $reglas[$campo] = ['nullable', ...array_filter($reglas[$campo], fn ($regla) => $regla !== 'required')];
            }
        }

        return [
            ...$reglas,
            'confirmar_carrera' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return DatosEstudiante::mensajes();
    }

    public function attributes(): array
    {
        return DatosEstudiante::atributos();
    }

    /** La pantalla pide confirmar el cambio de carrera en una ventana; sin ella (p. ej. sin JavaScript), se pide aquí. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $cambiaCarrera = (int) $this->input('carrera_id') !== (int) $this->ficha()->carrera_id;

                if ($validator->errors()->isEmpty() && $cambiaCarrera && ! $this->boolean('confirmar_carrera')) {
                    $validator->errors()->add('carrera_id', 'Cambiaste la carrera: confírmalo en la ventana que aparece al guardar.');
                }
            },
        ];
    }
}
