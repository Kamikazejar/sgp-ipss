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

    // El RUT va primero: al escribirlo se cargan los datos si la empresa o el supervisor ya están registrados.
    // Solo se piden los datos que identifican a la empresa y al contacto: el resto viene en la ficha en PDF.
    $camposEmpresa = [
        ['empresa_rut', 'RUT de la empresa', 'text'],
        ['empresa_razon_social', $empresaOpcional ? 'Razón social del emprendimiento' : 'Razón social de la empresa', 'text'],
    ];

    $camposSupervisor = [
        ['supervisor_rut', 'RUT', 'text'],
        ['supervisor_nombre', 'Nombre completo', 'text'],
        ['supervisor_telefono', 'Teléfono', 'tel'],
        ['supervisor_email', 'Correo electrónico', 'email'],
    ];

    // Numeración de secciones: se salta las que no aplican a la modalidad.
    $numeros = ['I', 'II', 'III', 'IV', 'V', 'VI'];
    $seccion = 0;

    $grupos = $modalidad->requisitos->pluck('pivot.grupo_alternativo')->filter()->countBy();
@endphp

<div class="mt-8 rounded-xl border border-gray-300 bg-white p-6 shadow-sm">

    <h2 class="mb-2 text-xl font-bold text-gray-900">{{ $modalidad->nombre }}</h2>

    <p class="mb-6 text-sm text-gray-600">{{ $modalidad->descripcion }}</p>

    <script>
        /*
         * Autocompletado por RUT. Si la empresa (o el supervisor, dentro de esa empresa) ya está
         * registrada, se cargan sus datos. El estudiante puede corregirlos, salvo el RUT; al enviar,
         * RegistrarSolicitud los actualiza y deja el valor anterior en la bitácora.
         *
         * La búsqueda parte sola cuando el estudiante deja de escribir un RUT válido (sin Tab ni clic).
         * El aviso de dígito verificador incorrecto espera a que el RUT esté completo (con guion y
         * dígito verificador) o a que salga del campo, para no aparecer mientras aún escribe.
         */
        window.inscripcionPractica = function (config) {
            const valor = (id) => (document.getElementById(id)?.value ?? '').trim();

            // Sigue escribiendo si el campo tiene el foco y no se disparó al salir (change).
            const escribiendo = (id, alSalir) => ! alSalir && document.activeElement?.id === id;
            const pareceCompleto = (rut) => /-[0-9kK]$/.test(rut);

            // Misma regla que App\Rules\RutChileno (módulo 11, cuerpo de 7 u 8 dígitos).
            const rutValido = (rut) => {
                const limpio = rut.replace(/[^0-9kK]/g, '').toUpperCase();
                const cuerpo = limpio.slice(0, -1);

                if (! /^\d{7,8}$/.test(cuerpo)) return false;

                let suma = 0;
                let multiplicador = 2;

                for (let i = cuerpo.length - 1; i >= 0; i--) {
                    suma += Number(cuerpo[i]) * multiplicador;
                    multiplicador = multiplicador === 7 ? 2 : multiplicador + 1;
                }

                const resto = 11 - (suma % 11);

                return limpio.slice(-1) === (resto === 11 ? '0' : resto === 10 ? 'K' : String(resto));
            };

            const textos = {
                empresa: {
                    registrado: 'Esta empresa ya está registrada: cargamos su razón social. Revisa que esté al día.',
                    inactivo: 'Esta empresa estaba marcada como inactiva y su razón social podría estar desactualizada. Revísala antes de enviar.',
                    nuevo: 'Esta empresa no está registrada. Escribe su razón social: quedará registrada al enviar la solicitud.',
                },
                supervisor: {
                    registrado: 'Esta persona ya está registrada en esta empresa: cargamos sus datos. Revisa que estén al día y corrige lo que haya cambiado.',
                    inactivo: 'Esta persona estaba marcada como inactiva en esta empresa y sus datos podrían estar desactualizados. Revísalos y corrígelos antes de enviar.',
                    nuevo: 'Esta persona no está registrada en esta empresa. Completa sus datos: quedará registrada al enviar la solicitud.',
                },
            };

            return {
                tieneEmpresa: config.tieneEmpresa,
                avisos: { empresa: null, supervisor: null },
                consultas: { empresa: null, supervisor: null },
                rellenados: { empresa: [], supervisor: [] },
                empresaLista: false,

                // El supervisor se busca dentro de la empresa: su sección aparece cuando la empresa
                // tiene RUT válido y razón social. Una vez que aparece, se queda (no parpadea si
                // después el estudiante corrige el RUT de la empresa).
                revisarEmpresa() {
                    if (! this.empresaLista) {
                        this.empresaLista = rutValido(valor('empresa_rut')) && valor('empresa_razon_social') !== '';
                    }
                },

                // alSalir: true cuando se dispara al salir del campo (change).
                buscarEmpresa(alSalir = false) {
                    const rut = valor('empresa_rut');

                    this.revisarEmpresa();

                    if (rut && ! rutValido(rut)) {
                        if (escribiendo('empresa_rut', alSalir) && ! pareceCompleto(rut)) {
                            this.avisar('empresa', null); // Aún lo está escribiendo.
                        } else {
                            this.avisar('empresa', 'advertencia', 'El RUT de la empresa no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.');
                        }
                    } else {
                        this.buscar('empresa', config.urlEmpresa, { rut });
                    }

                    // Con otra empresa, el supervisor se vuelve a buscar dentro de ella.
                    if (valor('supervisor_rut')) this.buscarSupervisor();
                },

                buscarSupervisor(alSalir = false) {
                    const empresa = valor('empresa_rut');
                    const rut = valor('supervisor_rut');

                    if (rut && ! rutValido(rut)) {
                        if (escribiendo('supervisor_rut', alSalir) && ! pareceCompleto(rut)) {
                            this.avisar('supervisor', null);
                        } else {
                            this.avisar('supervisor', 'advertencia', 'El RUT no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.');
                        }
                    } else if (empresa && rutValido(empresa)) {
                        this.buscar('supervisor', config.urlSupervisor, { empresa_rut: empresa, rut });
                    } else {
                        this.avisar('supervisor', null);
                    }
                },

                avisar(tipo, clase, texto = '') {
                    this.consultas[tipo] = null; // Descarta respuestas de consultas anteriores.
                    this.avisos[tipo] = clase ? { clase, texto } : null;
                },

                async buscar(tipo, url, parametros) {
                    const consulta = new URLSearchParams(parametros).toString();

                    // Mismo RUT que la última búsqueda (por ejemplo, al salir del campo después de
                    // escribirlo): no se consulta de nuevo.
                    if (this.consultas[tipo] === consulta) return;

                    this.avisar(tipo, null);

                    if (Object.values(parametros).some((rut) => ! rut)) return;

                    this.consultas[tipo] = consulta;

                    let datos = null;

                    try {
                        const respuesta = await fetch(url + '?' + consulta, { headers: { Accept: 'application/json' } });
                        datos = respuesta.ok ? await respuesta.json() : null;
                    } catch (error) {
                        // Sin conexión o sin respuesta: el estudiante completa los datos a mano.
                    }

                    // Si el RUT cambió mientras se consultaba, esta respuesta ya no sirve.
                    if (this.consultas[tipo] !== consulta) return;

                    // Falló la consulta (sin conexión, límite por minuto): se puede reintentar.
                    if (! datos) {
                        this.consultas[tipo] = null;

                        return;
                    }

                    if (! datos.encontrado) {
                        // Borra solo lo que cargó una búsqueda anterior, no lo que escribió el estudiante.
                        this.rellenados[tipo].forEach((campo) => document.getElementById(campo).value = '');
                        this.rellenados[tipo] = [];
                        this.avisos[tipo] = { clase: 'informacion', texto: textos[tipo].nuevo };

                        return;
                    }

                    for (const [campo, dato] of Object.entries(datos.campos)) {
                        const elemento = document.getElementById(campo);

                        if (elemento) elemento.value = dato ?? '';
                    }

                    this.rellenados[tipo] = Object.keys(datos.campos).filter((campo) => document.getElementById(campo));
                    this.revisarEmpresa(); // Con la razón social cargada, ya se puede ingresar al supervisor.
                    this.avisos[tipo] = datos.activo
                        ? { clase: 'informacion', texto: textos[tipo].registrado }
                        : { clase: 'advertencia', texto: textos[tipo].inactivo };
                },
            };
        };
    </script>

    <form method="POST"
          action="{{ route('student.practices.store', $modalidad->codigo) }}"
          enctype="multipart/form-data"
          x-data="inscripcionPractica({
              tieneEmpresa: @js((bool) old('tiene_empresa', false)),
              urlEmpresa: @js(route('student.practices.lookup.company')),
              urlSupervisor: @js(route('student.practices.lookup.supervisor')),
          })"
          x-init="revisarEmpresa()">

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

            <p class="sgp-advertencia sgp-advertencia-separada">
                <strong>Revisa tu carrera antes de enviar.</strong>
                Esta solicitud la revisarán los directores y coordinadores de {{ $estudiante->carrera->nombre }}.
                Si no es tu carrera, no la envíes y avisa a coordinación.
            </p>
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

                    <p class="text-sm text-gray-600 md:col-span-2">
                        Escribe primero el RUT: si la empresa ya está registrada, cargaremos su razón social apenas termines de escribirlo.
                    </p>

                    @foreach ($camposEmpresa as [$nombre, $etiqueta, $tipo])
                        <div>
                            <label for="{{ $nombre }}" class="mb-2 block text-sm font-medium text-gray-700">
                                {{ $etiqueta }} <span class="text-red-600">*</span>
                            </label>

                            <input id="{{ $nombre }}" type="{{ $tipo }}" name="{{ $nombre }}" value="{{ old($nombre) }}"
                                   @if ($empresaOpcional) :required="tieneEmpresa" :disabled="!tieneEmpresa" @else required @endif
                                   @if ($nombre === 'empresa_rut')
                                       x-on:input.debounce.400ms="buscarEmpresa()" x-on:change="buscarEmpresa(true)"
                                       autocomplete="off" placeholder="12.345.678-5"
                                   @else
                                       x-on:input="revisarEmpresa()"
                                   @endif
                                   class="w-full rounded-md border-gray-300 bg-white text-gray-900">

                            @if ($nombre === 'empresa_rut')
                                <p x-show="avisos.empresa" x-text="avisos.empresa?.texto" :class="avisos.empresa?.clase"
                                   class="sgp-aviso-rut" aria-live="polite"></p>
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

                {{-- Se muestra cuando la empresa tiene RUT y razón social: el supervisor se busca dentro de ella.
                     Mientras está oculta, sus campos van deshabilitados (no bloquean el envío ni se envían). --}}
                <div x-show="! empresaLista" x-cloak class="sgp-info">
                    Primero completa el RUT y la razón social de la empresa. Después podrás ingresar
                    {{ $modalidad->esExperiencia() ? 'a tu jefatura directa' : 'a tu supervisor' }}.
                </div>

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2" x-show="empresaLista" x-cloak>
                    <p class="text-sm text-gray-600 md:col-span-2">
                        Escribe primero el RUT: si esta persona ya está registrada en la empresa, cargaremos sus datos apenas termines de escribirlo.
                    </p>

                    @foreach ($camposSupervisor as [$nombre, $etiqueta, $tipo])
                        <div>
                            <label for="{{ $nombre }}" class="mb-2 block text-sm font-medium text-gray-700">
                                {{ $etiqueta }} <span class="text-red-600">*</span>
                            </label>

                            <input id="{{ $nombre }}" type="{{ $tipo }}" name="{{ $nombre }}" value="{{ old($nombre) }}" required
                                   :disabled="! empresaLista"
                                   @if ($nombre === 'supervisor_rut')
                                       x-on:input.debounce.400ms="buscarSupervisor()" x-on:change="buscarSupervisor(true)"
                                       autocomplete="off" placeholder="12.345.678-5"
                                   @endif
                                   class="w-full rounded-md border-gray-300 bg-white text-gray-900">

                            @if ($nombre === 'supervisor_rut')
                                <p x-show="avisos.supervisor" x-text="avisos.supervisor?.texto" :class="avisos.supervisor?.clase"
                                   class="sgp-aviso-rut" aria-live="polite"></p>
                            @endif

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
                    <p class="sgp-advertencia sgp-advertencia-horas">
                        <strong>Esta modalidad exige {{ $modalidad->horas_requeridas }} horas de práctica.</strong>
                        Antes de enviar la solicitud deberás declarar que conoces este requisito, y quedará en tu comprobante de inscripción.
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

                @if ($intermedioAprobado ?? null)
                    <p class="mb-3 text-sm text-gray-700">
                        Tu práctica para el título intermedio ya fue aprobada (solicitud N.º {{ $intermedioAprobado->folio }}),
                        así que esta inscripción es para el título final.
                    </p>
                @endif

                <div class="flex gap-6 text-sm text-gray-700">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="titulo_intermedio" value="1" required
                               @checked(old('titulo_intermedio') === '1')
                               @disabled($intermedioAprobado ?? null)> Sí
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="titulo_intermedio" value="0" required
                               @checked(old('titulo_intermedio') === '0' || ($intermedioAprobado ?? null))> No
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
                    <label for="documento_{{ $tipo->codigo }}" class="mb-2 block text-sm font-medium text-gray-700">
                        {{ $tipo->nombre }}
                        @if ($obligatorio)
                            <span class="text-red-600">*</span>
                        @elseif ($alternativo)
                            <span class="text-gray-500">(basta con uno de los documentos alternativos)</span>
                        @else
                            <span class="text-gray-500">(opcional)</span>
                        @endif
                    </label>

                    @if ($tipo->pivot->instrucciones)
                        <p class="mb-2 text-sm text-gray-600">{{ $tipo->pivot->instrucciones }}</p>
                    @endif

                    {{-- Plantilla que sube la coordinación (TemplateController). --}}
                    @if ($tipo->tienePlantilla())
                        <a href="{{ route('templates.download', $tipo) }}" class="sgp-descargar-plantilla">
                            Descargar plantilla ({{ $tipo->plantillaFormato() }}) ↓
                        </a>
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

        {{-- HU-01: declaración del requisito de horas. No se guarda aparte: sin marcarla, la solicitud no se envía
             (StoreSolicitudRequest), así que toda solicitud con horas la aceptó. La recoge el comprobante. --}}
        @if ($modalidad->horas_requeridas)
            <div class="sgp-declaracion">
                <label for="declara_horas">
                    <input id="declara_horas" type="checkbox" name="declara_horas" value="1" required @checked(old('declara_horas'))>
                    <span>
                        Declaro conocer que debo cumplir <strong>{{ $modalidad->horas_requeridas }} horas de práctica</strong>.
                        <span class="text-red-600">*</span>
                    </span>
                </label>

                @error('declara_horas')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @endif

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
