{{--
    Archivos opcionales de evidencia (PDF, JPG o PNG). Se pueden elegir de a uno o varios
    a la vez y quitar cualquiera antes de enviar; el tipo, el tamaño y la cantidad se revisan
    al elegirlos. Solo Alpine, sin librerías. El servidor vuelve a validar todo.
    El formulario que lo contiene debe tener enctype="multipart/form-data".

    <x-adjuntar-archivos name="adjuntos" />
--}}
@props(['name'])

@php
    use App\Models\AdjuntoObservacion;

    $maximo = AdjuntoObservacion::MAXIMO;
    $megas = intdiv(AdjuntoObservacion::TAMANO_MAX_KB, 1024);
    $extensiones = AdjuntoObservacion::EXTENSIONES;
@endphp

<div class="sgp-adjuntos"
     x-data="{
        archivos: [],
        error: '',
        agregar(input) {
            this.error = '';

            for (const archivo of input.files) {
                const extension = archivo.name.includes('.') ? archivo.name.split('.').pop().toLowerCase() : '';
                const repetido = this.archivos.some((otro) => otro.name === archivo.name && otro.size === archivo.size);

                if (repetido) {
                    continue;
                }

                if (this.archivos.length >= {{ $maximo }}) {
                    this.error = 'Puedes adjuntar hasta {{ $maximo }} archivos.';
                    break;
                }

                if (! @js($extensiones).includes(extension)) {
                    this.error = '«' + archivo.name + '» no es PDF, JPG ni PNG.';
                } else if (archivo.size > {{ AdjuntoObservacion::TAMANO_MAX_KB * 1024 }}) {
                    this.error = '«' + archivo.name + '» pesa más de {{ $megas }} MB.';
                } else {
                    this.archivos.push(archivo);
                }
            }

            input.value = '';
            this.sincronizar();
        },
        quitar(indice) {
            this.archivos.splice(indice, 1);
            this.error = '';
            this.sincronizar();
        },
        {{-- Lo que se envía es el campo oculto: se arma de nuevo con la lista cada vez que cambia. --}}
        sincronizar() {
            const lista = new DataTransfer();
            this.archivos.forEach((archivo) => lista.items.add(archivo));
            this.$refs.enviados.files = lista.files;
        },
        tamano(bytes) {
            return bytes < 1048576
                ? Math.max(1, Math.ceil(bytes / 1024)).toLocaleString('es-CL') + ' KB'
                : (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
        },
     }">

    <div class="sgp-adjuntos-cabecera">
        <label class="sgp-boton-secundario sgp-adjuntos-selector" x-show="archivos.length < {{ $maximo }}">
            Adjuntar archivos
            <input type="file" multiple
                   accept="{{ collect($extensiones)->map(fn ($extension) => '.'.$extension)->implode(',') }}"
                   x-on:change="agregar($event.target)">
        </label>

        <span class="sgp-adjuntos-ayuda">
            Opcional. PDF, JPG o PNG; hasta {{ $maximo }} archivos de máximo {{ $megas }} MB cada uno.
        </span>
    </div>

    <input type="file" name="{{ $name }}[]" multiple hidden x-ref="enviados">

    <ul class="sgp-adjuntos-lista" x-show="archivos.length" x-cloak>
        <template x-for="(archivo, indice) in archivos" x-bind:key="indice + archivo.name">
            <li>
                <span class="sgp-adjuntos-nombre" x-text="archivo.name"></span>
                <span class="sgp-adjuntos-tamano" x-text="tamano(archivo.size)"></span>
                <button type="button" x-on:click="quitar(indice)" x-bind:aria-label="'Quitar ' + archivo.name">Quitar</button>
            </li>
        </template>
    </ul>

    <p class="sgp-ventana-error" x-show="error" x-text="error" aria-live="polite"></p>
</div>
