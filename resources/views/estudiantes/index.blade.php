{{-- Estudiantes. Ver App\Http\Controllers\StudentController y App\Support\AlcanceEstudiantes. --}}
@php
    $resultado = session('estudiantes_resultado');
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Estudiantes</h2>
    </x-slot>

    <div class="sgp-info">
        @if ($esAdministrador)
            Todos los estudiantes, también los que aún no completan su perfil. Corrige los datos que
            ingresaron, cámbialos de carrera y desactiva o reactiva cuentas.
        @else
            Estudiantes de las carreras a tu cargo. Corrige los datos que ingresaron o cámbialos de carrera
            si se inscribieron en una equivocada. Si buscas a alguien que no aparece, puede que esté inscrito
            en una carrera que no es tuya: pídele a Administración o a la dirección de esa carrera que lo cambie.
        @endif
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

    <div class="sgp-detail-panel">

        <h3>Filtros de búsqueda</h3>

        {{-- Las listas filtran apenas se elige una opción; la búsqueda, con Enter o "Buscar". --}}
        <form method="GET" action="{{ route('staff.students.index') }}"
              class="sgp-filters {{ $esAdministrador ? '' : 'sgp-filters-tres' }}" x-data>

            <div class="sgp-filter-search">
                <label for="buscar">Buscar estudiante</label>
                <input type="search" name="buscar" id="buscar" value="{{ $filtros['buscar'] }}"
                       maxlength="100" placeholder="Nombre, correo o RUT">
            </div>

            <div>
                <label for="carrera">Carrera</label>
                <select name="carrera" id="carrera" x-on:change="$el.form.submit()">
                    <option value="">{{ $esAdministrador ? 'Todas las carreras' : 'Todas tus carreras' }}</option>
                    @foreach ($carreras as $carrera)
                        <option value="{{ $carrera->id }}" @selected($filtros['carrera'] === $carrera->id)>{{ $carrera->nombre }}</option>
                    @endforeach
                </select>
            </div>

            @if ($esAdministrador)
                <div>
                    <label for="estado">Cuentas</label>
                    <select name="estado" id="estado" x-on:change="$el.form.submit()">
                        @foreach ($estados as $valor => $etiqueta)
                            <option value="{{ $valor }}" @selected($filtros['estado'] === $valor)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="sgp-filter-actions">
                <button type="submit" class="sgp-primary-button">Buscar</button>
                <a href="{{ route('staff.students.index') }}" class="sgp-clear-filter">Limpiar</a>
            </div>

        </form>

    </div>

    <div class="sgp-detail-panel">

        <h3>Estudiantes ({{ $estudiantes->total() }})</h3>

        @if ($estudiantes->isEmpty())

            <p>No se encontraron estudiantes con los filtros seleccionados.</p>

        @else

            <div class="sgp-table-container">

                <table class="sgp-table">

                    <thead>
                        <tr>
                            <th>Estudiante</th>
                            <th>RUT</th>
                            <th>Carrera</th>
                            @if ($esAdministrador)
                                <th>Cuenta</th>
                            @endif
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>

                        @foreach ($estudiantes as $persona)

                            <tr>

                                <td>
                                    <strong>{{ $persona->nombre_completo }}</strong>
                                    <div class="sgp-dato-secundario">{{ $persona->email }}</div>
                                </td>

                                <td>{{ $persona->estudiante?->rut ?? '—' }}</td>

                                <td>
                                    @if ($persona->estudiante)
                                        {{ $persona->estudiante->carrera->nombre }}
                                    @else
                                        <span class="sgp-dato-secundario">Aún no completa su perfil</span>
                                    @endif
                                </td>

                                @if ($esAdministrador)
                                    <td>
                                        <span class="sgp-status {{ $persona->activo ? 'cuenta-activa' : 'cuenta-desactivada' }}">
                                            {{ $persona->activo ? 'Activa' : 'Desactivada' }}
                                        </span>
                                    </td>
                                @endif

                                <td>
                                    <a href="{{ route('staff.students.edit', $persona) }}">
                                        {{ $persona->estudiante ? 'Editar →' : 'Ver cuenta →' }}
                                    </a>
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

            <div class="sgp-paginacion">
                {{ $estudiantes->links() }}
            </div>

        @endif

    </div>

    <a href="{{ route('staff.dashboard') }}" class="sgp-back">← Volver al inicio</a>

</x-app-layout>
