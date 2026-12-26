<?php

namespace Database\Seeders;

use App\Actions\RegistrarSolicitud;
use App\Models\Carrera;
use App\Models\Comuna;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\GrupoTrabajo;
use App\Models\HistorialEstado;
use App\Models\Inscrito;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Rules\RutChileno;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Datos de demostración del Taller de Integración (equipos de la Clínica Tecnológica, HU-03 E2,
 * y estudiantes individuales), solo en local. Los estudiantes ingresan
 * (equipo.NN@estudiante.ipss.cl) con la misma contraseña que las cuentas demo de DemoUserSeeder:
 *
 * - T3-2026, inscripción cerrada el 25-09 (Ingeniería en Informática): Grupo 1 confirmado con
 *   sección 51 y 4 integrantes (el 4.º, como excepción), Grupo 2 con 1 integrante, Grupo 3 con 2
 *   y cuatro estudiantes sin equipo, para probar «Repartir automáticamente» en «Equipos». Dos en
 *   Taller individual: una convalidación con sección 51 y una convencional sin sección. Una más
 *   de Técnico en Logística, sin equipo, que solo ve el administrador.
 * - T1-2027, inscripción abierta del 01-12-2026 al 06-01-2027 (lo crea si no existe): Grupo 1
 *   con 1 integrante, dos aprobadas sin equipo (ven el próximo paso destacado y forman su
 *   equipo en «Mi equipo») y una en revisión, para aprobarla y ver el aviso.
 *
 * Requiere los catálogos (DatabaseSeeder) y DemoUserSeeder (la cuenta de coordinación figura
 * como quien cambió los estados). Volver a ejecutarlo solo agrega a quienes falten.
 *
 *   php artisan db:seed --class=DemoEquiposSeeder
 */
class DemoEquiposSeeder extends Seeder
{
    private const INFORMATICA = 'Ingeniería en Informática';

    private const LOGISTICA = 'Técnico en Logística';

    private const CORREO_COORDINACION = 'coordinacion.prueba@ipss.cl';

    /** Clínica Tecnológica: [número, nombre, apellido, carrera, periodo ('T3' o 'T1'), estado, equipo (null: sin equipo)] */
    private const ESTUDIANTES = [
        [1, 'Camila', 'Rojas', self::INFORMATICA, 'T3', Estado::APROBADA, 'Grupo 1'],
        [2, 'Diego', 'Soto', self::INFORMATICA, 'T3', Estado::APROBADA, 'Grupo 1'],
        [3, 'Fernanda', 'Díaz', self::INFORMATICA, 'T3', Estado::APROBADA, 'Grupo 1'],
        [4, 'Tomás', 'Muñoz', self::INFORMATICA, 'T3', Estado::APROBADA, 'Grupo 2'],
        [5, 'Valentina', 'Pérez', self::INFORMATICA, 'T3', Estado::APROBADA, 'Grupo 3'],
        [6, 'Matías', 'González', self::INFORMATICA, 'T3', Estado::APROBADA, 'Grupo 3'],
        [7, 'Sofía', 'Herrera', self::INFORMATICA, 'T3', Estado::APROBADA, null],
        [8, 'Benjamín', 'Castro', self::INFORMATICA, 'T3', Estado::APROBADA, null],
        [9, 'Isidora', 'Fuentes', self::INFORMATICA, 'T3', Estado::APROBADA, null],
        [10, 'Joaquín', 'Vargas', self::INFORMATICA, 'T3', Estado::APROBADA, null],
        [11, 'Catalina', 'Navarro', self::LOGISTICA, 'T3', Estado::APROBADA, null],
        [12, 'Antonia', 'Reyes', self::INFORMATICA, 'T1', Estado::APROBADA, 'Grupo 1'],
        [13, 'Martín', 'Silva', self::INFORMATICA, 'T1', Estado::APROBADA, null],
        [14, 'Florencia', 'Torres', self::INFORMATICA, 'T1', Estado::APROBADA, null],
        [15, 'Lucas', 'Morales', self::INFORMATICA, 'T1', Estado::EN_REVISION, null],
        // 4.º integrante del Grupo 1: excepción autorizada por coordinación.
        [16, 'Agustín', 'Pino', self::INFORMATICA, 'T3', Estado::APROBADA, 'Grupo 1'],
    ];

