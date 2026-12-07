{{-- Funcionarios. Ver App\Http\Controllers\StaffMemberController y App\Support\AlcanceFuncionarios. --}}
@php
    $resultado = session('funcionarios_resultado');
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Funcionarios</h2>
    </x-slot>

    <div class="sgp-info">
        @if ($esAdministrador)
            Todas las cuentas de funcionarios. Registra funcionarios, asígnales roles y carreras,
            y desactiva o reactiva cuentas.
        @else
            Funcionarios activos de las carreras a tu cargo. Puedes registrar funcionarios en tus
            carreras y asignarles los roles cuyos permisos tú también tienes.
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
        <form method="GET" action="{{ route('staff.members.index') }}"
              class="sgp-filters {{ $esAdministrador ? 'sgp-filters-cinco' : '' }}" x-data>

            <div class="sgp-filter-search">
                <label for="buscar">Buscar funcionario</label>
                <input type="search" name="buscar" id="buscar" value="{{ $filtros['buscar'] }}"
                       maxlength="100" placeholder="Nombre o correo">
            </div>

            <div>
                <label for="rol">Rol</label>
                <select name="rol" id="rol" x-on:change="$el.form.submit()">
                    <option value="">Todos los roles</option>
                    @foreach ($roles as $rol)
                        <option value="{{ $rol->id }}" @selected($filtros['rol'] === $rol->id)>{{ $rol->descripcion }}</option>
                    @endforeach
                </select>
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
                <a href="{{ route('staff.members.index') }}" class="sgp-clear-filter">Limpiar</a>
            </div>

        </form>

    </div>

    <div class="sgp-detail-panel">

        <div class="sgp-panel-encabezado">
            <h3>Funcionarios ({{ $funcionarios->total() }})</h3>

            <a href="{{ route('staff.members.create') }}" class="sgp-primary-button">Registrar funcionario</a>
        </div>

        @if ($funcionarios->isEmpty())

            <p>No se encontraron funcionarios con los filtros seleccionados.</p>

        @else

            <div class="sgp-table-container">

                <table class="sgp-table">

                    <thead>
                        <tr>
                            <th>Funcionario</th>
                            <th>Roles</th>
                            <th>Carreras a cargo</th>
                            @if ($esAdministrador)
                                <th>Cuenta</th>
                            @endif
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>

                        @foreach ($funcionarios as $funcionario)

                            @php
                                $motivo = $alcance->motivoSinEdicion($funcionario);
                            @endphp

                            <tr>

                                <td>
                                    <strong>{{ $funcionario->nombre_completo }}</strong>
                                    @if ($funcionario->is(auth()->user()))
                                        <span class="sgp-tu-cuenta">(tú)</span>
                                    @endif
                                    <div class="sgp-dato-secundario">{{ $funcionario->email }}</div>
                                </td>

                                <td>{{ $funcionario->roles->sortBy('id')->pluck('descripcion')->join(', ') }}</td>

                                <td>
                                    {{ $funcionario->carrerasACargo->isEmpty()
                                        ? ($funcionario->esAdministrador() ? 'Todas (administración)' : '—')
                                        : $funcionario->carrerasACargo->pluck('nombre')->join(', ') }}
                                </td>

                                @if ($esAdministrador)
                                    <td>
                                        <span class="sgp-status {{ $funcionario->activo ? 'cuenta-activa' : 'cuenta-desactivada' }}">
                                            {{ $funcionario->activo ? 'Activa' : 'Desactivada' }}
                                        </span>
                                    </td>
                                @endif

                                <td>
                                    @if ($motivo === null)
                                        <a href="{{ route('staff.members.edit', $funcionario) }}">Editar →</a>
                                    @else
                                        <span class="sgp-dato-secundario">{{ $motivo }}</span>
                                    @endif
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

            <div class="sgp-paginacion">
                {{ $funcionarios->links() }}
            </div>

        @endif

    </div>

    <a href="{{ route('staff.dashboard') }}" class="sgp-back">← Volver al inicio</a>

</x-app-layout>
