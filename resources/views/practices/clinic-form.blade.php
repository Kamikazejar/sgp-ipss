<div class="mt-8 rounded-xl border border-gray-300 bg-white p-6 shadow-sm">

    <h2 class="mb-2 text-xl font-bold text-gray-900">
        Inscripción en Clínica Tecnológica
    </h2>

    <p class="mb-6 text-sm text-gray-600">
        Completa tus antecedentes personales y académicos
        para solicitar tu inscripción en esta modalidad.
    </p>

    <div class="sgp-info">
        Esta modalidad está dirigida a estudiantes que no cuentan
        con un centro de práctica externo o una actividad laboral
        relacionada con su carrera.
    </div>

    <form method="POST"
          action="{{ route('student.practices.clinic.store') }}">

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

        <section class="mb-8">

            <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                I. Datos del estudiante
            </h3>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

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

                @php
                    $fields = [
                        ['rut_estudiante', 'RUT (sin puntos y con guion)', 'text'],
                        ['carrera', 'Carrera', 'text'],
                        ['periodo_academico', 'Período académico', 'text'],
                        ['telefono', 'Teléfono o celular', 'tel'],
                        ['direccion', 'Dirección', 'text'],
                        ['comuna', 'Comuna', 'text'],
                    ];
                @endphp

                @foreach ($fields as [$name, $label, $type])

                    <div>

                        <label for="{{ $name }}"
                               class="mb-2 block text-sm font-medium text-gray-700">

                            {{ $label }}

                            <span class="text-red-600">*</span>

                        </label>

                        <input id="{{ $name }}"
                               name="{{ $name }}"
                               type="{{ $type }}"
                               value="{{ old($name) }}"
                               required
                               class="w-full rounded-md border-gray-300 bg-white text-gray-900">

                        @error($name)
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                @endforeach

            </div>

        </section>

        <section class="mb-8">

            <h3 class="mb-5 border-b border-gray-300 pb-3 text-base font-bold text-gray-900">
                II. Información de la modalidad
            </h3>

            <div class="rounded-lg border border-blue-200 bg-blue-50 p-5 text-sm text-gray-700">

                <ul class="list-disc space-y-2 pl-5">
                    <li>No requiere un centro de práctica externo.</li>
                    <li>No requiere antecedentes de un supervisor laboral.</li>
                    <li>El Taller de Integración se desarrolla de forma grupal.</li>
                    <li>Los equipos estarán conformados por 2 a 3 estudiantes.</li>
                    <li>La inscripción quedará sujeta a revisión académica.</li>
                </ul>

            </div>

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
