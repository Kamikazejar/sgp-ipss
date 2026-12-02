{{--
    Formulario de inscripción para la modalidad elegida. Las secciones dependen de la modalidad:
    - Empresa: convencional y experiencia (obligatoria); emprendimiento (opcional, si tiene empresa).
    - Supervisor o jefatura: convencional y experiencia.
    - Práctica: todas menos clínica (la clínica usa las fechas del periodo).
    - Título intermedio: solo carreras que lo otorgan.
    - Documentos: los requisitos de la modalidad (modalidad_tipo_documento).
--}}
@php
    $usuario = $estudiante->usuario;
    $pideEmpresa = $modalidad->requiere_centro || $modalidad->esEmprendimiento();
    $empresaOpcional = $modalidad->esEmprendimiento();

    $camposEmpresa = [
        ['empresa_razon_social', $empresaOpcional ? 'Razón social del emprendimiento' : 'Razón social de la empresa', 'text'],
        ['empresa_rut', 'RUT de la empresa', 'text'],
        ['empresa_giro', 'Giro o actividad económica', 'text'],
        ['empresa_direccion', 'Dirección', 'text'],
        ['empresa_comuna_id', 'Comuna', 'comuna'],
        ['empresa_telefono', 'Teléfono', 'tel'],
        ['empresa_email', 'Correo electrónico de la empresa', 'email'],
    ];

    $camposSupervisor = [
        ['supervisor_nombre', 'Nombre completo', 'text', true],
        ['supervisor_rut', 'RUT', 'text', true],
        ['supervisor_cargo', 'Cargo', 'text', true],
        ['supervisor_departamento', 'Departamento o área', 'text', true],
        ['supervisor_telefono', 'Teléfono', 'tel', true],
        ['supervisor_celular', 'Celular (opcional)', 'tel', false],
        ['supervisor_email', 'Correo electrónico', 'email', true],
    ];

    // Numeración de secciones: se salta las que no aplican a la modalidad.
    $numeros = ['I', 'II', 'III', 'IV', 'V', 'VI'];
    $seccion = 0;

    $grupos = $modalidad->requisitos->pluck('pivot.grupo_alternativo')->filter()->countBy();
@endphp

