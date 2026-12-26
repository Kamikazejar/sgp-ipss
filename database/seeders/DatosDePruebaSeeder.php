<?php

namespace Database\Seeders;

use App\Actions\AsignarSeccionTaller;
use App\Actions\CambiarEstadoSolicitud;
use App\Actions\ConformarEquipos;
use App\Actions\InscribirDeOficio;
use App\Actions\RegistrarSolicitud;
use App\Actions\ResponderCorreccion;
use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\CentroPractica;
use App\Models\Comuna;
use App\Models\ConfiguracionInstitucional;
use App\Models\Documento;
use App\Models\Estudiante;
use App\Models\GrupoTrabajo;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\PeriodoAcademico;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Supervisor;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use App\Rules\RutChileno;
use App\Support\ListaTaller;
use App\Support\TextoEnriquecido;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Datos de prueba para el equipo (solo en local): 8 funcionarios y 56 estudiantes con todos los
 * casos del sistema, todas las cuentas con la contraseña 12345678. Lo carga desde cero, con la
 * base de datos y los archivos, el comando `php artisan sgp:datos-prueba`; la lista de cuentas y
 * de pruebas está en el informe de avance (pestañas «Datos de prueba» y «Pruebas por función»).
 *
 * Todo pasa por las acciones del sistema (RegistrarSolicitud, CambiarEstadoSolicitud,
 * ResponderCorreccion, ConformarEquipos, InscribirDeOficio...), con el reloj puesto en la fecha
 * de cada paso: el historial, la bitácora, los avisos y las cartas quedan como si se hubiera
 * usado la plataforma. Durante la carga los correos no salen (mailer «array»).
 *
 * Fechas: el escenario está armado para el martes 08-12-2026 (REFERENCIA), con el T2-2026
 * terminado, el T3-2026 en curso (inscripción cerrada; el trimestre termina el 20-12) y la
 * inscripción del T1-2027 abierta (del 01-12-2026 al 06-01-2027). Al cargarlo, todas las fechas
 * se corren las semanas completas que van de ese día a hoy (desfaseEnDias): se cargue cuando se
 * cargue, el día de la carga es en el escenario uno entre el 08-12 y el 14-12, cada fecha cae en
 * el mismo día de la semana y el T3-2026 sigue en curso por lo menos seis días más. Los nombres
 * de los periodos (T2-2026, T3-2026, T1-2027) no cambian.
 *
 * Plantillas, logo, firma y timbre salen de database/datos-prueba.
 */
class DatosDePruebaSeeder extends Seeder
{
    public const CONTRASENA = '12345678';

    /** El día para el que está armado el escenario (ver arriba). */
    public const REFERENCIA = '2026-12-08';

    /** Archivos que se cargan (plantillas e imágenes de la carta), relativos a la raíz del proyecto. */
    public const CARPETA = 'database/datos-prueba';

    public const INFORMATICA = 'Ingeniería en Informática';

    public const LOGISTICA = 'Técnico en Logística';

    public const ROL_TUTORIA = 'tutoria';

    /** [correo, nombres, apellido paterno, apellido materno, roles, carreras a cargo, activo] */
    public const FUNCIONARIOS = [
        ['administracion.prueba@ipss.cl', 'Patricia', 'Soto', 'Lagos', [Rol::ADMINISTRADOR], [], true],
        ['direccion.prueba@ipss.cl', 'Rodrigo', 'Valenzuela', 'Reyes', [Rol::DIRECTOR], [self::INFORMATICA], true],
        ['coordinacion.prueba@ipss.cl', 'Paula', 'Contreras', 'Vidal', [Rol::COORDINADOR], [self::INFORMATICA], true],
        ['direccion.logistica@ipss.cl', 'Hernán', 'Carrasco', 'Pizarro', [Rol::DIRECTOR], [self::LOGISTICA], true],
        ['coordinacion.logistica@ipss.cl', 'Daniela', 'Fuentes', 'Araya', [Rol::COORDINADOR], [self::LOGISTICA], true],
        ['coordinacion.compartida@ipss.cl', 'Marcela', 'Ortiz', 'Bravo', [Rol::COORDINADOR], [self::INFORMATICA, self::LOGISTICA], true],
        ['tutoria.prueba@ipss.cl', 'Javier', 'Leiva', 'Mora', [self::ROL_TUTORIA], [self::INFORMATICA], true],
        ['coordinacion.inactiva@ipss.cl', 'Ricardo', 'Peña', 'Salas', [Rol::COORDINADOR], [self::INFORMATICA], false],
    ];

