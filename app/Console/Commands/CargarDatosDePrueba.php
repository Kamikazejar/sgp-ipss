<?php

namespace App\Console\Commands;

use App\Actions\EmitirCartaPresentacion;
use App\Models\ConfiguracionInstitucional;
use App\Models\Documento;
use App\Models\TipoDocumento;
use Database\Seeders\DatosDePruebaSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deja la plataforma con los datos de prueba del equipo, desde cero: borra la base de datos y
 * los archivos subidos, vuelve a crear las tablas con los catálogos y carga DatosDePruebaSeeder
 * (8 funcionarios y 56 estudiantes, contraseña 12345678). Sirve para la primera carga después de
 * descargar el proyecto y para reiniciar después de probar flujos, solicitudes o imágenes.
 *
 * Solo en local (APP_ENV=local).
 */
class CargarDatosDePrueba extends Command
{
    protected $signature = 'sgp:datos-prueba
        {--force : No pide confirmación}';

    protected $description = 'Borra la base de datos y los archivos subidos y carga los datos de prueba (solo en local)';

    /** Carpetas del disco privado con lo que sube o genera la plataforma. */
    public const CARPETAS = [
        'solicitudes',
        'observaciones',
        EmitirCartaPresentacion::CARPETA,
        TipoDocumento::PLANTILLA_CARPETA,
        ConfiguracionInstitucional::CARPETA,
    ];

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Este comando solo funciona en un entorno local (APP_ENV=local): borra toda la base de datos.');

            return self::FAILURE;
        }

        $baseDeDatos = config('database.connections.'.config('database.default').'.database');

        $this->warn("Se borrará TODO lo que hay en la base de datos «{$baseDeDatos}» y los archivos subidos");
        $this->warn('(storage/app/private: '.implode(', ', self::CARPETAS).').');
        $this->line('Después se cargan los catálogos y los datos de prueba, con la contraseña '.DatosDePruebaSeeder::CONTRASENA.'.');

        if (! $this->option('force') && ! $this->confirm('¿Continuar?', false)) {
            $this->info('No se hizo ningún cambio.');

            return self::SUCCESS;
        }

        $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);

        foreach (self::CARPETAS as $carpeta) {
            Storage::disk(Documento::DISCO)->deleteDirectory($carpeta);
        }

        $this->call('db:seed', ['--class' => DatosDePruebaSeeder::class, '--force' => true]);

        $this->newLine();
        $this->table(['Cuenta', 'Rol'], [
            ['administracion.prueba@ipss.cl', 'Administrador (todas las carreras)'],
            ['direccion.prueba@ipss.cl', 'Director de Ingeniería en Informática'],
            ['coordinacion.prueba@ipss.cl', 'Coordinadora de Ingeniería en Informática'],
            ['est01@estudiante.ipss.cl … est56@estudiante.ipss.cl', 'Estudiantes (cada número es un caso)'],
        ]);
        $this->info('Contraseña de todas las cuentas: '.DatosDePruebaSeeder::CONTRASENA.'. La lista completa está en el informe de avance.');

        return self::SUCCESS;
    }
}
