{{-- Ventanas del recuadro "Estado": corrección, confirmación de aprobación, rechazo y resultado. --}}
@php
    use App\Actions\CambiarEstadoSolicitud;
    use App\Actions\EmitirCartaPresentacion;
    use App\Models\ConfiguracionInstitucional;
    use Illuminate\Support\Arr;

    $resultado = session('revision_resultado');

    // Mensajes del campo de archivos y de cada archivo (campo.0, campo.1...).
    $erroresDe = fn (string $campo) => collect($errors->get($campo))->merge(collect($errors->get($campo.'.*'))->flatten());

    $erroresCorreccion = $errors->hasAny(['comentario', 'adjuntos', 'adjuntos.*']);
    $erroresRechazo = $errors->hasAny(['motivo', 'adjuntos_rechazo', 'adjuntos_rechazo.*']);
    $erroresAprobacion = $errors->hasAny(['area', 'datos_revisados']);
@endphp

@if (in_array(CambiarEstadoSolicitud::CORREGIR, $acciones, true))
    <x-modal name="solicitar-correccion" :show="$erroresCorreccion" focusable>
        <form method="POST" action="{{ route('staff.practices.request-correction', $solicitud) }}"
              enctype="multipart/form-data" class="sgp-ventana">
            @csrf

            <h3 id="titulo-correccion">Comentario obligatorio</h3>
            <p class="sgp-ventana-descripcion">
                Escribe detalladamente qué se solicita corregir y adjunta evidencia de ser posible.
            </p>

            <x-editor-texto name="comentario" etiqueta="titulo-correccion" />

            @error('comentario')
                <p class="sgp-ventana-error">{{ $message }}</p>
            @enderror

            <x-adjuntar-archivos name="adjuntos" />

            @foreach ($erroresDe('adjuntos') as $mensaje)
                <p class="sgp-ventana-error">{{ $mensaje }}</p>
            @endforeach

            @if ($erroresCorreccion)
                {{-- El navegador no conserva los archivos elegidos cuando la página vuelve con errores. --}}
                <p class="sgp-ventana-error">Si habías adjuntado archivos, vuelve a adjuntarlos.</p>
            @endif

            <div class="sgp-ventana-acciones">
                <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                <button type="submit" class="sgp-primary-button">Enviar</button>
            </div>
        </form>
    </x-modal>
@endif

@if (in_array(CambiarEstadoSolicitud::APROBAR, $acciones, true))
    @php
        // La convencional emite su carta al aprobar, y la carta ya no cambia: quien aprueba escribe
        // el área de la práctica (se propone la última usada en la carrera) y declara que revisó
        // los datos; el botón Aprobar se activa al marcar la casilla.
        $conCarta = (bool) $solicitud->modalidad->requiere_seguro;
        $areaPropuesta = $conCarta ? (string) old('area', ConfiguracionInstitucional::areaDeCarrera($solicitud->estudiante->carrera)) : '';
        $faltantes = $conCarta ? ConfiguracionInstitucional::faltantesParaLaCarta() : [];
    @endphp

    <x-modal name="confirmar-aprobacion" :show="$erroresAprobacion" maxWidth="md" focusable>
        <form method="POST" action="{{ route('staff.practices.approve', $solicitud) }}" class="sgp-ventana"
              @if ($conCarta)
                  x-data="{
                      area: @js($areaPropuesta),
                      revisado: false,
                      {{-- Igual que EmitirCartaPresentacion::limpiarArea: la carta ya dice «en el Área de». --}}
                      get areaLimpia() { return this.area.replace(/\s+/g, ' ').trim().replace(/^(el\s+)?[áa]rea\s+de(\s+|$)/i, ''); },
                  }"
              @endif>
            @csrf

            <h3>¿Confirmas la aprobación de esta solicitud?</h3>
            <p class="sgp-ventana-descripcion">
                Solicitud N.º {{ $solicitud->folio }} de {{ $solicitud->estudiante->usuario->nombre_completo }}.
                Se le avisará al estudiante en la plataforma y por correo.
            </p>

            @if ($conCarta)
                <p class="sgp-ventana-descripcion">
                    Al aprobar se emite la carta de presentación con el seguro escolar, con los datos que tiene hoy
                    la solicitud. Después no cambia: si algo del estudiante o de la empresa está mal, pide
                    corrección antes de aprobar.
                </p>

                @if ($faltantes !== [])
                    <p class="sgp-advertencia">
                        En «Configuración institucional» falta {{ Arr::join($faltantes, ', ', ' y ') }}:
                        la carta saldrá sin eso (la firma se puede poner a mano al imprimirla). Lo configura el administrador.
                    </p>
                @endif

                <div class="sgp-campo sgp-aprobacion-area">
                    <label for="area-carta">Área de la práctica (para la carta)</label>
                    <input id="area-carta" type="text" name="area" maxlength="{{ EmitirCartaPresentacion::AREA_MAX }}" required
                           autocomplete="off" placeholder="Ej.: Informática" value="{{ $areaPropuesta }}" x-model="area">

                    <p class="sgp-carta-frase">
                        «Esta Práctica deberá ser realizada en el Área de
                        <strong x-text="areaLimpia || '_________'">{{ EmitirCartaPresentacion::limpiarArea($areaPropuesta) ?: '_________' }}</strong>,
                        y estará sujeta a los requerimientos de la Institución…»
                    </p>

                    @error('area')
                        <p class="sgp-ventana-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sgp-opciones sgp-aprobacion-declaracion">
                    <label>
                        <input type="checkbox" name="datos_revisados" value="1" x-model="revisado">
                        <span>He revisado todos los datos del estudiante, los cuales declaro que están correctos.</span>
                    </label>
                </div>

                @error('datos_revisados')
                    <p class="sgp-ventana-error">{{ $message }}</p>
                @enderror
            @endif

            <div class="sgp-ventana-acciones">
                <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                <button type="submit" class="sgp-primary-button"
                        @if ($conCarta) disabled x-bind:disabled="! revisado" @endif>Aprobar</button>
            </div>
        </form>
    </x-modal>
