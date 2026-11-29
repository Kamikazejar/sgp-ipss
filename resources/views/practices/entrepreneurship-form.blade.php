<div class="mt-8 rounded-xl border border-gray-300 bg-white p-6 shadow-sm">

    <h2 class="mb-2 text-xl font-bold text-gray-900">
        Convalidación por Emprendimiento
    </h2>

    <p class="mb-6 text-sm text-gray-600">
        Completa los antecedentes de tu emprendimiento y adjunta
        la documentación que permita acreditar su actividad.
    </p>

    <div class="sgp-info">
        Las actividades desarrolladas en tu emprendimiento
        deben estar relacionadas con tu carrera.
        Esta modalidad no requiere seguro escolar.
    </div>

    <form method="POST"
          action="{{ route('student.practices.entrepreneurship.store') }}"
          enctype="multipart/form-data">

        @csrf

        @if ($errors->any())
            <div class="mb-6 rounded-lg border border-red-300 bg-red-50 p-4 text-red-800">

                <strong>Revisa los siguientes datos:</strong>

                <ul class="mt-2 list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>

            </div>
        @endif

        @php
            $sections = [
                'I. Datos del estudiante' => [
                    ['rut_estudiante', 'RUT (sin puntos y con guion)', 'text'],
                    ['carrera', 'Carrera', 'text'],
                    ['periodo_academico', 'Período académico', 'text'],
                    ['telefono', 'Teléfono o celular', 'tel'],
                    ['direccion', 'Dirección', 'text'],
                    ['comuna', 'Comuna', 'text'],
                ],

                'II. Datos del emprendimiento' => [
                    ['empresa_nombre', 'Nombre o razón social del emprendimiento', 'text'],
                    ['empresa_rut', 'RUT del emprendimiento o titular', 'text'],
                    ['empresa_giro', 'Giro o actividad económica', 'text'],
                    ['empresa_direccion', 'Dirección del emprendimiento', 'text'],
                    ['empresa_region', 'Región', 'text'],
                    ['empresa_comuna', 'Comuna', 'text'],
                    ['empresa_telefono', 'Teléfono de contacto de la empresa', 'tel'],
                    ['fecha_inicio', 'Fecha de inicio de actividades', 'date'],
                ],

                'III. Actividades y funciones' => [
                    ['cargo_practicante', 'Cargo o función que desempeñas', 'text'],
                    ['funciones', 'Describe las actividades que realizas y su relación con tu carrera', 'textarea'],
                ],
            ];

            $documents = [
                ['ficha_inscripcion', 'Ficha de inscripción completada', 'Adjunta la ficha correspondiente a esta modalidad.'],
                ['rtm_inicial', 'Registro de Trabajo Mensual (RTM)', 'Adjunta el registro completado y firmado según las instrucciones institucionales.'],
                ['carpeta_tributaria', 'Carpeta tributaria', 'Adjunta los antecedentes tributarios del emprendimiento.'],
                ['antecedentes_emprendimiento', 'Antecedentes de actividad empresarial', 'Adjunta documentación que permita acreditar la actividad del emprendimiento.'],
            ];
        @endphp

        @foreach ($sections as $section => $fields)

            <section class="mb-8">

                <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                    {{ $section }}
                </h3>

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                    @if ($loop->first)

                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-700">
                                Nombre completo
                            </label>

                            <input type="text"
                                   value="{{ auth()->user()->name }}"
                                   readonly
                                   class="w-full rounded-md border-gray-300 bg-gray-100 text-gray-700">
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-700">
                                Correo institucional
                            </label>

                            <input type="email"
                                   value="{{ auth()->user()->email }}"
                                   readonly
                                   class="w-full rounded-md border-gray-300 bg-gray-100 text-gray-700">
                        </div>

                    @endif

                    @foreach ($fields as [$name, $label, $type])

                        <div class="{{ $type === 'textarea' ? 'md:col-span-2' : '' }}">

                            <label for="{{ $name }}"
                                   class="mb-2 block text-sm font-medium text-gray-700">

                                {{ $label }}

                                <span class="text-red-600">*</span>

                            </label>

                            @if ($type === 'textarea')

                                <textarea id="{{ $name }}"
                                          name="{{ $name }}"
                                          rows="6"
                                          required
                                          class="w-full rounded-md border-gray-300 bg-white text-gray-900">{{ old($name) }}</textarea>

                            @else

                                <input id="{{ $name }}"
                                       name="{{ $name }}"
                                       type="{{ $type }}"
                                       value="{{ old($name) }}"
                                       required
                                       class="w-full rounded-md border-gray-300 bg-white text-gray-900">

                            @endif

                            @error($name)
                                <p class="mt-1 text-sm text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>

                    @endforeach

                </div>

            </section>

        @endforeach

        <section class="mb-8">

            <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                IV. Documentación requerida
            </h3>

            <div class="mb-5 rounded-md border border-blue-200 bg-blue-50 p-4 text-sm text-gray-700">
                Todos los documentos indicados son necesarios para
                enviar la solicitud a revisión.
            </div>

            @foreach ($documents as [$name, $label, $description])

                <div class="mb-6">

                    <label for="{{ $name }}"
                           class="mb-2 block text-sm font-medium text-gray-700">

                        {{ $label }}

                        <span class="text-red-600">*</span>

                    </label>

                    <p class="mb-2 text-sm text-gray-600">
                        {{ $description }}
                    </p>

                    <input id="{{ $name }}"
                           name="{{ $name }}"
                           type="file"
                           accept=".pdf,application/pdf"
                           required
                           class="block w-full rounded-md border border-gray-300 p-3 text-sm text-gray-900">

                    <p class="mt-2 text-sm text-gray-500">
                        Formato PDF. Máximo 5 MB por archivo.
                    </p>

                    @error($name)
                        <p class="mt-2 text-sm text-red-600">
                            {{ $message }}
                        </p>
                    @enderror

                </div>

            @endforeach

        </section>

        <div class="flex flex-wrap items-center justify-end gap-4 border-t pt-6">

            <a href="{{ route('student.practices.create') }}"
               class="text-sm text-gray-600 underline">
                Cancelar
            </a>

            <button type="submit"
                    style="background: #102b40;"
                    class="rounded-lg px-6 py-3 font-semibold text-white">
                Enviar solicitud
            </button>

        </div>

    </form>

</div>
