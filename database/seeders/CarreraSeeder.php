<?php

namespace Database\Seeders;

use App\Models\Carrera;
use Illuminate\Database\Seeder;

class CarreraSeeder extends Seeder
{
    /**
     * Carreras del formulario oficial "Inscripción Proceso de Título" (T3-2026).
     * Los códigos son provisionales (orden del formulario) hasta tener los oficiales del IPSS.
     * Las ingenierías otorgan título técnico intermedio; se puede corregir por carrera.
     */
    public function run(): void
    {
        $carreras = [
            'Auditoría',
            'Técnico en Administración de Empresas',
            'Técnico en Ciencia de Datos',
            'Técnico en Ciberseguridad',
            'Técnico en Conectividad y Redes',
            'Técnico en Infraestructura Cloud',
            'Técnico en Logística',
            'Técnico en Marketing Digital',
            'Técnico en Programación y Análisis de Sistemas',
            'Técnico en Recursos Humanos',
            'Administración Pública',
            'Contabilidad General',
            'Ingeniería en Administración de Empresas',
            'Ingeniería en Ciencia de Datos',
            'Ingeniería en Ciberseguridad',
            'Ingeniería en Conectividad y Redes',
            'Ingeniería en Finanzas',
            'Ingeniería Industrial',
            'Ingeniería en Informática',
            'Ingeniería en Logística',
            'Ingeniería en Marketing Digital',
            'Ingeniería en Recursos Humanos',
            'Ingeniería en Seguridad Privada',
        ];

        foreach ($carreras as $indice => $nombre) {
            Carrera::updateOrCreate(
                ['codigo' => str_pad((string) ($indice + 1), 2, '0', STR_PAD_LEFT)],
                [
                    'nombre' => $nombre,
                    'activa' => true,
                    'otorga_titulo_intermedio' => str_starts_with($nombre, 'Ingeniería'),
                ]
            );
        }
    }
}
