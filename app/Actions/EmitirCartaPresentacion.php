<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\ConfiguracionInstitucional;
use App\Models\Documento;
use App\Models\SeguroEscolar;
use App\Models\Solicitud;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Carta de presentación con la constancia del seguro escolar (RF_14, HU-04 E1), con el
 * formato del documento «SEGURO ESCOLAR - IPSS». Se emite al aprobar una solicitud cuya
 * modalidad requiere seguro (la convencional), dentro de la misma transacción de la
 * aprobación (CambiarEstadoSolicitud): si algo falla, no queda ni la aprobación ni la carta.
 *
 * Se guarda como una página completa, con los datos y las imágenes de «Configuración
 * institucional» incrustados: queda congelada aunque después cambien la configuración o los
 * datos del estudiante. Se imprime o se guarda como PDF desde el navegador (no hay librería
 * de PDF). Lo que falte configurar no impide emitirla: sin la imagen de la firma, queda la
 * línea para firmarla a mano.
 *
 * El texto es el del documento. Lo único que no sale de la solicitud es el área («realizada en
 * el Área de …»): la escribe quien aprueba y queda recordada para la carrera del estudiante.
 */
class EmitirCartaPresentacion
{
    /** Carpeta de las cartas en el disco privado (Documento::DISCO). */
    public const CARPETA = 'cartas';

    /** Sin depender del idioma del servidor. */
    private const MESES = [
        1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    /** Máximo de caracteres del área. */
    public const AREA_MAX = 100;

    /**
     * «Área de Informática», «el área de informática» o «  Informática » → «Informática»:
     * la carta ya dice «en el Área de».
     */
    public static function limpiarArea(?string $area): string
    {
        return preg_replace('/^(el\s+)?[áa]rea\s+de(\s+|$)/iu', '', Str::squish((string) $area));
    }

    /**
     * @param  string  $area  Área de la práctica («realizada en el Área de …»).
     * @param  list<string>  $rutasGuardadas  Se anota la ruta del archivo apenas se escribe, para
     *                                        borrarlo si después falla la transacción.
     */
    public function __invoke(Solicitud $solicitud, Usuario $aprobador, string $area, array &$rutasGuardadas): SeguroEscolar
    {
        $area = self::limpiarArea($area);

        if ($area === '' || mb_strlen($area) > self::AREA_MAX) {
            throw ValidationException::withMessages([
                'area' => 'Escribe el área en que se realizará la práctica (hasta '.self::AREA_MAX.' caracteres): aparece en la carta.',
            ]);
        }

        $solicitud->loadMissing(['estudiante.usuario', 'estudiante.carrera', 'estudiante.comuna', 'centroPractica', 'modalidad']);
        $emitidaEn = now();
        $numero = $this->siguienteNumero($emitidaEn->year);

        $html = view('practices.carta-presentacion', [
            'solicitud' => $solicitud,
            'numero' => $numero,
            'fecha' => $this->fecha($emitidaEn),
            'emitidaEn' => $emitidaEn,
            'area' => $area,
            ...$this->datosInstitucionales(),
        ])->render();

        $ruta = self::CARPETA.'/'.$solicitud->id.'/carta-'.str_replace('/', '-', $numero).'.html';

        if (! Storage::disk(Documento::DISCO)->put($ruta, $html)) {
            throw ValidationException::withMessages([
                'estado' => 'No fue posible emitir la carta de presentación, así que la solicitud no se aprobó. Inténtalo de nuevo.',
            ]);
        }

        $rutasGuardadas[] = $ruta;

        $documento = $solicitud->documentos()->create([
            'tipo_documento_id' => TipoDocumento::cartaPresentacion()->id,
            'subido_por' => null,
            'nombre_original' => 'Carta de presentación '.str_replace('/', '-', $numero).'.html',
            'ruta_almacenamiento' => $ruta,
            'mime_type' => 'text/html',
            'tamano_kb' => (int) ceil(strlen($html) / 1024),
            'hash_sha256' => hash('sha256', $html),
            'estado_revision' => 'aprobado',
        ]);

        $seguro = SeguroEscolar::create([
            'solicitud_id' => $solicitud->id,
            'documento_id' => $documento->id,
            'numero_carta' => $numero,
            'emitido_en' => $emitidaEn,
            'estado_envio' => SeguroEscolar::ENVIO_PENDIENTE,
        ]);

        BitacoraAuditoria::registrar('emitir_carta_presentacion', $solicitud, [
            'folio' => $solicitud->folio,
            'numero_carta' => $numero,
            'area' => $area,
        ], $aprobador->id);

        // La próxima carta de esta carrera la propone ya escrita.
        ConfiguracionInstitucional::recordarAreaDeCarrera($solicitud->estudiante->carrera, $area, $aprobador);

        $solicitud->setRelation('seguroEscolar', $seguro);

        return $seguro;
    }

    /**
     * Correlativo por año: 001/2026, 002/2026… Bloquea las cartas del año para que dos
     * aprobaciones al mismo tiempo no tomen el mismo número (y el UNIQUE de numero_carta
     * lo impide de todas formas).
     */
    private function siguienteNumero(int $anio): string
    {
        $ultimo = SeguroEscolar::where('numero_carta', 'like', '%/'.$anio)
            ->lockForUpdate()
            ->pluck('numero_carta')
            ->map(fn (string $numero) => (int) strtok($numero, '/'))
            ->max() ?? 0;

        return sprintf('%03d/%d', $ultimo + 1, $anio);
    }

    /** «8 de diciembre de 2026». */
    private function fecha(Carbon $fecha): string
    {
        return $fecha->day.' de '.self::MESES[$fecha->month].' de '.$fecha->year;
    }

    /**
     * Lo que la carta toma de «Configuración institucional». Los textos de varias líneas
     * (materia, distribución) llegan como listas.
     *
     * @return array<string, mixed>
     */
    private function datosInstitucionales(): array
    {
        $valores = ConfiguracionInstitucional::valores();
        $lineas = fn (?string $texto) => collect(preg_split('/\R/', (string) $texto))
            ->map(fn (string $linea) => trim($linea))
            ->filter(fn (string $linea) => $linea !== '')
            ->values()
            ->all();

        // La primera firma siempre (si no hay imagen, queda la línea para firmar a mano);
        // la segunda, solo si se configuró algo de ella.
        $firmantes = collect([1, 2])
            ->map(fn (int $n) => [
                'nombre' => $valores["firmante_{$n}_nombre"],
                'cargo' => $valores["firmante_{$n}_cargo"],
                'firma' => ConfiguracionInstitucional::imagen("firmante_{$n}_firma"),
            ])
            ->filter(fn (array $firmante, int $indice) => $indice === 0 || array_filter($firmante))
            ->values()
            ->all();

        return [
            'institucion' => $valores['nombre_institucion'] ?: 'Instituto Profesional San Sebastián',
            'rutInstitucion' => $valores['rut_institucion'],
            'ciudad' => $valores['ciudad'] ?: 'Santiago',
            'materia' => $lineas($valores['carta_materia']),
            // Quien la escriba con guion al inicio («-Rectoría.») no queda con dos.
            'distribucion' => array_map(fn (string $linea) => preg_replace('/^[-–\s]+/u', '', $linea), $lineas($valores['carta_distribucion'])),
            'logo' => ConfiguracionInstitucional::imagen('logo'),
            'timbre' => ConfiguracionInstitucional::imagen('timbre'),
            'firmantes' => $firmantes,
        ];
    }
}
