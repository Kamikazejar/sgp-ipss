<?php

namespace App\Http\Requests;

use App\Models\Estudiante;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Solicitud;
use App\Rules\RutChileno;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inscripción de práctica. Las reglas dependen de la modalidad (requisitos del
 * formulario oficial) y de la carrera del estudiante (título intermedio).
 * Los datos personales y académicos NO se reciben: salen del perfil del estudiante.
 */
class StoreSolicitudRequest extends FormRequest
{
    public const MENSAJE_CERRADA = 'La inscripción de prácticas no está abierta en este momento.';

    private ?PeriodoAcademico $periodo = null;

    public function authorize(): bool
    {
        return true; // La ruta ya exige el rol estudiante y el perfil completo.
    }

    public function modalidad(): Modalidad
    {
        return $this->route('modalidad');
    }

    public function estudiante(): Estudiante
    {
        return $this->user()->estudiante()->with('carrera')->firstOrFail();
    }

    public function periodo(): PeriodoAcademico
    {
        return $this->periodo;
    }

    /**
     * Antes de validar: modalidad activa, inscripción abierta y sin solicitud vigente.
     * (RegistrarSolicitud vuelve a revisar el bloqueo dentro de la transacción.)
     */
    protected function prepareForValidation(): void
    {
        abort_unless($this->modalidad()->activa, 404);

        $this->periodo = PeriodoAcademico::conInscripcionAbiertaHoy();

        if (! $this->periodo) {
            throw ValidationException::withMessages(['solicitud' => self::MENSAJE_CERRADA]);
        }

        $bloqueante = Solicitud::bloqueanteDe($this->estudiante(), $this->periodo);

        if ($bloqueante) {
            throw ValidationException::withMessages(['solicitud' => $bloqueante->motivoBloqueo($this->periodo)['mensaje']]);
        }

        foreach (['empresa_rut', 'supervisor_rut'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => RutChileno::normalizar($this->input($campo))]);
            }
        }
    }

    public function rules(): array
    {
        $modalidad = $this->modalidad();
        $reglas = [];

        if ($modalidad->esEmprendimiento()) {
            $reglas['tiene_empresa'] = ['boolean'];
        }

        if ($this->pideEmpresa()) {
            $reglas += [
                'empresa_razon_social' => ['required', 'string', 'max:255'],
                'empresa_rut' => ['required', 'string', 'max:12', new RutChileno],
                'empresa_giro' => ['required', 'string', 'max:255'],
                'empresa_direccion' => ['required', 'string', 'max:255'],
                'empresa_comuna_id' => ['required', 'integer', Rule::exists('comunas', 'id')],
                'empresa_telefono' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'],
                'empresa_email' => ['required', 'email', 'max:255'],
            ];
        }

        if ($modalidad->requiere_centro) {
            $reglas += [
                'supervisor_nombre' => ['required', 'string', 'max:255'],
                'supervisor_rut' => ['required', 'string', 'max:12', new RutChileno],
                'supervisor_cargo' => ['required', 'string', 'max:255'],
                'supervisor_departamento' => ['required', 'string', 'max:255'],
                'supervisor_telefono' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'],
                'supervisor_celular' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'],
                'supervisor_email' => ['required', 'email', 'max:255'],
            ];
        }

        // La clínica usa las fechas del periodo; las demás modalidades tienen fechas
        // de práctica definidas (también con contrato indefinido).
        if (! $modalidad->esClinica()) {
            $reglas += [
                'cargo' => ['required', 'string', 'max:255'],
                'fecha_inicio_practica' => ['required', 'date'],
                'fecha_termino_practica' => ['required', 'date', 'after:fecha_inicio_practica'],
                'horario' => [$modalidad->requiere_centro ? 'required' : 'nullable', 'string', 'max:255'],
                'descripcion_funciones' => [$modalidad->requiere_funciones ? 'required' : 'nullable', 'string', 'max:10000'],
            ];
        }

        if ($modalidad->esExperiencia()) {
            $reglas['contrato_indefinido'] = ['boolean'];
        }

        if ($this->estudiante()->carrera->otorga_titulo_intermedio) {
            $reglas['titulo_intermedio'] = ['required', 'boolean'];
        }

        return $reglas + $this->reglasDocumentos();
    }

    /**
     * Un campo documentos.{codigo} por requisito de la modalidad. Los requisitos con
     * el mismo grupo_alternativo son alternativos: basta con adjuntar uno.
     */
    private function reglasDocumentos(): array
    {
        $requisitos = $this->modalidad()->requisitos;
        $reglas = [];

        foreach ($requisitos as $tipo) {
            $grupo = $tipo->pivot->grupo_alternativo;

            if ($grupo) {
                $alternativas = $requisitos
                    ->filter(fn ($otro) => $otro->pivot->grupo_alternativo === $grupo && $otro->id !== $tipo->id)
                    ->map(fn ($otro) => 'documentos.'.$otro->codigo)
                    ->implode(',');

                $presencia = $tipo->pivot->obligatorio ? 'required_without_all:'.$alternativas : 'nullable';
            } else {
                $presencia = $tipo->pivot->obligatorio ? 'required' : 'nullable';
            }

            $reglas['documentos.'.$tipo->codigo] = [
                $presencia,
                'file',
                'extensions:'.$tipo->extension_permitida,
                'mimes:'.$tipo->extension_permitida,
                'max:'.$tipo->tamano_max_kb,
            ];
        }

        return $reglas;
    }

    public function pideEmpresa(): bool
    {
        return $this->modalidad()->requiere_centro
            || ($this->modalidad()->esEmprendimiento() && $this->boolean('tiene_empresa'));
    }

    public function messages(): array
    {
        $tamanoMb = fn ($codigo) => (int) round(
            ($this->modalidad()->requisitos->firstWhere('codigo', $codigo)?->tamano_max_kb ?? 0) / 1024
        );

        $mensajes = [
            'required' => 'Debes completar el campo :attribute.',
            'string' => 'El campo :attribute no es válido.',
            'integer' => 'El campo :attribute no es válido.',
            'boolean' => 'El campo :attribute no es válido.',
            'date' => 'El campo :attribute debe ser una fecha válida.',
            'email' => 'El campo :attribute debe ser un correo válido.',
            'max' => ['string' => 'El campo :attribute no puede superar :max caracteres.'],
            'regex' => 'El campo :attribute solo admite números (puedes anteponer +56), entre 8 y 19 dígitos.',
            'exists' => 'Selecciona una opción válida en :attribute.',
            'fecha_termino_practica.after' => 'La fecha de término debe ser posterior a la fecha de inicio.',
            'titulo_intermedio.required' => 'Indica si tu proceso corresponde a título intermedio.',
        ];

        foreach ($this->modalidad()->requisitos as $tipo) {
            $campo = 'documentos.'.$tipo->codigo;
            $mensajes[$campo.'.required'] = 'Debes adjuntar :attribute.';
            $mensajes[$campo.'.required_without_all'] = 'Debes adjuntar :attribute o el documento alternativo indicado.';
            $mensajes[$campo.'.file'] = ':Attribute no se pudo cargar. Inténtalo de nuevo.';
            // El servidor cortó la subida (límite de PHP) antes de que llegara a la aplicación.
            $mensajes[$campo.'.uploaded'] = ':Attribute no se pudo cargar. Verifica que sea un PDF de máximo '.$tamanoMb($tipo->codigo).' MB e inténtalo de nuevo.';
            $mensajes[$campo.'.extensions'] = ':Attribute debe ser un archivo PDF.';
            $mensajes[$campo.'.mimes'] = ':Attribute debe ser un archivo PDF.';
            $mensajes[$campo.'.max'] = ':Attribute no puede superar los '.$tamanoMb($tipo->codigo).' MB.';
        }

        return $mensajes;
    }

    public function attributes(): array
    {
        $atributos = [
            'empresa_razon_social' => 'razón social de la empresa',
            'empresa_rut' => 'RUT de la empresa',
            'empresa_giro' => 'giro de la empresa',
            'empresa_direccion' => 'dirección de la empresa',
            'empresa_comuna_id' => 'comuna de la empresa',
            'empresa_telefono' => 'teléfono de la empresa',
            'empresa_email' => 'correo de la empresa',
            'supervisor_nombre' => 'nombre del supervisor',
            'supervisor_rut' => 'RUT del supervisor',
            'supervisor_cargo' => 'cargo del supervisor',
            'supervisor_departamento' => 'departamento del supervisor',
            'supervisor_telefono' => 'teléfono del supervisor',
            'supervisor_celular' => 'celular del supervisor',
            'supervisor_email' => 'correo del supervisor',
            'cargo' => 'cargo',
            'fecha_inicio_practica' => 'fecha de inicio',
            'fecha_termino_practica' => 'fecha de término',
            'horario' => 'horario',
            'descripcion_funciones' => 'funciones',
            'contrato_indefinido' => 'contrato indefinido',
            'titulo_intermedio' => 'título intermedio',
            'tiene_empresa' => 'empresa constituida',
        ];

        foreach ($this->modalidad()->requisitos as $tipo) {
            $atributos['documentos.'.$tipo->codigo] = 'el documento «'.$tipo->nombre.'»';
        }

        return $atributos;
    }
}
