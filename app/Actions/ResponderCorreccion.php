<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\HistorialEstado;
use App\Models\Observacion;
use App\Models\Permiso;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Notifications\CorreccionRespondida;
use App\Support\AvisoSolicitud;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Respuesta del estudiante a una solicitud «Pendiente de estudiante»: sube los documentos
 * corregidos, escribe un comentario, o ambas cosas. La solicitud vuelve sola a «En revisión»
 * y el revisor ve de nuevo sus tres opciones (corregir, aprobar, rechazar).
 *
 * - Cada documento nuevo reemplaza al vigente del mismo tipo (documento_anterior_id). El
 *   anterior se conserva como versión antigua, pero ya no se muestra: se revisa solo lo nuevo.
 * - El comentario queda en observaciones (tipo respuesta_estudiante) y las correcciones
 *   pedidas quedan resueltas.
 * - Se avisa por correo solo a quien pidió la corrección, si todavía puede ver la solicitud.
 *   En el panel de gestión, la respuesta se ve para todos los funcionarios a cargo.
 */
class ResponderCorreccion
{
    public const MENSAJE_VACIA = 'Sube al menos un documento corregido o escribe un comentario antes de enviar tu respuesta.';

    /**
     * @param  array<string, UploadedFile>  $archivos  PDF por código de tipo de documento, ya validados.
     * @param  string  $comentarioHtml  Ya saneado (TextoEnriquecido); '' si no escribió nada.
     */
    public function __invoke(Solicitud $solicitud, Usuario $estudiante, array $archivos, string $comentarioHtml): void
    {
        $rutasGuardadas = [];
        $reemplazados = [];

        try {
            $correccion = DB::transaction(function () use ($solicitud, $estudiante, $archivos, $comentarioHtml, &$rutasGuardadas, &$reemplazados) {
                // Bloquea la solicitud: si un revisor la rechaza al mismo tiempo, uno de los dos ve el estado nuevo.
                Solicitud::whereKey($solicitud->id)->lockForUpdate()->firstOrFail();
                self::exigirPendiente($solicitud->ultimoHistorial()->with('estado')->first()?->estado);

                $tipos = $solicitud->modalidad->requisitos->keyBy('codigo');
                $vigentes = $solicitud->documentos()->vigentes()->get()->keyBy('tipo_documento_id');

                foreach ($archivos as $codigo => $archivo) {
                    $tipo = $tipos->get($codigo);

                    if (! $tipo || ! $archivo instanceof UploadedFile) {
                        continue; // Solo se aceptan documentos que la modalidad pide.
                    }

                    $this->guardarDocumento($solicitud, $estudiante, $tipo->id, $vigentes->get($tipo->id), $archivo, $rutasGuardadas);
                    $reemplazados[$codigo] = $tipo->nombre;
                }

                if ($reemplazados === [] && $comentarioHtml === '') {
                    throw ValidationException::withMessages(['respuesta' => self::MENSAJE_VACIA]);
                }

                // La corrección que se está respondiendo: su autor recibe el aviso.
                $correccion = $solicitud->observaciones()
                    ->where('tipo', Observacion::TIPO_CORRECCION)
                    ->with('usuario')
                    ->first();

                $solicitud->observaciones()
                    ->where('tipo', Observacion::TIPO_CORRECCION)
                    ->where('resuelta', false)
                    ->update(['resuelta' => true]);

                Observacion::create([
                    'solicitud_id' => $solicitud->id,
                    'usuario_id' => $estudiante->id,
                    'tipo' => Observacion::TIPO_RESPUESTA,
                    'detalle' => $comentarioHtml,
                ]);

                HistorialEstado::create([
                    'solicitud_id' => $solicitud->id,
                    'estado_id' => Estado::porCodigo(Estado::EN_REVISION)->id,
                    'usuario_id' => $estudiante->id,
                    'comentario' => self::resumen(array_values($reemplazados), $comentarioHtml !== ''),
                ]);

                BitacoraAuditoria::registrar('responder_correccion', $solicitud, [
                    'folio' => $solicitud->folio,
                    'antes' => Estado::REQUIERE_CORRECCION,
                    'despues' => Estado::EN_REVISION,
                    'documentos' => array_keys($reemplazados),
                    'comentario' => $comentarioHtml !== '',
                ], $estudiante->id);

                return $correccion;
            });
        } catch (Throwable $excepcion) {
            Storage::disk(Documento::DISCO)->delete($rutasGuardadas);

            throw $excepcion;
        }

        $solicitud->unsetRelation('ultimoHistorial');
        $revisor = $correccion?->usuario;

        if ($revisor && self::puedeVer($revisor, $solicitud)) {
            AvisoSolicitud::enviar(
                $revisor,
                new CorreccionRespondida($solicitud, array_values($reemplazados), $comentarioHtml !== ''),
                enPanel: false,
            );
        }
    }

    /**
     * Solo se responde mientras la solicitud espera al estudiante. La usa también el
     * controlador, antes de validar los archivos, para avisar sin pedir que los vuelva a elegir.
     */
    public static function exigirPendiente(?Estado $actual): void
    {
        if ($actual?->codigo !== Estado::REQUIERE_CORRECCION) {
            throw ValidationException::withMessages([
                'estado' => 'Tu solicitud ya no espera correcciones (ahora está «'.($actual?->nombre ?? 'sin estado').'»), '
                    .'así que no se envió tu respuesta.',
            ]);
        }
    }

    /** Comentario breve del historial: qué hizo el estudiante al responder. */
    private static function resumen(array $documentos, bool $conComentario): string
    {
        if ($documentos === []) {
            return 'Respondió las correcciones con un comentario';
        }

        $texto = 'Respondió las correcciones: reemplazó '.Arr::join($documentos, ', ', ' y ')
            .($conComentario ? ', y dejó un comentario' : '');

        return mb_strimwidth($texto, 0, 255, '…');
    }

    /** Un revisor desactivado o que ya no tiene la carrera a cargo no recibe el aviso. */
    private static function puedeVer(Usuario $revisor, Solicitud $solicitud): bool
    {
        return $revisor->activo
            && $revisor->tienePermiso(Permiso::SOLICITUDES_VER)
            && Solicitud::aCargoDe($revisor)->whereKey($solicitud->id)->exists();
    }

    /**
     * Guarda el archivo en el disco privado y su registro, como versión nueva del vigente
     * (o como documento nuevo, si era un alternativo que no había subido). La ruta se anota
     * apenas se escribe el archivo, para borrarlo si después falla cualquier paso.
     *
     * @param  list<string>  $rutasGuardadas
     */
    private function guardarDocumento(
        Solicitud $solicitud,
        Usuario $estudiante,
        int $tipoId,
        ?Documento $anterior,
        UploadedFile $archivo,
        array &$rutasGuardadas,
    ): void {
        $ruta = Storage::disk(Documento::DISCO)->putFile('solicitudes/'.$solicitud->id, $archivo);

        if ($ruta === false) {
            throw ValidationException::withMessages(['respuesta' => 'No fue posible guardar los documentos. Inténtalo de nuevo.']);
        }

        $rutasGuardadas[] = $ruta;

        $solicitud->documentos()->create([
            'tipo_documento_id' => $tipoId,
            'subido_por' => $estudiante->id,
            'documento_anterior_id' => $anterior?->id,
            'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 255),
            'ruta_almacenamiento' => $ruta,
            'mime_type' => mb_substr((string) $archivo->getMimeType(), 0, 100),
            'tamano_kb' => (int) ceil($archivo->getSize() / 1024),
            'hash_sha256' => hash_file('sha256', $archivo->getRealPath()),
        ]);
    }
}
