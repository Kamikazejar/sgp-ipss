
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>SGP-IPSS | Gestión de Prácticas Profesionales</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <link rel="stylesheet" href="{{ asset('css/sgp.css') }}">

        @livewireStyles
    </head>

    <body class="sgp-body antialiased">

        <div class="sgp-layout">

            <livewire:layout.navigation />

            <div class="sgp-main">

                <div class="sgp-topbar">
                    Instituto Profesional San Sebastián
                    / Gestión de Prácticas Profesionales
                </div>

                @if (isset($header))
                    <header class="sgp-header">
                        {{ $header }}
                    </header>
                @endif

                <main class="sgp-content">
                    {{ $slot }}
                </main>

                <footer class="sgp-footer">
                    Sistema de Gestión de Prácticas Profesionales
                    · IPSS · {{ date('Y') }}
                </footer>

            </div>

        </div>

        @include('partials.sesion-activa')
        @include('partials.sesion-expirada')
        @livewireScripts

    </body>
</html>
