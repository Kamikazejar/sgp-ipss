{{--
    Plantillas descargables (casilla "plantillas.gestionar" y el administrador). Ver App\Http\Controllers\TemplateController.
    Un recuadro por documento con plantilla (siempre la ficha y el RTM), cada uno con su propio formulario,
    y al final «Agregar otra plantilla» para sumar más.
--}}
@php
    use App\Http\Controllers\TemplateController;
    use App\Models\TipoDocumento;

    $resultado = session('plantillas_resultado');
    $agregar = TemplateController::RECUADRO_AGREGAR;
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Plantillas descargables</h2>
    </x-slot>

    {{-- Revisa formato y tamaño al elegir el archivo; el servidor vuelve a validar. --}}
    <script>
        window.archivoDePlantilla = function (extra = {}) {
            return {
                error: '',
                revisar(input) {
                    const archivo = input.files[0];
                    this.error = '';

                    if (! archivo) return;

                    const extension = archivo.name.split('.').pop().toLowerCase();

                    if (! @js(array_keys(TipoDocumento::PLANTILLA_FORMATOS)).includes(extension)) {
                        this.error = 'La plantilla debe ser un archivo Word (.docx), Excel (.xlsx) o PDF.';
                    } else if (archivo.size > {{ TipoDocumento::PLANTILLA_MAX_KB * 1024 }}) {
                        this.error = 'El archivo pesa ' + (archivo.size / 1048576).toFixed(1).replace('.', ',')
                            + ' MB. El máximo es 10 MB.';
                    }

                    if (this.error) input.value = '';
                },
                ...extra,
            };
        };
    </script>

    <div class="sgp-info">
        Formatos que los estudiantes descargan para completar y subir con su solicitud: la ficha de inscripción
        y el Registro de Trabajo Mensual (RTM). Aparecen junto al documento en el formulario de inscripción y en el
        panel del estudiante. Al subir una nueva, reemplaza a la anterior de inmediato.
    </div>

    <p class="sgp-nota">
        Si más adelante se necesita otro formato, agrégalo al final de la página, en «Agregar otra plantilla».
    </p>

    @foreach ($tipos as $tipo)
        @php
            $bolsa = 'plantilla_'.$tipo->codigo;
        @endphp

        <section class="sgp-detail-panel sgp-plantilla" id="plantilla-{{ $tipo->codigo }}">
            <h3>{{ $tipo->nombre }}</h3>

            @if (($resultado['codigo'] ?? null) === $tipo->codigo)
                <div class="sgp-confirmation sgp-plantilla-resultado" role="status">
                    <strong>{{ $resultado['mensaje'] }}</strong>
                </div>
            @endif

            <p class="sgp-plantilla-uso">
                @if ($tipo->modalidades->isEmpty())
                    No se pide en la inscripción: los estudiantes la descargan desde su panel, en «Plantillas y formatos».
                @else
                    Lo piden: {{ $tipo->modalidades->pluck('nombre')->join(', ', ' y ') }}.
                    @unless ($tipo->esDelFormularioOficial())
                        {{ $tipo->modalidades->first()->pivot->obligatorio
                            ? 'Es obligatorio subirlo completado con la solicitud.'
                            : 'Subirlo con la solicitud es opcional.' }}
                    @endunless
                @endif
            </p>

            <div class="sgp-plantilla-actual">
                @if ($tipo->tienePlantilla())
                    <p>
                        <strong>Plantilla actual:</strong>
                        <a href="{{ route('templates.download', $tipo) }}">{{ $tipo->plantilla_nombre }} ↓</a>
                    </p>

                    <p class="sgp-nota">
                        Subida el {{ $tipo->plantilla_actualizada_en?->format('d/m/Y \a \l\a\s H:i') }}{{ $tipo->plantillaActualizadaPor ? ' por '.$tipo->plantillaActualizadaPor->nombre_completo : '' }}.
                    </p>

                    {{-- x-data: sin un componente de Alpine alrededor, el clic no abriría la ventana. --}}
                    <button type="button" class="sgp-enlace-peligro" x-data
                            x-on:click="$dispatch('open-modal', 'quitar-plantilla-{{ $tipo->codigo }}')">
                        Quitar plantilla
                    </button>
                @else
                    <p class="sgp-config-sin-imagen">Sin plantilla.</p>
                @endif
            </div>

            <form method="POST" action="{{ route('staff.templates.update', $tipo) }}" enctype="multipart/form-data"
                  class="sgp-plantilla-subir" x-data="archivoDePlantilla()">
                @csrf
                @method('PUT')

                <div class="sgp-campo">
                    <label for="plantilla_{{ $tipo->codigo }}">
                        {{ $tipo->tienePlantilla() ? 'Reemplazar por otro archivo' : 'Subir plantilla' }}
                    </label>

                    <input type="file" id="plantilla_{{ $tipo->codigo }}" name="plantilla" required
                           accept=".docx,.xlsx,.pdf"
                           x-on:change="revisar($event.target)">

                    <p class="sgp-nota">Word (.docx), Excel (.xlsx) o PDF, de hasta 10 MB. Se descarga con el nombre del archivo que subas.</p>

                    <p x-show="error" x-text="error" aria-live="polite" class="sgp-ventana-error"></p>

                    @error('plantilla', $bolsa)
                        <p class="sgp-ventana-error">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="sgp-primary-button">
                    {{ $tipo->tienePlantilla() ? 'Reemplazar' : 'Subir' }}
                </button>
            </form>
        </section>

        @if ($tipo->tienePlantilla())
            <x-modal name="quitar-plantilla-{{ $tipo->codigo }}" maxWidth="md" focusable>
                <form method="POST" action="{{ route('staff.templates.destroy', $tipo) }}" class="sgp-ventana">
                    @csrf
                    @method('DELETE')

                    <h3>¿Quitar la plantilla de «{{ $tipo->nombre }}»?</h3>
                    <p class="sgp-ventana-descripcion">
                        Los estudiantes dejarán de ver el enlace para descargarla.
                        @if ($tipo->tieneRecuadroFijo())
                            Puedes subir otra cuando quieras.
                        @else
                            @if (! $tipo->esDelFormularioOficial() && $tipo->modalidades->isNotEmpty())
                                Además, el documento dejará de pedirse en la inscripción de
                                {{ $tipo->modalidades->pluck('nombre')->join(', ', ' y ') }}; las solicitudes ya enviadas
                                conservan lo que subieron.
                            @endif
                            Su recuadro saldrá de esta lista; puedes volver a agregarla en «Agregar otra plantilla».
                        @endif
                    </p>

                    <div class="sgp-ventana-acciones">
                        <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                        <button type="submit" class="sgp-boton-peligro">Quitar</button>
                    </div>
                </form>
            </x-modal>
        @endif
    @endforeach

    {{-- Para otro documento del formulario (p. ej. un certificado) o uno nuevo que solo se descarga. --}}
    <section class="sgp-detail-panel sgp-plantilla" id="plantilla-{{ $agregar }}">
        <h3>Agregar otra plantilla</h3>

        @if (($resultado['codigo'] ?? null) === $agregar)
            <div class="sgp-confirmation sgp-plantilla-resultado" role="status">
                <strong>{{ $resultado['mensaje'] }}</strong>
            </div>
        @endif

        <p class="sgp-plantilla-uso">
            Si la institución necesita que los estudiantes descarguen otro formato, agrégalo aquí y elige en
            qué modalidades de inscripción se pide: quedará como un recuadro más en esta página.
        </p>

        {{-- oficiales: documentos del formulario oficial => modalidades que ya los piden (no se cambian aquí). --}}
        <form method="POST" action="{{ route('staff.templates.store') }}" enctype="multipart/form-data"
              x-data="archivoDePlantilla({
                  documento: @js(old('documento', '')),
                  modalidades: @js(array_values(array_filter((array) old('modalidades', []), 'is_string'))),
                  oficiales: @js((object) $delFormulario->mapWithKeys(fn ($tipo) => [$tipo->codigo => $tipo->modalidades->pluck('nombre')->join(', ', ' y ')])->all()),
              })">
            @csrf

            <div class="sgp-campos sgp-plantilla-agregar">
                <div class="sgp-campo">
                    <label for="agregar_documento">¿Para qué documento?</label>

                    <select id="agregar_documento" name="documento" x-model="documento" required>
                        <option value="">Elige un documento…</option>

                        @if ($delFormulario->isNotEmpty())
                            <optgroup label="Documentos que se piden en la inscripción">
                                @foreach ($delFormulario as $opcion)
                                    <option value="{{ $opcion->codigo }}" @selected(old('documento') === $opcion->codigo)>{{ $opcion->nombre }}</option>
                                @endforeach
                            </optgroup>
                        @endif

                        @if ($otros->isNotEmpty())
                            <optgroup label="Agregados antes (sin plantilla ahora)">
                                @foreach ($otros as $opcion)
                                    <option value="{{ $opcion->codigo }}" @selected(old('documento') === $opcion->codigo)>{{ $opcion->nombre }}</option>
                                @endforeach
                            </optgroup>
                        @endif

                        <option value="{{ TemplateController::DOCUMENTO_NUEVO }}" @selected(old('documento') === TemplateController::DOCUMENTO_NUEVO)>
                            Otro documento (escribe su nombre)
                        </option>
                    </select>

                    <p class="sgp-nota" x-show="documento in oficiales" x-cloak>
                        Ya se pide en la inscripción de <span x-text="oficiales[documento]"></span>.
                        La plantilla aparecerá junto a él en el formulario.
                    </p>

                    @error('documento', 'plantilla_'.$agregar)
                        <p class="sgp-ventana-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sgp-campo" x-show="documento === @js(TemplateController::DOCUMENTO_NUEVO)" x-cloak>
                    <label for="agregar_nombre">Nombre del documento</label>

                    <input type="text" id="agregar_nombre" name="nombre" maxlength="100" value="{{ old('nombre') }}"
                           placeholder="Ej.: Pauta de evaluación del supervisor"
                           x-bind:required="documento === @js(TemplateController::DOCUMENTO_NUEVO)">

                    @error('nombre', 'plantilla_'.$agregar)
                        <p class="sgp-ventana-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Solo para documentos nuevos (o agregados antes): los del formulario oficial ya tienen sus modalidades. --}}
            <fieldset class="sgp-plantilla-modalidades" x-show="documento !== '' && ! (documento in oficiales)" x-cloak>
                <legend>¿En qué modalidades de inscripción se pide?</legend>

                <div class="sgp-opciones">
                    @foreach ($modalidades as $modalidad)
                        <label>
                            <input type="checkbox" name="modalidades[]" value="{{ $modalidad->codigo }}" x-model="modalidades">
                            <span>{{ $modalidad->nombre }}</span>
                        </label>
                    @endforeach
                </div>

                <p class="sgp-nota" x-show="modalidades.length === 0">
                    Si no marcas ninguna, no se pide en la inscripción: los estudiantes solo la descargan desde su panel,
                    en «Plantillas y formatos».
                </p>

                @error('modalidades.*', 'plantilla_'.$agregar)
                    <p class="sgp-ventana-error">{{ $message }}</p>
                @enderror

                <div x-show="modalidades.length > 0">
                    <div class="sgp-opciones sgp-plantilla-obligatorio">
                        <label>
                            <input type="hidden" name="obligatorio" value="0">
                            <input type="checkbox" name="obligatorio" value="1" @checked(old('obligatorio', '1') === '1')>
                            <span>
                                Es obligatorio
                                <small>El estudiante debe subirlo completado, en PDF, para enviar su solicitud. Si lo desmarcas, subirlo es opcional.</small>
                            </span>
                        </label>
                    </div>

                    <div class="sgp-campo sgp-plantilla-indicaciones">
                        <label for="agregar_instrucciones">Indicaciones para el estudiante (opcional)</label>

                        <textarea id="agregar_instrucciones" name="instrucciones" rows="2" maxlength="500"
                                  placeholder="Ej.: Pide a tu supervisor que la complete y la firme.">{{ old('instrucciones') }}</textarea>

                        <p class="sgp-nota">Aparecen bajo el nombre del documento en el formulario de inscripción.</p>

                        @error('instrucciones', 'plantilla_'.$agregar)
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </fieldset>

            <div class="sgp-plantilla-subir">
                <div class="sgp-campo">
                    <label for="agregar_plantilla">Archivo de la plantilla</label>

                    <input type="file" id="agregar_plantilla" name="plantilla" required
                           accept=".docx,.xlsx,.pdf"
                           x-on:change="revisar($event.target)">

                    <p class="sgp-nota">Word (.docx), Excel (.xlsx) o PDF, de hasta 10 MB. Se descarga con el nombre del archivo que subas.</p>

                    <p x-show="error" x-text="error" aria-live="polite" class="sgp-ventana-error"></p>

                    @error('plantilla', 'plantilla_'.$agregar)
                        <p class="sgp-ventana-error">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="sgp-primary-button">Agregar plantilla</button>
            </div>
        </form>
    </section>

</x-app-layout>
