<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Component;

new class extends Component
{
    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Cambia la contraseña del usuario autenticado. Es TEMPORAL: solo sirve para
     * el login local de la demo. profile.blade.php la muestra solo si el usuario
     * tiene contraseña (Usuario::tieneContrasenaLocal) y si INGRESO_LOCAL=true
     * (config/sgp.php). Ver README, "Paso a Microsoft".
     */
    public function updatePassword(): void
    {
        abort_unless(config('sgp.ingreso_local'), 404);

        try {
            $validated = $this->validate([
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            ], [
                'required' => 'Debes completar el campo :attribute.',
                'current_password.current_password' => 'La contraseña actual no es correcta.',
                'password.min' => 'La nueva contraseña debe tener al menos :min caracteres.',
                'password.confirmed' => 'La confirmación no coincide con la nueva contraseña.',
            ], [
                'current_password' => 'contraseña actual',
                'password' => 'nueva contraseña',
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->dispatch('password-updated');
    }
}; ?>

<section>
    <h3>Cambiar contraseña</h3>

    <p class="mb-5 text-sm text-gray-600">
        Usa una contraseña de al menos 8 caracteres que no uses en otros sitios.
    </p>

    <form wire:submit="updatePassword" class="grid grid-cols-1 gap-5 md:grid-cols-2">
        <div class="md:col-span-2">
            <label for="update_password_current_password" class="mb-2 block text-sm font-medium text-gray-700">Contraseña actual</label>
            <input wire:model="current_password" id="update_password_current_password" type="password" autocomplete="current-password"
                   class="w-full rounded-md border-gray-300 bg-white text-gray-900 md:w-1/2">
            @error('current_password')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="update_password_password" class="mb-2 block text-sm font-medium text-gray-700">Nueva contraseña</label>
            <input wire:model="password" id="update_password_password" type="password" autocomplete="new-password"
                   class="w-full rounded-md border-gray-300 bg-white text-gray-900">
            @error('password')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="update_password_password_confirmation" class="mb-2 block text-sm font-medium text-gray-700">Repite la nueva contraseña</label>
            <input wire:model="password_confirmation" id="update_password_password_confirmation" type="password" autocomplete="new-password"
                   class="w-full rounded-md border-gray-300 bg-white text-gray-900">
        </div>

        <div class="flex items-center gap-4 md:col-span-2">
            <button type="submit" class="sgp-primary-button">Cambiar contraseña</button>

            <x-action-message on="password-updated">
                Contraseña actualizada.
            </x-action-message>
        </div>
    </form>
</section>
