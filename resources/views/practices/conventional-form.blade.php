@php
    $employment = $selected === 'employment';
@endphp

<div class="mt-8 rounded-xl border border-gray-300 bg-white p-6 shadow-sm">

    <h2 class="mb-2 text-xl font-bold text-gray-900">
        {{ $employment
            ? 'Convalidación por Experiencia Profesional'
            : 'Formulario de Práctica Profesional Convencional' }}
    </h2>

    <p class="mb-6 text-sm text-gray-600">
        {{ $employment
            ? 'Completa tus antecedentes laborales y adjunta la documentación requerida.'
            : 'Completa los antecedentes requeridos para inscribir tu práctica profesional de 360 horas.' }}
    </p>

    @if ($employment)
        <div class="sgp-info">
            Debes acreditar al menos 12 meses de experiencia laboral
            en un rubro relacionado con tu carrera.
            Esta modalidad no requiere seguro escolar.
        </div>
    @endif

    <form method="POST"
          action="{{ route($employment
              ? 'student.practices.employment.store'
              : 'student.practices.conventional.store') }}"
          enctype="multipart/form-data"
          x-data="{ indefinite: @js((bool) old('contrato_indefinido', false)) }">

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
                ($employment
                    ? 'II. Datos de la empresa'
                    : 'II. Datos del centro de práctica') => [
                    ['empresa_nombre', 'Nombre de la empresa o centro de práctica', 'text'],
                    ['empresa_rut', 'RUT empresa', 'text'],
                    ['empresa_giro', 'Giro de la empresa', 'text'],
                    ['empresa_direccion', 'Dirección empresa', 'text'],
                    ['empresa_region', 'Región', 'text'],
                    ['empresa_comuna', 'Comuna', 'text'],
                    ['empresa_telefono', 'Teléfono empresa', 'tel'],
                ],
                'III. Identificación del supervisor' => [
                    ['supervisor_nombre', 'Nombre completo', 'text'],
                    ['supervisor_cargo', 'Cargo', 'text'],
                    ['supervisor_departamento', 'Departamento o área', 'text'],
                    ['supervisor_telefono', 'Teléfono supervisor', 'tel'],
                    ['supervisor_celular', 'Celular (opcional)', 'tel', false],
                    ['supervisor_correo', 'Correo electrónico', 'email'],
                ],
                'IV. Identificación de funciones' => [
                    ['cargo_practicante', $employment ? 'Cargo actual' : 'Cargo del practicante', 'text'],
                    ['fecha_inicio', $employment ? 'Fecha de inicio del contrato' : 'Fecha de inicio de práctica', 'date'],
                    ['fecha_termino', $employment ? 'Fecha de término del contrato' : 'Fecha de término de práctica', 'date'],
                    ['horario', 'Horario de trabajo', 'text'],
                    ['funciones', 'Detalle de las principales funciones', 'textarea'],
                ],
            ];

            $documents = [
                ['ficha_inscripcion', 'Ficha de inscripción firmada', true],
            ];

            if ($employment) {
                $documents[] = ['rtm_inicial', 'Registro de Trabajo Mensual inicial firmado', true];
                $documents[] = ['certificado_antiguedad', 'Certificado de antigüedad laboral', false];
                $documents[] = ['certificado_cotizaciones', 'Certificado de cotizaciones continuas', false];
            }
        @endphp

        @foreach ($sections as $section => $fields)

            <section class="mb-8">

                <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                    {{ $section }}
                </h3>

                @if ($employment && $loop->last)
                    <div class="mb-5 rounded-md border border-gray-300 bg-gray-50 p-4">
                        <label class="flex items-center gap-3 text-sm text-gray-700">
                            <input type="checkbox"
                                   name="contrato_indefinido"
                                   value="1"
                                   x-model="indefinite">

                            Mi contrato es indefinido
                        </label>
                    </div>
                @endif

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

                    @foreach ($fields as $field)

                        @php
                            [$name, $label, $type] = $field;
                            $required = $field[3] ?? true;
                            $conditionalDate = $employment && $name === 'fecha_termino';
                        @endphp

                        <div class="{{ $type === 'textarea' ? 'md:col-span-2' : '' }}"
                             @if ($conditionalDate) x-show="!indefinite" @endif>

                            <label for="{{ $name }}"
                                   class="mb-2 block text-sm font-medium text-gray-700">

                                {{ $label }}

                                @if ($required)
                                    <span class="text-red-600">*</span>
                                @endif

                            </label>

                            @if ($type === 'textarea')

                                <textarea id="{{ $name }}"
                                          name="{{ $name }}"
                                          rows="5"
                                          @required($required)
                                          class="w-full rounded-md border-gray-300 bg-white text-gray-900">{{ old($name) }}</textarea>

                            @else

                                <input id="{{ $name }}"
                                       type="{{ $type }}"
                                       name="{{ $name }}"
                                       value="{{ old($name) }}"
                                       @if ($conditionalDate)
                                           :required="!indefinite"
                                           :disabled="indefinite"
                                       @else
                                           @required($required)
                                       @endif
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
                V. Documentación requerida
            </h3>

            @if ($employment)
                <div class="mb-5 rounded-md border border-blue-200 bg-blue-50 p-4 text-sm text-gray-700">
                    Adjunta obligatoriamente la ficha de inscripción,
                    el RTM inicial y al menos uno de los certificados
                    de experiencia laboral indicados.
                </div>
            @endif

            @foreach ($documents as [$name, $label, $required])

                <div class="mb-5">

                    <label for="{{ $name }}"
                           class="mb-2 block text-sm font-medium text-gray-700">

                        {{ $label }}

                        @if ($required)
                            <span class="text-red-600">*</span>
                        @endif

                    </label>

                    <input id="{{ $name }}"
                           type="file"
                           name="{{ $name }}"
                           accept=".pdf,application/pdf"
                           @required($required)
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
s