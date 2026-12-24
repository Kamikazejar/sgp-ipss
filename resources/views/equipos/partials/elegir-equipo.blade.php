{{--
    Formulario para asignar a un estudiante a un equipo o cambiarlo de equipo (Coordinación).
    Parámetros: $solicitud, $opciones (equipos en formación de destino), $conSinEquipo (ofrece
    «Sin equipo»), $conExcepcion (si le corresponde la «Excepción»: quedó solo y ningún equipo
    tiene cupo, App\Actions\ConformarEquipos::motivoSinExcepcion) y $boton (texto del botón).
    Empieza sin destino elegido y el botón espera a que se elija uno. Un equipo lleno solo se puede
    elegir marcando «Excepción», que aparece solo si le corresponde; uno que ya pasó del máximo,
    nunca (el servidor lo vuelve a comprobar).
--}}
@php
    $max = \App\Models\GrupoTrabajo::MAX_INTEGRANTES;
    $conExcepcion ??= false;
    $llenos = $conExcepcion
        ? $opciones->filter(fn ($opcion) => $opcion->integrantes->count() === $max)->map(fn ($opcion) => (string) $opcion->id)->values()
        : collect();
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
                $conExcepcionAqui = $llenos->contains((string) $opcion->id);
                $bloqueo = $conExcepcionAqui ? ' x-bind:disabled="! excepcion"' : ($lleno ? ' disabled' : '');
            @endphp
            <option value="{{ $opcion->id }}"{!! $bloqueo !!}>
                {{ $opcion->nombre }} ({{ $cantidad }} de {{ $max }}{{ $conExcepcionAqui ? ', lleno: marca «Excepción»' : ($lleno ? ', lleno' : '') }})
            </option>
        @endforeach
        <option value="nuevo">Un equipo nuevo</option>
        @if ($conSinEquipo)
            <option value="ninguno">Sin equipo</option>
        @endif
    </select>

    @if ($llenos->isNotEmpty())
        <label class="sgp-excepcion" title="Quedó solo y ningún equipo tiene cupo: puede entrar a uno lleno como 4.º integrante.">
            <input type="checkbox" name="excepcion" value="1" x-model="excepcion"
                   x-on:change="if (! excepcion && llenos.includes(destino)) destino = ''">
            Excepción
        </label>
    @endif

    <button type="submit" class="sgp-boton-secundario" x-bind:disabled="destino === ''">{{ $boton }}</button>
</form>