    /** Taller individual, aprobadas en el T3-2026 (Informática): [número, nombre, apellido, modalidad, sección (null: sin sección)] */
    private const INDIVIDUALES = [
        [17, 'Ignacio', 'Rivas', Modalidad::EXPERIENCIA, '51'],
        [18, 'Javiera', 'Campos', Modalidad::CONVENCIONAL, null],
    ];

    /** Equipo confirmado por coordinación, con su sección del Taller (los demás, en formación). */
    private const CONFIRMADO = ['T3', 'Grupo 1', '51'];

    /** @var list<string> */
    private array $temporales = [];

    private Usuario $coordinacion;

    private Comuna $comuna;

    private Rol $rolEstudiante;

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

        $this->coordinacion = $coordinacion;
        $this->comuna = Comuna::where('nombre', 'Santiago')->firstOrFail();
        $this->rolEstudiante = Rol::where('nombre', Rol::ESTUDIANTE)->firstOrFail();

        $periodos = [
            'T3' => PeriodoAcademico::where(['anio' => 2026, 'trimestre' => 3])->firstOrFail(),
            'T1' => PeriodoAcademico::firstOrCreate(['anio' => 2027, 'trimestre' => 1], [
                'apertura_inscripcion' => '2026-12-01',
                'cierre_inscripcion' => '2027-01-06',
                'fecha_inicio' => '2027-01-11',
                'fecha_fin' => '2027-03-27',
                'activo' => false,
            ]),
        ];

        $carreras = Carrera::whereIn('nombre', [self::INFORMATICA, self::LOGISTICA])->get()->keyBy('nombre');
        $clinica = Modalidad::where('codigo', Modalidad::CLINICA)->with('requisitos')->firstOrFail();

