{{--
    Equipo del Taller de Integración de una solicitud de la Clínica Tecnológica aprobada
    (HU-03 E2): en el detalle de la solicitud y, si no tiene equipo, en el panel del estudiante.
    Al estudiante le indica el próximo paso (formar su equipo o unirse a uno en «Mi equipo»);
    al revisor ($modoRevision), en qué equipo está.
--}}
@php
    use App\Models\Estado;
    use App\Models\GrupoTrabajo;
    use App\Models\Inscrito;
    use App\Models\Permiso;

    $periodo = $solicitud->periodo;
    $mostrar = $solicitud->modalidad->tallerEsGrupal()
        && $solicitud->estado_actual?->codigo === Estado::APROBADA
        && ($modoRevision || ! $periodo->terminado());
@endphp

@if ($mostrar)
    @php
        $grupo = $solicitud->inscrito?->grupo;
        $max = GrupoTrabajo::MAX_INTEGRANTES;
        $resumen = $grupo ? "{$grupo->estadoTexto()}, {$grupo->integrantes()->count()} de {$max} integrantes" : null;
        $asignatura = $grupo ? Inscrito::asignatura($periodo, $solicitud->inscrito->seccion) : null;
        $destacado = ! $modoRevision && ! $grupo && $periodo->equiposAbiertosAEstudiantes();
    @endphp

    @if ($modoRevision)
        <div class="sgp-detail-panel sgp-proximos-pasos">
            <div class="sgp-panel-encabezado">
                <h3>Taller de Integración</h3>

                @can(Permiso::EQUIPOS_GESTIONAR)
                    <a href="{{ route('staff.teams.index', ['periodo' => $periodo->id, 'carrera' => $solicitud->estudiante->carrera_id]) }}"
                       class="sgp-enlace-panel">Ver equipos →</a>
                @endcan
            </div>

            <p>
                @if ($grupo)
                    Está en el <strong>{{ $grupo->nombre }}</strong> ({{ $resumen }}).
                    @if ($asignatura)
                        Asignatura: {{ $asignatura }}.
                    @endif
                @else
                    Todavía no está en un equipo de la Clínica Tecnológica.
                @endif
            </p>
        </div>
    @elseif ($destacado)
        <div class="sgp-detail-panel sgp-proximos-pasos sgp-proximo-paso-destacado" role="status">
            <h3>Próximo paso: forma tu equipo del Taller de Integración</h3>

            <p>
                Tu solicitud de la Clínica Tecnológica está aprobada. Para cursar el Taller de Integración, ve a
                <strong>«Mi equipo»</strong> y crea un equipo o únete a uno con cupo de tu carrera
                {{ $periodo->plazoDeEquipos() ?? 'mientras la inscripción esté abierta' }}. Si no lo haces, Coordinación te
                ubicará en uno.
            </p>

            <a href="{{ route('student.team.show') }}" class="sgp-primary-button">Ir a Mi equipo</a>
        </div>
    @else
        <div class="sgp-detail-panel sgp-proximos-pasos">
            <div class="sgp-panel-encabezado">
                <h3>{{ $grupo ? 'Tu equipo del Taller de Integración' : 'Próximo paso: tu equipo del Taller de Integración' }}</h3>
                <a href="{{ route('student.team.show') }}" class="sgp-enlace-panel">Ir a Mi equipo →</a>
            </div>

            <p>
                @if ($grupo)
                    Estás en el <strong>{{ $grupo->nombre }}</strong> ({{ $resumen }}).
                    @if ($asignatura)
                        Asignatura: {{ $asignatura }}.
                    @endif
                @else
                    La inscripción cerró el {{ $periodo->cierre_inscripcion->format('d/m/Y') }}: Coordinación te ubicará en un
                    equipo del Taller de Integración. Lo verás en «Mi equipo».
                @endif
            </p>
        </div>
    @endif
@endif