@endif

@if (in_array(CambiarEstadoSolicitud::RECHAZAR, $acciones, true))
    <x-modal name="rechazar-solicitud" :show="$erroresRechazo" focusable>
        <form method="POST" action="{{ route('staff.practices.reject', $solicitud) }}"
              enctype="multipart/form-data" class="sgp-ventana">
            @csrf

            <h3 id="titulo-rechazo">Motivo del rechazo (obligatorio)</h3>
            <p class="sgp-ventana-descripcion">
                Explica al estudiante por qué se rechaza la solicitud y adjunta evidencia de ser posible.
                El rechazo es definitivo: el estudiante podrá inscribir una nueva solicitud mientras la
                inscripción esté abierta.
            </p>

            <x-editor-texto name="motivo" etiqueta="titulo-rechazo" />

            @error('motivo')
                <p class="sgp-ventana-error">{{ $message }}</p>
            @enderror

            <x-adjuntar-archivos name="adjuntos_rechazo" />

            @foreach ($erroresDe('adjuntos_rechazo') as $mensaje)
                <p class="sgp-ventana-error">{{ $mensaje }}</p>
            @endforeach

            @if ($erroresRechazo)
                <p class="sgp-ventana-error">Si habías adjuntado archivos, vuelve a adjuntarlos.</p>
            @endif

            <div class="sgp-ventana-acciones">
                <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                <button type="submit" class="sgp-boton-peligro">Rechazar</button>
            </div>
        </form>
    </x-modal>
@endif

@if ($resultado)
    <x-modal name="resultado-revision" :show="true" maxWidth="md" focusable>
        <div class="sgp-ventana" role="status">
            <h3>{{ $resultado['titulo'] }}</h3>
            <p class="sgp-ventana-descripcion">{{ $resultado['mensaje'] }}</p>

            @if ($resultado['avisado'] === true)
                <p class="sgp-ventana-descripcion">Se avisó al estudiante en la plataforma y por correo.</p>
            @elseif ($resultado['avisado'] === false)
                <p class="sgp-ventana-error">
                    No se pudo enviar el correo al estudiante. El cambio quedó guardado y el estudiante
                    verá el aviso en su panel al ingresar a la plataforma.
                </p>
            @endif

            <div class="sgp-ventana-acciones">
                <button type="button" class="sgp-primary-button" x-on:click="$dispatch('close')">Aceptar</button>
            </div>
        </div>
    </x-modal>
@endif
