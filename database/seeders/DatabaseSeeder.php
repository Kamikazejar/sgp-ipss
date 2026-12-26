<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Catálogos. Los usuarios no se cargan aquí: los estudiantes se registran solos,
        // y las cuentas demo de dirección, coordinación y administración se crean con
        // DemoUserSeeder (aparte). RoleSeeder siembra también los permisos (PermisoSeeder).
        $this->call([
            RoleSeeder::class,
            CarreraSeeder::class,
            RegionComunaSeeder::class,
            ModalidadSeeder::class,
            EstadoSeeder::class,
            TipoDocumentoSeeder::class,
            PeriodoAcademicoSeeder::class,
            ConfiguracionInstitucionalSeeder::class,
        ]);
    }
}
