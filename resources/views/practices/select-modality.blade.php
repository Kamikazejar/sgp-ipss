<x-app-layout>

    <x-slot name="header">
        <h2>Inscripción de práctica profesional</h2>
    </x-slot>

    @if (! $periodo)

        <div class="sgp-warning" role="alert">
            <h3>La inscripción no está abierta</h3>

            <p>
                En este momento no hay un periodo con inscripción de prácticas abierta.
                Revisa las fechas publicadas por coordinación académica.
            </p>

            <a href="{{ route('student.practices.index') }}">
                Ver mis solicitudes →
            </a>
        </div>

    @elseif ($solicitudVigente)

        @php($bloqueo = $solicitudVigente->motivoBloqueo($periodo))

        <div class="sgp-warning" role="alert">
            <h3>{{ $bloqueo['titulo'] }}</h3>

            <p>{{ $bloqueo['mensaje'] }}</p>

            <a href="{{ route('student.practices.show', $solicitudVigente) }}">
                Ver solicitud N.º {{ $solicitudVigente->folio }} →
            </a>
        </div>

    @else

        <div class="sgp-info">
            Periodo {{ $periodo->nombre }} ·
            @if ($periodo->inscripcionEnFecha())
                inscripción abierta hasta el {{ $periodo->cierre_inscripcion->format('d/m/Y') }}.
            @else
                {{-- Solo en la demostración local (INSCRIPCION_ABIERTA_DEMO). --}}
                inscripción abierta para la demostración.
            @endif
            Selecciona el proceso de título que vas a realizar.
        </div>

        <div class="sgp-grid">

            @foreach ($modalidades as $modalidad)

                @php($esSeleccionada = $seleccionada?->is($modalidad))

                <a href="{{ route('student.practices.create', ['modalidad' => $modalidad->codigo]) }}#formulario-practica"
                   class="sgp-card {{ $esSeleccionada ? 'selected' : '' }}"
                   @if ($esSeleccionada) aria-current="true" @endif>

                    <h3>› &nbsp; {{ $modalidad->nombre }}</h3>

                    <p>{{ $modalidad->descripcion }}</p>

                    <span class="sgp-card-action">
                        {{ $esSeleccionada ? 'Modalidad seleccionada ✓' : 'Seleccionar modalidad →' }}
                    </span>

                </a>

            @endforeach

        </div>

        @if ($seleccionada)

            <div id="formulario-practica" style="scroll-margin-top: 80px;">
                @include('practices.form', ['modalidad' => $seleccionada])
            </div>

            <script>
                window.addEventListener('load', function () {
                    setTimeout(function () {
                        document.getElementById('formulario-practica')
                            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }, 200);
                });
            </script>

        @endif

    @endif

    <a href="{{ route('student.dashboard') }}" class="sgp-back">
        ← Volver al inicio
    </a>

</x-app-layout>
