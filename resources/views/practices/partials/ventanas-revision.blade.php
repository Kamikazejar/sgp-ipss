{{-- Ventanas del recuadro "Estado": corrección, confirmación de aprobación, rechazo y resultado. --}}
@php
    use App\Actions\CambiarEstadoSolicitud;

    $resultado = session('revision_resultado');

    // Mensajes del campo de archivos y de cada archivo (campo.0, campo.1...).
    $erroresDe = fn (string $campo) => collect($errors->get($campo))->merge(collect($errors->get($campo.'.*'))->flatten());

    $erroresCorreccion = $errors->hasAny(['comentario', 'adjuntos', 'adjuntos.*']);
    $erroresRechazo = $errors->hasAny(['motivo', 'adjuntos_rechazo', 'adjuntos_rechazo.*']);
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
    <x-modal name="confirmar-aprobacion" maxWidth="md" focusable>
        <form method="POST" action="{{ route('staff.practices.approve', $solicitud) }}" class="sgp-ventana">
            @csrf

            <h3>¿Confirmas la aprobación de esta solicitud?</h3>
            <p class="sgp-ventana-descripcion">
                Solicitud N.º {{ $solicitud->folio }} de {{ $solicitud->estudiante->usuario->nombre_completo }}.
                Se le avisará al estudiante en la plataforma y por correo.
            </p>

            <div class="sgp-ventana-acciones">
                <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                <button type="submit" class="sgp-primary-button">Aprobar</button>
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
