<?php

namespace Database\Seeders;

use App\Models\Estado;
use Illuminate\Database\Seeder;

class EstadoSeeder extends Seeder
{
    /**
     * Estados de la solicitud. Aprobada y Rechazada son finales alternativos (mismo orden).
     */
    public function run(): void
    {
        $estados = [
            [Estado::PENDIENTE_VALIDACION, 'Pendiente de validación', 1, false],
            [Estado::EN_REVISION, 'En revisión', 2, false],
            [Estado::REQUIERE_CORRECCION, 'Requiere corrección', 3, false],
            [Estado::APROBADA, 'Aprobada', 4, true],
            [Estado::RECHAZADA, 'Rechazada', 4, true],
        ];

        foreach ($estados as [$codigo, $nombre, $orden, $esFinal]) {
            Estado::updateOrCreate(
                ['codigo' => $codigo],
                ['nombre' => $nombre, 'orden' => $orden, 'es_final' => $esFinal]
            );
        }
    }
}
