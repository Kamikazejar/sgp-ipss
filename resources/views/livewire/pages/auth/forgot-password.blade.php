<?php

use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * "¿Olvidaste tu contraseña?". Solo existe con INGRESO_LOCAL=true (routes/auth.php).
 * En la demo el correo no se envía: queda escrito en storage/logs/laravel.log (MAIL_MAILER=log).
 */
new #[Layout('layouts.guest')] class extends Component
{
    public string $email = '';

    public function sendPasswordResetLink(): void
    {
        $this->email = mb_strtolower(trim($this->email));

        $this->validate([
            'email' => ['required', 'string', 'email'],
        ], [
            'email.required' => 'Debes ingresar tu correo.',
            'email.email' => 'Ingresa un correo válido.',
        ]);

        Password::sendResetLink($this->only('email'));

        // Siempre el mismo mensaje, exista o no la cuenta (y aunque se haya pedido
        // otro enlace hace menos de un minuto): así nadie puede averiguar qué
        // correos están registrados.
        $this->reset('email');

        session()->flash('status', 'Si el correo está registrado, te enviamos un enlace para crear una nueva contraseña. Revisa tu bandeja de entrada.');
    }
}; ?>

<div>
    <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
        Escribe tu correo institucional y te enviaremos un enlace para crear una nueva contraseña.
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form wire:submit="sendPasswordResetLink">
        <!-- Correo -->
        <div>
            <x-input-label for="email" value="Correo institucional" />
            <x-text-input wire:model="email" id="email" class="block mt-1 w-full" type="email" name="email" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between mt-4">
            <a class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800" href="{{ route('login') }}" wire:navigate>
                Volver a ingresar
            </a>

            <x-primary-button>
                Enviar enlace
            </x-primary-button>
        </div>
    </form>
</div>
