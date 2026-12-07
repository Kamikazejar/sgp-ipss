<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        // Con INGRESO_LOCAL=false no se ingresa con contraseña (config/sgp.php).
        abort_unless(config('sgp.ingreso_local'), 404);

        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    {{-- Lo deja CuentaActiva al cerrar la sesión de una cuenta desactivada. --}}
    @if (session('cuenta_desactivada'))
        <div class="mb-4 text-sm font-medium text-red-600">
            {{ session('cuenta_desactivada') }}
        </div>
    @endif

    @if (config('sgp.ingreso_local'))
        <form wire:submit="login">
            <!-- Correo -->
            <div>
                <x-input-label for="email" value="Correo institucional" />
                <x-text-input wire:model="form.email" id="email" class="block mt-1 w-full" type="email" name="email" required autofocus autocomplete="username" />
                <x-input-error :messages="$errors->get('form.email')" class="mt-2" />
            </div>

            <!-- Contraseña -->
            <div class="mt-4">
                <x-input-label for="password" value="Contraseña" />

                <x-text-input wire:model="form.password" id="password" class="block mt-1 w-full"
                                type="password"
                                name="password"
                                required autocomplete="current-password" />

                <x-input-error :messages="$errors->get('form.password')" class="mt-2" />
            </div>

            <div class="flex items-center justify-between mt-4">
                @if (Route::has('password.request'))
                    <a class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800" href="{{ route('password.request') }}" wire:navigate>
                        ¿Olvidaste tu contraseña?
                    </a>
                @endif

                <x-primary-button class="ms-3">
                    Ingresar
                </x-primary-button>
            </div>

            @if (Route::has('register'))
                <p class="mt-6 text-sm text-gray-600">
                    ¿Eres estudiante y no tienes cuenta?
                    <a class="underline hover:text-gray-900" href="{{ route('register') }}" wire:navigate>Regístrate</a>
                </p>
            @endif
        </form>
    @else
        {{-- Versión oficial: el botón de Microsoft se agrega al programar Entra ID (README, sección 18). --}}
        <p class="text-sm text-gray-600">
            El ingreso con correo y contraseña está desactivado. Ingresa con tu cuenta institucional de Microsoft.
        </p>
    @endif
</div>
