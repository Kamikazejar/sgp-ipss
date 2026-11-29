
<x-app-layout>

    <x-slot name="header">
        <h2>Inscripción de práctica profesional</h2>
    </x-slot>

    @if ($hasBlockingApplication && !session('practice_success'))
        <div class="sgp-warning" role="alert">

            <h3>Ya tienes una solicitud registrada</h3>

            <p>
                No puedes enviar una nueva inscripción mientras
                tengas una solicitud en proceso o aprobada.
                Si tu solicitud es rechazada, podrás realizar
                una nueva inscripción.
            </p>

            <a href="{{ route('student.dashboard') }}">
                Volver al panel del estudiante →
            </a>

        </div>
    @else

        <div class="sgp-info">
            Selecciona la modalidad de práctica profesional
            que corresponda a tu situación académica y laboral.
        </div>

        <div class="sgp-grid">

            @foreach ($modalities as $key => $modality)

                <a href="{{ route('student.practices.create', ['modality' => $key]) }}#formulario-practica"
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

            <div id="formulario-practica"
                 style="scroll-margin-top: 80px;">

                <div class="sgp-confirmation">

                    <strong>Modalidad seleccionada correctamente</strong>

                    <p>{{ $modalities[$selected]['name'] }}</p>

                </div>

                @if (session('practice_success'))

                    <div class="sgp-confirmation">

                        <strong>{{ session('practice_success') }}</strong>

                    </div>

                @elseif ($selected === 'conventional')

                    @include('practices.conventional-form')

                @elseif ($selected === 'employment')

                    @include('practices.conventional-form')

                @elseif ($selected === 'entrepreneurship')

                    @include('practices.entrepreneurship-form')

                @elseif ($selected === 'clinic')

                    @include('practices.clinic-form')

                @endif

            </div>

            <script>
                window.addEventListener('load', function () {
                    setTimeout(function () {
                        const formulario = document.getElementById(
                            'formulario-practica'
                        );

                        if (formulario) {
                            formulario.scrollIntoView({
                                behavior: 'smooth',
                                block: 'start'
                            });
                        }
                    }, 200);
                });
            </script>

        @endif

        <a href="{{ route('student.dashboard') }}"
           class="sgp-back">
            ← Volver al inicio
        </a>

    @endif

</x-app-layout>
