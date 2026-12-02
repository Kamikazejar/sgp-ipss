<?php

namespace App\Actions;

use App\Models\CentroPractica;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\HistorialEstado;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Solicitud;
use App\Models\Supervisor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Registra una solicitud de práctica completa en una sola transacción:
 * empresa y supervisor (si corresponde), solicitud, documentos y el primer
 * registro del historial (pendiente_validacion, hecho por el estudiante).
 * Si algo falla, se borran los archivos ya guardados.
 */
class RegistrarSolicitud
{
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
                    'cargo' => $datos['cargo'] ?? null,
                    'horario' => $datos['horario'] ?? null,
                    'contrato_indefinido' => $modalidad->esExperiencia() && ($datos['contrato_indefinido'] ?? false),
                    'descripcion_funciones' => $datos['descripcion_funciones'] ?? null,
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
                    'estado_id' => Estado::porCodigo(Estado::PENDIENTE_VALIDACION)->id,
                    'usuario_id' => $estudiante->usuario_id,
                ]);

                return $solicitud;
            });
        } catch (Throwable $excepcion) {
            Storage::disk(Documento::DISCO)->delete($rutasGuardadas);

            throw $excepcion;
        }
    }

    /**
     * Busca la empresa por RUT o la crea. Los datos de una empresa ya registrada no se
     * sobrescriben con lo que escribe el estudiante.
     */
    private function registrarEmpresa(array $datos): ?CentroPractica
    {
        if (empty($datos['empresa_rut'])) {
            return null;
        }

        $centro = CentroPractica::firstOrCreate(
            ['rut_empresa' => $datos['empresa_rut']],
            [
                'razon_social' => $datos['empresa_razon_social'],
                'giro' => $datos['empresa_giro'],
                'direccion' => $datos['empresa_direccion'],
                'comuna_id' => $datos['empresa_comuna_id'],
                'telefono' => $datos['empresa_telefono'],
                'email' => $datos['empresa_email'],
                'activo' => true,
            ]
        );

        if (! $centro->activo) {
            throw ValidationException::withMessages([
                'empresa_rut' => 'Esta empresa no está habilitada como centro de práctica. Consulta con coordinación.',
            ]);
        }

        return $centro;
    }

    /**
     * Un registro por persona y empresa (UK centro_practica_id + rut).
     */
    private function registrarSupervisor(CentroPractica $centro, array $datos): Supervisor
    {
        $supervisor = Supervisor::firstOrCreate(
            ['centro_practica_id' => $centro->id, 'rut' => $datos['supervisor_rut']],
            [
                'nombre' => $datos['supervisor_nombre'],
                'cargo' => $datos['supervisor_cargo'],
                'departamento' => $datos['supervisor_departamento'],
                'email' => $datos['supervisor_email'],
                'telefono' => $datos['supervisor_telefono'],
                'celular' => Arr::get($datos, 'supervisor_celular'),
                'activo' => true,
            ]
        );

        if (! $supervisor->activo) {
            throw ValidationException::withMessages([
                'supervisor_rut' => 'Este supervisor no está habilitado. Consulta con coordinación.',
            ]);
        }

        return $supervisor;
    }
}
