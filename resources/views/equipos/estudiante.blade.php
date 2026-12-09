{{-- «Mi equipo» del Taller de Integración. Ver App\Http\Controllers\StudentTeamController. --}}
@php
    use App\Models\GrupoTrabajo;
    use App\Models\Inscrito;

    $usuario = auth()->user();
    $min = GrupoTrabajo::MIN_INTEGRANTES;
    $max = GrupoTrabajo::MAX_INTEGRANTES;
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Mi equipo</h2>
    </x-slot>

    @if (session('equipo_resultado'))
        <div class="sgp-confirmation" role="status"><strong>{{ session('equipo_resultado') }}</strong></div>
    @endif

    @error('equipo')
        <div class="sgp-alerta-error" role="alert">{{ $message }}</div>
    @enderror

    @if (! $solicitud)
        <div class="sgp-detail-panel">
            <h3>Taller de Integración</h3>
            <p class="sgp-nota">
                Cuando tu solicitud de práctica esté aprobada, aquí verás cómo cursas el Taller de Integración. Si es de la
                Clínica Tecnológica, aquí formarás tu equipo.
            </p>
            <a href="{{ route('student.practices.index') }}" class="sgp-boton-secundario">Ver mis solicitudes</a>
        </div>
    @elseif (! $solicitud->modalidad->tallerEsGrupal())
        {{-- HU-01 E2 y HU-02 E2: las modalidades individuales no forman ni se unen a equipos. --}}
        <div class="sgp-detail-panel">
            <h3>Taller de Integración: individual</h3>
            <p>
                Tu modalidad, «{{ $solicitud->modalidad->nombre }}» (periodo {{ $solicitud->periodo->nombre }}), cursa el
                Taller de Integración en forma <strong>individual</strong>: no formas equipo ni te unes a uno.
            </p>
            @php
                $asignatura = Inscrito::asignatura($solicitud->periodo, $solicitud->inscrito?->seccion);
            @endphp
            <p>
                @if ($asignatura)
                    Asignatura: <strong>{{ $asignatura }}</strong>
                @else
                    Coordinación te asignará la sección del Taller.
                @endif
            </p>
            <p class="sgp-nota">Los equipos son solo para la modalidad Clínica Tecnológica.</p>
        </div>
    @else
        @php
            $periodo = $solicitud->periodo;
            $cierre = $periodo->cierre_inscripcion->format('d/m/Y');
        @endphp

        <div class="sgp-info">
            En la Clínica Tecnológica el Taller de Integración se cursa en equipos de {{ $min }} a {{ $max }} integrantes de
            tu carrera y periodo ({{ $periodo->nombre }}).
            @if ($enPlazo)
                Crea un equipo o únete a uno con cupo {{ $periodo->plazoDeEquipos() ?? 'mientras la inscripción esté abierta' }}.
                Si no quedas en un equipo, Coordinación te ubicará en uno. Coordinación confirma los equipos y les asigna la sección.
            @else
                Coordinación ubica en un equipo a quienes no se unieron a uno, confirma los equipos y les asigna la sección.
            @endif
        </div>

        @if ($grupo)
            @php
                $cantidad = $grupo->integrantes->count();
                $asignatura = Inscrito::asignatura($solicitud->periodo, $solicitud->inscrito->seccion);
            @endphp

            <div class="sgp-detail-panel">
                <div class="sgp-panel-encabezado">
                    <h3>{{ $grupo->nombre }}</h3>
                    <span class="sgp-status equipo-{{ $grupo->estado }}">{{ $grupo->estadoTexto() }}</span>
                </div>

                <ul class="sgp-integrantes">
                    @foreach ($grupo->integrantes as $integrante)
                        <li>
                            {{ $integrante->solicitud->estudiante->usuario->nombre_completo }}
                            @if ($integrante->solicitud->estudiante->usuario_id === $usuario->id)
                                <span class="sgp-nota">(tú)</span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                @if ($cantidad < $min)
                    @php
                        $faltan = $min - $cantidad;
                    @endphp
                    <p class="sgp-advertencia">
                        Falta al menos {{ $faltan }} {{ $faltan === 1 ? 'integrante' : 'integrantes' }}: un equipo necesita entre {{ $min }} y {{ $max }}.
                        Avisa a tus compañeros para que se unan al {{ $grupo->nombre }}.
                    </p>
                @endif

                <p class="sgp-nota">
                    @if ($asignatura)
                        Asignatura: <strong>{{ $asignatura }}</strong>
                    @else
                        Coordinación te asignará la sección del Taller de Integración.
                    @endif
                </p>

                @if (! $vigente)
                    <p class="sgp-nota">El periodo {{ $solicitud->periodo->nombre }} terminó: el equipo ya no cambia.</p>
                @elseif ($grupo->estaConfirmado())
                    <p class="sgp-nota">Coordinación confirmó el equipo: ya no puedes salir. Si necesitas un cambio, habla con coordinación.</p>
                @elseif (! $enPlazo)
                    <p class="sgp-nota">La inscripción cerró el {{ $cierre }}: ya no puedes salir del equipo. Si necesitas un cambio, habla con coordinación.</p>
                @else
                    <form method="POST" action="{{ route('student.team.leave') }}" class="sgp-acciones-formulario">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="sgp-boton-secundario">Salir del equipo</button>
                    </form>
                    @if ($cantidad === 1)
                        <p class="sgp-nota">Eres su único integrante: si sales, el {{ $grupo->nombre }} se elimina.</p>
                    @endif
                @endif
            </div>
        @elseif (! $vigente)
            <div class="sgp-detail-panel">
                <h3>Sin equipo</h3>
                <p class="sgp-nota">El periodo {{ $solicitud->periodo->nombre }} terminó sin que quedaras en un equipo. Habla con coordinación.</p>
            </div>
        @elseif (! $enPlazo)
            <div class="sgp-detail-panel">
                <h3>Sin equipo</h3>
                <p>
                    @if ($solicitud->esDeOficio())
                        Coordinación te inscribió de oficio en la Clínica Tecnológica: <strong>te ubicará en un equipo</strong>.
                        Cuando lo haga, lo verás aquí.
                    @else
                        La inscripción cerró el {{ $cierre }} sin que quedaras en un equipo: <strong>Coordinación te ubicará en
                        uno</strong>. Cuando lo haga, lo verás aquí.
                    @endif
                </p>
            </div>
        @else
            <div class="sgp-detail-panel">
                <div class="sgp-panel-encabezado">
                    <h3>Equipos con cupo</h3>

                    <form method="POST" action="{{ route('student.team.store') }}">
                        @csrf
                        <button type="submit" class="sgp-primary-button">Crear un equipo nuevo</button>
                    </form>
                </div>

                @if ($abiertos->isEmpty())
                    <p class="sgp-nota">Todavía no hay equipos con cupo en tu carrera. Crea uno y avisa a tus compañeros para que se unan.</p>
                @else
                    <div class="sgp-table-container">
                        <table class="sgp-table">
                            <thead>
                                <tr>
                                    <th>Equipo</th>
                                    <th>Integrantes</th>
                                    <th>Cupos</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($abiertos as $abierto)
                                    <tr>
                                        <td><strong>{{ $abierto->nombre }}</strong></td>
                                        <td>{{ $abierto->integrantes->map(fn ($integrante) => $integrante->solicitud->estudiante->usuario->nombre_completo)->join(', ') }}</td>
                                        <td>{{ $max - $abierto->integrantes->count() }}</td>
                                        <td>
                                            <form method="POST" action="{{ route('student.team.join', $abierto) }}">
                                                @csrf
                                                <button type="submit" class="sgp-boton-secundario">Unirme</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    @endif

    <a href="{{ route('student.dashboard') }}" class="sgp-back">← Volver al inicio</a>

</x-app-layout>
