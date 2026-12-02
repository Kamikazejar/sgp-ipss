<?php

namespace Database\Seeders;

use App\Actions\RegistrarSolicitud;
use App\Models\Carrera;
use App\Models\Comuna;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\HistorialEstado;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Rol;
use App\Models\Usuario;
use App\Rules\RutChileno;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Datos de demostración (solo entorno local): 6 estudiantes ficticios de Ingeniería en
 * Informática, cada uno con una solicitud del T3-2026 en un estado distinto.
 *
 * Requiere los catálogos (DatabaseSeeder) y la cuenta de coordinación demo
 * (DemoUserSeeder), que figura como quien cambió los estados.
 *
 *   php artisan db:seed --class=DemoPracticeSeeder
 */
class DemoPracticeSeeder extends Seeder
{
    private const ESCENARIOS = [
        [1, Modalidad::CONVENCIONAL, Estado::PENDIENTE_VALIDACION],
        [2, Modalidad::EXPERIENCIA, Estado::EN_REVISION],
        [3, Modalidad::EMPRENDIMIENTO, Estado::REQUIERE_CORRECCION],
        [4, Modalidad::CLINICA, Estado::APROBADA],
        [5, Modalidad::CONVENCIONAL, Estado::APROBADA],
        [6, Modalidad::EXPERIENCIA, Estado::RECHAZADA],
    ];

    private const CORREO_COORDINACION = 'coordinacion.prueba@ipss.cl';

    /** @var list<string> */
    private array $temporales = [];

    public function run(RegistrarSolicitud $registrar): void
    {
        if (! app()->environment('local')) {
            $this->command->error('Este seeder solo puede ejecutarse en un entorno local.');

            return;
        }

        $coordinacion = Usuario::where('email', self::CORREO_COORDINACION)->first();

        if (! $coordinacion) {
            $this->command->error('Primero ejecuta DemoUserSeeder (falta la cuenta '.self::CORREO_COORDINACION.').');

            return;
        }

        $periodo = PeriodoAcademico::where(['anio' => 2026, 'trimestre' => 3])->firstOrFail();
        $carrera = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();
        $comuna = Comuna::where('nombre', 'Santiago')->firstOrFail();
        $rolEstudiante = Rol::where('nombre', 'estudiante')->firstOrFail();

        try {
            foreach (self::ESCENARIOS as [$numero, $codigoModalidad, $codigoEstado]) {
                $numero = str_pad((string) $numero, 2, '0', STR_PAD_LEFT);
                $email = 'demo.'.$numero.'@estudiante.ipss.cl';

                if (Usuario::where('email', $email)->exists()) {
                    $this->command->warn('Usuario existente, omitido: '.$email);

                    continue;
                }

                DB::transaction(function () use ($registrar, $numero, $email, $codigoModalidad, $codigoEstado, $periodo, $carrera, $comuna, $rolEstudiante, $coordinacion) {
                    $usuario = Usuario::create([
                        'nombre' => 'Estudiante Demo '.$numero,
                        'email' => $email,
                        'password' => Str::random(40), // Cuenta solo para mostrar datos en coordinación.
                    ]);
                    $usuario->roles()->attach($rolEstudiante->id);

                    $cuerpo = '990000'.$numero;
                    $estudiante = Estudiante::create([
                        'usuario_id' => $usuario->id,
                        'carrera_id' => $carrera->id,
                        'rut' => $cuerpo.'-'.RutChileno::digitoVerificador($cuerpo),
                        'telefono' => '+56 9 0000 00'.$numero,
                        'direccion' => 'Calle Demostración '.$numero,
                        'comuna_id' => $comuna->id,
                        'anio_ingreso' => 2023,
                    ]);

                    $modalidad = Modalidad::where('codigo', $codigoModalidad)->with('requisitos')->firstOrFail();

                    $solicitud = $registrar(
                        $estudiante,
                        $modalidad,
                        $periodo,
                        $this->datos($modalidad, $comuna, $numero),
                        $this->archivos($modalidad),
                    );

                    $this->avanzarEstado($solicitud->id, $codigoEstado, $coordinacion);
                });

                $this->command->info("Creado {$email}: {$codigoModalidad} / {$codigoEstado}");
            }
        } finally {
            foreach ($this->temporales as $ruta) {
                @unlink($ruta);
            }
        }
    }

    private function datos(Modalidad $modalidad, Comuna $comuna, string $numero): array
    {
        $datos = [
            'titulo_intermedio' => false,
            'cargo' => $modalidad->esEmprendimiento() ? 'Fundador y desarrollador' : 'Desarrollador de software',
            'horario' => 'Lunes a viernes, 09:00 a 18:00',
            'descripcion_funciones' => 'Desarrollo de aplicaciones web, bases de datos y soporte informático.',
            'fecha_inicio_practica' => '2026-10-05',
            'fecha_termino_practica' => '2026-12-18',
            'contrato_indefinido' => $modalidad->esExperiencia(),
        ];

        if ($modalidad->requiere_centro) {
            $datos += [
                'empresa_rut' => '76123456-0',
                'empresa_razon_social' => 'Empresa Demo SpA',
                'empresa_giro' => 'Servicios informáticos',
                'empresa_direccion' => 'Avenida Demostración 100',
                'empresa_comuna_id' => $comuna->id,
                'empresa_telefono' => '+56 2 2000 0000',
                'empresa_email' => 'contacto@empresa-demo.cl',
                'supervisor_rut' => '11111111-1',
                'supervisor_nombre' => 'Supervisora Demo',
                'supervisor_cargo' => 'Jefa de Informática',
                'supervisor_departamento' => 'Tecnología',
                'supervisor_telefono' => '+56 9 0000 0001',
                'supervisor_email' => 'supervisora@empresa-demo.cl',
            ];
        }

        return $datos;
    }

    /**
     * Un PDF mínimo por requisito (en los grupos alternativos, solo el primero).
     *
     * @return array<string, UploadedFile>
     */
    private function archivos(Modalidad $modalidad): array
    {
        $archivos = [];
        $gruposCubiertos = [];

        foreach ($modalidad->requisitos as $tipo) {
            $grupo = $tipo->pivot->grupo_alternativo;

            if ($grupo && in_array($grupo, $gruposCubiertos, true)) {
                continue;
            }

            $gruposCubiertos[] = $grupo;

            $ruta = tempnam(sys_get_temp_dir(), 'sgp');
            file_put_contents($ruta, "%PDF-1.4\n% Documento de demostración SGP-IPSS\n%%EOF\n");
            $this->temporales[] = $ruta;

            $archivos[$tipo->codigo] = new UploadedFile($ruta, $tipo->codigo.'-demo.pdf', 'application/pdf', null, true);
        }

        return $archivos;
    }

    /**
     * Lleva la solicitud desde pendiente_validacion hasta el estado del escenario,
     * pasando por en_revision, como lo haría coordinación.
     */
    private function avanzarEstado(int $solicitudId, string $codigoEstado, Usuario $coordinacion): void
    {
        $camino = match ($codigoEstado) {
            Estado::PENDIENTE_VALIDACION => [],
            Estado::EN_REVISION => [Estado::EN_REVISION],
            default => [Estado::EN_REVISION, $codigoEstado],
        };

        foreach ($camino as $codigo) {
            HistorialEstado::create([
                'solicitud_id' => $solicitudId,
                'estado_id' => Estado::porCodigo($codigo)->id,
                'usuario_id' => $coordinacion->id,
                'comentario' => 'Estado de demostración',
            ]);
        }
    }
}
