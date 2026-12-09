
<x-app-layout>

    <x-slot name="header">
        <h2>{{ $title }}</h2>
    </x-slot>

    <div class="sgp-info">
        Bienvenido al Sistema de Gestión de Prácticas Profesionales.
    </div>

    <div style="margin-bottom: 28px;">
        <h2 style="font-size: 23px; font-weight: 700;">
            Hola, {{ auth()->user()->nombre }}
        </h2>

        <p style="margin-top: 8px; color: var(--sgp-muted);">
            {{ $description }}
        </p>
    </div>

    @if (request()->routeIs('student.dashboard'))
        <x-avisos-pendientes />

        {{-- Clínica aprobada sin equipo: el próximo paso, para que no se le olvide formarlo. --}}
        @php
            $taller = auth()->user()->estudiante?->solicitudParaTaller();
        @endphp
        @if ($taller && ! $taller->inscrito?->grupo)
            @include('equipos.partials.proximo-paso', ['solicitud' => $taller, 'modoRevision' => false])
        @endif
    @elseif (request()->routeIs('staff.dashboard'))
        <x-respuestas-por-revisar />
    @endif

    <div class="sgp-grid">

        @if (request()->routeIs('student.dashboard'))

            <a href="{{ route('student.practices.create') }}"
               class="sgp-card">

                <h3>› Nueva inscripción de práctica</h3>

                <p>
                    Selecciona tu modalidad e inicia el proceso
                    de inscripción de práctica profesional.
                </p>

                <span class="sgp-card-action">
                    Iniciar inscripción →
                </span>

            </a>

            <a href="{{ route('student.practices.index') }}"
               class="sgp-card">

                <h3>› Mis solicitudes</h3>

                <p>
                    Consulta el estado de tus solicitudes,
                    documentación y antecedentes registrados.
                </p>

                <span class="sgp-card-action">
                    Consultar solicitudes →
                </span>

            </a>

            <a href="{{ route('student.team.show') }}"
               class="sgp-card">

                <h3>› Mi equipo</h3>

                <p>
                    Taller de Integración: forma tu equipo de la Clínica
                    Tecnológica o revisa cómo cursas el Taller.
                </p>

                <span class="sgp-card-action">
                    Ver mi equipo →
                </span>

            </a>

            <x-plantillas-disponibles />

        @elseif (request()->routeIs('staff.dashboard'))

            {{-- Cada tarjeta aparece según los permisos de los roles del usuario. --}}
            @php
                $sinFunciones = ! \Illuminate\Support\Facades\Gate::any([
                    ...array_keys(\App\Models\Permiso::CATALOGO),
                    'administrar-sistema',
                ]);
            @endphp

            @can(\App\Models\Permiso::SOLICITUDES_VER)

                <a href="{{ route('staff.practices.index') }}"
                   class="sgp-card">

                    <h3>› Solicitudes recibidas</h3>

                    <p>
                        Consulta las solicitudes de los estudiantes,
                        sus estados y antecedentes registrados.
                    </p>

                    <span class="sgp-card-action">
                        Ver solicitudes →
                    </span>

                </a>

                <a href="{{ route('staff.practices.index', ['estado' => \App\Models\Estado::RECEPCIONADO]) }}"
                   class="sgp-card">

                    <h3>› Recepcionadas</h3>

                    <p>
                        Consulta los antecedentes y documentos PDF
                        de las solicitudes que aún no se revisan.
                    </p>

                    <span class="sgp-card-action">
                        Revisar documentos →
                    </span>

                </a>

            @endcan

            @can(\App\Models\Permiso::ESTUDIANTES_EDITAR)

                <a href="{{ route('staff.students.index') }}"
                   class="sgp-card">

                    <h3>› Estudiantes</h3>

                    <p>
                        @can('administrar-sistema')
                            Corrige los datos de los estudiantes, cámbialos de carrera
                            y desactiva o reactiva cuentas.
                        @else
                            Corrige los datos de los estudiantes de tus carreras
                            o cámbialos de carrera.
                        @endcan
                    </p>

                    <span class="sgp-card-action">
                        Ver estudiantes →
                    </span>

                </a>

            @endcan

            @can(\App\Models\Permiso::FUNCIONARIOS_GESTIONAR)

                <a href="{{ route('staff.members.index') }}"
                   class="sgp-card">

                    <h3>› Funcionarios</h3>

                    <p>
                        @can('administrar-sistema')
                            Registra funcionarios, asígnales roles y carreras,
                            y desactiva o reactiva cuentas.
                        @else
                            Registra funcionarios en tus carreras
                            y asígnales roles y carreras.
                        @endcan
                    </p>

                    <span class="sgp-card-action">
                        Ver funcionarios →
                    </span>

                </a>

            @endcan

            @can(\App\Models\Permiso::PLANTILLAS_GESTIONAR)

                <a href="{{ route('staff.templates.index') }}"
                   class="sgp-card">

                    <h3>› Plantillas</h3>

                    <p>
                        Sube o reemplaza los formatos que descargan los estudiantes,
                        como la ficha de inscripción y el RTM.
                    </p>

                    <span class="sgp-card-action">
                        Gestionar plantillas →
                    </span>

                </a>

            @endcan

            @can(\App\Models\Permiso::PERIODOS_GESTIONAR)

                <a href="{{ route('staff.periods.index') }}"
                   class="sgp-card">

                    <h3>› Periodos</h3>

                    <p>
                        Fechas de inscripción de solicitudes y del trimestre
                        académico de cada periodo.
                    </p>

                    <span class="sgp-card-action">
                        Gestionar periodos →
                    </span>

                </a>

            @endcan

            @can(\App\Models\Permiso::EQUIPOS_GESTIONAR)

                <a href="{{ route('staff.teams.index') }}"
                   class="sgp-card">

                    <h3>› Equipos de la Clínica</h3>

                    <p>
                        Equipos del Taller de Integración: confírmalos, mueve
                        integrantes y asigna la sección.
                    </p>

                    <span class="sgp-card-action">
                        Ver equipos →
                    </span>

                </a>

                <a href="{{ route('staff.teams.report') }}"
                   class="sgp-card">

                    <h3>› Informe del Taller</h3>

                    <p>
                        Quién está en cada sección y equipo del Taller de
                        Integración, y qué falta resolver. Se descarga como planilla.
                    </p>

                    <span class="sgp-card-action">
                        Ver informe →
                    </span>

                </a>

            @endcan

            @can('administrar-sistema')

                <a href="{{ route('admin.roles.index') }}"
                   class="sgp-card">

                    <h3>› Roles y permisos</h3>

                    <p>
                        Marca qué puede hacer cada rol y crea
                        roles nuevos para otros cargos.
                    </p>

                    <span class="sgp-card-action">
                        Configurar roles →
                    </span>

                </a>

                <a href="{{ route('admin.settings.edit') }}"
                   class="sgp-card">

                    <h3>› Configuración institucional</h3>

                    <p>
                        Datos, logo y firmas de la carta de presentación,
                        e instrucciones de EVA.
                    </p>

                    <span class="sgp-card-action">
                        Configurar la institución →
                    </span>

                </a>

            @endcan

            @if ($sinFunciones)

                <div class="sgp-card">

                    <h3>› Sin funciones asignadas</h3>

                    <p>
                        Tu rol todavía no tiene permisos en el sistema.
                        Comunícate con el administrador.
                    </p>

                </div>

            @endif

        @endif

    </div>

</x-app-layout>
