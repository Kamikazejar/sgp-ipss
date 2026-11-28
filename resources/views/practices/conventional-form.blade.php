<div class="mt-8 rounded-xl bg-white p-6 shadow-sm">

    <h2 class="mb-2 text-xl font-bold text-gray-900">
        Formulario de Práctica Profesional Convencional
    </h2>

    <p class="mb-6 text-sm text-gray-600">
        Completa los antecedentes requeridos para inscribir
        tu práctica profesional de 360 horas.
    </p>

    <form method="POST"
          action="{{ route('student.practices.conventional.store') }}"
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
                'II. Datos del centro de práctica' => [
                    ['empresa_nombre', 'Nombre del centro de práctica', 'text'],
                    ['empresa_rut', 'RUT empresa', 'text'],
                    ['empresa_giro', 'Giro de la empresa', 'text'],
                    ['empresa_direccion', 'Dirección', 'text'],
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
                    ['cargo_practicante', 'Cargo del practicante', 'text'],
                    ['fecha_inicio', 'Fecha de inicio', 'date'],
                    ['fecha_termino', 'Fecha de término', 'date'],
                    ['horario', 'Horario de trabajo', 'text'],
                    ['funciones', 'Detalle de las principales funciones', 'textarea'],
                ],
            ];
        @endphp

        @foreach ($sections as $section => $fields)

            <section class="mb-8">

                <h3 class="mb-5 border-b border-gray-200 pb-3 text-base font-bold text-gray-900">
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

                    @foreach ($fields as $field)

                        @php
                            [$name, $label, $type] = $field;
                            $required = $field[3] ?? true;
                        @endphp

                        <div class="{{ $type === 'textarea' ? 'md:col-span-2' : '' }}">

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
                                       @required($required)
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

            <h3 class="mb-5 border-b border-gray-200 pb-3 text-base font-bold text-gray-900">
                V. Documentación requerida
            </h3>

            <label for="ficha_inscripcion"
                   class="mb-2 block text-sm font-medium text-gray-700">

                Ficha de inscripción firmada
                <span class="text-red-600">*</span>

            </label>

            <input id="ficha_inscripcion"
                   type="file"
                   name="ficha_inscripcion"
                   accept=".pdf,application/pdf"
                   required
                   class="block w-full rounded-md border border-gray-300 p-3 text-sm text-gray-900">

            <p class="mt-2 text-sm text-gray-500">
                Formato permitido: PDF. Tamaño máximo de la aplicación: 5 MB.
            </p>

            @error('ficha_inscripcion')
                <p class="mt-2 text-sm text-red-600">
                    {{ $message }}
                </p>
            @enderror

        </section>

        <div class="flex flex-wrap items-center justify-end gap-4 border-t pt-6">

            <a href="{{ route('student.practices.create') }}"
               class="text-sm text-gray-600">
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
