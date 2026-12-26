<?php

namespace Database\Seeders;

use App\Models\Modalidad;
use Illuminate\Database\Seeder;

class ModalidadSeeder extends Seeder
{
    /**
     * Las 4 opciones del formulario oficial "Inscripción Proceso de Título".
     * Los nombres y descripciones son los del formulario.
     */
    public function run(): void
    {
        $modalidades = [
            [
                'codigo' => Modalidad::CLINICA,
                'nombre' => 'Clínica Tecnológica (Taller de Integración)',
                'descripcion' => 'Para estudiantes que no cuentan con práctica convencional y no pueden realizar la convalidación por experiencia profesional o emprendimiento.',
                'horas_requeridas' => null,
                'requiere_centro' => false,
                'requiere_funciones' => false,
                'requiere_seguro' => false,
                'modalidad_taller' => 'grupal',
            ],
            [
                'codigo' => Modalidad::CONVENCIONAL,
                'nombre' => 'Taller de Integración + Práctica Convencional',
                'descripcion' => 'La práctica debe considerar 360 horas.',
                'horas_requeridas' => 360,
                'requiere_centro' => true,
                'requiere_funciones' => true,
                'requiere_seguro' => true,
                'modalidad_taller' => 'individual',
            ],
            [
                'codigo' => Modalidad::EXPERIENCIA,
                'nombre' => 'Taller de Integración + Convalidación Experiencia Profesional',
                'descripcion' => 'Certificado de antigüedad laboral de un año emitido por el empleador o certificado de cotizaciones previsionales (12 meses). Completar el Registro de Trabajo Mensual firmado por el empleador.',
                'horas_requeridas' => 360,
                'requiere_centro' => true,
                'requiere_funciones' => true,
                'requiere_seguro' => false,
                'modalidad_taller' => 'individual',
            ],
            [
                'codigo' => Modalidad::EMPRENDIMIENTO,
                'nombre' => 'Taller de Integración + Convalidación por Emprendimiento',
                'descripcion' => 'Certificado de inicio de actividades SII con una antigüedad de 1 año al menos. Documento tributario de ventas de productos o servicios (boletas o facturas) o contrato de ventas o prestación de servicio con empresa. Completar el Registro de Trabajo Mensual y asociarlo a un producto o servicio entregado a un cliente; debe venir firmado por el cliente respectivo.',
                'horas_requeridas' => 360,
                'requiere_centro' => false,
                'requiere_funciones' => true,
                'requiere_seguro' => false,
                'modalidad_taller' => 'individual',
            ],
        ];

        foreach ($modalidades as $modalidad) {
            Modalidad::updateOrCreate(
                ['codigo' => $modalidad['codigo']],
                $modalidad + ['activa' => true]
            );
        }
    }
}
