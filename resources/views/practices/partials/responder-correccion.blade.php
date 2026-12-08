{{--
    Respuesta del estudiante a las correcciones (solo mientras la solicitud está «Pendiente
    de estudiante»). Cada documento es opcional: sube solo los que corrige, y el nuevo
    reemplaza al actual. El comentario también es opcional, pero algo tiene que enviar.
    Ver App\Actions\ResponderCorreccion.
--}}
@php
    use App\Support\ReglasDocumento;

    $requisitos = $solicitud->modalidad->requisitos;
    $vigentes = $solicitud->documentosVigentes->keyBy('tipo_documento_id');

    $camposRespuesta = $requisitos->map(fn ($tipo) => 'documentos.'.$tipo->codigo)
        ->push('documentos', 'comentario', 'respuesta')
        ->all();
    $erroresRespuesta = $errors->hasAny($camposRespuesta);
@endphp

<div class="sgp-detail-panel sgp-respuesta" id="responder"
     @if ($erroresRespuesta) x-data x-init="$el.scrollIntoView({ block: 'start' })" @endif>

    <h3>Responder a las correcciones</h3>

    <p class="sgp-respuesta-intro">
        Sube solo los documentos que se te pidió corregir: cada archivo nuevo reemplaza al actual
        y el revisor verá solo el nuevo. Si se te pidió información, escríbela en el comentario.
        Al enviar tu respuesta, la solicitud vuelve a «En revisión».
    </p>

    {{-- Revisa formato y tamaño al elegir cada archivo; el servidor vuelve a validar. --}}
    <form method="POST" action="{{ route('student.practices.respond', $solicitud) }}" enctype="multipart/form-data"
          x-data="{
              error: {},
              revisar(input, codigo, maximoKb) {
                  const archivo = input.files[0];
                  this.error[codigo] = '';

                  if (! archivo) return;

                  if (! archivo.name.toLowerCase().endsWith('.pdf')) {
                      this.error[codigo] = 'El archivo debe ser PDF.';
                  } else if (archivo.size > maximoKb * 1024) {
                      this.error[codigo] = 'El archivo pesa ' + (archivo.size / 1048576).toFixed(1).replace('.', ',')
                          + ' MB. El máximo es ' + Math.round(maximoKb / 1024) + ' MB.';
                  }

                  if (this.error[codigo]) input.value = '';
              },
          }">
        @csrf

        <fieldset class="sgp-respuesta-documentos">
            <legend>Documentos corregidos (opcional)</legend>

            @foreach ($requisitos as $tipo)
                @php
                    $actual = $vigentes->get($tipo->id);
                    $grupo = $tipo->pivot->grupo_alternativo;
                    $alternativo = $grupo && $requisitos->where('pivot.grupo_alternativo', $grupo)->count() > 1;
                @endphp

                <div class="sgp-respuesta-documento">
                    <label for="respuesta_{{ $tipo->codigo }}">{{ $tipo->nombre }}</label>

                    <p class="sgp-respuesta-actual">
                        @if ($actual)
                            Archivo actual:
                            <a href="{{ route('student.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $actual->id]) }}">
                                {{ $actual->nombre_original }} ↓
                            </a>
                        @elseif ($alternativo)
                            No lo adjuntaste (bastaba con uno de los documentos alternativos). Agrégalo solo si se te pide.
                        @else
                            No hay un archivo actual.
                        @endif
                    </p>

                    @if ($tipo->tienePlantilla())
                        <a href="{{ route('templates.download', $tipo) }}" class="sgp-descargar-plantilla">
                            Descargar plantilla ({{ $tipo->plantillaFormato() }}) ↓
                        </a>
                    @endif

                    <input id="respuesta_{{ $tipo->codigo }}" type="file" name="documentos[{{ $tipo->codigo }}]"
                           accept=".pdf,application/pdf"
                           x-on:change="revisar($event.target, '{{ $tipo->codigo }}', {{ $tipo->tamano_max_kb }})">

                    <p class="sgp-respuesta-ayuda">
                        Formato PDF. Máximo {{ ReglasDocumento::megas($tipo) }} MB.
                        {{ $actual ? 'Reemplaza al archivo actual.' : '' }}
                    </p>

                    <p x-show="error['{{ $tipo->codigo }}']" x-text="error['{{ $tipo->codigo }}']" x-cloak
                       aria-live="polite" class="sgp-ventana-error"></p>

                    @error('documentos.'.$tipo->codigo)
                        <p class="sgp-ventana-error">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach

            @error('documentos')
                <p class="sgp-ventana-error">{{ $message }}</p>
            @enderror
        </fieldset>

        <h4 id="titulo-respuesta" class="sgp-respuesta-subtitulo">Comentario para el revisor (opcional)</h4>
        <p class="sgp-respuesta-ayuda">
            Escribe la información que se te pidió o explica brevemente lo que corregiste.
        </p>

        <x-editor-texto name="comentario" etiqueta="titulo-respuesta" />

        @error('comentario')
            <p class="sgp-ventana-error">{{ $message }}</p>
        @enderror

        @error('respuesta')
            <p class="sgp-ventana-error" role="alert">{{ $message }}</p>
        @enderror

        @if ($erroresRespuesta)
            {{-- El navegador no conserva los archivos elegidos cuando la página vuelve con errores. --}}
            <p class="sgp-ventana-error">Si habías elegido documentos, vuelve a elegirlos.</p>
        @endif

        <div class="sgp-ventana-acciones">
            <button type="submit" class="sgp-primary-button">Enviar respuesta</button>
        </div>
    </form>
</div>
