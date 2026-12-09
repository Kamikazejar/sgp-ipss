{{--
    Puntos del informe del Taller («Por resolver», «Excepciones»): cada uno con un botón «+» que
    despliega qué hacer y los equipos o estudiantes afectados, con enlace a su lugar en «Equipos».
    Recibe $puntos (InformeTaller::pendientes), $prefijo (para los id) y $enEquipos (de equipos/informe).
--}}
<ul class="sgp-lista-informe sgp-lista-pendientes">
    @foreach ($puntos as $indice => $punto)
        <li x-data="{ abierto: false }">
            <span>{{ $punto['texto'] }}</span>
            <button type="button" class="sgp-boton-detalle" aria-controls="{{ $prefijo }}-{{ $indice }}" aria-expanded="false"
                    aria-label="Ver el detalle" title="Ver el detalle"
                    x-on:click="abierto = ! abierto" x-bind:aria-expanded="abierto"
                    x-bind:aria-label="abierto ? 'Ocultar el detalle' : 'Ver el detalle'"
                    x-bind:title="abierto ? 'Ocultar el detalle' : 'Ver el detalle'">
                <span aria-hidden="true" x-text="abierto ? '−' : '+'">+</span>
            </button>

            <div id="{{ $prefijo }}-{{ $indice }}" class="sgp-detalle-pendiente" x-show="abierto" x-cloak>
                <p>{{ $punto['ayuda'] }}</p>
                <ul>
                    @foreach ($punto['detalle'] as $item)
                        <li><a href="{{ $enEquipos($item['grupo'], $item['solicitud']) }}">{{ $item['texto'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        </li>
    @endforeach
</ul>
