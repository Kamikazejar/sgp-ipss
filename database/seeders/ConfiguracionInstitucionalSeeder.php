<?php

namespace Database\Seeders;

use App\Models\ConfiguracionInstitucional;
use Illuminate\Database\Seeder;

/**
 * Claves de la configuración institucional con sus textos por defecto (los de la carta
 * "SEGURO ESCOLAR - IPSS.docx"). Las imágenes (logo, timbre, firmas) y los nombres de
 * quienes firman quedan vacíos: los sube el administrador en "Configuración institucional".
 *
 * Solo crea las claves que faltan: volver a ejecutarlo no pisa lo que el administrador cambió.
 */
class ConfiguracionInstitucionalSeeder extends Seeder
{
    public const POR_DEFECTO = [
        'nombre_institucion' => 'Instituto Profesional San Sebastián',
        'ciudad' => 'Santiago',
        'firmante_1_cargo' => 'Director de Carrera',
        'carta_materia' => 'Solicita Práctica Profesional Decreto Nº 54 Del 14.02.1990'
            ."\nDecreto Nº 2154 Del 05.11.200 Ministerio de Educación.",
        'carta_distribucion' => "Rectoría.\nDirección de Desarrollo y Gestión Académica.\nDirección de Área Académica.\nSecretaria Académica.",
        'eva_instrucciones' => 'Ingresa a EVA con tu cuenta institucional y revisa las instrucciones de la asignatura '
            .'Taller de Integración para el periodo. Al inicio del periodo debes subir ahí tu Registro de Trabajo '
            .'Mensual (RTM) final, firmado.',
    ];

    public function run(): void
    {
        foreach (ConfiguracionInstitucional::CLAVES as $clave => $definicion) {
            ConfiguracionInstitucional::firstOrCreate(['clave' => $clave], [
                'valor' => self::POR_DEFECTO[$clave] ?? null,
                'tipo_valor' => $definicion['tipo'],
            ]);
        }
    }
}
