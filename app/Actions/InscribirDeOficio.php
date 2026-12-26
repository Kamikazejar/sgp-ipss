<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\HistorialEstado;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Notifications\InscripcionDeOficio;
use App\Rules\RutChileno;
use App\Support\AvisoSolicitud;
use App\Support\ListaTaller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Enrolamiento universal en el Taller de Integración (HU-05): Coordinación sube la lista de
 * estudiantes de una carrera que cursan el Taller en el periodo (la carga académica) y quien
 * no tiene solicitud queda inscrito de oficio en la Clínica Tecnológica, sin equipo, para que
 * Coordinación lo ubique en «Equipos». No se toca a quien ya tiene su solicitud en el periodo.
 *
 * La inscripción de oficio es una solicitud de la Clínica que nace «Aprobada» (por quien subió
 * la lista, con Solicitud::COMENTARIO_DE_OFICIO en el historial): así funcionan sin cambios
 * «Mi equipo», el reparto, las secciones y el informe del Taller.
 *
 * Si el estudiante no tiene cuenta, se le crea una básica: usuario con el rol estudiante y sin
 * contraseña, y su ficha con RUT y carrera. Completa teléfono, domicilio y año de ingreso al
 * entrar («Completar perfil»). Con el ingreso local, crea su contraseña en «¿Olvidaste tu
 * contraseña?»; con Microsoft 365, entra con su cuenta institucional.
 */
class InscribirDeOficio
{
    public const CUENTA_NUEVA = 'nueva';

    public const FICHA_BASICA = 'ficha_basica';

    public const CUENTA_EXISTENTE = 'existente';

    private const DOMINIO = '@estudiante.ipss.cl';

    /**
     * @param  list<array{linea: int, rut: string, nombre: string, apellido_paterno: string, apellido_materno: string, email: string, titulo: string}>  $filas  De ListaTaller::leer.
     * @return array{
     *     inscritos: list<array{nombre: string, rut: string, folio: string, cuenta: string}>,
     *     conSolicitud: list<string>,
     *     omitidos: list<string>,
     *     avisosFallidos: int,
     * }
     */
    public function __invoke(PeriodoAcademico $periodo, Carrera $carrera, Usuario $coordinador, array $filas): array
    {
        if ($periodo->terminado()) {
            throw ValidationException::withMessages([
                ListaTaller::ERROR => "El periodo {$periodo->nombre} ya terminó: no se puede inscribir a nadie en su Taller.",
            ]);
        }

        $clinica = Modalidad::where('codigo', Modalidad::CLINICA)->firstOrFail();
        $aprobada = Estado::porCodigo(Estado::APROBADA);
        $rolEstudiante = Rol::where('nombre', Rol::ESTUDIANTE)->firstOrFail();

        $resultado = ['inscritos' => [], 'conSolicitud' => [], 'omitidos' => [], 'avisosFallidos' => 0];
        $avisos = [];

        DB::transaction(function () use ($periodo, $carrera, $coordinador, $filas, $clinica, $aprobada, $rolEstudiante, &$resultado, &$avisos) {
            $vistos = [];

            foreach ($filas as $fila) {
                // Como se guarda: «12.345.678-k» → «12345678-K».
                $fila['rut'] = RutChileno::normalizar($fila['rut']);
                $error = $this->errorDeDatos($fila, $carrera, $vistos);

                if ($error !== null) {
                    $resultado['omitidos'][] = self::quien($fila).": {$error}";

                    continue;
                }

                $vistos['rut'][$fila['rut']] = $fila['linea'];
                $vistos['email'][$fila['email']] = $fila['linea'];

                [$estudiante, $cuenta, $error] = $this->estudianteDe($fila, $carrera, $rolEstudiante);

                if ($error !== null) {
                    $resultado['omitidos'][] = self::quien($fila).": {$error}";

                    continue;
                }

                // Igual que al inscribir: bloquea al estudiante para que no entren dos solicitudes a la vez.
                Estudiante::whereKey($estudiante->id)->lockForUpdate()->firstOrFail();
                $nombre = $estudiante->usuario->nombre_completo;

                if ($bloqueante = Solicitud::bloqueanteDe($estudiante, $periodo)) {
                    $this->anotarBloqueante($resultado, $fila, $nombre, $bloqueante, $periodo);

                    continue;
                }

                $intermedio = $carrera->otorga_titulo_intermedio && $fila['titulo'] === 'intermedio';

                if ($intermedio && Solicitud::intermedioAprobadoDe($estudiante)) {
                    $resultado['omitidos'][] = self::quien($fila, $nombre).': ya tiene aprobada la práctica del título intermedio. Si cursa el Taller para el título final, escribe «final» en la columna «Título».';

                    continue;
                }

                $solicitud = Solicitud::create([
                    'estudiante_id' => $estudiante->id,
                    'periodo_id' => $periodo->id,
                    'modalidad_id' => $clinica->id,
                    'cargo' => null,
                    'contrato_indefinido' => false,
                    'descripcion_funciones' => null,
                    // Como al inscribir la clínica: se realiza en las fechas del periodo.
                    'fecha_inicio_practica' => $periodo->fecha_inicio,
                    'fecha_termino_practica' => $periodo->fecha_fin,
                    'horas_comprometidas' => $clinica->horas_requeridas,
                    'titulo_intermedio' => $intermedio,
                ]);

                HistorialEstado::create([
                    'solicitud_id' => $solicitud->id,
                    'estado_id' => $aprobada->id,
                    'usuario_id' => $coordinador->id,
                    'comentario' => Solicitud::COMENTARIO_DE_OFICIO,
                ]);

                BitacoraAuditoria::registrar('inscribir_de_oficio', $solicitud, [
                    'folio' => $solicitud->folio,
                    'rut' => $estudiante->rut,
                    'correo' => $estudiante->usuario->email,
                    'cuenta' => $cuenta,
                    'titulo_intermedio' => $intermedio,
                ], $coordinador->id);

                $resultado['inscritos'][] = ['nombre' => $nombre, 'rut' => $estudiante->rut, 'folio' => $solicitud->folio, 'cuenta' => $cuenta];
                $avisos[] = [$estudiante->usuario, $solicitud, $cuenta];
            }
        });

        // Los avisos salen después de guardar: si el correo falla, la inscripción queda igual.
        foreach ($avisos as [$usuario, $solicitud, $cuenta]) {
            if (! AvisoSolicitud::enviar($usuario, new InscripcionDeOficio($solicitud, $cuenta))) {
                $resultado['avisosFallidos']++;
            }
        }

        return $resultado;
    }

