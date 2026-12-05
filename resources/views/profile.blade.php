{{--
    Mi perfil. Los datos personales son solo de lectura: con el login de Microsoft
    (Entra ID) vendrán de la cuenta institucional. En la demo local vienen del registro.
    No hay "Eliminar cuenta": los usuarios no se borran, se desactivan (usuarios.activo).
--}}
@php
    $usuario = auth()->user();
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

    {{-- Solo para quien entra con contraseña. Con Microsoft (password NULL) no aparece. --}}
    @if ($usuario->tieneContrasenaLocal())
        <div class="sgp-detail-panel">
            <livewire:profile.update-password-form />
        </div>
    @endif
</x-app-layout>
