{{--
    Configuración institucional (solo el administrador). Ver App\Http\Controllers\InstitutionalSettingsController.
    La usan la carta de presentación (seguro escolar) y los avisos de EVA. Las imágenes se
    muestran incrustadas (data URI): están en el disco privado, sin ruta pública.
--}}
@php
    use App\Models\ConfiguracionInstitucional;

    $resultado = session('configuracion_resultado');
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Configuración institucional</h2>
    </x-slot>

    <div class="sgp-info">
        Datos de la institución que salen en la carta de presentación (con el seguro escolar) que la plataforma
        emite al aprobar una práctica convencional, y las instrucciones de EVA que reciben las convalidaciones aprobadas.
        Las cartas ya emitidas no cambian: estos datos rigen para las siguientes.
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

    @if ($faltantes !== [])
        <p class="sgp-advertencia sgp-advertencia-separada">
            <strong>Para que la carta de presentación salga completa, falta {{ \Illuminate\Support\Arr::join($faltantes, ', ', ' y ') }}.</strong>
            Mientras tanto, la carta se emite igual, sin eso.
        </p>
    @endif

    <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="sgp-config-form">
        @csrf
        @method('PUT')

        @foreach ($secciones as $seccion => $claves)
            <div class="sgp-detail-panel">
                <h3>{{ $seccion }}</h3>

                <div class="sgp-campos">
                    @foreach ($claves as $clave => $definicion)
                        @if ($definicion['tipo'] === ConfiguracionInstitucional::IMAGEN)
                            <div class="sgp-campo sgp-campo-imagen">
                                <label for="imagen_{{ $clave }}">{{ $definicion['etiqueta'] }}</label>

                                @if ($imagenes[$clave])
                                    <img src="{{ $imagenes[$clave] }}" alt="{{ $definicion['etiqueta'] }} actual" class="sgp-config-imagen">

                                    <label class="sgp-config-quitar">
                                        <input type="checkbox" name="quitar[{{ $clave }}]" value="1">
                                        Quitar esta imagen
                                    </label>
                                @else
                                    <p class="sgp-config-sin-imagen">Sin imagen.</p>
                                @endif

                                <input type="file" id="imagen_{{ $clave }}" name="imagenes[{{ $clave }}]" accept=".png,.jpg,.jpeg,image/png,image/jpeg">
                                <p class="sgp-nota">PNG o JPG, de hasta 2 MB.{{ $imagenes[$clave] ? ' Si eliges otra, reemplaza a la actual.' : '' }}</p>

                                @error('imagenes.'.$clave)
                                    <p class="sgp-ventana-error">{{ $message }}</p>
                                @enderror
                            </div>
                        @else
                            <div class="sgp-campo {{ ($definicion['largo'] ?? false) ? 'sgp-campo-ancho' : '' }}">
                                <label for="valor_{{ $clave }}">
                                    {{ $definicion['etiqueta'] }}
                                    @if ($definicion['obligatorio'] ?? false) <span class="text-red-600">*</span> @endif
                                </label>

                                @if ($definicion['largo'] ?? false)
                                    <textarea id="valor_{{ $clave }}" name="valores[{{ $clave }}]" rows="4" maxlength="2000"
                                              @required($definicion['obligatorio'] ?? false)>{{ old('valores.'.$clave, $valores[$clave]) }}</textarea>
                                @else
                                    <input type="{{ $clave === 'eva_url' ? 'url' : 'text' }}" id="valor_{{ $clave }}" name="valores[{{ $clave }}]"
                                           value="{{ old('valores.'.$clave, $valores[$clave]) }}" maxlength="255"
                                           @if ($clave === 'rut_institucion') placeholder="12.345.678-5" @endif
                                           @if ($clave === 'eva_url') placeholder="https://" @endif
                                           @required($definicion['obligatorio'] ?? false)>
                                @endif

                                @error('valores.'.$clave)
                                    <p class="sgp-ventana-error">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="sgp-ventana-acciones sgp-acciones-formulario">
            <button type="submit" class="sgp-primary-button">Guardar configuración</button>
        </div>
    </form>

</x-app-layout>
