<x-app-layout>

    <x-slot name="header">
        <h2>Inscripción de práctica profesional</h2>
    </x-slot>

    <div class="sgp-info">
        Selecciona la modalidad de práctica profesional
        que corresponda a tu situación académica y laboral.
    </div>

    <div class="sgp-grid">

        @foreach ($modalities as $key => $modality)

            <a href="{{ route('student.practices.create', ['modality' => $key]) }}"
               class="sgp-card {{ $selected === $key ? 'selected' : '' }}"
               @if ($selected === $key) aria-current="true" @endif>

                <h3>
                    › &nbsp; {{ $modality['name'] }}
                </h3>

                <p>
                    {{ $modality['description'] }}
                </p>

                <span class="sgp-card-action">
                    {{ $selected === $key
                        ? 'Modalidad seleccionada ✓'
                        : 'Seleccionar modalidad →' }}
                </span>

            </a>

        @endforeach

    </div>

    @if ($selected)

        <div class="sgp-confirmation">

            <strong>Modalidad seleccionada correctamente</strong>

            <p>{{ $modalities[$selected]['name'] }}</p>

        </div>

    @endif

    @if (session('practice_success'))

        <div class="sgp-confirmation">
            <strong>{{ session('practice_success') }}</strong>
        </div>

    @elseif ($selected === 'conventional')

        @include('practices.conventional-form')

    @elseif ($selected)

        <p class="mt-6 text-sm text-gray-600">
            Formulario de esta modalidad en desarrollo.
        </p>

    @endif

    <a href="{{ route('student.dashboard') }}"
       class="sgp-back">
        ← Volver al inicio
    </a>

</x-app-layout>
