{{-- Periodos académicos. Ver App\Http\Controllers\AcademicPeriodController. --}}
@php
    $resultado = session('periodos_resultado');
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Periodos</h2>
    </x-slot>

    <div class="sgp-info">
        Cada periodo tiene dos rangos de fechas: la <strong>inscripción</strong>, en que los estudiantes envían sus
        solicitudes, y el <strong>trimestre académico</strong>, en que se realizan. La inscripción cierra antes de que
        empiece el trimestre. Los periodos son los mismos para todas las carreras: un cambio aquí rige para todos.
    </div>

    @if ($resultado)
        <div class="sgp-confirmation" role="status">
            <strong>{{ $resultado['titulo'] }}</strong>

            @if ($resultado['detalle'] !== [])
                <ul class="sgp-lista-resultado">
                    @foreach ($resultado['detalle'] as $linea)
                        <li>{{ $linea }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if ($inscripcionDemo)
        {{-- INSCRIPCION_ABIERTA_DEMO: ver PeriodoAcademico::conInscripcionAbiertaHoy. --}}
        <p class="sgp-advertencia sgp-advertencia-separada">
            <strong>Demostración local:</strong> está activo el interruptor que deja la inscripción abierta
            (INSCRIPCION_ABIERTA_DEMO). Si ningún periodo tiene la inscripción abierta hoy, los estudiantes igual
            pueden inscribirse en el periodo en curso. Para probar las fechas reales, desactívalo en el archivo .env.
        </p>
    @endif

    <div class="sgp-detail-panel">

        <div class="sgp-panel-encabezado">
            <h3>Periodos académicos</h3>

            <a href="{{ route('staff.periods.create') }}" class="sgp-primary-button">Nuevo periodo</a>
        </div>

        @if ($periodos->isEmpty())
            <p class="sgp-nota">Aún no hay periodos. Sin un periodo con la inscripción abierta, los estudiantes no pueden enviar solicitudes.</p>
        @else
            <div class="sgp-table-container">

                <table class="sgp-table">

                    <thead>
                        <tr>
                            <th>Periodo</th>
                            <th>Inscripción de solicitudes</th>
                            <th>Trimestre académico</th>
                            <th>Hoy</th>
                            <th>Solicitudes</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($periodos as $periodo)
                            @php
                                [$estado, $textoEstado] = $periodo->estadoHoy();
                            @endphp

                            <tr>
                                <td><strong>{{ $periodo->nombre }}</strong></td>
                                <td>{{ $periodo->apertura_inscripcion->format('d/m/Y') }} al {{ $periodo->cierre_inscripcion->format('d/m/Y') }}</td>
                                <td>{{ $periodo->fecha_inicio->format('d/m/Y') }} al {{ $periodo->fecha_fin->format('d/m/Y') }}</td>
                                <td><span class="sgp-status periodo-{{ $estado }}">{{ $textoEstado }}</span></td>
                                <td>{{ $periodo->solicitudes_count }}</td>
                                <td>
                                    <a href="{{ route('staff.periods.edit', $periodo) }}">
                                        {{ $periodo->fechasEditables() === [] && ! auth()->user()->esAdministrador() ? 'Ver fechas →' : 'Editar fechas →' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>

                </table>

            </div>
        @endif

    </div>

    <a href="{{ route('staff.dashboard') }}" class="sgp-back">← Volver al inicio</a>

</x-app-layout>
