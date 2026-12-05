<?php

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    // En la demo local el registro hace el papel de Microsoft (Entra ID): pide los
    // mismos datos que entregará la cuenta institucional. En "Mi perfil" no se editan.
    public string $nombre = '';
    public string $apellido_paterno = '';
    public string $apellido_materno = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        // Livewire no pasa por TrimStrings, así que se recortan a mano.
        $this->nombre = trim($this->nombre);
        $this->apellido_paterno = trim($this->apellido_paterno);
        $this->apellido_materno = trim($this->apellido_materno);
        $this->email = mb_strtolower(trim($this->email));

        $validated = $this->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'apellido_paterno' => ['required', 'string', 'max:255'],
            // Opcional: hay personas con un solo apellido.
            'apellido_materno' => ['nullable', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                'ends_with:@estudiante.ipss.cl',
                'unique:'.Usuario::class,
            ],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], [
            'required' => 'Debes completar el campo :attribute.',
            'max' => 'El campo :attribute no puede tener más de :max caracteres.',
            'email.email' => 'Ingresa un correo válido.',
            'email.ends_with' => 'Debes utilizar tu correo institucional de estudiante (@estudiante.ipss.cl).',
            'email.unique' => 'Ya existe una cuenta con este correo.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            'password.confirmed' => 'La confirmación no coincide con la contraseña.',
        ], [
            'nombre' => 'nombres',
            'apellido_paterno' => 'apellido paterno',
            'apellido_materno' => 'apellido materno',
            'email' => 'correo institucional',
            'password' => 'contraseña',
        ]);

        $validated['password'] = Hash::make($validated['password']);

        $usuario = DB::transaction(function () use ($validated) {
            $rol = Rol::where('nombre', 'estudiante')->firstOrFail();

            $usuario = Usuario::create([
                'nombre' => $validated['nombre'],
                'apellido_paterno' => $validated['apellido_paterno'],
                'apellido_materno' => $validated['apellido_materno'] ?: null,
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            $usuario->roles()->attach($rol->id);

            return $usuario;
        });

        event(new Registered($usuario));

        Auth::login($usuario);

        $this->redirect(route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    <form wire:submit="register">
        <p class="mb-4 text-sm text-gray-600">
            Escribe tu nombre tal como aparece en tu cuenta institucional. Después no se podrá cambiar desde el sistema.
        </p>

        <!-- Nombres -->
        <div>
            <x-input-label for="nombre" value="Nombres" />
            <x-text-input wire:model="nombre" id="nombre" class="block mt-1 w-full" type="text" required autofocus autocomplete="given-name" />
            <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
        </div>

        <!-- Apellido paterno -->
        <div class="mt-4">
            <x-input-label for="apellido_paterno" value="Apellido paterno" />
            <x-text-input wire:model="apellido_paterno" id="apellido_paterno" class="block mt-1 w-full" type="text" required autocomplete="family-name" />
            <x-input-error :messages="$errors->get('apellido_paterno')" class="mt-2" />
        </div>

        <!-- Apellido materno -->
        <div class="mt-4">
            <x-input-label for="apellido_materno" value="Apellido materno (si tienes)" />
            <x-text-input wire:model="apellido_materno" id="apellido_materno" class="block mt-1 w-full" type="text" />
            <x-input-error :messages="$errors->get('apellido_materno')" class="mt-2" />
        </div>

        <!-- Correo institucional -->
        <div class="mt-4">
            <x-input-label for="email" value="Correo institucional" />
            <x-text-input wire:model="email" id="email" class="block mt-1 w-full" type="email" required autocomplete="username" placeholder="nombre.apellido@estudiante.ipss.cl" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Contraseña -->
        <div class="mt-4">
            <x-input-label for="password" value="Contraseña (mínimo 8 caracteres)" />

            <x-text-input wire:model="password" id="password" class="block mt-1 w-full"
                            type="password"
                            required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirmar contraseña -->
        <div class="mt-4">
            <x-input-label for="password_confirmation" value="Repite la contraseña" />

            <x-text-input wire:model="password_confirmation" id="password_confirmation" class="block mt-1 w-full"
                            type="password"
                            required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <a class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800" href="{{ route('login') }}" wire:navigate>
                ¿Ya tienes cuenta? Ingresa
            </a>

            <x-primary-button class="ms-4">
                Crear cuenta
            </x-primary-button>
        </div>
    </form>
</div>
