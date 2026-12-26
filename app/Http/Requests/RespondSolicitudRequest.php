<?php

namespace App\Http\Requests;

use App\Actions\ResponderCorreccion;
use App\Models\Solicitud;
use App\Support\ReglasDocumento;
use App\Support\TextoEnriquecido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * Respuesta del estudiante a las correcciones (ResponderCorreccion). Cada documento de la
 * modalidad es opcional (sube solo los que corrige), con las mismas reglas que en la
 * inscripción (ReglasDocumento); el comentario también. Pero algo tiene que enviar.
 */
class RespondSolicitudRequest extends FormRequest
{
    private ?Solicitud $solicitud = null;

    private ?string $comentario = null;

    public function authorize(): bool
    {
        return true; // La ruta ya exige el rol estudiante; la solicitud tiene que ser suya.
    }

    /** Solo una de sus solicitudes: la de otro estudiante da 404 (no se revela que existe). */
    public function solicitud(): Solicitud
    {
        return $this->solicitud ??= Solicitud::propiasDe($this->user())
            ->with(['modalidad.requisitos', 'ultimoHistorial.estado', 'estudiante.usuario'])
            ->findOrFail($this->route('solicitud'));
    }

    /**
     * Antes de validar los archivos: si ya no espera correcciones, no tiene sentido pedirle
     * que los corrija y los vuelva a elegir.
     */
    protected function prepareForValidation(): void
    {
        ResponderCorreccion::exigirPendiente($this->solicitud()->estado_actual);
    }

    public function rules(): array
    {
        $reglas = [
            'comentario' => ['nullable', 'string', 'max:'.TextoEnriquecido::LARGO_MAXIMO],
            'documentos' => ['nullable', 'array'],
        ];

        foreach ($this->solicitud()->modalidad->requisitos as $tipo) {
            $reglas['documentos.'.$tipo->codigo] = ReglasDocumento::reglas($tipo, 'nullable');
        }

        return $reglas;
    }

    public function messages(): array
    {
        $mensajes = [
            'comentario.string' => 'El comentario no es válido.',
            'comentario.max' => 'El comentario es demasiado largo. Acórtalo e inténtalo de nuevo.',
            'documentos.array' => 'Los documentos no son válidos. Vuelve a elegirlos.',
        ];

        foreach ($this->solicitud()->modalidad->requisitos as $tipo) {
            $mensajes += ReglasDocumento::mensajes($tipo, 'documentos.'.$tipo->codigo);
        }

        return $mensajes;
    }

    public function attributes(): array
    {
        return $this->solicitud()->modalidad->requisitos
            ->mapWithKeys(fn ($tipo) => ['documentos.'.$tipo->codigo => ReglasDocumento::atributo($tipo)])
            ->all();
    }

    /** Pasadas las reglas: sin documentos y con el comentario vacío (ya saneado), no hay respuesta. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isEmpty() && $this->archivos() === [] && $this->comentario() === '') {
                    $validator->errors()->add('respuesta', ResponderCorreccion::MENSAJE_VACIA);
                }
            },
        ];
    }

    /**
     * Los documentos que subió, solo de los que pide la modalidad.
     *
     * @return array<string, UploadedFile> PDF por código de tipo de documento.
     */
    public function archivos(): array
    {
        return array_filter(
            Arr::only((array) $this->file('documentos', []), $this->solicitud()->modalidad->requisitos->pluck('codigo')->all()),
            fn ($archivo) => $archivo instanceof UploadedFile,
        );
    }

    /** El comentario ya saneado (TextoEnriquecido); '' si no escribió nada. */
    public function comentario(): string
    {
        return $this->comentario ??= TextoEnriquecido::limpiar($this->input('comentario'));
    }
}
