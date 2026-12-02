<?php

use App\Models\Carrera;
use App\Models\Region;
use App\Models\Estudiante;
use App\Rules\RutChileno;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public string $rut = '';
    public string $carrera_id = '';
    public string $telefono = '';
    public string $direccion = '';
    public string $comuna_id = '';
    public string $anio_ingreso = '';
    public bool $trabaja_en_area = false;

    /**
     * Si el perfil ya está completo, no hay nada que hacer aquí.
     */
    public function mount(): void
    {
        if (Auth::user()->estudiante()->exists()) {
            $this->redirectRoute('student.dashboard', navigate: true);
        }
    }

    public function with(): array
    {
        return [
            'carreras' => Carrera::where('activa', true)->orderBy('nombre')->get(['id', 'nombre']),
            'regiones' => Region::with(['comunas' => fn ($query) => $query->orderBy('nombre')])->orderBy('id')->get(),
        ];
    }

    /**
     * Crea la fila en `estudiantes` para el usuario autenticado.
     */
    public function guardar(): void
    {
        $this->rut = RutChileno::normalizar($this->rut);

        $validated = $this->validate([
            'rut' => ['required', 'string', 'max:12', new RutChileno, Rule::unique('estudiantes', 'rut')],
            'carrera_id' => ['required', 'integer', Rule::exists('carreras', 'id')->where('activa', true)],
            'telefono' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'],
            'direccion' => ['required', 'string', 'max:255'],
            'comuna_id' => ['required', 'integer', Rule::exists('comunas', 'id')],
            'anio_ingreso' => ['required', 'integer', 'min:1990', 'max:'.now()->year],
            'trabaja_en_area' => ['boolean'],
        ], [
            'required' => 'Debes completar el campo :attribute.',
            'rut.unique' => 'Este RUT ya está registrado por otro estudiante.',
            'carrera_id.exists' => 'Selecciona una carrera de la lista.',
            'comuna_id.exists' => 'Selecciona una comuna de la lista.',
            'telefono.regex' => 'Ingresa solo números (puedes anteponer +56), entre 8 y 19 dígitos.',
            'anio_ingreso.integer' => 'El año de ingreso debe ser un número.',
            'anio_ingreso.min' => 'El año de ingreso no puede ser anterior a :min.',
            'anio_ingreso.max' => 'El año de ingreso no puede ser posterior a :max.',
        ], [
            'rut' => 'RUT',
            'carrera_id' => 'carrera',
            'telefono' => 'teléfono',
            'direccion' => 'dirección',
            'comuna_id' => 'comuna',
            'anio_ingreso' => 'año de ingreso',
        ]);

        Estudiante::create([
            ...$validated,
            'usuario_id' => Auth::id(),
        ]);

        $this->redirectRoute('student.dashboard', navigate: true);
    }
}; ?>

<div class="py-12">
    <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
            <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200">
                Completa tu perfil de estudiante
            </h2>
            <p class="mt-1 mb-6 text-sm text-gray-600 dark:text-gray-400">
                Necesitamos tus datos académicos antes de que puedas crear una solicitud de práctica.
            </p>

            <form wire:submit="guardar">
                <!-- RUT -->
                <div>
                    <x-input-label for="rut" value="RUT" />
                    <x-text-input wire:model="rut" id="rut" class="block mt-1 w-full" type="text" placeholder="12.345.678-5" required autofocus />
                    <x-input-error :messages="$errors->get('rut')" class="mt-2" />
                </div>

                <!-- Carrera -->
                <div class="mt-4">
                    <x-input-label for="carrera_id" value="Carrera" />
                    <select wire:model="carrera_id" id="carrera_id" required
                            class="block mt-1 w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="">Selecciona tu carrera</option>
                        @foreach ($carreras as $carrera)
                            <option value="{{ $carrera->id }}">{{ $carrera->nombre }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('carrera_id')" class="mt-2" />
                </div>

                <!-- Año de ingreso -->
                <div class="mt-4">
                    <x-input-label for="anio_ingreso" value="Año de ingreso" />
                    <x-text-input wire:model="anio_ingreso" id="anio_ingreso" class="block mt-1 w-full" type="number" min="1990" max="{{ now()->year }}" placeholder="{{ now()->year }}" required />
                    <x-input-error :messages="$errors->get('anio_ingreso')" class="mt-2" />
                </div>

                <!-- Teléfono -->
                <div class="mt-4">
                    <x-input-label for="telefono" value="Teléfono" />
                    <x-text-input wire:model="telefono" id="telefono" class="block mt-1 w-full" type="tel" placeholder="+56 9 1234 5678" required />
                    <x-input-error :messages="$errors->get('telefono')" class="mt-2" />
                </div>

                <!-- Domicilio -->
                <div class="mt-4">
                    <x-input-label for="direccion" value="Dirección (domicilio)" />
                    <x-text-input wire:model="direccion" id="direccion" class="block mt-1 w-full" type="text" placeholder="Calle, número, depto." required />
                    <x-input-error :messages="$errors->get('direccion')" class="mt-2" />
                </div>

                <div class="mt-4">
                    <x-input-label for="comuna_id" value="Comuna" />
                    <select wire:model="comuna_id" id="comuna_id" required
                            class="block mt-1 w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="">Selecciona tu comuna</option>
                        @foreach ($regiones as $region)
                            <optgroup label="{{ $region->nombre }}">
                                @foreach ($region->comunas as $comuna)
                                    <option value="{{ $comuna->id }}">{{ $comuna->nombre }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('comuna_id')" class="mt-2" />
                </div>

                <!-- Trabaja en el área -->
                <div class="block mt-4">
                    <label for="trabaja_en_area" class="inline-flex items-center">
                        <input wire:model="trabaja_en_area" id="trabaja_en_area" type="checkbox" class="rounded dark:bg-gray-900 border-gray-300 dark:border-gray-700 text-indigo-600 shadow-sm focus:ring-indigo-500 dark:focus:ring-indigo-600 dark:focus:ring-offset-gray-800">
                        <span class="ms-2 text-sm text-gray-600 dark:text-gray-400">Trabajo actualmente en el área de mi carrera</span>
                    </label>
                </div>

                <div class="flex items-center justify-end mt-6">
                    <x-primary-button>
                        Guardar y continuar
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>
</div>