    /**
     * Lo que está mal en la fila, o null. También las filas repetidas en la planilla.
     *
     * @param  array<string, array<string, int>>  $vistos
     */
    private function errorDeDatos(array $fila, Carrera $carrera, array $vistos): ?string
    {
        $validador = Validator::make($fila, [
            'rut' => ['required', 'string', 'max:12', new RutChileno],
            'nombre' => ['required', 'string', 'max:255'],
            'apellido_paterno' => ['required', 'string', 'max:255'],
            'apellido_materno' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'ends_with:'.self::DOMINIO],
            'titulo' => ['nullable', 'in:intermedio,final'],
        ], [
            'rut.required' => 'falta el RUT',
            'nombre.required' => 'falta el nombre',
            'apellido_paterno.required' => 'falta el apellido paterno',
            'email.required' => 'falta el correo',
            'max' => 'el campo «:attribute» es demasiado largo',
            'email.email' => 'el correo no es válido',
            'email.ends_with' => 'el correo debe ser el institucional de estudiante ('.self::DOMINIO.')',
            'titulo.in' => 'en «Título» escribe «intermedio», «final» o déjalo en blanco',
        ], [
            'rut' => 'RUT',
            'nombre' => 'Nombres',
            'apellido_paterno' => 'Apellido paterno',
            'apellido_materno' => 'Apellido materno',
            'email' => 'Correo',
        ]);

        if ($validador->fails()) {
            return rtrim($validador->errors()->first(), '.').'.';
        }

        if ($fila['titulo'] === 'intermedio' && ! $carrera->otorga_titulo_intermedio) {
            return "{$carrera->nombre} no otorga título intermedio: deja «Título» en blanco o escribe «final».";
        }

        if (isset($vistos['rut'][$fila['rut']])) {
            return "el RUT ya aparece en la línea {$vistos['rut'][$fila['rut']]}.";
        }

        if (isset($vistos['email'][$fila['email']])) {
            return "el correo ya aparece en la línea {$vistos['email'][$fila['email']]}.";
        }

