{{--
    Corregir los datos de un estudiante. Ver App\Http\Controllers\StudentController.
    Si cambia la carrera, una ventana pide confirmarlo antes de enviar: sus solicitudes
    (también las en curso) pasan a la nueva carrera. Sin JavaScript, lo pide el servidor.
--}}
@php
    $resultado = session('estudiantes_resultado');
    $carreraMarcada = (int) old('carrera_id', $ficha?->carrera_id);
@endphp

<x-app-layout>

    <x-slot name="header">
        <a href="{{ route('staff.students.index') }}" class="sgp-back sgp-back-arriba">← Volver a estudiantes</a>

        <h2>Editar estudiante</h2>
    </x-slot>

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

    @if (session('cuenta_resultado'))
        <div class="sgp-confirmation" role="status">{{ session('cuenta_resultado') }}</div>
    @endif

    @error('cuenta')
        <div class="sgp-alerta-error" role="alert">{{ $message }}</div>
    @enderror

    <div class="sgp-detail-panel">
        <h3>Cuenta del estudiante</h3>

        <div class="sgp-detail-grid">
            <div class="sgp-detail-field">
                <strong>Nombre</strong>
                {{ $persona->nombre_completo }}
            </div>
            <div class="sgp-detail-field">
                <strong>Correo institucional</strong>
                {{ $persona->email }}
            </div>
            @if ($ficha)
                <div class="sgp-detail-field">
                    <strong>Solicitudes de práctica</strong>
                    {{ $solicitudes }}
                </div>
            @endif
            @if ($esAdministrador)
                <div class="sgp-detail-field">
                    <strong>Cuenta</strong>
                    <span class="sgp-status {{ $persona->activo ? 'cuenta-activa' : 'cuenta-desactivada' }}">
                        {{ $persona->activo ? 'Activa' : 'Desactivada' }}
                    </span>
                </div>
            @endif
        </div>

        <p class="sgp-nota">
            El nombre y el correo vienen de su cuenta institucional y no se cambian aquí.
        </p>
    </div>

    @if ($ficha)
        <form method="POST" action="{{ route('staff.students.update', $persona) }}"
              x-data="{
                  original: {{ $ficha->carrera_id }},
                  confirmada: false,
                  nueva: '',
                  ajena: false,
                  revisarCarrera(evento) {
                      const select = this.$refs.carrera;
                      if (Number(select.value) === this.original || this.confirmada) {
                          return;
                      }
                      evento.preventDefault();
                      const opcion = select.selectedOptions[0];
                      this.nueva = opcion ? opcion.text.trim() : '';
                      this.ajena = opcion ? opcion.dataset.ajena === '1' : false;
                      this.$dispatch('open-modal', 'confirmar-cambio-carrera');
                  },
              }"
              x-on:submit="revisarCarrera($event)">
            @csrf
            @method('PUT')
            <input type="hidden" name="confirmar_carrera" value="0">

            <div class="sgp-detail-panel">
                <h3>Carrera</h3>

                <div class="sgp-campos">
                    <div class="sgp-campo sgp-campo-ancho">
                        <label for="carrera_id">Carrera</label>
                        <select id="carrera_id" name="carrera_id" x-ref="carrera" required>
                            @foreach ($carreras as $carrera)
                                <option value="{{ $carrera->id }}" @selected($carreraMarcada === $carrera->id)
                                        data-ajena="{{ $alcance->esDeSusCarreras($carrera->id) ? '0' : '1' }}">
                                    {{ $carrera->nombre }}{{ $carrera->activa ? '' : ' (no activa)' }}
                                </option>
                            @endforeach
                        </select>
                        @error('carrera_id')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <p class="sgp-advertencia">
                    <strong>La carrera decide quién ve sus solicitudes.</strong>
                    Si la cambias, sus solicitudes, también las que están en curso, pasan a la nueva carrera:
                    las verán sus directores y coordinadores.
                    @unless ($esAdministrador)
                        Si eliges una carrera que no está a tu cargo, dejarás de ver al estudiante.
                    @endunless
                </p>
            </div>

            <div class="sgp-detail-panel">
                <h3>Datos del estudiante</h3>

                @php($fichaBasica = ! $ficha->perfilCompleto())

                @if ($fichaBasica)
                    <div class="sgp-advertencia" role="note">
                        <strong>Ficha básica: el estudiante aún no completa su perfil.</strong>
                        <p>Se creó desde la lista del Taller de Integración. Teléfono, domicilio y año de ingreso los completa el estudiante al entrar; puedes dejarlos en blanco.</p>
                    </div>
                @endif

                <div class="sgp-campos">
                    <div class="sgp-campo">
                        <label for="rut">RUT</label>
                        <input type="text" id="rut" name="rut" value="{{ old('rut', $ficha->rut) }}" maxlength="12"
                               placeholder="12.345.678-5" required>
                        @error('rut')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sgp-campo">
                        <label for="anio_ingreso">Año de ingreso</label>
                        <input type="number" id="anio_ingreso" name="anio_ingreso" value="{{ old('anio_ingreso', $ficha->anio_ingreso) }}"
                               min="1990" max="{{ now()->year }}" @required(! $fichaBasica)>
                        @error('anio_ingreso')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sgp-campo">
                        <label for="telefono">Teléfono</label>
                        <input type="tel" id="telefono" name="telefono" value="{{ old('telefono', $ficha->telefono) }}" maxlength="20"
                               placeholder="+56 9 1234 5678" @required(! $fichaBasica)>
                        @error('telefono')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sgp-campo sgp-campo-ancho">
                        <label for="direccion">Dirección (domicilio)</label>
                        <input type="text" id="direccion" name="direccion" value="{{ old('direccion', $ficha->direccion) }}" maxlength="255"
                               placeholder="Calle, número, depto." @required(! $fichaBasica)>
                        @error('direccion')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sgp-campo">
                        <label for="comuna_id">Comuna</label>
                        <select id="comuna_id" name="comuna_id" @required(! $fichaBasica)>
                            @if ($fichaBasica)
                                <option value="">Sin completar</option>
                            @endif
                            @foreach ($regiones as $region)
                                <optgroup label="{{ $region->nombre }}">
                                    @foreach ($region->comunas as $comuna)
                                        <option value="{{ $comuna->id }}" @selected((int) old('comuna_id', $ficha->comuna_id) === $comuna->id)>
                                            {{ $comuna->nombre }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @error('comuna_id')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <p class="sgp-nota">
                    Son los datos que el estudiante ingresó al completar su perfil. Cada cambio queda en la bitácora.
                </p>
            </div>

            <div class="sgp-ventana-acciones sgp-acciones-formulario">
                <a href="{{ route('staff.students.index') }}" class="sgp-boton-secundario">Cancelar</a>
                <button type="submit" class="sgp-primary-button">Guardar cambios</button>
            </div>

            <x-modal name="confirmar-cambio-carrera" maxWidth="md" focusable>
                <div class="sgp-ventana">
                    <h3>¿Cambiar de carrera a {{ $persona->nombre_completo }}?</h3>

                    <p class="sgp-carrera-elegida">
                        {{ $ficha->carrera->nombre }} → <span x-text="nueva"></span>
                    </p>

                    <p class="sgp-ventana-descripcion">
                        @if ($solicitudes === 1)
                            Su solicitud pasa a la nueva carrera, aunque esté en curso: la verán sus directores y coordinadores.
                        @elseif ($solicitudes > 1)
                            Sus {{ $solicitudes }} solicitudes pasan a la nueva carrera, también las que están en curso:
                            las verán sus directores y coordinadores.
                        @else
                            Aún no tiene solicitudes. Las que envíe las verán los directores y coordinadores de la nueva carrera.
                        @endif
                    </p>

                    <p class="sgp-advertencia" x-show="ajena">
                        <strong>Esa carrera no está a tu cargo:</strong> dejarás de ver a este estudiante y sus solicitudes.
                    </p>

                    <div class="sgp-ventana-acciones">
                        <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                        <button type="button" class="sgp-primary-button"
                                x-on:click="confirmada = true; $el.form.elements.confirmar_carrera.value = '1'; $dispatch('close'); $el.form.requestSubmit()">
                            Sí, cambiar de carrera
                        </button>
                    </div>
                </div>
            </x-modal>
        </form>
    @else
        <div class="sgp-detail-panel">
            <h3>Datos del estudiante</h3>
            <p>Aún no completa su perfil: no hay RUT, carrera ni datos de contacto que corregir.</p>
        </div>
    @endif

    @if ($esAdministrador)
        <x-panel-cuenta :persona="$persona" conserva="sus datos y sus solicitudes" />
    @endif

    <a href="{{ route('staff.students.index') }}" class="sgp-back">← Volver a estudiantes</a>

</x-app-layout>
