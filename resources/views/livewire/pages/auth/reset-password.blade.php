<?php

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Pantalla del enlace que llega por correo. Solo existe con INGRESO_LOCAL=true.
 */
new #[Layout('layouts.guest')] class extends Component
{
    #[Locked]
    public string $token = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;

        $this->email = request()->string('email');
    }

    public function resetPassword(): void
    {
        $this->email = mb_strtolower(trim($this->email));

        $this->validate([
            'token' => ['required'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], [
            'required' => 'Debes completar el campo :attribute.',
            'email.email' => 'Ingresa un correo válido.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            'password.confirmed' => 'La confirmación no coincide con la contraseña.',
        ], [
            'email' => 'correo institucional',
            'password' => 'nueva contraseña',
        ]);

        // La tabla usuarios no tiene remember_token: solo se cambia la contraseña.
        $status = Password::reset(
            $this->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) {
                $user->forceFill([
                    'password' => Hash::make($this->password),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status != Password::PASSWORD_RESET) {
            // Enlace vencido, usado o de otro correo: el mismo mensaje para no
            // revelar si el correo está registrado.
            $this->addError('email', 'El enlace no es válido o ya venció. Revisa el correo o pide un enlace nuevo.');

            return;
        }

        Session::flash('status', 'Tu contraseña se cambió. Ya puedes ingresar con ella.');

        $this->redirectRoute('login', navigate: true);
    }
}; ?>

<div>
    <form wire:submit="resetPassword">
        <!-- Correo -->
        <div>
            <x-input-label for="email" value="Correo institucional" />
            <x-text-input wire:model="email" id="email" class="block mt-1 w-full" type="email" name="email" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Nueva contraseña -->
        <div class="mt-4">
            <x-input-label for="password" value="Nueva contraseña (mínimo 8 caracteres)" />
            <x-text-input wire:model="password" id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Repetir contraseña -->
        <div class="mt-4">
            <x-input-label for="password_confirmation" value="Repite la nueva contraseña" />

            <x-text-input wire:model="password_confirmation" id="password_confirmation" class="block mt-1 w-full"
                          type="password"
                          name="password_confirmation" required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                Guardar contraseña
            </x-primary-button>
        </div>
    </form>
</div>