<div class="mt-8 rounded-xl border border-gray-300 bg-white p-6 shadow-sm">

    <h2 class="mb-2 text-xl font-bold text-gray-900">{{ $modalidad->nombre }}</h2>

    <p class="mb-6 text-sm text-gray-600">{{ $modalidad->descripcion }}</p>

    <form method="POST"
          action="{{ route('student.practices.store', $modalidad->codigo) }}"
          enctype="multipart/form-data"
          x-data="{ tieneEmpresa: @js((bool) old('tiene_empresa', false)) }">

        @csrf

        @if ($errors->any())
            <div class="mb-6 rounded-lg border border-red-300 bg-red-50 p-4 text-red-800" role="alert">
                <strong>Revisa los siguientes datos:</strong>

                <ul class="mt-2 list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- I. Datos del estudiante: salen del perfil, no se editan aquí --}}
        <section class="mb-8">
            <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                {{ $numeros[$seccion++] }}. Datos del estudiante
            </h3>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                @foreach ([
                    'Nombre completo' => $usuario->nombre_completo,
                    'Correo institucional' => $usuario->email,
                    'RUT' => $estudiante->rut,
                    'Carrera' => $estudiante->carrera->nombre,
                    'Teléfono' => $estudiante->telefono,
                    'Domicilio' => $estudiante->direccion.', '.$estudiante->comuna->nombre,
                    'Periodo' => $periodo->nombre,
                ] as $etiqueta => $valor)
                    <div>
                        <label class="mb-2 block text-sm font-medium text-gray-700">{{ $etiqueta }}</label>
                        <input type="text" value="{{ $valor }}" readonly
                               class="w-full rounded-md border-gray-300 bg-gray-100 text-gray-700">
                    </div>
                @endforeach
            </div>
        </section>

        {{-- II. Empresa --}}
        @if ($pideEmpresa)
            <section class="mb-8">
                <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                    {{ $numeros[$seccion++] }}. {{ match (true) {
                        $modalidad->esExperiencia() => 'Datos de la empresa empleadora',
                        $empresaOpcional => 'Datos del emprendimiento',
                        default => 'Datos del centro de práctica',
                    } }}
                </h3>

                @if ($empresaOpcional)
                    <div class="mb-5 rounded-md border border-gray-300 bg-gray-50 p-4">
                        <input type="hidden" name="tiene_empresa" value="0">
                        <label class="flex items-center gap-3 text-sm text-gray-700">
                            <input type="checkbox" name="tiene_empresa" value="1" x-model="tieneEmpresa">
                            Mi emprendimiento está constituido como empresa (tiene RUT de empresa)
                        </label>
                        <p class="mt-2 text-sm text-gray-500">
                            Si trabajas como persona natural, deja esta opción sin marcar.
                        </p>
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2"
                     @if ($empresaOpcional) x-show="tieneEmpresa" @endif>

                    @foreach ($camposEmpresa as [$nombre, $etiqueta, $tipo])
                        <div>
                            <label for="{{ $nombre }}" class="mb-2 block text-sm font-medium text-gray-700">
                                {{ $etiqueta }} <span class="text-red-600">*</span>
                            </label>

                            @if ($tipo === 'comuna')
                                <select id="{{ $nombre }}" name="{{ $nombre }}"
                                        @if ($empresaOpcional) :required="tieneEmpresa" :disabled="!tieneEmpresa" @else required @endif
                                        class="w-full rounded-md border-gray-300 bg-white text-gray-900">
                                    <option value="">Selecciona la comuna</option>
                                    @foreach ($regiones as $region)
                                        <optgroup label="{{ $region->nombre }}">
                                            @foreach ($region->comunas as $comuna)
                                                <option value="{{ $comuna->id }}" @selected((string) old($nombre) === (string) $comuna->id)>
                                                    {{ $comuna->nombre }}
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            @else
                                <input id="{{ $nombre }}" type="{{ $tipo }}" name="{{ $nombre }}" value="{{ old($nombre) }}"
                                       @if ($empresaOpcional) :required="tieneEmpresa" :disabled="!tieneEmpresa" @else required @endif
                                       class="w-full rounded-md border-gray-300 bg-white text-gray-900">
                            @endif

                            @error($nombre)
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach

                </div>
            </section>
        @endif

        {{-- III. Supervisor o jefatura directa --}}
        @if ($modalidad->requiere_centro)
            <section class="mb-8">
                <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                    {{ $numeros[$seccion++] }}. {{ $modalidad->esExperiencia() ? 'Jefatura directa' : 'Supervisor de práctica' }}
                </h3>

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    @foreach ($camposSupervisor as [$nombre, $etiqueta, $tipo, $obligatorio])
                        <div>
                            <label for="{{ $nombre }}" class="mb-2 block text-sm font-medium text-gray-700">
                                {{ $etiqueta }}
                                @if ($obligatorio) <span class="text-red-600">*</span> @endif
                            </label>

                            <input id="{{ $nombre }}" type="{{ $tipo }}" name="{{ $nombre }}" value="{{ old($nombre) }}"
                                   @required($obligatorio)
                                   class="w-full rounded-md border-gray-300 bg-white text-gray-900">

                            @error($nombre)
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- IV. Práctica --}}
        <section class="mb-8">
            <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                {{ $numeros[$seccion++] }}. Antecedentes de la práctica
            </h3>

            @if ($modalidad->esClinica())
                <div class="sgp-info">
                    La Clínica Tecnológica se realiza en las fechas del periodo {{ $periodo->nombre }}:
                    del {{ $periodo->fecha_inicio->format('d/m/Y') }} al {{ $periodo->fecha_fin->format('d/m/Y') }}.
                </div>
            @else
                @if ($modalidad->horas_requeridas)
                    <p class="mb-5 text-sm text-gray-600">
                        Horas requeridas: <strong>{{ $modalidad->horas_requeridas }}</strong>.
                    </p>
                @endif

                @if ($modalidad->esExperiencia())
                    <div class="mb-5 rounded-md border border-gray-300 bg-gray-50 p-4">
                        <input type="hidden" name="contrato_indefinido" value="0">
                        <label class="flex items-center gap-3 text-sm text-gray-700">
                            <input type="checkbox" name="contrato_indefinido" value="1" @checked(old('contrato_indefinido'))>
                            Mi contrato es indefinido
                        </label>
                        <p class="mt-2 text-sm text-gray-500">
                            Aunque tu contrato sea indefinido, indica las fechas en que se realizará la práctica.
                        </p>
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    @foreach ([
                        ['cargo', $modalidad->esEmprendimiento() ? 'Cargo o función que desempeñas' : 'Cargo', 'text', true],
                        ['horario', 'Horario de trabajo'.($modalidad->requiere_centro ? '' : ' (opcional)'), 'text', $modalidad->requiere_centro],
                        ['fecha_inicio_practica', 'Fecha de inicio de la práctica', 'date', true],
                        ['fecha_termino_practica', 'Fecha de término de la práctica', 'date', true],
                    ] as [$nombre, $etiqueta, $tipo, $obligatorio])
                        <div>
                            <label for="{{ $nombre }}" class="mb-2 block text-sm font-medium text-gray-700">
                                {{ $etiqueta }}
                                @if ($obligatorio) <span class="text-red-600">*</span> @endif
                            </label>

                            <input id="{{ $nombre }}" type="{{ $tipo }}" name="{{ $nombre }}" value="{{ old($nombre) }}"
                                   @required($obligatorio)
                                   class="w-full rounded-md border-gray-300 bg-white text-gray-900">

                            @error($nombre)
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach

                    <div class="md:col-span-2">
                        <label for="descripcion_funciones" class="mb-2 block text-sm font-medium text-gray-700">
                            Principales funciones y su relación con tu carrera
                            @if ($modalidad->requiere_funciones) <span class="text-red-600">*</span> @endif
                        </label>

                        <textarea id="descripcion_funciones" name="descripcion_funciones" rows="5"
                                  @required($modalidad->requiere_funciones)
                                  class="w-full rounded-md border-gray-300 bg-white text-gray-900">{{ old('descripcion_funciones') }}</textarea>

                        @error('descripcion_funciones')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            @endif
        </section>

        {{-- V. Título intermedio: solo carreras que lo otorgan --}}
        @if ($estudiante->carrera->otorga_titulo_intermedio)
            <section class="mb-8">
                <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                    {{ $numeros[$seccion++] }}. Título intermedio
                </h3>

                <p class="mb-3 text-sm text-gray-700">
                    El proceso de título que estás realizando, ¿corresponde a título intermedio?
                    Marca «Sí» solo si estás matriculado en la carrera de Ingeniería desde el primer año.
                    <span class="text-red-600">*</span>
                </p>

                <div class="flex gap-6 text-sm text-gray-700">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="titulo_intermedio" value="1" required @checked(old('titulo_intermedio') === '1')> Sí
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="titulo_intermedio" value="0" required @checked(old('titulo_intermedio') === '0')> No
                    </label>
                </div>

                @error('titulo_intermedio')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </section>
        @endif

        {{-- VI. Documentos --}}
        <section class="mb-8">
            <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                {{ $numeros[$seccion++] }}. Documentación requerida
            </h3>

            <p class="mb-5 text-sm text-gray-500">
                Solo archivos PDF. Un archivo por documento.
            </p>

            @foreach ($modalidad->requisitos as $tipo)
                @php
                    $campo = 'documentos.'.$tipo->codigo;
                    $alternativo = $tipo->pivot->grupo_alternativo && ($grupos[$tipo->pivot->grupo_alternativo] ?? 0) > 1;
                    $obligatorio = $tipo->pivot->obligatorio && ! $alternativo;
                @endphp

                {{-- Revisa formato y tamaño al elegir el archivo, para no subir algo que el servidor rechazará.
                     El servidor vuelve a validar (StoreSolicitudRequest). --}}
                <div class="mb-5"
                     x-data="{
                        error: '',
                        revisar(input) {
                            const archivo = input.files[0];
                            this.error = '';

                            if (! archivo) return;

                            if (! archivo.name.toLowerCase().endsWith('.pdf')) {
                                this.error = 'El archivo debe ser PDF.';
                            } else if (archivo.size > {{ $tipo->tamano_max_kb * 1024 }}) {
                                this.error = 'El archivo pesa ' + (archivo.size / 1048576).toFixed(1).replace('.', ',')
                                    + ' MB. El máximo es {{ intdiv($tipo->tamano_max_kb, 1024) }} MB.';
                            }

                            if (this.error) input.value = '';
                        },
                     }">
                        {{ $tipo->nombre }}
                        @if ($obligatorio)
                            <span class="text-red-600">*</span>
                        @elseif ($alternativo)
                            <span class="text-gray-500">(basta con uno de los documentos alternativos)</span>
                        @endif
                    </label>

                    @if ($tipo->pivot->instrucciones)
                        <p class="mb-2 text-sm text-gray-600">{{ $tipo->pivot->instrucciones }}</p>
                    @endif

                    <input id="documento_{{ $tipo->codigo }}" type="file" name="documentos[{{ $tipo->codigo }}]"
                           accept=".pdf,application/pdf"
                           @required($obligatorio)
                           x-on:change="revisar($event.target)"
                           class="block w-full rounded-md border border-gray-300 p-3 text-sm text-gray-900">

                    <p class="mt-2 text-sm text-gray-500">
                        Formato PDF. Máximo {{ intdiv($tipo->tamano_max_kb, 1024) }} MB.
                    </p>

                    <p x-show="error" x-text="error" aria-live="polite" class="mt-2 text-sm text-red-600"></p>

                    @error($campo)
                        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </section>

        <div class="flex flex-wrap items-center justify-end gap-4 border-t pt-6">
            <a href="{{ route('student.practices.create') }}" class="text-sm text-gray-600 underline">
                Cancelar
            </a>

            <button type="submit" style="background: #102b40;" class="rounded-lg px-6 py-3 font-semibold text-white">
                Enviar solicitud
            </button>
        </div>

    </form>

</div>
