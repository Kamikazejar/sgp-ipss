<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Permiso que se marca a un rol (permiso_rol). El código pregunta por permisos
 * ("¿puede ver solicitudes?"), no por nombres de rol: así, dar o quitar un acceso
 * es marcar una casilla, sin tocar el código.
 *
 * El catálogo vive aquí porque cada permiso se usa en el código (rutas, vistas).
 * PermisoSeeder lo copia a la tabla `permisos` y define a qué roles se da por defecto.
 */
class Permiso extends Model
{
    public const SOLICITUDES_VER = 'solicitudes.ver';

    public const SOLICITUDES_REVISAR = 'solicitudes.revisar';

    public const SOLICITUDES_RESOLVER = 'solicitudes.resolver';

    public const FUNCIONARIOS_GESTIONAR = 'funcionarios.gestionar';

    public const ESTUDIANTES_EDITAR = 'estudiantes.editar';

    public const PLANTILLAS_GESTIONAR = 'plantillas.gestionar';

    public const PERIODOS_GESTIONAR = 'periodos.gestionar';

    public const EQUIPOS_GESTIONAR = 'equipos.gestionar';

    /**
     * Nombre => descripción que se muestra junto a la casilla.
     *
     * Revisar y resolver se usan desde la pantalla de la solicitud, así que solo sirven
     * junto con "ver". Van separados porque el cliente aún no define quién aprueba al
     * final (HU-04 dice director y coordinador; la descripción del proceso, el director).
     */
    public const CATALOGO = [
        self::SOLICITUDES_VER => 'Ver las solicitudes de las carreras a cargo, con sus documentos e historial',
        self::SOLICITUDES_REVISAR => 'Tomar solicitudes en revisión y pedir correcciones al estudiante',
        self::SOLICITUDES_RESOLVER => 'Aprobar o rechazar solicitudes',
        self::FUNCIONARIOS_GESTIONAR => 'Registrar funcionarios en las carreras a cargo y asignarles roles y carreras',
        self::ESTUDIANTES_EDITAR => 'Corregir los datos de los estudiantes de las carreras a cargo y cambiarlos de carrera',
        self::PLANTILLAS_GESTIONAR => 'Subir, reemplazar o quitar las plantillas que descargan los estudiantes (ficha de inscripción, RTM)',
        self::PERIODOS_GESTIONAR => 'Crear periodos y cambiar sus fechas de inscripción y del trimestre académico (son las mismas para todas las carreras)',
        self::EQUIPOS_GESTIONAR => 'Gestionar el Taller de Integración de las carreras a cargo: equipos de la Clínica, secciones, informe y lista del Taller (inscribe de oficio a quien no tiene solicitud y crea su cuenta básica)',
    ];

    /**
     * Casillas que solo sirven junto con otra: revisar y resolver se usan desde la
     * pantalla de la solicitud, así que exigen poder verla. La pantalla de roles marca
     * la necesaria sola y el servidor rechaza un rol que no la tenga.
     */
    public const REQUIERE = [
        self::SOLICITUDES_REVISAR => self::SOLICITUDES_VER,
        self::SOLICITUDES_RESOLVER => self::SOLICITUDES_VER,
    ];

    protected $table = 'permisos';

    protected $fillable = [
        'nombre',
        'descripcion',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'permiso_rol', 'permiso_id', 'rol_id');
    }
}
