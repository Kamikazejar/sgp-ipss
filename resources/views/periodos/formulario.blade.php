{{-- Crear un periodo o cambiar sus fechas. Ver App\Http\Controllers\AcademicPeriodController. --}}
@php
    use App\Models\PeriodoAcademico;

    $editando = $periodo->exists;
    $esAdministrador = auth()->user()->esAdministrador();

    // El administrador corrige errores: al editar, cambia cualquier fecha, también las que ya pasaron.
    $corrige = $editando && $esAdministrador;
    $editables = $corrige ? array_keys(PeriodoAcademico::FECHAS) : $periodo->fechasEditables();
    $hoy = now()->toDateString();

    // Valor del campo de fecha: lo escrito antes de un error, o la fecha guardada.
    $fecha = fn (string $campo) => old($campo, $periodo->{$campo}?->toDateString());
@endphp

<x-app-layout>

    <x-slot name="header">
        <a href="{{ route('staff.periods.index') }}" class="sgp-back sgp-back-arriba">← Volver a periodos</a>

        <h2>{{ $editando ? 'Fechas del periodo '.$periodo->nombre : 'Nuevo periodo' }}</h2>
    </x-slot>

    @error('eliminar')
        <div class="sgp-alerta-error" role="alert">{{ $message }}</div>
    @enderror

    <div class="sgp-info">
        @if ($corrige)
            Como administrador, puedes corregir cualquier fecha, también las que ya pasaron; el cambio queda en la bitácora.
            Dirección y Coordinación no pueden cambiar las fechas que ya pasaron.
        @elseif ($editables === [])
            Este periodo ya terminó: sus fechas no se pueden cambiar. Si hay que corregir alguna, pídeselo al administrador.
        @else
            Las fechas que ya pasaron quedan fijas: la apertura de la inscripción y el inicio del trimestre, desde ese
            mismo día; el cierre de la inscripción y el fin del trimestre, desde el día siguiente. Las fechas nuevas no
            pueden ser anteriores a hoy. Si una fecha fija quedó mal, solo el administrador puede corregirla.
        @endif
    </div>

    <form method="POST" action="{{ $editando ? route('staff.periods.update', $periodo) : route('staff.periods.store') }}">
        @csrf
        @if ($editando)
            @method('PUT')
        @endif

        <div class="sgp-detail-panel">
            <h3>Periodo</h3>

            @if ($editando)
                <p class="sgp-campo-fijo">{{ $periodo->nombre }}</p>

                <p class="sgp-nota">
                    El año y el trimestre no se cambian: las solicitudes del periodo lo llevan en su número.
                    @if ($periodo->solicitudes_count > 0)
                        Este periodo tiene {{ $periodo->solicitudes_count }} {{ $periodo->solicitudes_count === 1 ? 'solicitud' : 'solicitudes' }};
                        cambiar las fechas no las mueve de periodo.
                    @endif
                </p>
            @else
                <div class="sgp-campos">
                    <div class="sgp-campo">
                        <label for="anio">Año</label>

                        {{-- Dirección y Coordinación: el año actual o el siguiente; el administrador, cualquiera desde el actual. --}}
                        @if ($esAdministrador)
                            <input type="number" id="anio" name="anio" min="{{ now()->year }}" max="2100" required value="{{ old('anio', $periodo->anio) }}">
                        @else
                            <select id="anio" name="anio" required>
                                @foreach (PeriodoAcademico::aniosParaCrear() as $anio)
                                    <option value="{{ $anio }}" @selected((int) old('anio', $periodo->anio) === $anio)>{{ $anio }}</option>
                                @endforeach
                            </select>

                            <p class="sgp-nota">Este año o el siguiente. Para uno más adelante, pídeselo al administrador.</p>
                        @endif

                        @error('anio')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sgp-campo">
                        <label for="trimestre">Trimestre</label>
                        <select id="trimestre" name="trimestre" required>
                            @foreach (PeriodoAcademico::TRIMESTRES as $trimestre)
                                <option value="{{ $trimestre }}" @selected((int) old('trimestre', $periodo->trimestre) === $trimestre)>Trimestre {{ $trimestre }}</option>
                            @endforeach
                        </select>

                        @error('trimestre')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            @endif
        </div>

        @foreach ([
            'Inscripción de solicitudes' => [
                'nota' => 'Mientras está abierta, los estudiantes envían sus solicitudes, que quedan en este periodo.',
                'campos' => ['apertura_inscripcion', 'cierre_inscripcion'],
            ],
            'Trimestre académico' => [
                'nota' => 'Empieza después del cierre de la inscripción. La Clínica Tecnológica se realiza en estas fechas.',
                'campos' => ['fecha_inicio', 'fecha_fin'],
            ],
        ] as $titulo => $seccion)
            <div class="sgp-detail-panel">
                <h3>{{ $titulo }}</h3>

                <p class="sgp-nota">{{ $seccion['nota'] }}</p>

                <div class="sgp-campos">
                    @foreach ($seccion['campos'] as $campo)
                        @php
                            // Una apertura o un inicio queda fijo ese mismo día; un cierre o un fin, al día siguiente.
                            $abre = in_array($campo, ['apertura_inscripcion', 'fecha_inicio'], true);
                        @endphp

                        <div class="sgp-campo" x-data="{ valor: @js((string) $fecha($campo)) }">
                            @if (in_array($campo, $editables, true))
                                <label for="{{ $campo }}">{{ PeriodoAcademico::FECHAS[$campo] }}</label>
                                <input type="date" id="{{ $campo }}" name="{{ $campo }}"@unless ($corrige) min="{{ $hoy }}"@endunless required value="{{ $fecha($campo) }}"
                                       x-model="valor">

                                @if ($corrige && $periodo->fechaCumplida($campo))
                                    <p class="sgp-nota">Ya pasó: como administrador puedes corregirla.</p>
                                @endif

                                {{-- Quien no es administrador no podrá corregirla después. --}}
                                @unless ($esAdministrador)
                                    <p class="sgp-aviso-campo" x-show="valor === @js($hoy)" x-cloak>
                                        Con la fecha de hoy, queda fija {{ $abre ? 'apenas guardes' : 'desde mañana' }}: después solo
                                        el administrador podrá cambiarla.
                                    </p>
                                @endunless
                            @else
                                <label>{{ PeriodoAcademico::FECHAS[$campo] }}</label>
                                <p class="sgp-campo-fijo">{{ $periodo->{$campo}->format('d/m/Y') }}</p>
                                <p class="sgp-nota">Ya pasó: no se puede cambiar. Solo el administrador puede corregirla.</p>
                            @endif

                            @error($campo)
                                <p class="sgp-ventana-error">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        @if ($editables !== [])
            <div class="sgp-ventana-acciones sgp-acciones-formulario">
                <a href="{{ route('staff.periods.index') }}" class="sgp-boton-secundario">Cancelar</a>
                <button type="submit" class="sgp-primary-button">{{ $editando ? 'Guardar fechas' : 'Crear periodo' }}</button>
            </div>
        @endif
    </form>

    {{-- Eliminar: solo el administrador, y solo un periodo que nadie usa (ver PeriodoAcademico::motivoParaNoEliminar). --}}
    @if ($corrige)
        <div class="sgp-detail-panel">
            <h3>Eliminar periodo</h3>

            @if ($motivo = $periodo->motivoParaNoEliminar())
                <p class="sgp-nota">
                    No se puede eliminar: {{ $motivo }}. Solo se elimina un periodo que nadie usa, por ejemplo, uno creado por error.
                </p>
            @else
                <p class="sgp-nota">
                    Nadie lo usa todavía: no tiene solicitudes. Si se creó por error, puedes eliminarlo; queda registrado en la bitácora.
                </p>

                <button type="button" class="sgp-boton-peligro" x-data x-on:click="$dispatch('open-modal', 'eliminar-periodo')">
                    Eliminar periodo
                </button>

                <x-modal name="eliminar-periodo" maxWidth="md" focusable>
                    <form method="POST" action="{{ route('staff.periods.destroy', $periodo) }}" class="sgp-ventana">
                        @csrf
                        @method('DELETE')

                        <h3>¿Eliminar el periodo {{ $periodo->nombre }}?</h3>
                        <p class="sgp-ventana-descripcion">
                            Inscripción del {{ $periodo->apertura_inscripcion->format('d/m/Y') }} al {{ $periodo->cierre_inscripcion->format('d/m/Y') }};
                            trimestre del {{ $periodo->fecha_inicio->format('d/m/Y') }} al {{ $periodo->fecha_fin->format('d/m/Y') }}.
                            No se puede deshacer: si se necesita, habrá que crearlo de nuevo.
                        </p>

                        <div class="sgp-ventana-acciones">
                            <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                            <button type="submit" class="sgp-boton-peligro">Eliminar</button>
                        </div>
                    </form>
                </x-modal>
            @endif
        </div>
    @endif

    <a href="{{ route('staff.periods.index') }}" class="sgp-back">← Volver a periodos</a>

</x-app-layout>
