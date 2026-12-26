{{--
    Editor de texto con formato: negrita, cursiva, subrayado, tachado, tamaño, color y listas.
    Solo Alpine (incluido en Livewire) y el modo de edición del navegador; sin librerías.
    El HTML se envía en un campo oculto y el servidor lo sanea (App\Support\TextoEnriquecido).
    Al pegar se inserta solo el texto, sin el formato de Word o de páginas web.

    <x-editor-texto name="comentario" etiqueta="titulo-de-la-ventana" />
--}}
@props(['name', 'valor' => null, 'etiqueta' => null])

@php
    // Lo escrito antes de un error de validación vuelve al editor ya saneado.
    $valor = \App\Support\TextoEnriquecido::limpiar($valor ?? old($name));

    $tamanos = ['Pequeño' => '2', 'Normal' => '3', 'Grande' => '5', 'Muy grande' => '6'];

    $colores = [
        'Negro' => '#17212b',
        'Rojo' => '#b91c1c',
        'Naranjo' => '#c2410c',
        'Verde' => '#15803d',
        'Azul' => '#1d4ed8',
        'Morado' => '#7e22ce',
    ];
@endphp

<div class="sgp-editor"
     x-data="{
        html: @js($valor),
        rango: null,
        menu: null,
        init() {
            this.$refs.area.innerHTML = this.html;
        },
        guardarSeleccion() {
            const seleccion = window.getSelection();

            if (seleccion.rangeCount && this.$refs.area.contains(seleccion.anchorNode)) {
                this.rango = seleccion.getRangeAt(0).cloneRange();
            }
        },
        aplicar(comando, valor = null) {
            this.$refs.area.focus();

            if (this.rango) {
                const seleccion = window.getSelection();
                seleccion.removeAllRanges();
                seleccion.addRange(this.rango);
            }

            document.execCommand('defaultParagraphSeparator', false, 'p');
            document.execCommand('styleWithCSS', false, false);
            document.execCommand(comando, false, valor);
            this.menu = null;
            this.sincronizar();
        },
        sincronizar() {
            this.html = this.$refs.area.innerHTML;
            this.guardarSeleccion();
        },
        pegar(evento) {
            const texto = (evento.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, texto);
            this.sincronizar();
        },
     }"
     x-on:click.outside="menu = null">

    {{-- mousedown.prevent: el clic en la barra no le quita la selección al texto. --}}
    <div class="sgp-editor-barra" role="toolbar" aria-label="Formato del texto">

        <button type="button" title="Negrita (Ctrl+B)" aria-label="Negrita"
                x-on:mousedown.prevent="aplicar('bold')"><strong>B</strong></button>

        <button type="button" title="Cursiva (Ctrl+I)" aria-label="Cursiva"
                x-on:mousedown.prevent="aplicar('italic')"><em>I</em></button>

        <button type="button" title="Subrayado (Ctrl+U)" aria-label="Subrayado"
                x-on:mousedown.prevent="aplicar('underline')"><u>U</u></button>

        <button type="button" title="Tachado" aria-label="Tachado"
                x-on:mousedown.prevent="aplicar('strikeThrough')"><s>S</s></button>

        <span class="sgp-editor-separador" aria-hidden="true"></span>

        <div class="sgp-editor-desplegable">
            <button type="button" title="Tamaño de letra" aria-haspopup="true"
                    x-bind:aria-expanded="menu === 'tamano'"
                    x-on:mousedown.prevent="menu = menu === 'tamano' ? null : 'tamano'">Tamaño ▾</button>

            <div class="sgp-editor-menu" x-show="menu === 'tamano'" x-cloak>
                @foreach ($tamanos as $nombre => $tamano)
                    <button type="button" class="sgp-editor-tamano-{{ $tamano }}"
                            x-on:mousedown.prevent="aplicar('fontSize', '{{ $tamano }}')">{{ $nombre }}</button>
                @endforeach
            </div>
        </div>

        <div class="sgp-editor-desplegable">
            <button type="button" title="Color de letra" aria-haspopup="true"
                    x-bind:aria-expanded="menu === 'color'"
                    x-on:mousedown.prevent="menu = menu === 'color' ? null : 'color'">Color ▾</button>

            <div class="sgp-editor-menu sgp-editor-colores" x-show="menu === 'color'" x-cloak>
                @foreach ($colores as $nombre => $color)
                    <button type="button" title="{{ $nombre }}" aria-label="{{ $nombre }}"
                            style="background: {{ $color }}"
                            x-on:mousedown.prevent="aplicar('foreColor', '{{ $color }}')"></button>
                @endforeach
            </div>
        </div>

        <span class="sgp-editor-separador" aria-hidden="true"></span>

        <button type="button" title="Lista con viñetas" aria-label="Lista con viñetas"
                x-on:mousedown.prevent="aplicar('insertUnorderedList')">• Lista</button>

        <button type="button" title="Lista numerada" aria-label="Lista numerada"
                x-on:mousedown.prevent="aplicar('insertOrderedList')">1. Lista</button>

        <span class="sgp-editor-separador" aria-hidden="true"></span>

        <button type="button" title="Quitar formato" aria-label="Quitar formato"
                x-on:mousedown.prevent="aplicar('removeFormat')">Quitar formato</button>
    </div>

    <div x-ref="area"
         class="sgp-editor-area sgp-texto-enriquecido"
         contenteditable="true"
         role="textbox"
         aria-multiline="true"
         tabindex="0"
         @if ($etiqueta) aria-labelledby="{{ $etiqueta }}" @endif
         x-on:input="sincronizar()"
         x-on:keyup="guardarSeleccion()"
         x-on:mouseup="guardarSeleccion()"
         x-on:blur="sincronizar()"
         x-on:paste.prevent="pegar($event)"></div>

    <input type="hidden" name="{{ $name }}" x-bind:value="html">
</div>
