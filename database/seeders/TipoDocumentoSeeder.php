<?php

namespace Database\Seeders;

use App\Models\Modalidad;
use App\Models\TipoDocumento;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TipoDocumentoSeeder extends Seeder
{
    /** 10 MB, como en el formulario oficial. */
    private const TAMANO_MAX_KB = 10240;

    /**
     * Tipos de documento que sube el estudiante y los que exige cada modalidad
     * (formulario oficial "Inscripción Proceso de Título"). Requiere ModalidadSeeder.
     */
    public function run(): void
    {
        $tipos = [
            'ficha_inscripcion' => 'Ficha de inscripción',
            'cert_antiguedad' => 'Certificado de antigüedad laboral',
            'cert_cotizaciones' => 'Certificado de cotizaciones previsionales',
            'rtm_inicial' => 'Registro de Trabajo Mensual',
            'inicio_actividades_sii' => 'Certificado de inicio de actividades SII',
            'doc_tributario_ventas' => 'Documento tributario de ventas (boletas o facturas)',
            'contrato_servicios' => 'Contrato de ventas o prestación de servicios',
        ];

        $fichaFirmada = 'La ficha debe estar completa y firmada por el empleador. El timbre es opcional.';

        // [código de tipo, orden, grupo alternativo, instrucciones]
        $requisitos = [
            Modalidad::CLINICA => [
                ['ficha_inscripcion', 1, null, 'Completa la ficha con tus datos personales y marca la opción «Clínica Tecnológica». No requiere firma ni timbre del empleador.'],
            ],
            Modalidad::CONVENCIONAL => [
                ['ficha_inscripcion', 1, null, $fichaFirmada],
            ],
            Modalidad::EXPERIENCIA => [
                ['ficha_inscripcion', 1, null, $fichaFirmada],
                ['cert_antiguedad', 2, 'acreditacion_experiencia', 'Certificado de antigüedad laboral de al menos 1 año, emitido por el empleador. Puedes reemplazarlo por el certificado de cotizaciones.'],
                ['cert_cotizaciones', 2, 'acreditacion_experiencia', 'Certificado de cotizaciones previsionales de los últimos 12 meses. Puedes reemplazarlo por el certificado de antigüedad.'],
                ['rtm_inicial', 3, null, 'Registro de Trabajo Mensual completo y firmado por el empleador.'],
            ],
            Modalidad::EMPRENDIMIENTO => [
                // Pendiente con el equipo: quién firma la ficha de un emprendedor.
                ['ficha_inscripcion', 1, null, 'Completa la ficha con tus datos y los de tu emprendimiento.'],
                ['inicio_actividades_sii', 2, null, 'Certificado de inicio de actividades del SII con una antigüedad de al menos 1 año.'],
                ['doc_tributario_ventas', 3, 'acreditacion_ventas', 'Boletas o facturas de ventas de productos o servicios. Puedes reemplazarlas por un contrato con una empresa.'],
                ['contrato_servicios', 3, 'acreditacion_ventas', 'Contrato de ventas o de prestación de servicios con una empresa. Puedes reemplazarlo por boletas o facturas.'],
                ['rtm_inicial', 4, null, 'Asocia el registro a un producto o servicio entregado a un cliente. Debe venir firmado por el cliente.'],
            ],
        ];

        DB::transaction(function () use ($tipos, $requisitos) {
            foreach ($tipos as $codigo => $nombre) {
                TipoDocumento::updateOrCreate(
                    ['codigo' => $codigo],
                    [
                        'nombre' => $nombre,
                        'extension_permitida' => 'pdf',
                        'tamano_max_kb' => self::TAMANO_MAX_KB,
                        'generado_por_sistema' => false,
                    ]
                );
            }

            // La genera la plataforma al aprobar una convencional; ninguna modalidad la pide.
            TipoDocumento::cartaPresentacion();

            $idsPorCodigo = TipoDocumento::pluck('id', 'codigo');

            foreach ($requisitos as $codigoModalidad => $documentos) {
                $sincronizar = [];

                foreach ($documentos as [$codigoTipo, $orden, $grupo, $instrucciones]) {
                    $sincronizar[$idsPorCodigo[$codigoTipo]] = [
                        'obligatorio' => true,
                        'grupo_alternativo' => $grupo,
                        'orden' => $orden,
                        'instrucciones' => $instrucciones,
                    ];
                }

                // Solo se tocan los documentos del formulario oficial: los que se agregaron
                // desde «Plantillas» (con sus modalidades) se conservan al volver a sembrar.
                $requisitosDeLaModalidad = Modalidad::where('codigo', $codigoModalidad)->firstOrFail()->requisitos();

                $requisitosDeLaModalidad->detach(
                    TipoDocumento::whereIn('codigo', TipoDocumento::DEL_FORMULARIO_OFICIAL)
                        ->whereNotIn('id', array_keys($sincronizar))
                        ->pluck('id')
                );
                $requisitosDeLaModalidad->syncWithoutDetaching($sincronizar);
            }
        });
    }
}
