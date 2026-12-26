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
            [Estado::RECEPCIONADO, 'Recepcionado', 1, false],
            [Estado::EN_REVISION, 'En revisión', 2, false],
            // El código dice por qué está detenida; el nombre, de quién depende que avance.
            [Estado::REQUIERE_CORRECCION, 'Pendiente de estudiante', 3, false],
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