        return null;
    }

    /**
     * El estudiante de la fila (se busca por RUT y por correo), creando su cuenta o su ficha
     * básica si no las tiene. Si los datos chocan con una cuenta existente, no se toca nada.
     *
     * @return array{0: ?Estudiante, 1: ?string, 2: ?string} Estudiante, cómo se obtuvo su cuenta y el error.
     */
    private function estudianteDe(array $fila, Carrera $carrera, Rol $rolEstudiante): array
    {
        $porRut = Estudiante::with(['usuario', 'carrera'])->where('rut', $fila['rut'])->first();

        if ($porRut) {
            $usuario = $porRut->usuario;

            return match (true) {
                $usuario->email !== $fila['email'] => [null, null, "el RUT ya está registrado con el correo {$usuario->email}: corrige la fila o la cuenta."],
                $porRut->carrera_id !== $carrera->id => [null, null, "está registrado en {$porRut->carrera->nombre}: si es un error, corrige su carrera en «Estudiantes»; si no, súbelo en la lista de esa carrera."],
                ! $usuario->activo => [null, null, 'su cuenta está desactivada: la reactiva Administración, en «Estudiantes», y después se vuelve a subir la lista.'],
                default => [$porRut, self::CUENTA_EXISTENTE, null],
            };
        }

        $usuario = Usuario::with('estudiante')->where('email', $fila['email'])->first();

        if ($usuario) {
            $error = match (true) {
                ! $usuario->tieneRol(Rol::ESTUDIANTE) => 'el correo es de una cuenta que no es de estudiante.',
                $usuario->estudiante !== null => "el correo ya está registrado con el RUT {$usuario->estudiante->rut}: corrige la fila o la cuenta.",
                ! $usuario->activo => 'su cuenta está desactivada: la reactiva Administración, en «Estudiantes», y después se vuelve a subir la lista.',
                default => null,
            };

            if ($error !== null) {
                return [null, null, $error];
            }

            // Se registró pero no completó su perfil: su ficha parte con el RUT y la carrera de la lista.
            return [$this->fichaBasica($usuario, $fila, $carrera), self::FICHA_BASICA, null];
        }

        $usuario = Usuario::create([
            'email' => $fila['email'],
            'nombre' => $fila['nombre'],
            'apellido_paterno' => $fila['apellido_paterno'],
            'apellido_materno' => $fila['apellido_materno'] ?: null,
            'password' => null,
        ]);
        $usuario->roles()->attach($rolEstudiante->id);

        return [$this->fichaBasica($usuario, $fila, $carrera), self::CUENTA_NUEVA, null];
    }

    private function fichaBasica(Usuario $usuario, array $fila, Carrera $carrera): Estudiante
    {
        $ficha = Estudiante::create([
            'usuario_id' => $usuario->id,
            'carrera_id' => $carrera->id,
            'rut' => $fila['rut'],
        ]);

        return $ficha->setRelation('usuario', $usuario);
    }

    /** Ya tiene su solicitud en el periodo (no se cambia), o una que impide inscribirlo. */
    private function anotarBloqueante(array &$resultado, array $fila, string $nombre, Solicitud $bloqueante, PeriodoAcademico $periodo): void
    {
        $bloqueante->loadMissing('modalidad');
        $estado = $bloqueante->estado_actual;

        if ($bloqueante->periodo_id === $periodo->id) {
            $resultado['conSolicitud'][] = "{$nombre}: ya tiene su solicitud N.º {$bloqueante->folio} ({$bloqueante->nombreDeModalidad()}, «{$estado->nombre}»).";

            return;
        }

        $resultado['omitidos'][] = self::quien($fila, $nombre).($estado->codigo === Estado::APROBADA
            ? ": ya aprobó su práctica para el título final (solicitud N.º {$bloqueante->folio}, periodo {$bloqueante->periodo->nombre})."
            : ": tiene la solicitud N.º {$bloqueante->folio} del periodo {$bloqueante->periodo->nombre} en «{$estado->nombre}». Resuélvela antes de inscribirlo de oficio.");
    }

    /** «Línea 4 (Ana Pérez)», para ubicar la fila en la planilla. */
    private static function quien(array $fila, ?string $nombre = null): string
    {
        $nombre ??= trim($fila['nombre'].' '.$fila['apellido_paterno']);

        return "Línea {$fila['linea']}".($nombre !== '' ? " ({$nombre})" : '');
    }
}
