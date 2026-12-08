<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Modalidad;
use App\Models\TipoDocumento;
use App\Support\DescargaDocumento;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Plantillas descargables: las sube, reemplaza o quita quien tenga la casilla
 * "plantillas.gestionar" (de inicio, Dirección y Coordinación) y el administrador, sin
 * pedirle nada a soporte. Las descarga cualquier persona con sesión.
 *
 * La pantalla muestra siempre la ficha de inscripción y el RTM (TipoDocumento::CON_PLANTILLA_FIJA).
 * Con «Agregar otra plantilla» se suma una para otro documento del formulario oficial (por
 * ejemplo, un certificado, que sigue pidiéndose donde ya se pedía) o para un documento nuevo:
 * se crea su tipo de documento y se pide en las modalidades que se marquen, al final de su
 * lista de documentos. Si no se marca ninguna, solo se descarga desde el panel del estudiante.
 * Al quitar la plantilla de un documento nuevo, también deja de pedirse en la inscripción.
 *
 * Una plantilla por tipo de documento (columnas plantilla_* de tipos_documentos). Al
 * reemplazarla, el archivo anterior se borra solo si el cambio se guardó. Cada cambio
 * queda en la bitácora.
 */
class TemplateController extends Controller
{
    /** Valor de «Otro documento (escribe su nombre)» en «Agregar otra plantilla». */
    public const DOCUMENTO_NUEVO = 'nuevo';

    /** Código del recuadro «Agregar otra plantilla» (para el ancla y el mensaje de resultado). */
    public const RECUADRO_AGREGAR = 'agregar';

    private const FORMATO_INVALIDO = 'La plantilla debe ser un archivo Word (.docx), Excel (.xlsx) o PDF.';

