{{--
    Formulario para asignar a un estudiante a un equipo o cambiarlo de equipo (Coordinación).
    Parámetros: $solicitud, $opciones (equipos en formación de destino), $conSinEquipo (ofrece
    «Sin equipo»), $boton (texto del botón).
    Empieza sin destino elegido y el botón espera a que se elija uno. Los equipos llenos solo se
    pueden elegir marcando «Excepción» (el servidor lo vuelve a comprobar).
--}}
@php
    $max = \App\Models\GrupoTrabajo::MAX_INTEGRANTES;
    $llenos = $opciones->reject(fn ($opcion) => $opcion->tieneCupo())->map(fn ($opcion) => (string) $opcion->id)->values();
    $nombre = $solicitud->estudiante->usuario->nombre_completo;
@endphp

<form method="POST" action="{{ route('staff.teams.move', $solicitud) }}" class="sgp-mover-integrante"
      x-data="{ destino: '', excepcion: false, llenos: @js($llenos) }">
    @csrf
    <select name="destino" x-model="destino" aria-label="{{ $boton }}: destino de {{ $nombre }}">
        <option value="" disabled selected>Elige el destino…</option>
        @foreach ($opciones as $opcion)
            @php
                $cantidad = $opcion->integrantes->count();
                $lleno = ! $opcion->tieneCupo();
            @endphp
            <option value="{{ $opcion->id }}"@if ($lleno) x-bind:disabled="! excepcion"@endif>
                {{ $opcion->nombre }} ({{ $cantidad }} de {{ $max }}{{ $lleno ? ', lleno: marca «Excepción»' : '' }})
            </option>
        @endforeach
        <option value="nuevo">Un equipo nuevo</option>
        @if ($conSinEquipo)
            <option value="ninguno">Sin equipo</option>
        @endif
    </select>

    @if ($llenos->isNotEmpty())
        <label class="sgp-excepcion">
            <input type="checkbox" name="excepcion" value="1" x-model="excepcion"
                   x-on:change="if (! excepcion && llenos.includes(destino)) destino = ''">
            Excepción
        </label>
    @endif

    <button type="submit" class="sgp-boton-secundario" x-bind:disabled="destino === ''">{{ $boton }}</button>
</form>
