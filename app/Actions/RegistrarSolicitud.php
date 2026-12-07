<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\CentroPractica;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\HistorialEstado;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Solicitud;
use App\Models\Supervisor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Registra una solicitud de práctica completa en una sola transacción:
 * empresa y supervisor (si corresponde), solicitud, documentos y el primer
 * registro del historial (recepcionado, hecho por el estudiante).
 * Si algo falla, se borran los archivos ya guardados.
 *
 * Empresa y supervisor se buscan por RUT. Si ya existen, se actualizan con lo que escribió
 * el estudiante (todo menos el RUT) y se reactivan si estaban inactivos. Cada cambio queda
 * en la bitácora con el valor anterior, porque las solicitudes antiguas apuntan al mismo
 * registro y pasan a mostrar los datos nuevos.
 */
class RegistrarSolicitud
{
    /** @var list<array{0: string, 1: Model, 2: array}> Cambios que se anotan al crear la solicitud. */
    private array $cambios = [];

    /**
     * @param  array<string, mixed>  $datos  Datos validados por StoreSolicitudRequest.
     * @param  array<string, UploadedFile>  $archivos  PDF por código de tipo de documento.
     */
    public function __invoke(
        Estudiante $estudiante,
        Modalidad $modalidad,
        PeriodoAcademico $periodo,
        array $datos,
        array $archivos,
    ): Solicitud {
        $rutasGuardadas = [];
        $this->cambios = [];

        try {
            return DB::transaction(function () use ($estudiante, $modalidad, $periodo, $datos, $archivos, &$rutasGuardadas) {
                // Bloquea al estudiante para que dos envíos simultáneos no pasen ambos el control.
                Estudiante::whereKey($estudiante->id)->lockForUpdate()->firstOrFail();

                if ($bloqueante = Solicitud::bloqueanteDe($estudiante, $periodo)) {
                    throw ValidationException::withMessages(['solicitud' => $bloqueante->motivoBloqueo($periodo)['mensaje']]);
                }

                $centro = $this->registrarEmpresa($datos);
                $supervisor = $centro && $modalidad->requiere_centro
                    ? $this->registrarSupervisor($centro, $datos)
                    : null;

                $solicitud = Solicitud::create([
                    'estudiante_id' => $estudiante->id,
                    'periodo_id' => $periodo->id,
                    'modalidad_id' => $modalidad->id,
                    'supervisor_id' => $supervisor?->id,
                    'centro_practica_id' => $centro?->id,
                    // En la clínica el estudiante hace un proyecto del instituto: no tiene
                    // cargo ni funciones, aunque alguien los envíe. El horario ya no se pide
                    // (la columna queda vacía; ver la lista de correcciones del DER).
                    'cargo' => $modalidad->esClinica() ? null : ($datos['cargo'] ?? null),
                    'contrato_indefinido' => $modalidad->esExperiencia() && ($datos['contrato_indefinido'] ?? false),
                    'descripcion_funciones' => $modalidad->esClinica() ? null : ($datos['descripcion_funciones'] ?? null),
                    // La clínica se realiza en las fechas del periodo.
                    'fecha_inicio_practica' => $modalidad->esClinica() ? $periodo->fecha_inicio : $datos['fecha_inicio_practica'],
                    'fecha_termino_practica' => $modalidad->esClinica() ? $periodo->fecha_fin : $datos['fecha_termino_practica'],
                    'horas_comprometidas' => $modalidad->horas_requeridas,
                    'titulo_intermedio' => $estudiante->carrera->otorga_titulo_intermedio && ($datos['titulo_intermedio'] ?? false),
                ]);

                $tipos = $modalidad->requisitos->keyBy('codigo');

                foreach ($archivos as $codigo => $archivo) {
                    $tipo = $tipos->get($codigo);

                    if (! $tipo || ! $archivo instanceof UploadedFile) {
                        continue; // Solo se guardan documentos que la modalidad pide.
                    }

                    $ruta = Storage::disk(Documento::DISCO)->putFile('solicitudes/'.$solicitud->id, $archivo);

                    if ($ruta === false) {
                        throw ValidationException::withMessages(['documentos.'.$codigo => 'No fue posible guardar el documento.']);
                    }

                    $rutasGuardadas[] = $ruta;

                    $solicitud->documentos()->create([
                        'tipo_documento_id' => $tipo->id,
                        'subido_por' => $estudiante->usuario_id,
                        'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 255),
                        'ruta_almacenamiento' => $ruta,
                        'mime_type' => mb_substr((string) $archivo->getMimeType(), 0, 100),
                        'tamano_kb' => (int) ceil($archivo->getSize() / 1024),
                        'hash_sha256' => hash_file('sha256', $archivo->getRealPath()),
                    ]);
                }

                HistorialEstado::create([
                    'solicitud_id' => $solicitud->id,
                    'estado_id' => Estado::porCodigo(Estado::RECEPCIONADO)->id,
                    'usuario_id' => $estudiante->usuario_id,
                ]);

                foreach ($this->cambios as [$accion, $registro, $detalle]) {
                    BitacoraAuditoria::registrar($accion, $registro, [
                        ...$detalle,
                        'solicitud_id' => $solicitud->id,
                        'folio' => $solicitud->folio,
                    ], $estudiante->usuario_id);
                }

                return $solicitud;
            });
        } catch (Throwable $excepcion) {
            Storage::disk(Documento::DISCO)->delete($rutasGuardadas);

            throw $excepcion;
        }
    }

