<?php

namespace App\Http\Requests;

use App\Models\AdjuntoObservacion;
use App\Support\TextoEnriquecido;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * Ventanas de corrección y de rechazo: el texto con formato del editor, saneado (vacío o solo
 * espacios no vale), y la evidencia opcional. Se validan juntos para mostrar todos los errores
 * a la vez. Cada ventana tiene su propio campo de archivos (adjuntos y adjuntos_rechazo): así,
 * si hay errores, se vuelve a abrir la ventana que corresponde.
 */
abstract class ObservacionConAdjuntosRequest extends SolicitudACargoRequest
{
    private ?string $texto = null;

    /** El campo del texto: «comentario» o «motivo». */
    abstract protected function campoTexto(): string;

    /** El campo de los archivos: «adjuntos» o «adjuntos_rechazo». */
    abstract protected function campoAdjuntos(): string;

    /** Evidencia opcional: hasta 5 archivos PDF, JPG o PNG de máximo 10 MB cada uno. */
    public function rules(): array
    {
        $extensiones = implode(',', AdjuntoObservacion::EXTENSIONES);

        return [
            $this->campoTexto() => ['required', 'string', 'max:'.TextoEnriquecido::LARGO_MAXIMO],
            $this->campoAdjuntos() => ['nullable', 'array', 'max:'.AdjuntoObservacion::MAXIMO],
            // bail: un solo mensaje por archivo, el del primer problema.
            $this->campoAdjuntos().'.*' => [
                'bail',
                'file',
                'extensions:'.$extensiones,
                'mimes:'.$extensiones,
                'max:'.AdjuntoObservacion::TAMANO_MAX_KB,
            ],
        ];
    }

    public function messages(): array
    {
        $texto = $this->campoTexto();
        $campo = $this->campoAdjuntos();
        $megas = intdiv(AdjuntoObservacion::TAMANO_MAX_KB, 1024);

        return [
            $texto.'.required' => 'Escribe el comentario antes de enviarlo.',
            $texto.'.max' => 'El comentario es demasiado largo. Acórtalo e inténtalo de nuevo.',
            $campo.'.array' => 'Los archivos adjuntos no son válidos. Vuelve a adjuntarlos.',
            $campo.'.max' => 'Puedes adjuntar hasta '.AdjuntoObservacion::MAXIMO.' archivos.',
            $campo.'.*.file' => 'El archivo :attribute no se pudo cargar. Inténtalo de nuevo.',
            // El servidor cortó la subida (límite de PHP) antes de que llegara a la aplicación.
            $campo.'.*.uploaded' => "El archivo :attribute no se pudo cargar. Verifica que pese máximo {$megas} MB e inténtalo de nuevo.",
            $campo.'.*.extensions' => 'El archivo :attribute debe ser PDF, JPG o PNG.',
            $campo.'.*.mimes' => 'El archivo :attribute debe ser PDF, JPG o PNG.',
            $campo.'.*.max' => "El archivo :attribute pesa más de {$megas} MB.",
        ];
    }

    /** Cada archivo se nombra en los mensajes por su nombre («foto.png»), no por su posición. */
    public function attributes(): array
    {
        $archivos = $this->file($this->campoAdjuntos());
        $nombres = [];

        foreach (is_array($archivos) ? $archivos : [] as $indice => $archivo) {
            if ($archivo instanceof UploadedFile) {
                $nombres[$this->campoAdjuntos().'.'.$indice] = '«'.$archivo->getClientOriginalName().'»';
            }
        }

        return $nombres;
    }

    /** Pasadas las reglas, el texto se revisa ya saneado: solo etiquetas vacías o espacios no vale. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isEmpty() && $this->texto() === '') {
                    $validator->errors()->add($this->campoTexto(), 'Escribe el comentario antes de enviarlo.');
                }
            },
        ];
    }

    /** El texto ya saneado (TextoEnriquecido). */
    public function texto(): string
    {
        return $this->texto ??= TextoEnriquecido::limpiar($this->input($this->campoTexto()));
    }

    /** @return list<UploadedFile> */
    public function adjuntos(): array
    {
        return array_values($this->file($this->campoAdjuntos(), []));
    }
}