    public function index(): View
    {
        $paraAgregar = TipoDocumento::paraAgregarPlantilla()
            ->with(['modalidades' => fn ($modalidades) => $modalidades->orderBy('modalidades.id')])
            ->orderBy('nombre')
            ->get();

        return view('plantillas.index', [
            'tipos' => TipoDocumento::enPantallaDePlantillas()
                ->with(['modalidades' => fn ($modalidades) => $modalidades->orderBy('modalidades.id'), 'plantillaActualizadaPor'])
                ->orderBy('id')
                ->get(),
            'delFormulario' => $paraAgregar->filter->esDelFormularioOficial(),
            'otros' => $paraAgregar->reject->esDelFormularioOficial(),
            'modalidades' => Modalidad::activas()->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $elegibles = TipoDocumento::paraAgregarPlantilla()->pluck('codigo')->all();

        // Las modalidades de un documento del formulario oficial no se cambian aquí.
        $oficial = in_array($request->input('documento'), TipoDocumento::DEL_FORMULARIO_OFICIAL, true);

        $request->merge([
            'nombre' => Str::squish((string) $request->input('nombre')),
            'instrucciones' => Str::squish((string) $request->input('instrucciones')),
        ]);

        $validado = $this->validar($request, self::RECUADRO_AGREGAR, [
            'documento' => ['required', 'string', Rule::in([...$elegibles, self::DOCUMENTO_NUEVO])],
            'nombre' => ['exclude_unless:documento,'.self::DOCUMENTO_NUEVO, 'required', 'string', 'max:100'],
            'modalidades' => [Rule::excludeIf($oficial), 'nullable', 'array'],
            'modalidades.*' => [Rule::excludeIf($oficial), 'string', 'distinct', Rule::in(Modalidad::activas()->pluck('codigo')->all())],
            'obligatorio' => [Rule::excludeIf($oficial), 'nullable', 'boolean'],
            'instrucciones' => [Rule::excludeIf($oficial), 'nullable', 'string', 'max:500'],
            'plantilla' => $this->reglasDelArchivo(),
        ], [
            'documento.required' => 'Elige para qué documento es la plantilla.',
            'documento.in' => 'Ese documento ya tiene su recuadro en esta página. Recarga la página y revísalo.',
            'nombre.required' => 'Escribe el nombre del documento.',
            'nombre.max' => 'El nombre no puede superar 100 caracteres.',
            'modalidades.*.in' => 'Una de las modalidades marcadas ya no está disponible. Recarga la página.',
            'instrucciones.max' => 'Las indicaciones no pueden superar 500 caracteres.',
        ]);

        $tipo = $validado['documento'] === self::DOCUMENTO_NUEVO
            ? $this->documentoNuevo($validado['nombre'])
            : TipoDocumento::where('codigo', $validado['documento'])->firstOrFail();

        $modalidades = $oficial
            ? collect()
            : Modalidad::whereIn('codigo', $validado['modalidades'] ?? [])->orderBy('id')->get();

        // Se pide en las modalidades dentro del mismo cambio que guarda la plantilla: si
        // algo falla, no queda un documento pedido sin plantilla ni recuadro.
        $nombre = $this->guardarPlantilla($request, $tipo, $oficial ? null : fn (TipoDocumento $fila) => $this->pedirEn(
            $fila,
            $modalidades,
            (bool) ($validado['obligatorio'] ?? true),
            ($validado['instrucciones'] ?? '') ?: null,
        ))['nombre'];

        if ($oficial) {
            $donde = ', junto al documento en el formulario de inscripción y en su panel.';
        } elseif ($modalidades->isNotEmpty()) {
            $donde = '. «'.$tipo->nombre.'» ya se pide en la inscripción de '.$modalidades->pluck('nombre')->join(', ', ' y ')
                .', con el enlace para descargarla.';
        } else {
            $donde = ' desde su panel, en «Plantillas y formatos».';
        }

        return $this->volver($tipo->codigo, 'Plantilla agregada. Los estudiantes ya descargan «'.$nombre.'»'.$donde);
    }

    public function update(Request $request, TipoDocumento $tipo): RedirectResponse
    {
        abort_if($tipo->generado_por_sistema, 404);

        $this->validar($request, $tipo->codigo, ['plantilla' => $this->reglasDelArchivo()]);

        $resultado = $this->guardarPlantilla($request, $tipo);

        return $this->volver($tipo->codigo, ($resultado['reemplazo'] ? 'Plantilla reemplazada.' : 'Plantilla subida.')
            .' Los estudiantes ya descargan «'.$resultado['nombre'].'».');
    }

    public function destroy(Request $request, TipoDocumento $tipo): RedirectResponse
    {
        abort_if($tipo->generado_por_sistema, 404);

        $anterior = DB::transaction(function () use ($request, $tipo) {
            $fila = TipoDocumento::whereKey($tipo->id)->lockForUpdate()->firstOrFail();

            if ($fila->plantilla_ruta === null) {
                return null;
            }

            $anterior = ['ruta' => $fila->plantilla_ruta, 'nombre' => $fila->plantilla_nombre, 'pedido_en' => []];

            $fila->fill([
                'plantilla_ruta' => null,
                'plantilla_nombre' => null,
                'plantilla_actualizada_en' => now(),
                'plantilla_actualizada_por' => $request->user()->id,
            ])->save();

            $detalle = ['tipo_documento' => $fila->codigo, 'antes' => $anterior['nombre']];

            // Un documento agregado aquí se pide solo mientras tenga plantilla (y su recuadro).
            // Las solicitudes ya enviadas conservan lo que subieron.
            if (! $fila->esDelFormularioOficial()) {
                $anterior['pedido_en'] = $fila->modalidades()->orderBy('modalidades.id')->pluck('codigo')->all();

                if ($anterior['pedido_en'] !== []) {
                    $fila->modalidades()->detach();
                    $detalle['deja_de_pedirse_en'] = $anterior['pedido_en'];
                }
            }

            BitacoraAuditoria::registrar('quitar_plantilla', $fila, $detalle);

            return $anterior;
        });

        // Sin plantilla, solo la ficha y el RTM conservan su recuadro: el mensaje va donde quede.
        $recuadro = $tipo->tieneRecuadroFijo() ? $tipo->codigo : self::RECUADRO_AGREGAR;

        if ($anterior === null) {
            return $this->volver($recuadro, '«'.$tipo->nombre.'» ya no tenía plantilla.');
        }

        Storage::disk(Documento::DISCO)->delete($anterior['ruta']);

        if ($tipo->tieneRecuadroFijo()) {
            return $this->volver($recuadro, 'Plantilla quitada. Los estudiantes ya no ven el enlace para descargarla.');
        }

        return $this->volver($recuadro, 'Plantilla de «'.$tipo->nombre.'» quitada: los estudiantes ya no la ven'
            .($anterior['pedido_en'] !== [] ? ', ya no se pide en la inscripción' : '')
            .' y su recuadro salió de la lista. Puedes volver a agregarla aquí.');
    }

    /** Cualquier persona con sesión: el estudiante la baja desde el formulario o su panel. */
    public function download(TipoDocumento $tipo): StreamedResponse
    {
        return DescargaDocumento::plantilla($tipo);
    }

    /**
     * Valida un formulario de la pantalla. Cada recuadro tiene su propia bolsa de errores
     * (plantilla_{código}) y, si algo falla, se vuelve a ese recuadro y no al inicio de la página.
     */
    private function validar(Request $request, string $recuadro, array $reglas, array $mensajes = []): array
    {
        $validador = Validator::make($request->all(), $reglas, $mensajes + [
            'plantilla.required' => 'Elige el archivo de la plantilla.',
            'plantilla.uploaded' => 'No se pudo subir el archivo. Revisa que no pese más de 10 MB.',
            'plantilla.extensions' => self::FORMATO_INVALIDO,
            'plantilla.mimes' => self::FORMATO_INVALIDO,
            'plantilla.max' => 'La plantilla no puede pesar más de 10 MB.',
        ]);

        if ($validador->fails()) {
            throw (new ValidationException($validador))
                ->errorBag('plantilla_'.$recuadro)
                ->redirectTo(route('staff.templates.index').'#plantilla-'.$recuadro);
        }

        return $validador->validated();
    }

    private function reglasDelArchivo(): array
    {
        $formatos = implode(',', array_keys(TipoDocumento::PLANTILLA_FORMATOS));

        return [
            'bail', 'required', 'file', 'max:'.TipoDocumento::PLANTILLA_MAX_KB,
            'extensions:'.$formatos, 'mimes:'.$formatos,
            // El contenido debe ser lo que dice la extensión: un PDF con nombre .docx se
            // descargaría como Word y no abriría.
            function (string $atributo, mixed $archivo, Closure $falla) {
                if ($archivo->guessExtension() !== strtolower($archivo->getClientOriginalExtension())) {
                    $falla(self::FORMATO_INVALIDO);
                }
            },
        ];
    }

    /**
     * Documento nuevo (fuera del formulario oficial). Si ya existe uno sin plantilla con ese
     * nombre (se quitó antes), se reutiliza en vez de repetirlo.
     */
    private function documentoNuevo(string $nombre): TipoDocumento
    {
        $existente = TipoDocumento::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();

        $error = match (true) {
            $existente === null => null,
            $existente->generado_por_sistema => 'Ese nombre es de un documento que genera la plataforma. Usa otro.',
            $existente->tieneRecuadroFijo() || $existente->tienePlantilla() => '«'.$existente->nombre.'» ya tiene su recuadro en esta página: reemplaza ahí su plantilla.',
            $existente->esDelFormularioOficial() => '«'.$existente->nombre.'» ya se pide en la inscripción: elígelo en «¿Para qué documento?».',
            default => null,
        };

        if ($error) {
            throw ValidationException::withMessages(['nombre' => $error])
                ->errorBag('plantilla_'.self::RECUADRO_AGREGAR)
                ->redirectTo(route('staff.templates.index').'#plantilla-'.self::RECUADRO_AGREGAR);
        }

        if ($existente) {
            return $existente;
        }

        $base = Str::limit(Str::slug($nombre, '_'), 50, '') ?: 'documento';
        $codigo = $base;

        for ($numero = 2; TipoDocumento::where('codigo', $codigo)->exists(); $numero++) {
            $codigo = $base.'_'.$numero;
        }

        $tipo = TipoDocumento::create([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'extension_permitida' => 'pdf',
            'tamano_max_kb' => TipoDocumento::PLANTILLA_MAX_KB,
            'generado_por_sistema' => false,
        ]);

        BitacoraAuditoria::registrar('crear_tipo_documento', $tipo, ['codigo' => $codigo, 'nombre' => $nombre]);

        return $tipo;
    }

    /**
     * Pide el documento en esas modalidades (y en ninguna otra), al final de su lista de
     * documentos. Solo para documentos agregados aquí: los del formulario oficial no se tocan.
     *
     * @param  Collection<int, Modalidad>  $modalidades
     */
    private function pedirEn(TipoDocumento $tipo, Collection $modalidades, bool $obligatorio, ?string $instrucciones): void
    {
        $pivote = [];

        foreach ($modalidades as $modalidad) {
            $ultimo = (int) DB::table('modalidad_tipo_documento')
                ->where('modalidad_id', $modalidad->id)
                ->where('tipo_documento_id', '!=', $tipo->id)
                ->max('orden');

            $pivote[$modalidad->id] = [
                'obligatorio' => $obligatorio,
                'grupo_alternativo' => null,
                'orden' => min($ultimo + 1, 255),
                'instrucciones' => $instrucciones,
            ];
        }

        $tipo->modalidades()->sync($pivote);

        if ($pivote !== []) {
            BitacoraAuditoria::registrar('pedir_documento', $tipo, [
                'tipo_documento' => $tipo->codigo,
                'modalidades' => $modalidades->pluck('codigo')->all(),
                'obligatorio' => $obligatorio,
            ]);
        }
    }

    /**
     * Guarda el archivo y lo deja como plantilla del documento. El anterior se borra solo si
     * el cambio se guardó; si algo falla, se borra el nuevo. $ademas corre dentro del mismo
     * cambio, con la fila del documento bloqueada.
     *
     * @param  (Closure(TipoDocumento): void)|null  $ademas
     * @return array{nombre: string, reemplazo: bool}
     */
    private function guardarPlantilla(Request $request, TipoDocumento $tipo, ?Closure $ademas = null): array
    {
        $archivo = $request->file('plantilla');
        $extension = strtolower($archivo->getClientOriginalExtension());
        $nombre = $this->nombreDeDescarga($archivo, $tipo, $extension);

        $ruta = Storage::disk(Documento::DISCO)->putFileAs(
            TipoDocumento::PLANTILLA_CARPETA,
            $archivo,
            Str::random(40).'.'.$extension,
        );

        try {
            $anterior = DB::transaction(function () use ($request, $tipo, $ruta, $nombre, $ademas) {
                $fila = TipoDocumento::whereKey($tipo->id)->lockForUpdate()->firstOrFail();
                $anterior = ['ruta' => $fila->plantilla_ruta, 'nombre' => $fila->plantilla_nombre];

                $fila->fill([
                    'plantilla_ruta' => $ruta,
                    'plantilla_nombre' => $nombre,
                    'plantilla_actualizada_en' => now(),
                    'plantilla_actualizada_por' => $request->user()->id,
                ])->save();

                BitacoraAuditoria::registrar('subir_plantilla', $fila, [
                    'tipo_documento' => $fila->codigo,
                    'antes' => $anterior['nombre'],
                    'despues' => $nombre,
                ]);

                if ($ademas) {
                    $ademas($fila);
                }

                return $anterior;
            });
        } catch (Throwable $excepcion) {
            Storage::disk(Documento::DISCO)->delete($ruta);

            throw $excepcion;
        }

        if ($anterior['ruta']) {
            Storage::disk(Documento::DISCO)->delete($anterior['ruta']);
        }

        return ['nombre' => $nombre, 'reemplazo' => $anterior['ruta'] !== null];
    }

    /** Vuelve a la pantalla, al recuadro indicado, con el resultado dentro de ese recuadro. */
    private function volver(string $recuadro, string $mensaje): RedirectResponse
    {
        return redirect()->to(route('staff.templates.index').'#plantilla-'.$recuadro)
            ->with('plantillas_resultado', ['codigo' => $recuadro, 'mensaje' => $mensaje]);
    }

    /**
     * Nombre con que se descarga: el del archivo subido, sin caracteres que Windows no
     * acepta en un nombre. Si no queda nada, el nombre del documento.
     */
    private function nombreDeDescarga(UploadedFile $archivo, TipoDocumento $tipo, string $extension): string
    {
        $base = pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME);
        $base = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $base) ?? '');
        $base = trim(preg_replace('/\s+/u', ' ', $base) ?? '', ' .');

        if ($base === '') {
            $base = $tipo->nombre;
        }

        return Str::limit($base, 150, '').'.'.$extension;
    }
}
