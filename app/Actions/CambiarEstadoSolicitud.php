<?php

namespace App\Actions;

use App\Models\AdjuntoObservacion;
use App\Models\BitacoraAuditoria;
use App\Models\Estado;
use App\Models\HistorialEstado;
use App\Models\Observacion;
use App\Models\Permiso;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Notifications\SolicitudRevisada;
use App\Support\AvisoSolicitud;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Cambios de estado que hace un revisor desde la pantalla de la solicitud:
 *
 *   Recepcionado ──tomar──> En revisión ──corregir──> Pendiente de estudiante ──rechazar─> Rechazada
 *                                ├──aprobar──> Aprobada
 *                                └──rechazar─> Rechazada
 *
 * Cuando el estudiante responde, la solicitud vuelve sola de «Pendiente de estudiante» a
 * «En revisión» (App\Actions\ResponderCorreccion) y el revisor tiene de nuevo las tres opciones.
 * Rechazar también se puede mientras se espera al estudiante: si nunca responde, la
 * solicitud no queda abierta para siempre (le impediría inscribir otra).
 *
 * Nada cambia solo por abrir la solicitud. Cada cambio queda en el historial (quién y
 * cuándo) y en la bitácora; las correcciones y el motivo del rechazo, en observaciones,
 * con los archivos de evidencia que adjunte el revisor (opcionales). En cada cambio (tomarla,
 * pedir corrección, aprobar o rechazar) se avisa al estudiante en su panel y por correo
 * (RF_12, SolicitudRevisada), después de guardar: si el correo falla, el cambio igual queda hecho.
 *
 * Al aprobar una modalidad que requiere seguro escolar (la convencional) se emite su carta de
 * presentación en la misma transacción (EmitirCartaPresentacion).
 */
class CambiarEstadoSolicitud
{
    public const TOMAR = 'tomar';

    public const CORREGIR = 'corregir';

    public const APROBAR = 'aprobar';

    public const RECHAZAR = 'rechazar';

    /** Acción => [estados desde los que se puede, estado al que pasa, permiso que exige]. */
    private const ACCIONES = [
        self::TOMAR => [[Estado::RECEPCIONADO], Estado::EN_REVISION, Permiso::SOLICITUDES_REVISAR],
        self::CORREGIR => [[Estado::EN_REVISION], Estado::REQUIERE_CORRECCION, Permiso::SOLICITUDES_REVISAR],
        self::APROBAR => [[Estado::EN_REVISION], Estado::APROBADA, Permiso::SOLICITUDES_RESOLVER],
        self::RECHAZAR => [[Estado::EN_REVISION, Estado::REQUIERE_CORRECCION], Estado::RECHAZADA, Permiso::SOLICITUDES_RESOLVER],
    ];

    /** Comentario breve del historial; el texto completo va en observaciones. */
    private const COMENTARIOS = [
        self::CORREGIR => 'Se pidieron correcciones al estudiante',
        self::RECHAZAR => 'Solicitud rechazada (ver motivo)',
    ];

    public function __construct(private EmitirCartaPresentacion $emitirCarta) {}

    /**
     * Lo que este usuario puede hacer ahora con la solicitud (para armar el menú de estado).
     *
     * @return list<string>
     */
    public static function disponibles(Solicitud $solicitud, Usuario $usuario): array
    {
        $estado = $solicitud->estado_actual?->codigo;

        return array_keys(array_filter(
            self::ACCIONES,
            fn (array $accion) => in_array($estado, $accion[0], true) && $usuario->tienePermiso($accion[2])
        ));
    }