        try {
            foreach (self::ESTUDIANTES as [$numero, $nombre, $apellido, $nombreCarrera, $clavePeriodo, $estado, $equipo]) {
                $this->crear($registrar, $numero, $nombre, $apellido, $carreras->get($nombreCarrera), $periodos[$clavePeriodo], $clinica, $estado,
                    function (Solicitud $solicitud) use ($clavePeriodo, $equipo) {
                        if ($equipo) {
                            $this->sumarAlEquipo($solicitud, $clavePeriodo, $equipo);
                        }
                    },
                    $equipo ?? '');
            }

            foreach (self::INDIVIDUALES as [$numero, $nombre, $apellido, $codigoModalidad, $seccion]) {
                $modalidad = Modalidad::where('codigo', $codigoModalidad)->with('requisitos')->firstOrFail();

                $this->crear($registrar, $numero, $nombre, $apellido, $carreras->get(self::INFORMATICA), $periodos['T3'], $modalidad, Estado::APROBADA,
                    function (Solicitud $solicitud) use ($seccion) {
                        if ($seccion) {
                            Inscrito::create(['solicitud_id' => $solicitud->id, 'seccion' => $seccion]);
                        }
                    },
                    'Taller individual'.($seccion ? ", sección {$seccion}" : ', sin sección'));
            }
        } finally {
            foreach ($this->temporales as $ruta) {
                @unlink($ruta);
            }
        }
    }

    /**
     * Crea al estudiante (si no existe) con su solicitud en ese estado; después, $despues($solicitud).
     *
     * @param  Closure(Solicitud): void  $despues
     */
    private function crear(
        RegistrarSolicitud $registrar,
        int $numero,
        string $nombre,
        string $apellido,
        Carrera $carrera,
        PeriodoAcademico $periodo,
        Modalidad $modalidad,
        string $estado,
        Closure $despues,
        string $detalle,
    ): void {
        $numero = str_pad((string) $numero, 2, '0', STR_PAD_LEFT);
        $email = 'equipo.'.$numero.'@estudiante.ipss.cl';

        if (Usuario::where('email', $email)->exists()) {
            $this->command->warn('Usuario existente, omitido: '.$email);

            return;
        }

        DB::transaction(function () use ($registrar, $numero, $email, $nombre, $apellido, $carrera, $periodo, $modalidad, $estado, $despues) {
            // Misma contraseña que las cuentas demo: se copia ya cifrada.
            $usuario = Usuario::create([
                'nombre' => $nombre,
                'apellido_paterno' => $apellido,
                'apellido_materno' => 'Demo',
                'email' => $email,
                'password' => $this->coordinacion->getAuthPassword(),
                'activo' => true,
            ]);
            $usuario->roles()->attach($this->rolEstudiante->id);

            $cuerpo = '980000'.$numero;
            $estudiante = Estudiante::create([
                'usuario_id' => $usuario->id,
                'carrera_id' => $carrera->id,
                'rut' => $cuerpo.'-'.RutChileno::digitoVerificador($cuerpo),
                'telefono' => '+56 9 1000 00'.$numero,
                'direccion' => 'Pasaje Equipos '.$numero,
                'comuna_id' => $this->comuna->id,
                'anio_ingreso' => 2023,
            ]);

            $solicitud = $registrar($estudiante, $modalidad, $periodo, $this->datos($modalidad), $this->archivos($modalidad));
            $this->avanzarEstado($solicitud, $estado);

            $despues($solicitud);
        });

        $this->command->info("Creado {$email}: {$carrera->nombre}, {$periodo->nombre}, {$modalidad->nombre}, {$estado}".($detalle !== '' ? ", {$detalle}" : ''));
    }

    /** Recepcionada → en revisión → (aprobada), como lo haría coordinación. */
    private function avanzarEstado(Solicitud $solicitud, string $estado): void
    {
        $camino = $estado === Estado::EN_REVISION ? [Estado::EN_REVISION] : [Estado::EN_REVISION, $estado];

        foreach ($camino as $codigo) {
            HistorialEstado::create([
                'solicitud_id' => $solicitud->id,
                'estado_id' => Estado::porCodigo($codigo)->id,
                'usuario_id' => $this->coordinacion->id,
                'comentario' => 'Estado de demostración',
            ]);
        }
    }

    /** Como si el estudiante hubiera creado el equipo o se hubiera unido a él. */
    private function sumarAlEquipo(Solicitud $solicitud, string $clavePeriodo, string $nombre): void
    {
        [$periodoConfirmado, $equipoConfirmado, $seccion] = self::CONFIRMADO;
        $confirmado = $clavePeriodo === $periodoConfirmado && $nombre === $equipoConfirmado;

        $grupo = GrupoTrabajo::firstOrCreate(
            ['periodo_id' => $solicitud->periodo_id, 'carrera_id' => $solicitud->estudiante->carrera_id, 'nombre' => $nombre],
            ['estado' => $confirmado ? GrupoTrabajo::CONFIRMADO : GrupoTrabajo::EN_FORMACION],
        );

        Inscrito::create([
            'solicitud_id' => $solicitud->id,
            'grupo_id' => $grupo->id,
            'seccion' => $confirmado ? $seccion : null,
        ]);
    }

    /** Los datos del formulario: la Clínica no tiene cargo, funciones, fechas ni centro de práctica. */
    private function datos(Modalidad $modalidad): array
    {
        $datos = ['titulo_intermedio' => false];

        if ($modalidad->esClinica()) {
            return $datos;
        }

        $datos += [
            'cargo' => $modalidad->esEmprendimiento() ? 'Fundador y desarrollador' : 'Desarrollador de software',
            'descripcion_funciones' => 'Desarrollo de aplicaciones web, bases de datos y soporte informático.',
            'fecha_inicio_practica' => '2026-10-05',
            'fecha_termino_practica' => '2026-12-18',
            'contrato_indefinido' => $modalidad->esExperiencia(),
        ];

        if ($modalidad->requiere_centro) {
            $datos += [
                'empresa_rut' => '76123456-0',
                'empresa_razon_social' => 'Empresa Demo SpA',
                'supervisor_rut' => '11111111-1',
                'supervisor_nombre' => 'Supervisora Demo',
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
}