    /**
     * Busca la empresa por RUT y la actualiza, o la crea si no existe.
     */
    private function registrarEmpresa(array $datos): ?CentroPractica
    {
        if (empty($datos['empresa_rut'])) {
            return null;
        }

        $valores = [
            'razon_social' => $datos['empresa_razon_social'],
            'activo' => true, // Si estaba inactiva, usarla de nuevo la reactiva.
        ];

        $clave = ['rut_empresa' => $datos['empresa_rut']];

        // lockForUpdate: dos estudiantes que corrigen la misma empresa a la vez no se pisan.
        // createOrFirst: si dos la registran a la vez, el segundo usa la que creó el primero.
        $centro = CentroPractica::where($clave)->lockForUpdate()->first()
            ?? CentroPractica::createOrFirst($clave, $valores);

        $this->actualizar($centro, $valores, 'actualizar_centro_practica');

        return $centro;
    }

    /**
     * Un registro por persona y empresa (UK centro_practica_id + rut): si el supervisor se
     * cambia de empresa, se crea uno nuevo y el anterior queda con sus solicitudes.
     */
    private function registrarSupervisor(CentroPractica $centro, array $datos): Supervisor
    {
        $valores = [
            'nombre' => $datos['supervisor_nombre'],
            'email' => $datos['supervisor_email'],
            'telefono' => $datos['supervisor_telefono'],
            'activo' => true,
        ];

        $clave = ['centro_practica_id' => $centro->id, 'rut' => $datos['supervisor_rut']];

        $supervisor = Supervisor::where($clave)->lockForUpdate()->first()
            ?? Supervisor::createOrFirst($clave, $valores);

        $this->actualizar($supervisor, $valores, 'actualizar_supervisor');

        return $supervisor;
    }

    /**
     * Guarda los datos que cambiaron y deja pendiente su registro en la bitácora
     * (valor anterior y nuevo de cada campo). Si nada cambió, no hace nada.
     */
    private function actualizar(Model $registro, array $valores, string $accion): void
    {
        $registro->fill($valores);

        if (! $registro->isDirty()) {
            return;
        }

        $despues = $registro->getDirty();
        $antes = array_intersect_key($registro->getOriginal(), $despues);

        $registro->save();

        $this->cambios[] = [$accion, $registro, ['antes' => $antes, 'despues' => $despues]];
    }
}
