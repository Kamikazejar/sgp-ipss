{{--
    Recuadro "Estado" (esquina superior derecha de la solicitud, solo revisores).
    El menú muestra lo que el usuario puede hacer ahora (CambiarEstadoSolicitud::disponibles):
    Recepcionado → En revisión; En revisión → Solicitar corrección, Aprobar, Rechazar;
    Pendiente de estudiante → Rechazar (si el estudiante nunca responde).
--}}
@php
    use App\Actions\CambiarEstadoSolicitud;
    use App\Models\Estado;

    $estado = $solicitud->estado_actual;

    $nota = match (true) {
        $acciones !== [] => 'Presiona para cambiar estado',
        (bool) $estado?->es_final => 'Esta solicitud ya está cerrada.',
        $estado?->codigo === Estado::REQUIERE_CORRECCION => 'Esperando las correcciones del estudiante.',
        default => 'No tienes permiso para cambiar el estado.',
    };
@endphp

<div class="sgp-estado-box"
     x-data="{ abierto: false }"
     x-on:click.outside="abierto = false"
     x-on:keydown.escape="abierto = false">

    <h3>Estado</h3>
    <p>{{ $nota }}</p>

    <div class="sgp-estado-menu">
        @if ($acciones === [])
            <span class="sgp-estado-boton sgp-status {{ $estado?->codigo }}">
                {{ $estado?->nombre ?? 'Sin estado' }}
            </span>
        @else
            <button type="button"
                    class="sgp-estado-boton sgp-status {{ $estado?->codigo }}"
                    aria-haspopup="true"
                    x-bind:aria-expanded="abierto"
                    x-on:click="abierto = ! abierto">
                {{ $estado?->nombre ?? 'Sin estado' }}
                <span aria-hidden="true">▾</span>
            </button>

            <div class="sgp-estado-opciones" x-show="abierto" x-cloak>
                @if (in_array(CambiarEstadoSolicitud::TOMAR, $acciones, true))
                    <form method="POST" action="{{ route('staff.practices.take', $solicitud) }}">
                        @csrf
                        <button type="submit">En revisión</button>
                    </form>
                @endif

                @if (in_array(CambiarEstadoSolicitud::CORREGIR, $acciones, true))
                    <button type="button"
                            x-on:click="abierto = false; $dispatch('open-modal', 'solicitar-correccion')">
                        Solicitar corrección
                    </button>
                @endif

                @if (in_array(CambiarEstadoSolicitud::APROBAR, $acciones, true))
                    <button type="button"
                            x-on:click="abierto = false; $dispatch('open-modal', 'confirmar-aprobacion')">
                        Aprobar
                    </button>
                @endif

                @if (in_array(CambiarEstadoSolicitud::RECHAZAR, $acciones, true))
                    <button type="button"
                            class="sgp-estado-peligro"
                            x-on:click="abierto = false; $dispatch('open-modal', 'rechazar-solicitud')">
                        Rechazar
                    </button>
                @endif
            </div>
        @endif
    </div>

    @error('estado')
        <p class="sgp-estado-error">{{ $message }}</p>
    @enderror
</div>
