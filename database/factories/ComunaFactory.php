<?php

namespace Database\Factories;

use App\Models\Comuna;
use App\Models\Region;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comuna>
 */
class ComunaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'Comuna '.fake()->unique()->numerify('#####'),
            'region_id' => Region::factory(),
        ];
    }
}
