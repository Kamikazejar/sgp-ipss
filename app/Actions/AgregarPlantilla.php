<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\Modalidad;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «Agregar otra plantilla» (pantalla Plantillas): una plantilla para otro documento del
 * formulario oficial (por ejemplo, un certificado, que sigue pidiéndose donde ya se pedía) o
 * para un documento nuevo. El nuevo se crea y se pide en las modalidades que se marquen, al
 * final de su lista de documentos; si no se marca ninguna, solo se descarga desde el panel del
 * estudiante. Así, lo que pide la inscripción cambia sin tocar el código.
 *
 * El documento se pide dentro del mismo cambio que guarda la plantilla (SubirPlantilla): si
 * algo falla, no queda un documento pedido sin plantilla ni recuadro. Cada paso queda en la
 * bitácora (crear_tipo_documento, pedir_documento y subir_plantilla).
 */
class AgregarPlantilla
{
    public function __construct(private readonly SubirPlantilla $subir) {}

    /**
     * @param  TipoDocumento|string  $documento  El documento elegido, o el nombre de uno nuevo (ya revisado en StorePlantillaRequest).
     * @param  list<string>  $modalidades  Códigos de las modalidades que lo piden. Con un documento del formulario oficial no se usan.
     * @return array{tipo: TipoDocumento, nombre: string, pedidoEn: Collection<int, Modalidad>}
     */
    public function __invoke(
        TipoDocumento|string $documento,
        UploadedFile $archivo,
        Usuario $autor,
        array $modalidades = [],
        bool $obligatorio = true,
        ?string $instrucciones = null,
    ): array {
        $tipo = $documento instanceof TipoDocumento ? $documento : $this->documentoNuevo($documento);

        // Las modalidades de un documento del formulario oficial no se cambian aquí.
        $oficial = $tipo->esDelFormularioOficial();
        $pedidoEn = $oficial ? collect() : Modalidad::whereIn('codigo', $modalidades)->orderBy('id')->get();

        $nombre = ($this->subir)($tipo, $archivo, $autor, $oficial ? null : fn (TipoDocumento $fila) => $this->pedirEn(
            $fila,
            $pedidoEn,
            $obligatorio,
            $instrucciones,
        ))['nombre'];

        return ['tipo' => $tipo, 'nombre' => $nombre, 'pedidoEn' => $pedidoEn];
    }

    /**
     * Documento nuevo (fuera del formulario oficial). Si ya existe uno con ese nombre, es uno
     * sin plantilla que se quitó antes (StorePlantillaRequest no deja usar el nombre de otro):
     * se reutiliza en vez de repetirlo.
     */
    private function documentoNuevo(string $nombre): TipoDocumento
    {
        $existente = TipoDocumento::conNombre($nombre)->first();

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
}