    /*
    | Estudiantes: [número, nombres, apellido paterno, apellido materno, carrera, periodo, modalidad, pasos, extra].
    | Correo estNN@estudiante.ipss.cl; RUT 97.000.0NN. Pasos de la solicitud: T tomar (en revisión),
    | C pedir corrección, R el estudiante responde, A aprobar, X rechazar. Extra: intermedio, equipo
    | ('crea' o el que se une), seccion, oficio ('nueva' o 'existente'), sin_perfil, inactivo.
    */
    public const ESTUDIANTES = [
        // T1-2027, inscripción abierta: una solicitud en cada estado de cada modalidad.
        [1, 'Camila Andrea', 'Rojas', 'Fuentes', self::INFORMATICA, 'T1', Modalidad::CONVENCIONAL, '', []],
        [2, 'Diego Ignacio', 'Soto', 'Muñoz', self::INFORMATICA, 'T1', Modalidad::CONVENCIONAL, 'T', []],
        [3, 'Fernanda Paz', 'Díaz', 'Herrera', self::INFORMATICA, 'T1', Modalidad::CONVENCIONAL, 'TC', []],
        [4, 'Tomás Alonso', 'Muñoz', 'Castro', self::INFORMATICA, 'T1', Modalidad::CONVENCIONAL, 'TCR', []],
        [5, 'Valentina Ignacia', 'Pérez', 'Navarro', self::INFORMATICA, 'T1', Modalidad::CONVENCIONAL, 'TCRA', []],
        [6, 'Matías Andrés', 'González', 'Vera', self::INFORMATICA, 'T1', Modalidad::CONVENCIONAL, 'TX', []],
        [7, 'Sofía Antonia', 'Herrera', 'Ríos', self::INFORMATICA, 'T1', Modalidad::EXPERIENCIA, '', []],
        [8, 'Benjamín José', 'Castro', 'Lagos', self::INFORMATICA, 'T1', Modalidad::EXPERIENCIA, 'T', []],
        [9, 'Isidora Belén', 'Fuentes', 'Paredes', self::INFORMATICA, 'T1', Modalidad::EXPERIENCIA, 'TC', []],
        [10, 'Joaquín Esteban', 'Vargas', 'Molina', self::INFORMATICA, 'T1', Modalidad::EXPERIENCIA, 'TA', []],
        [11, 'Antonia Javiera', 'Reyes', 'Cárdenas', self::INFORMATICA, 'T1', Modalidad::EXPERIENCIA, 'TX', []],
        [12, 'Martín Alejandro', 'Silva', 'Espinoza', self::INFORMATICA, 'T1', Modalidad::EMPRENDIMIENTO, '', []],
        [13, 'Florencia Sofía', 'Torres', 'Gallardo', self::INFORMATICA, 'T1', Modalidad::EMPRENDIMIENTO, 'T', []],
        [14, 'Lucas Felipe', 'Morales', 'Sepúlveda', self::INFORMATICA, 'T1', Modalidad::EMPRENDIMIENTO, 'TC', []],
        [15, 'Agustina Paz', 'Pino', 'Bustos', self::INFORMATICA, 'T1', Modalidad::EMPRENDIMIENTO, 'TA', ['empresa_propia' => true]],
        [16, 'Vicente Tomás', 'Rivas', 'Saavedra', self::INFORMATICA, 'T1', Modalidad::CLINICA, '', []],
        [17, 'Emilia Fernanda', 'Campos', 'Toro', self::INFORMATICA, 'T1', Modalidad::CLINICA, 'T', []],
        [18, 'Maximiliano', 'Navarro', 'Garrido', self::INFORMATICA, 'T1', Modalidad::CLINICA, 'TA', ['equipo' => 'crea']],
        [19, 'Josefa Catalina', 'Vera', 'Olivares', self::INFORMATICA, 'T1', Modalidad::CLINICA, 'TA', ['equipo' => 'crea']],
        [20, 'Gaspar Nicolás', 'Bravo', 'Figueroa', self::INFORMATICA, 'T1', Modalidad::CLINICA, 'TA', ['equipo' => 'Grupo 2']],
        [21, 'Trinidad Belén', 'Araya', 'Pizarro', self::INFORMATICA, 'T1', Modalidad::CLINICA, 'TA', []],
        [22, 'Cristóbal Andrés', 'Sandoval', 'Riquelme', self::INFORMATICA, 'T1', Modalidad::CLINICA, 'TA', []],
        [23, 'Martina Ignacia', 'Carrasco', 'Alarcón', self::INFORMATICA, 'T1', Modalidad::CLINICA, 'TA', []],
        [24, 'Felipe Antonio', 'Medina', 'Salazar', self::INFORMATICA, 'T1', Modalidad::CLINICA, 'TX', []],
        [25, 'Renata Paz', 'Ortiz', 'Venegas', self::INFORMATICA, 'T1', Modalidad::CONVENCIONAL, 'T', ['intermedio' => true]],

        // T3-2026, en curso y con la inscripción cerrada: el Taller de Integración. Al repartir a los
        // seis sin equipo (est29, est33 a est35, est40 y est41), todos los equipos quedan llenos; si
        // después se aprueba a est36, queda sola sin un equipo con cupo: el caso de la «Excepción».
        [26, 'Javiera Constanza', 'Leiva', 'Cortés', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', ['equipo' => 'crea']],
        [27, 'Sebastián Ignacio', 'Tapia', 'Henríquez', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', ['equipo' => 'Grupo 1']],
        [28, 'Catalina Sofía', 'Peña', 'Miranda', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', ['equipo' => 'Grupo 1']],
        [29, 'Ignacio Matías', 'Fuentealba', 'Rojas', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', []],
        [30, 'Amanda Valentina', 'Cáceres', 'Vidal', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', ['equipo' => 'crea']],
        [31, 'Bastián Alonso', 'Godoy', 'Zúñiga', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', ['equipo' => 'crea']],
        [32, 'Antonella', 'Vidal', 'Orellana', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', ['equipo' => 'Grupo 3']],
        [33, 'Simón Andrés', 'Jara', 'Fernández', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', []],
        [34, 'Maite Josefa', 'Salinas', 'Rubio', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', []],
        [35, 'Alonso Vicente', 'Figueroa', 'Mella', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'TA', []],
        [36, 'Colomba Isidora', 'Riquelme', 'Soto', self::INFORMATICA, 'T3', Modalidad::CLINICA, 'T', []],
        [37, 'Nicolás Felipe', 'Espinoza', 'Arancibia', self::INFORMATICA, 'T3', Modalidad::EXPERIENCIA, 'TA', ['seccion' => '51']],
        [38, 'Ignacia Belén', 'Alarcón', 'Paz', self::INFORMATICA, 'T3', Modalidad::CONVENCIONAL, 'TA', []],
        [39, 'Franco Emilio', 'Gallardo', 'Vergara', self::INFORMATICA, 'T3', Modalidad::EMPRENDIMIENTO, 'TA', []],
        [40, 'Rocío Antonia', 'Sepúlveda', 'Lobos', self::INFORMATICA, 'T3', null, '', ['oficio' => 'nueva']],
        [41, 'Julián Andrés', 'Paredes', 'Muñoz', self::INFORMATICA, 'T3', null, '', ['oficio' => 'existente']],
        [42, 'Paz Valentina', 'Zúñiga', 'Hidalgo', self::INFORMATICA, 'T3', Modalidad::CONVENCIONAL, 'TC', []],

        // T2-2026, terminado: los casos que dependen de una solicitud anterior.
        [43, 'Andrés Felipe', 'Olivares', 'Tapia', self::INFORMATICA, 'T2', Modalidad::CONVENCIONAL, 'TA', []],
        [44, 'Carolina Isabel', 'Henríquez', 'Jara', self::INFORMATICA, 'T2', Modalidad::EXPERIENCIA, 'TA', ['intermedio' => true]],
        [45, 'Pablo Ignacio', 'Garrido', 'Salinas', self::INFORMATICA, 'T2', Modalidad::CLINICA, 'T', []],
        [46, 'Daniela Paz', 'Cortés', 'Godoy', self::INFORMATICA, 'T2', Modalidad::CONVENCIONAL, 'TX', []],

        // Sin solicitud.
        [47, 'Francisco Javier', 'Miranda', 'Cáceres', self::INFORMATICA, null, null, '', []],
        [48, 'Valeria Ignacia', 'Orellana', 'Jara', self::INFORMATICA, null, null, '', []],
        [49, 'Benjamín Alonso', 'Hidalgo', 'Tapia', self::INFORMATICA, null, null, '', []],
        [50, 'Laura Sofía', 'Zamora', 'Pinto', self::INFORMATICA, null, null, '', ['sin_perfil' => true]],
        [51, 'Gonzalo Andrés', 'Lobos', 'Rivera', self::INFORMATICA, null, null, '', ['inactivo' => true]],
        [52, 'Constanza Belén', 'Mella', 'Aguilera', self::INFORMATICA, null, null, '', []],

        // Técnico en Logística: solo la ven su dirección, su coordinación, la compartida y el administrador.
        [53, 'Diego Alejandro', 'Arancibia', 'Núñez', self::LOGISTICA, 'T1', Modalidad::CONVENCIONAL, 'T', []],
        [54, 'Camila Fernanda', 'Núñez', 'Sanhueza', self::LOGISTICA, 'T3', Modalidad::CLINICA, 'TA', []],
        [55, 'Matías Ignacio', 'Sanhueza', 'Rebolledo', self::LOGISTICA, 'T1', Modalidad::EXPERIENCIA, '', []],
        [56, 'Josefina Paz', 'Rebolledo', 'Valdés', self::LOGISTICA, null, null, '', []],
    ];

    /** [cuerpo del RUT, razón social, activa, supervisores: [cuerpo del RUT, nombre, teléfono, correo]] */
    public const EMPRESAS = [
        [76900001, 'Soluciones Tecnológicas Demo SpA', true, [
            [15900001, 'Carolina Méndez Ruiz', '+56 9 6100 0001', 'cmendez@soluciones-demo.cl'],
            [15900002, 'Jorge Ibarra Soto', '+56 9 6100 0002', 'jibarra@soluciones-demo.cl'],
        ]],
        [76900002, 'Banco Ficticio Demo S.A.', true, [[15900003, 'Mónica Aravena Lillo', '+56 9 6100 0003', 'maravena@banco-demo.cl']]],
        [76900003, 'Logística Andina Demo Ltda.', true, [[15900004, 'Patricio Núñez Pérez', '+56 9 6100 0004', 'pnunez@logistica-demo.cl']]],
        [76900004, 'Retail Sur Demo SpA', true, [[15900005, 'Claudia Vega Ortiz', '+56 9 6100 0005', 'cvega@retailsur-demo.cl']]],
        // Inactiva, sin solicitudes: al escribir su RUT en el formulario se autocompleta y se reactiva.
        [76900005, 'Comercial Antigua Demo Ltda.', false, [[15900006, 'Ramón Silva Castro', '+56 9 6100 0006', 'rsilva@antigua-demo.cl']]],
    ];

    /**
     * [año, trimestre, apertura, cierre, inicio, fin, activo]. Como todas las fechas de esta clase,
     * son las del escenario: al cargar se corren (desfaseEnDias).
     */
    private const PERIODOS = [
        'T2' => [2026, 2, '2026-04-13', '2026-05-29', '2026-06-08', '2026-08-29', false],
        'T3' => [2026, 3, '2026-08-12', '2026-09-25', '2026-10-05', '2026-12-20', true],
        'T1' => [2027, 1, '2026-12-01', '2027-01-06', '2027-01-11', '2027-03-27', false],
    ];

    /** Cuándo se inscribe el primero de cada periodo (los demás, unos minutos después, en orden). */
    private const INICIO_DE_INSCRIPCIONES = ['T2' => '2026-04-20 09:00', 'T3' => '2026-08-17 09:00', 'T1' => '2026-12-01 09:00'];

    /** Días después de la inscripción en que ocurre cada paso (el 1.º, el 2.º...). */
    private const DIAS_DE_CADA_PASO = [1, 2, 4, 6];

    private const CORRECCIONES = [
        Modalidad::CONVENCIONAL => '<p>Revisamos tu solicitud y necesitamos que corrijas lo siguiente:</p><ul><li>La <strong>ficha de inscripción</strong> no tiene la firma de tu supervisor.</li><li>Las fechas de la práctica no coinciden con las de la ficha.</li></ul>',
        Modalidad::EXPERIENCIA => '<p>El <strong>certificado</strong> que adjuntaste no se lee bien. Súbelo de nuevo, escaneado completo.</p>',
        Modalidad::EMPRENDIMIENTO => '<p>El <strong>certificado de inicio de actividades</strong> debe tener al menos un año de antigüedad. Revisa la fecha y adjunta el correcto.</p>',
        Modalidad::CLINICA => '<p>La ficha de inscripción está incompleta: falta marcar la opción «Clínica Tecnológica».</p>',
    ];

    private const RECHAZOS = [
        Modalidad::CONVENCIONAL => '<p>Las funciones descritas <strong>no corresponden al área de la carrera</strong>. Puedes inscribir otra práctica.</p>',
        Modalidad::EXPERIENCIA => '<p>Los documentos no acreditan <strong>un año de experiencia</strong> en el área, como exige la convalidación.</p>',
        Modalidad::EMPRENDIMIENTO => '<p>El emprendimiento no tiene ventas que acrediten su funcionamiento.</p>',
        Modalidad::CLINICA => '<p>La ficha adjunta corresponde a otra carrera. Inscríbete de nuevo con tu ficha.</p>',
    ];

    private const RESPUESTA = '<p>Adjunto la ficha corregida, con la firma de mi supervisor y las fechas de la práctica.</p>';

    /** @var array<string, Usuario> */
    private array $funcionarios = [];

    /** @var array<int, Usuario> */
    private array $estudiantes = [];

    /** @var array<int, Solicitud> */
    private array $solicitudes = [];

    /** @var array<string, PeriodoAcademico> */
    private array $periodos = [];

    /** @var array<string, Carrera> */
    private array $carreras = [];

    /** @var list<int> */
    private array $comunas = [];

    /** @var list<string> */
    private array $temporales = [];

    private string $contrasenaCifrada;

    /** Días que se corren las fechas del escenario en esta carga. */
    private int $desfase = 0;

    public function __construct(
        private RegistrarSolicitud $registrar,
        private CambiarEstadoSolicitud $cambiarEstado,
        private ResponderCorreccion $responder,
        private ConformarEquipos $equipos,
        private InscribirDeOficio $inscribirDeOficio,
        private AsignarSeccionTaller $asignarSeccion,
    ) {}

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->error('Los datos de prueba solo se cargan en un entorno local (APP_ENV=local).');

            return;
        }

        if (Usuario::where('email', self::FUNCIONARIOS[0][0])->exists()) {
            $this->command?->warn('Los datos de prueba ya están cargados. Para empezar de cero: php artisan sgp:datos-prueba');

            return;
        }

        if (! Rol::where('nombre', Rol::ESTUDIANTE)->exists() || Modalidad::count() === 0) {
            $this->command?->error('Faltan los catálogos. Primero: php artisan migrate:fresh --seed');

            return;
        }

        // Los avisos quedan en el panel de cada uno, pero sus correos no salen mientras se carga.
        $correoAntes = config('mail.default');
        $relojAntes = Carbon::getTestNow();
        $this->desfase = self::desfaseEnDias();
        config(['mail.default' => 'array']);

        try {
            $this->prepararCatalogos();
            $this->crearFuncionarios();
            $this->configurarCarta();
            $this->subirPlantillas();
            $this->crearEmpresas();

            // Por periodo, en orden de fechas: así los folios y las cartas quedan correlativos.
            foreach (['T2', 'T3', 'T1'] as $periodo) {
                $this->crearSolicitudesDel($periodo);
            }

            $this->formarEquipos();
            $this->inscribirDeOficio();
            $this->crearEstudiantesSinSolicitud();
        } finally {
            Carbon::setTestNow($relojAntes);
            config(['mail.default' => $correoAntes]);
            Auth::forgetUser();

            foreach ($this->temporales as $ruta) {
                @unlink($ruta);
            }
        }

        $this->command?->info(sprintf(
            'Datos de prueba cargados: %d funcionarios y %d estudiantes, con la contraseña %s.',
            count(self::FUNCIONARIOS),
            count(self::ESTUDIANTES),
            self::CONTRASENA,
        ));
        $this->command?->line(sprintf(
            'Periodos: T2-2026 terminado; T3-2026 en curso hasta el %s (inscripción cerrada); T1-2027 con la inscripción abierta hasta el %s.',
            $this->periodos['T3']->fecha_fin->format('d-m-Y'),
            $this->periodos['T1']->cierre_inscripcion->format('d-m-Y'),
        ));
    }

    /**
     * Cuántos días se corren las fechas del escenario si los datos se cargan ese día (hoy, si no
     * se indica): las semanas completas desde REFERENCIA (negativas si es antes). Cero el mismo día.
     */
    public static function desfaseEnDias(?CarbonInterface $dia = null): int
    {
        $dias = (int) round(Carbon::parse(self::REFERENCIA)->startOfDay()->diffInDays(($dia ?? now())->copy()->startOfDay(), false));

        return (int) floor($dias / 7) * 7;
    }

    // ----- Catálogos, funcionarios, configuración y plantillas -----

    private function prepararCatalogos(): void
    {
        $this->contrasenaCifrada = Hash::make(self::CONTRASENA);

        foreach (self::PERIODOS as $clave => [$anio, $trimestre, $apertura, $cierre, $inicio, $fin, $activo]) {
            $this->periodos[$clave] = PeriodoAcademico::updateOrCreate(['anio' => $anio, 'trimestre' => $trimestre], [
                'apertura_inscripcion' => $this->corrida($apertura)->toDateString(),
                'cierre_inscripcion' => $this->corrida($cierre)->toDateString(),
                'fecha_inicio' => $this->corrida($inicio)->toDateString(),
                'fecha_fin' => $this->corrida($fin)->toDateString(),
                'activo' => $activo,
            ]);
        }

        foreach ([self::INFORMATICA, self::LOGISTICA] as $nombre) {
            $this->carreras[$nombre] = Carrera::where('nombre', $nombre)->firstOrFail();
        }

        $this->comunas = Comuna::whereIn('nombre', ['Santiago', 'Providencia', 'Ñuñoa', 'Maipú', 'La Florida', 'Puente Alto'])
            ->pluck('id')->all() ?: Comuna::limit(1)->pluck('id')->all();

        if ($this->comunas === []) {
            throw new RuntimeException('No hay comunas cargadas: corre primero php artisan migrate:fresh --seed');
        }
    }

    private function crearFuncionarios(): void
    {
        $this->en('2026-04-01 08:00');

        // Rol personalizado, como los que crea el administrador en «Roles y permisos»: solo ve solicitudes.
        $tutoria = Rol::firstOrCreate(['nombre' => self::ROL_TUTORIA], ['descripcion' => 'Tutoría']);
        $tutoria->permisos()->sync(Permiso::where('nombre', Permiso::SOLICITUDES_VER)->pluck('id'));

        foreach (self::FUNCIONARIOS as [$email, $nombre, $paterno, $materno, $roles, $carreras, $activo]) {
            $usuario = Usuario::create([
                'nombre' => $nombre,
                'apellido_paterno' => $paterno,
                'apellido_materno' => $materno,
                'email' => $email,
                'password' => $this->contrasenaCifrada,
                'activo' => $activo,
            ]);

            $usuario->roles()->attach(Rol::whereIn('nombre', $roles)->pluck('id'));

            foreach ($carreras as $carrera) {
                $usuario->carrerasACargo()->attach($this->carreras[$carrera]->id, ['cargo' => $roles[0]]);
            }

            $this->funcionarios[$email] = $usuario;
        }
    }

    /** Lo que pide la carta de presentación (logo, timbre, firma de prueba), como lo dejaría el administrador. */
    private function configurarCarta(): void
    {
        $administrador = $this->funcionario('administracion.prueba@ipss.cl');
        $director = $this->funcionario('direccion.prueba@ipss.cl');

        $valores = [
            'rut_institucion' => '77777777-'.RutChileno::digitoVerificador('77777777'),
            'firmante_1_nombre' => $director->nombre_completo,
            'firmante_1_cargo' => 'Director de Carrera',
            'logo' => $this->guardarArchivo('imagenes/logo.png', ConfiguracionInstitucional::CARPETA),
            'timbre' => $this->guardarArchivo('imagenes/timbre.png', ConfiguracionInstitucional::CARPETA),
            'firmante_1_firma' => $this->guardarArchivo('imagenes/firma.png', ConfiguracionInstitucional::CARPETA),
        ];

        foreach ($valores as $clave => $valor) {
            ConfiguracionInstitucional::updateOrCreate(['clave' => $clave], [
                'valor' => $valor,
                'tipo_valor' => ConfiguracionInstitucional::CLAVES[$clave]['tipo'],
                'actualizado_por' => $administrador->id,
            ]);
        }

        // El área que dice la carta de cada carrera (la ventana de aprobación la propone).
        ConfiguracionInstitucional::recordarAreaDeCarrera($this->carreras[self::INFORMATICA], 'Informática', $director);
        ConfiguracionInstitucional::recordarAreaDeCarrera($this->carreras[self::LOGISTICA], 'Logística', $this->funcionario('direccion.logistica@ipss.cl'));
    }

    /** Las plantillas que tenía subidas la plataforma: ficha, RTM y un documento informativo solo para el panel. */
    private function subirPlantillas(): void
    {
        $coordinacion = $this->funcionario('coordinacion.prueba@ipss.cl');

        $descripcion = TipoDocumento::firstOrCreate(['codigo' => 'descripcion_del_proceso_y_sus_asignaturas'], [
            'nombre' => 'Descripción del proceso y sus asignaturas',
            'extension_permitida' => 'pdf',
            'tamano_max_kb' => TipoDocumento::PLANTILLA_MAX_KB,
            'generado_por_sistema' => false,
        ]);

        $plantillas = [
            [TipoDocumento::where('codigo', 'ficha_inscripcion')->firstOrFail(), 'plantillas/ficha-de-inscripcion.docx', 'Formulario Solicitud Inscripción - IPSS.docx'],
            [TipoDocumento::where('codigo', 'rtm_inicial')->firstOrFail(), 'plantillas/registro-de-trabajo-mensual.docx', 'Registro de Trabajo Mensual - Convalidación Experiencia Profesional o Emprendimiento.docx'],
            [$descripcion, 'plantillas/descripcion-del-proceso-y-sus-asignaturas.pdf', 'Descripción del proceso y sus asignaturas.pdf'],
        ];

        foreach ($plantillas as [$tipo, $archivo, $nombre]) {
            $tipo->update([
                'plantilla_ruta' => $this->guardarArchivo($archivo, TipoDocumento::PLANTILLA_CARPETA),
                'plantilla_nombre' => $nombre,
                'plantilla_actualizada_en' => now(),
                'plantilla_actualizada_por' => $coordinacion->id,
            ]);

            BitacoraAuditoria::registrar('subir_plantilla', $tipo, ['tipo_documento' => $tipo->codigo, 'antes' => null, 'despues' => $nombre], $coordinacion->id);
        }
    }

    private function crearEmpresas(): void
    {
        foreach (self::EMPRESAS as [$cuerpo, $razonSocial, $activa, $supervisores]) {
            $centro = CentroPractica::create(['rut_empresa' => $this->rut($cuerpo), 'razon_social' => $razonSocial, 'activo' => $activa]);

            foreach ($supervisores as [$rut, $nombre, $telefono, $email]) {
                Supervisor::create([
                    'centro_practica_id' => $centro->id,
                    'rut' => $this->rut($rut),
                    'nombre' => $nombre,
                    'telefono' => $telefono,
                    'email' => $email,
                    'activo' => $activa,
                ]);
            }
        }
    }

    // ----- Estudiantes y solicitudes -----

    private function crearSolicitudesDel(string $clavePeriodo): void
    {
        $orden = 0;

        foreach (self::ESTUDIANTES as [$numero, $nombres, $paterno, $materno, $carrera, $periodo, $modalidad, $pasos, $extra]) {
            if ($periodo !== $clavePeriodo || $modalidad === null) {
                continue;
            }

            $inscripcion = Carbon::parse(self::INICIO_DE_INSCRIPCIONES[$clavePeriodo])->addMinutes(35 * $orden++);

            $this->en($inscripcion->copy()->subDay());
            $estudiante = $this->crearEstudiante($numero, $nombres, $paterno, $materno, $carrera, $extra);

            $this->en($inscripcion);
            $solicitud = $this->inscribir($estudiante, $modalidad, $this->periodos[$clavePeriodo], $extra, $numero);

            foreach (str_split($pasos) as $indice => $paso) {
                if ($paso === '') {
                    continue;
                }

                $this->en($inscripcion->copy()->addDays(self::DIAS_DE_CADA_PASO[$indice])->setTime(10, 0)->addMinutes(15 * $orden));
                $this->darPaso($solicitud, $paso, $carrera);
            }

            if (isset($extra['seccion'])) {
                $this->en('2026-10-08 09:30');
                $this->comoUsuario($this->coordinacionDe($carrera), fn () => $this->asignarSeccion->aIndividual($solicitud->fresh(), $extra['seccion']));
            }

            $this->solicitudes[$numero] = $solicitud;
        }
    }

    /** @param  array<string, mixed>  $extra */
    private function crearEstudiante(int $numero, string $nombres, string $paterno, string $materno, string $carrera, array $extra): Estudiante|Usuario
    {
        $usuario = Usuario::create([
            'nombre' => $nombres,
            'apellido_paterno' => $paterno,
            'apellido_materno' => $materno,
            'email' => $this->correo($numero),
            'password' => $this->contrasenaCifrada,
            'activo' => ! ($extra['inactivo'] ?? false),
        ]);
        $usuario->roles()->attach(Rol::where('nombre', Rol::ESTUDIANTE)->value('id'));
        $this->estudiantes[$numero] = $usuario;

        // Se registró, pero nunca completó su perfil: al entrar, la plataforma se lo pide.
        if ($extra['sin_perfil'] ?? false) {
            return $usuario;
        }

        return Estudiante::create([
            'usuario_id' => $usuario->id,
            'carrera_id' => $this->carreras[$carrera]->id,
            'rut' => $this->rut(97000000 + $numero),
            'telefono' => sprintf('+56 9 7000 %04d', $numero),
            'direccion' => 'Av. Demostración '.(100 + $numero),
            'comuna_id' => $this->comunas[$numero % count($this->comunas)],
            'anio_ingreso' => $numero % 3 === 0 ? 2022 : 2023,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function inscribir(Estudiante $estudiante, string $codigoModalidad, PeriodoAcademico $periodo, array $extra, int $numero): Solicitud
    {
        $modalidad = Modalidad::where('codigo', $codigoModalidad)->with('requisitos')->firstOrFail();

        return ($this->registrar)(
            $estudiante->load('carrera', 'usuario'),
            $modalidad,
            $periodo,
            $this->datosDelFormulario($modalidad, $periodo, $estudiante, $extra, $numero),
            $this->documentos($modalidad, $estudiante, $numero % 2 === 1),
        );
    }

    /** @param  array<string, mixed>  $extra */
    private function datosDelFormulario(Modalidad $modalidad, PeriodoAcademico $periodo, Estudiante $estudiante, array $extra, int $numero): array
    {
        $datos = ['titulo_intermedio' => (bool) ($extra['intermedio'] ?? false)];

        if ($modalidad->esClinica()) {
            return $datos;
        }

        $esLogistica = $estudiante->carrera->nombre === self::LOGISTICA;

        $datos += [
            'cargo' => match (true) {
                $modalidad->esEmprendimiento() => 'Fundador y desarrollador',
                $esLogistica => 'Asistente de operaciones logísticas',
                $modalidad->esExperiencia() => 'Analista programador',
                default => 'Practicante de desarrollo de software',
            },
            'descripcion_funciones' => $esLogistica
                ? 'Control de inventario, recepción y despacho de mercadería y apoyo en la planificación de rutas.'
                : 'Desarrollo y mantención de aplicaciones web, consultas a bases de datos y soporte a usuarios.',
            'fecha_inicio_practica' => $periodo->fecha_inicio->toDateString(),
            'fecha_termino_practica' => $periodo->fecha_fin->copy()->subDays(2)->toDateString(),
            'contrato_indefinido' => $modalidad->esExperiencia(),
        ];

        if ($modalidad->requiere_centro) {
            // Las de Logística van a la empresa de logística; las de Informática se reparten en las otras tres.
            [$cuerpo, $razonSocial, , $supervisores] = $esLogistica ? self::EMPRESAS[2] : [self::EMPRESAS[0], self::EMPRESAS[1], self::EMPRESAS[3]][$numero % 3];
            [$rutSupervisor, $nombre, $telefono, $email] = $supervisores[$numero % count($supervisores)];

            $datos += [
                'empresa_rut' => $this->rut($cuerpo),
                'empresa_razon_social' => $razonSocial,
                'supervisor_rut' => $this->rut($rutSupervisor),
                'supervisor_nombre' => $nombre,
                'supervisor_telefono' => $telefono,
                'supervisor_email' => $email,
            ];
        } elseif ($extra['empresa_propia'] ?? false) {
            $datos += ['empresa_rut' => $this->rut(77900015), 'empresa_razon_social' => 'Estudio Digital Pino SpA'];
        }

        return $datos;
    }

    /**
     * Un PDF legible por documento que pide la modalidad (en los grupos alternativos, uno: el
     * primero o, con $alternativo, el segundo).
     *
     * @return array<string, UploadedFile>
     */
    private function documentos(Modalidad $modalidad, Estudiante $estudiante, bool $alternativo): array
    {
        $archivos = [];
        $porGrupo = $modalidad->requisitos->whereNotNull('pivot.grupo_alternativo')->groupBy('pivot.grupo_alternativo');

        foreach ($modalidad->requisitos as $tipo) {
            $grupo = $tipo->pivot->grupo_alternativo;

            if ($grupo) {
                $opciones = $porGrupo[$grupo]->values();
                $elegido = $opciones[$alternativo ? min(1, $opciones->count() - 1) : 0];

                if ($elegido->id !== $tipo->id) {
                    continue;
                }
            }

            $archivos[$tipo->codigo] = $this->pdf($tipo, $estudiante, $modalidad);
        }

        return $archivos;
    }

    private function darPaso(Solicitud $solicitud, string $paso, string $carrera): void
    {
        $solicitud->refresh()->load('modalidad.requisitos', 'estudiante.usuario', 'estudiante.carrera', 'periodo');
        $modalidad = $solicitud->modalidad->codigo;
        $coordinacion = $this->coordinacionDe($carrera);
        $direccion = $this->funcionario($carrera === self::LOGISTICA ? 'direccion.logistica@ipss.cl' : 'direccion.prueba@ipss.cl');

        // Para responder, el estudiante abrió su solicitud: sus avisos de esa solicitud quedaron vistos.
        if ($paso === 'R') {
            Notificacion::pendientesDe($solicitud->estudiante->usuario)
                ->where('solicitud_id', $solicitud->id)
                ->update(['leida_en' => now()]);
        }

        match ($paso) {
            'T' => ($this->cambiarEstado)($solicitud, $coordinacion, CambiarEstadoSolicitud::TOMAR),
            'C' => ($this->cambiarEstado)($solicitud, $coordinacion, CambiarEstadoSolicitud::CORREGIR, TextoEnriquecido::limpiar(self::CORRECCIONES[$modalidad])),
            'R' => ($this->responder)(
                $solicitud,
                $solicitud->estudiante->usuario,
                ['ficha_inscripcion' => $this->pdf(TipoDocumento::where('codigo', 'ficha_inscripcion')->firstOrFail(), $solicitud->estudiante, $solicitud->modalidad, 'corregida')],
                TextoEnriquecido::limpiar(self::RESPUESTA),
            ),
            'A' => ($this->cambiarEstado)($solicitud, $direccion, CambiarEstadoSolicitud::APROBAR, null, [],
                ConfiguracionInstitucional::areaDeCarrera($solicitud->estudiante->carrera)),
            'X' => ($this->cambiarEstado)($solicitud, $direccion, CambiarEstadoSolicitud::RECHAZAR, TextoEnriquecido::limpiar(self::RECHAZOS[$modalidad])),
        };
    }

    // ----- Taller de Integración -----

    /** Como si los estudiantes hubieran formado sus equipos antes del cierre, y Coordinación los ordenara después. */
    private function formarEquipos(): void
    {
        foreach (['T3' => '2026-09-10 10:00', 'T1' => '2026-12-05 10:00'] as $clavePeriodo => $desde) {
            $orden = 0;

            foreach (self::ESTUDIANTES as [$numero, , , , , $periodo, , , $extra]) {
                if ($periodo !== $clavePeriodo || ! isset($extra['equipo'])) {
                    continue;
                }

                $this->en(Carbon::parse($desde)->addHours(4 * $orden++));
                $solicitud = $this->solicitudes[$numero]->fresh();

                $this->comoUsuario($this->estudiantes[$numero], fn () => $extra['equipo'] === 'crea'
                    ? $this->equipos->crear($solicitud)
                    : $this->equipos->unirse($solicitud, $this->grupo($clavePeriodo, $extra['equipo'])));
            }
        }

        // Después del cierre del T3, Coordinación confirma el Grupo 1 (completo) y le asigna la sección 51.
        $coordinacion = $this->funcionario('coordinacion.prueba@ipss.cl');
        $grupo1 = $this->grupo('T3', 'Grupo 1');

        $this->en('2026-09-30 09:00');
        $this->comoUsuario($coordinacion, function () use ($grupo1) {
            $this->equipos->confirmar($grupo1->fresh());
            $this->equipos->asignarSeccion($grupo1->fresh(), '51');
        });
    }

    /** La lista del Taller del T3: a una le crea la cuenta (ficha básica) y al otro lo inscribe con la suya. */
    private function inscribirDeOficio(): void
    {
        $this->en('2026-09-20 18:00');

        foreach (self::ESTUDIANTES as [$numero, $nombres, $paterno, $materno, $carrera, , , , $extra]) {
            if (($extra['oficio'] ?? null) === 'existente') {
                $this->crearEstudiante($numero, $nombres, $paterno, $materno, $carrera, $extra);
            }
        }

        $filas = [implode(';', ListaTaller::ENCABEZADOS)];

        foreach (self::ESTUDIANTES as [$numero, $nombres, $paterno, $materno, , , , , $extra]) {
            if (isset($extra['oficio'])) {
                $filas[] = implode(';', [RutChileno::conPuntos($this->rut(97000000 + $numero)), mb_strtoupper($nombres), mb_strtoupper($paterno), mb_strtoupper($materno), $this->correo($numero), '']);
            }
        }

        $this->en('2026-10-07 11:00');
        $coordinacion = $this->funcionario('coordinacion.prueba@ipss.cl');

        $resultado = $this->comoUsuario($coordinacion, fn () => ($this->inscribirDeOficio)(
            $this->periodos['T3'],
            $this->carreras[self::INFORMATICA],
            $coordinacion,
            ListaTaller::leer(implode("\r\n", $filas)),
        ));

        if (count($resultado['inscritos']) !== 2) {
            throw new RuntimeException('La inscripción de oficio de prueba no inscribió a los dos estudiantes: '.json_encode($resultado, JSON_UNESCAPED_UNICODE));
        }

        // La cuenta nueva nace sin contraseña (entraría con Microsoft): para la prueba local, la de todos.
        foreach (self::ESTUDIANTES as [$numero, , , , , , , , $extra]) {
            if (isset($extra['oficio'])) {
                $usuario = Usuario::where('email', $this->correo($numero))->firstOrFail();
                $usuario->forceFill(['password' => $this->contrasenaCifrada])->save();
                $this->estudiantes[$numero] = $usuario;
            }
        }
    }

    private function crearEstudiantesSinSolicitud(): void
    {
        $orden = 0;

        foreach (self::ESTUDIANTES as [$numero, $nombres, $paterno, $materno, $carrera, $periodo, , , $extra]) {
            if ($periodo !== null) {
                continue;
            }

            $this->en(Carbon::parse('2026-11-23 09:00')->addHours(3 * $orden++));
            $this->crearEstudiante($numero, $nombres, $paterno, $materno, $carrera, $extra);
        }
    }

    // ----- Ayudas -----

    /**
     * Pone el reloj en ese momento del escenario, ya corrido (las fechas del historial, la bitácora
     * y los avisos salen de aquí).
     */
    private function en(Carbon|string $momento): void
    {
        Carbon::setTestNow($this->corrida($momento));
    }

    /** Un momento del escenario, corrido al calendario de esta carga (desfaseEnDias). */
    private function corrida(Carbon|string $momento): Carbon
    {
        return ($momento instanceof Carbon ? $momento->copy() : Carbon::parse($momento))->addDays($this->desfase);
    }

    /**
     * Las acciones de equipos anotan en la bitácora a la persona con sesión iniciada.
     *
     * @template T
     *
     * @param  callable(): T  $accion
     * @return T
     */
    private function comoUsuario(Usuario $usuario, callable $accion): mixed
    {
        Auth::setUser($usuario);

        try {
            return $accion();
        } finally {
            Auth::forgetUser();
        }
    }

    private function funcionario(string $email): Usuario
    {
        return $this->funcionarios[$email] ?? throw new RuntimeException("Falta el funcionario {$email}.");
    }

    private function coordinacionDe(string $carrera): Usuario
    {
        return $this->funcionario($carrera === self::LOGISTICA ? 'coordinacion.logistica@ipss.cl' : 'coordinacion.prueba@ipss.cl');
    }

    private function grupo(string $clavePeriodo, string $nombre): GrupoTrabajo
    {
        return GrupoTrabajo::where('periodo_id', $this->periodos[$clavePeriodo]->id)
            ->where('carrera_id', $this->carreras[self::INFORMATICA]->id)
            ->where('nombre', $nombre)
            ->firstOrFail();
    }

    public static function correo(int $numero): string
    {
        return sprintf('est%02d@estudiante.ipss.cl', $numero);
    }

    private function rut(int $cuerpo): string
    {
        return $cuerpo.'-'.RutChileno::digitoVerificador((string) $cuerpo);
    }

    /** Copia un archivo de database/datos-prueba al disco privado, con nombre al azar como las subidas reales. */
    private function guardarArchivo(string $archivo, string $carpeta): string
    {
        $origen = base_path(self::CARPETA.'/'.$archivo);

        if (! is_file($origen)) {
            throw new RuntimeException("Falta el archivo de prueba {$origen}.");
        }

        return Storage::disk(Documento::DISCO)->putFileAs($carpeta, new File($origen), Str::random(40).'.'.pathinfo($origen, PATHINFO_EXTENSION))
            ?: throw new RuntimeException("No se pudo copiar {$archivo} al disco privado.");
    }

    /** Un PDF de una página que dice qué documento es y de quién (se abre en el navegador). */
    private function pdf(TipoDocumento $tipo, Estudiante $estudiante, Modalidad $modalidad, string $version = ''): UploadedFile
    {
        $nombre = $estudiante->usuario->nombre_completo;

        $contenido = self::pdfDeUnaPagina($tipo->nombre.($version ? " ({$version})" : ''), [
            'Documento de demostración del SGP-IPSS: no es un documento real.',
            '',
            'Estudiante: '.$nombre,
            'RUT: '.RutChileno::conPuntos($estudiante->rut),
            'Carrera: '.$estudiante->carrera->nombre,
            'Modalidad: '.$modalidad->nombre,
            'Fecha: '.now()->format('d/m/Y'),
        ]);

        $ruta = tempnam(sys_get_temp_dir(), 'sgp');
        file_put_contents($ruta, $contenido);
        $this->temporales[] = $ruta;

        $archivo = Str::slug($tipo->nombre.' '.$nombre.' '.$version).'.pdf';

        return new UploadedFile($ruta, $archivo, 'application/pdf', null, true);
    }

    /**
     * PDF 1.4 mínimo y válido: un título y algunas líneas en Helvetica (WinAnsi, para las tildes).
     *
     * @param  list<string>  $lineas
     */
    public static function pdfDeUnaPagina(string $titulo, array $lineas): string
    {
        $texto = fn (string $valor) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], mb_convert_encoding($valor, 'Windows-1252', 'UTF-8'));

        $flujo = 'BT /F1 18 Tf 72 720 Td ('.$texto($titulo).") Tj ET\n";
        $alto = 680;

        foreach ($lineas as $linea) {
            $flujo .= "BT /F1 12 Tf 72 {$alto} Td (".$texto($linea).") Tj ET\n";
            $alto -= 20;
        }

        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($flujo)." >>\nstream\n{$flujo}endstream",
        ];

        $pdf = "%PDF-1.4\n";
        $posiciones = [];

        foreach ($objetos as $indice => $objeto) {
            $posiciones[] = strlen($pdf);
            $pdf .= ($indice + 1)." 0 obj\n{$objeto}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objetos) + 1)."\n0000000000 65535 f \n";

        foreach ($posiciones as $posicion) {
            $pdf .= sprintf("%010d 00000 n \n", $posicion);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objetos) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
