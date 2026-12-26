{{--
    Mi perfil. Los datos personales son solo de lectura: con el login de Microsoft
    (Entra ID) vendrán de la cuenta institucional. En la demo local vienen del registro.
    No hay "Eliminar cuenta": los usuarios no se borran, se desactivan (usuarios.activo).
    El estudiante ve además su ficha, con un aviso sobre la carrera: de ella depende
    qué directores y coordinadores ven sus solicitudes. Corrige aquí su teléfono y su
    domicilio (livewire profile.datos-de-contacto); el resto, coordinación.
--}}
@php
    $usuario = auth()->user();
    $estudiante = $usuario->estudiante?->loadMissing(['carrera', 'comuna']);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2>Mi perfil</h2>
    </x-slot>

    <div class="sgp-detail-panel">
        <h3>Datos personales</h3>

        <div class="sgp-detail-grid">
            @foreach ([
                'Nombres' => $usuario->nombre,
                'Apellido paterno' => $usuario->apellido_paterno,
                'Apellido materno' => $usuario->apellido_materno,
                'Correo institucional' => $usuario->email,
            ] as $etiqueta => $valor)
                <div class="sgp-detail-field">
                    <strong>{{ $etiqueta }}</strong>
                    {{ filled($valor) ? $valor : '—' }}
                </div>
            @endforeach
        </div>

        <p class="mt-6 text-sm text-gray-600">
            Estos datos se toman de tu cuenta institucional y no se pueden modificar aquí.
            Si hay un error, contacta a coordinación.
        </p>
    </div>

    @if ($estudiante)
        <div class="sgp-detail-panel">
            <h3>Datos de estudiante</h3>

            <div class="sgp-advertencia sgp-advertencia-carrera" role="note">
                <strong>Tu carrera: {{ $estudiante->carrera->nombre }}</strong>
                <p>
                    Revisa que sea la correcta: es un dato muy importante. Tus solicitudes de práctica las
                    revisan los directores y coordinadores de esta carrera; si no es la tuya, ellos no verán
                    tus solicitudes. Si hay un error, avisa cuanto antes a coordinación.
                </p>
            </div>

            <div class="sgp-detail-grid">
                @foreach ([
                    'RUT' => $estudiante->rut,
                    'Año de ingreso' => $estudiante->anio_ingreso,
                ] as $etiqueta => $valor)
                    <div class="sgp-detail-field">
                        <strong>{{ $etiqueta }}</strong>
                        {{ filled($valor) ? $valor : '—' }}
                    </div>
                @endforeach
            </div>

            <p class="mt-6 text-sm text-gray-600">
                Tu carrera, tu RUT y tu año de ingreso los corrige coordinación: si alguno tiene un error, avísale.
            </p>

            <livewire:profile.datos-de-contacto />
        </div>
    @endif

    {{-- Solo para quien entra con contraseña. Con Microsoft (password NULL) o con
         INGRESO_LOCAL=false (config/sgp.php) no aparece. --}}
    @if (config('sgp.ingreso_local') && $usuario->tieneContrasenaLocal())
        <div class="sgp-detail-panel">
            <livewire:profile.update-password-form />
        </div>
    @endif
</x-app-layout>