    /**
     * @param  string|null  $comentarioHtml  Ya saneado (TextoEnriquecido); obligatorio para corregir y rechazar.
     * @param  list<UploadedFile>  $adjuntos  Ya validados; solo se guardan al pedir corrección o rechazar.
     * @param  string|null  $areaCarta  Al aprobar una convencional: el área que dice su carta.
     * @return bool Si el correo del aviso al estudiante salió (el aviso del panel queda siempre).
     */
    public function __invoke(
        Solicitud $solicitud,
        Usuario $usuario,
        string $accion,
        ?string $comentarioHtml = null,
        array $adjuntos = [],
        ?string $areaCarta = null,
    ): bool {
        [$desde, $hacia, $permiso] = self::ACCIONES[$accion];

        if (! $usuario->tienePermiso($permiso)) {
            throw new AuthorizationException('No tienes permiso para realizar este cambio de estado.');
        }

        $adjuntos = in_array($accion, [self::CORREGIR, self::RECHAZAR], true) ? $adjuntos : [];
        $rutasGuardadas = [];

        try {
            DB::transaction(function () use ($solicitud, $usuario, $accion, $desde, $hacia, $comentarioHtml, $adjuntos, $areaCarta, &$rutasGuardadas) {
                // Bloquea la solicitud: si dos revisores actúan a la vez, el segundo ve el estado nuevo.
                Solicitud::whereKey($solicitud->id)->lockForUpdate()->firstOrFail();
                $actual = $solicitud->ultimoHistorial()->with('estado')->first()?->estado;

                if (! in_array($actual?->codigo, $desde, true)) {
                    throw ValidationException::withMessages([
                        'estado' => 'La solicitud cambió de estado mientras la revisabas (ahora está «'
                            .($actual?->nombre ?? 'sin estado').'»). Revisa el estado actual antes de continuar.',
                    ]);
                }

                HistorialEstado::create([
                    'solicitud_id' => $solicitud->id,
                    'estado_id' => Estado::porCodigo($hacia)->id,
                    'usuario_id' => $usuario->id,
                    'comentario' => self::COMENTARIOS[$accion] ?? null,
                ]);

                if ($accion === self::APROBAR && $solicitud->modalidad->requiere_seguro) {
                    ($this->emitirCarta)($solicitud, $usuario, (string) $areaCarta, $rutasGuardadas);
                }

                if (in_array($accion, [self::CORREGIR, self::RECHAZAR], true)) {
                    $observacion = Observacion::create([
                        'solicitud_id' => $solicitud->id,
                        'usuario_id' => $usuario->id,
                        'tipo' => $accion === self::RECHAZAR ? Observacion::TIPO_MOTIVO_RECHAZO : Observacion::TIPO_CORRECCION,
                        'detalle' => $comentarioHtml,
                    ]);

                    foreach ($adjuntos as $archivo) {
                        $this->guardarAdjunto($observacion, $archivo, $rutasGuardadas);
                    }
                }

                BitacoraAuditoria::registrar('cambiar_estado_solicitud', $solicitud, array_filter([
                    'folio' => $solicitud->folio,
                    'antes' => $actual->codigo,
                    'despues' => $hacia,
                    'adjuntos' => count($adjuntos),
                ]), $usuario->id);
            });
        } catch (Throwable $excepcion) {
            Storage::disk(AdjuntoObservacion::DISCO)->delete($rutasGuardadas);

            throw $excepcion;
        }

        $solicitud->unsetRelation('ultimoHistorial');

        $aviso = match ($accion) {
            self::TOMAR => SolicitudRevisada::EN_REVISION,
            self::CORREGIR => SolicitudRevisada::CORRECCION,
            self::APROBAR => SolicitudRevisada::APROBADA,
            self::RECHAZAR => SolicitudRevisada::RECHAZADA,
        };

        return AvisoSolicitud::enviar(
            $solicitud->estudiante->usuario,
            new SolicitudRevisada($solicitud, $aviso, count($adjuntos)),
        );
    }

    /**
     * Guarda el archivo en el disco privado y su registro. La ruta se anota apenas se
     * escribe el archivo, para borrarlo si después falla cualquier paso.
     *
     * @param  list<string>  $rutasGuardadas
     */
    private function guardarAdjunto(Observacion $observacion, UploadedFile $archivo, array &$rutasGuardadas): void
    {
        $ruta = Storage::disk(AdjuntoObservacion::DISCO)->putFile('observaciones/'.$observacion->solicitud_id, $archivo);

        if ($ruta === false) {
            throw ValidationException::withMessages(['adjuntos' => 'No fue posible guardar los archivos adjuntos. Inténtalo de nuevo.']);
        }

        $rutasGuardadas[] = $ruta;

        $observacion->adjuntos()->create([
            'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 255),
            'ruta_almacenamiento' => $ruta,
            'mime_type' => mb_substr((string) $archivo->getMimeType(), 0, 100),
            'tamano_kb' => (int) ceil($archivo->getSize() / 1024),
            'hash_sha256' => hash_file('sha256', $archivo->getRealPath()),
        ]);
    }
}
