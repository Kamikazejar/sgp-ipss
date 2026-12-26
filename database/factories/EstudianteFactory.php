<?php

namespace Database\Factories;

use App\Models\Carrera;
use App\Models\Comuna;
use App\Models\Estudiante;
use App\Models\Usuario;
use App\Rules\RutChileno;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Estudiante>
 */
class EstudianteFactory extends Factory
{
    public function definition(): array
    {
        $cuerpo = (string) fake()->unique()->numberBetween(10000000, 25999999);

        return [
            'usuario_id' => Usuario::factory(),
            'carrera_id' => Carrera::factory(),
            'rut' => $cuerpo.'-'.RutChileno::digitoVerificador($cuerpo),
            'telefono' => '+569'.fake()->numerify('########'),
            'direccion' => fake()->streetAddress(),
            'comuna_id' => Comuna::factory(),
            'anio_ingreso' => fake()->numberBetween(2018, (int) now()->year),
            'trabaja_en_area' => false,
        ];
    }
}
