{{-- Respuestas de estudiantes por revisar (ver App\View\Components\RespuestasPorRevisar). --}}
<section class="sgp-avisos" aria-labelledby="titulo-respuestas">
    <h3 id="titulo-respuestas">
        Respuestas de estudiantes por revisar ({{ $total }})
    </h3>

    <ul>
        @foreach ($solicitudes as $solicitud)
            <li>
                <a href="{{ route('staff.practices.show', $solicitud) }}#observaciones">
                    Solicitud N.º {{ $solicitud->folio }} de {{ $solicitud->estudiante->usuario->nombre_completo }} →
                </a>
                <span>Respondió el {{ $solicitud->ultimoHistorial->created_at->format('d/m/Y H:i') }}</span>
            </li>
        @endforeach
    </ul>

    @if ($total > $solicitudes->count())
        <p class="sgp-avisos-mas">
            Y {{ $total - $solicitudes->count() }} más:
            <a href="{{ route('staff.practices.index', ['estado' => \App\Models\Estado::EN_REVISION]) }}">ver las solicitudes en revisión</a>
            (aparecen como «Respondida por el estudiante»).
        </p>
    @endif
</section>
