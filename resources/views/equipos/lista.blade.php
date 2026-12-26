{{-- Lista del Taller (HU-05): inscribir de oficio a quien no tiene solicitud. Ver App\Actions\InscribirDeOficio. --}}
@php
    use App\Actions\InscribirDeOficio;
    use App\Support\ListaTaller;

    $resultado = session('lista_resultado');
    $cuentas = [
        InscribirDeOficio::CUENTA_NUEVA => 'cuenta nueva',
        InscribirDeOficio::FICHA_BASICA => 'tenía cuenta, sin perfil',
        InscribirDeOficio::CUENTA_EXISTENTE => 'ya tenía cuenta',
    ];
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Lista del Taller de Integración</h2>
    </x-slot>

    <div class="sgp-info">
        Sube la lista de estudiantes de la carrera que cursan el Taller de Integración en el periodo (la carga académica).
        Quien no tenga una solicitud en el periodo queda inscrito de oficio en la Clínica Tecnológica, sin equipo, y lo
        ubicas en «Equipos». Si no tiene cuenta en la plataforma, se le crea una básica con su RUT, nombre y correo: al
        entrar por primera vez completa sus datos. A quienes ya tienen su solicitud no se les cambia nada. A cada
        estudiante inscrito le llega un aviso por correo.
    </div>

    @if ($resultado)
        @php
            $inscritos = count($resultado['inscritos']);
            $nuevas = collect($resultado['inscritos'])->where('cuenta', InscribirDeOficio::CUENTA_NUEVA)->count();
        @endphp

        <div class="sgp-confirmation" role="status">
            <strong>
                «{{ $resultado['archivo'] }}»: {{ $resultado['filas'] }} {{ $resultado['filas'] === 1 ? 'estudiante' : 'estudiantes' }} en la lista.
                {{ $inscritos === 1 ? 'Se inscribió de oficio a 1' : "Se inscribió de oficio a {$inscritos}" }}{{ $nuevas > 0 ? " ({$nuevas} con cuenta nueva)" : '' }},
                {{ count($resultado['conSolicitud']) }} ya {{ count($resultado['conSolicitud']) === 1 ? 'tenía' : 'tenían' }} su solicitud
                y {{ count($resultado['omitidos']) }} no se {{ count($resultado['omitidos']) === 1 ? 'pudo' : 'pudieron' }} inscribir.
            </strong>

            @if ($inscritos > 0)
                <p>
                    Quedaron sin equipo:
                    <a href="{{ route('staff.teams.index', ['periodo' => $periodo?->id, 'carrera' => $carrera?->id]) }}">ubícalos en «Equipos»</a>.
                </p>
            @endif

            @if ($resultado['avisosFallidos'] > 0)
                <p>
                    {{ $resultado['avisosFallidos'] === 1 ? 'A 1 estudiante no le llegó el aviso' : "A {$resultado['avisosFallidos']} estudiantes no les llegó el aviso" }}
                    por un problema con el correo: igual quedaron inscritos y ven el aviso al entrar a la plataforma.
                </p>
            @endif
        </div>

        @if ($resultado['omitidos'])
            <div class="sgp-detail-panel">
                <h3>No se inscribió ({{ count($resultado['omitidos']) }})</h3>
                <p class="sgp-nota">Corrige estas filas en la planilla y vuelve a subirla: a quienes ya quedaron inscritos no se les repite nada.</p>
                <ul class="sgp-lista-informe">
                    @foreach ($resultado['omitidos'] as $motivo)
                        <li>{{ $motivo }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($resultado['inscritos'])
            <div class="sgp-detail-panel">
                <h3>Inscritos de oficio ({{ $inscritos }})</h3>
                <div class="sgp-table-container">
                    <table class="sgp-table">
                        <thead>
                            <tr>
                                <th>Estudiante</th>
                                <th>RUT</th>
                                <th>Solicitud</th>
                                <th>Cuenta</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($resultado['inscritos'] as $fila)
                                <tr>
                                    <td>{{ $fila['nombre'] }}</td>
                                    <td class="sgp-sin-salto">{{ $fila['rut'] }}</td>
                                    <td class="sgp-sin-salto">N.º {{ $fila['folio'] }}</td>
                                    <td>{{ $cuentas[$fila['cuenta']] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($resultado['conSolicitud'])
            <div class="sgp-detail-panel">
                <h3>Ya tenían su solicitud ({{ count($resultado['conSolicitud']) }})</h3>
                <ul class="sgp-lista-informe">
                    @foreach ($resultado['conSolicitud'] as $detalle)
                        <li>{{ $detalle }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif

    @if ($carreras->isEmpty())
        <div class="sgp-detail-panel">
            <p class="sgp-nota">No tienes carreras a cargo: no hay listas que subir.</p>
        </div>
    @else
        <div class="sgp-detail-panel">
            <form method="GET" action="{{ route('staff.teams.roster') }}" class="sgp-filters sgp-filters-tres" x-data>
                <div>
                    <label for="periodo">Periodo</label>
                    <select name="periodo" id="periodo" x-on:change="$el.form.submit()">
                        @foreach ($periodos as $opcion)
                            <option value="{{ $opcion->id }}" @selected($periodo?->is($opcion))>{{ $opcion->nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="carrera">Carrera</label>
                    <select name="carrera" id="carrera" x-on:change="$el.form.submit()">
                        @foreach ($carreras as $opcion)
                            <option value="{{ $opcion->id }}" @selected($carrera?->is($opcion))>{{ $opcion->nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sgp-filter-actions">
                    <button type="submit" class="sgp-primary-button">Ver</button>
                </div>
            </form>
        </div>

        @if ($periodo)
            <div class="sgp-detail-panel">
                <h3>Subir la lista de {{ $carrera->nombre }}, periodo {{ $periodo->nombre }}</h3>

                @if ($periodo->terminado())
                    <p class="sgp-advertencia">El periodo {{ $periodo->nombre }} terminó: ya no se puede inscribir a nadie en su Taller.</p>
                @else
                    @if ($periodo->equiposAbiertosAEstudiantes())
                        <p class="sgp-advertencia sgp-advertencia-separada">
                            La inscripción de prácticas de este periodo sigue abierta. Quien quede inscrito de oficio ya no podrá
                            inscribir otra modalidad en el periodo: si es posible, sube la lista después del cierre.
                        </p>
                    @endif

                    <p class="sgp-nota">
                        Una planilla .csv con una fila por estudiante y estos encabezados:
                        <strong>{{ implode('; ', ListaTaller::ENCABEZADOS) }}</strong>.
                        «Apellido materno» y «Título» pueden ir en blanco; «Título» es «intermedio» o «final» (en blanco, final)
                        y solo cuenta en las carreras con título intermedio. El correo es el institucional (@estudiante.ipss.cl).
                        Hasta {{ ListaTaller::MAX_FILAS }} estudiantes por planilla.
                    </p>

                    <p>
                        <a href="{{ route('staff.teams.template') }}" class="sgp-boton-secundario" download>Descargar la plantilla (.csv)</a>
                    </p>

                    <form method="POST" action="{{ route('staff.teams.import') }}" enctype="multipart/form-data" class="sgp-subir-lista">
                        @csrf
                        <input type="hidden" name="periodo" value="{{ $periodo->id }}">
                        <input type="hidden" name="carrera" value="{{ $carrera->id }}">

                        <div class="sgp-campo">
                            <label for="lista">Planilla con la lista (.csv, hasta 1 MB)</label>
                            <input type="file" id="lista" name="lista" accept=".csv,text/csv" required>
                            <p class="sgp-nota">En Excel: «Guardar como» y elige «CSV UTF-8 (delimitado por comas)».</p>

                            @error('lista')
                                <p class="sgp-ventana-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" class="sgp-primary-button">Subir la lista e inscribir</button>
                    </form>
                @endif
            </div>
        @endif
    @endif

    <a href="{{ route('staff.teams.index', array_filter(['periodo' => $periodo?->id, 'carrera' => $carrera?->id])) }}" class="sgp-back">← Volver a Equipos</a>
</x-app-layout>
