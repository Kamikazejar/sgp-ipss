<?php

use App\Models\Carrera;
use App\Models\Region;
use App\Models\Estudiante;
use App\Rules\RutChileno;
use App\Support\DatosEstudiante;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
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
     * La carrera decide qué directores y coordinadores ven las solicitudes, así que
     * se confirma en una ventana antes de guardar. Solo el servidor la marca.
     */
    #[Locked]
    public bool $carreraConfirmada = false;

    /** Coordinación lo registró desde la lista del Taller (HU-05): ya tiene RUT y carrera, faltan sus datos de contacto. */
    #[Locked]
    public bool $fichaBasica = false;

    /**
     * Si el perfil ya está completo, no hay nada que hacer aquí. Si es una ficha básica,
     * el formulario parte con lo que cargó Coordinación (la carrera ya está confirmada).
     */
    public function mount(): void
    {
        $ficha = Auth::user()->estudiante;

        if ($ficha?->perfilCompleto()) {
            $this->redirectRoute('student.dashboard', navigate: true);

            return;
        }

        if ($ficha) {
            $this->fichaBasica = true;
            $this->carreraConfirmada = true;
            $this->rut = $ficha->rut;
            $this->carrera_id = (string) $ficha->carrera_id;
            $this->telefono = (string) $ficha->telefono;
            $this->direccion = (string) $ficha->direccion;
            $this->comuna_id = (string) $ficha->comuna_id;
            $this->anio_ingreso = (string) $ficha->anio_ingreso;
        }
    }

    public function with(): array
    {
        $carreras = Carrera::where('activa', true)->orderBy('nombre')->get(['id', 'nombre']);

        return [
            'carreras' => $carreras,
            'carreraElegida' => $carreras->firstWhere('id', (int) $this->carrera_id)?->nombre,
            'regiones' => Region::with(['comunas' => fn ($query) => $query->orderBy('nombre')])->orderBy('id')->get(),
        ];
    }

    /**
     * Si cambia la carrera, hay que volver a confirmarla.
     */
    public function updatedCarreraId(): void
    {
        $this->carreraConfirmada = false;
    }

    /**
     * "Sí, es mi carrera" en la ventana de confirmación.
     */
    public function confirmarCarrera(): void
    {
        $this->carreraConfirmada = true;
        $this->guardar();
    }

    /**
     * Crea la fila en `estudiantes` para el usuario autenticado (o completa su ficha
     * básica). Con los datos válidos, la primera vez solo abre la ventana para confirmar
     * la carrera.
     */
    public function guardar(): void
    {
        $this->rut = RutChileno::normalizar($this->rut);
        $ficha = Auth::user()->estudiante;

        $validated = $this->validate(DatosEstudiante::reglas($ficha), DatosEstudiante::mensajes(), DatosEstudiante::atributos());

        if (! $this->carreraConfirmada) {
            $this->dispatch('open-modal', 'confirmar-carrera');

            return;
        }

        $ficha
            ? $ficha->update($validated)
            : Estudiante::create([...$validated, 'usuario_id' => Auth::id()]);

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
                @if ($fichaBasica)
                    Coordinación te inscribió en el Taller de Integración con tu RUT y tu carrera. Completa tus datos de
                    contacto para entrar a la plataforma.
                @else
                    Necesitamos tus datos académicos antes de que puedas crear una solicitud de práctica.
                @endif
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
                    <select wire:model="carrera_id" id="carrera_id" required aria-describedby="carrera-aviso"
                            class="block mt-1 w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="">Selecciona tu carrera</option>
                        @foreach ($carreras as $carrera)
                            <option value="{{ $carrera->id }}">{{ $carrera->nombre }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('carrera_id')" class="mt-2" />
                    <p id="carrera-aviso" class="sgp-advertencia">
                        <strong>Elige con cuidado: es un dato muy importante.</strong>
                        Tus solicitudes de práctica las revisan los directores y coordinadores de la carrera que elijas.
                        Si eliges una que no es la tuya, ellos no verán tus solicitudes.
                    </p>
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

    <x-modal name="confirmar-carrera" maxWidth="md" focusable>
        <div class="sgp-ventana">
            <h3>¿Esta es tu carrera?</h3>
            <p class="sgp-carrera-elegida">{{ $carreraElegida }}</p>
            <p class="sgp-ventana-descripcion">
                Revísala antes de seguir. Tus solicitudes de práctica las revisan los directores y
                coordinadores de esta carrera: si no es la tuya, ellos no verán tus solicitudes.
                Después no podrás cambiarla tú; tendrás que pedírselo a coordinación.
            </p>

            <div class="sgp-ventana-acciones">
                <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">No, quiero corregirla</button>
                <button type="button" class="sgp-primary-button" wire:click="confirmarCarrera" x-on:click="$dispatch('close')">
                    Sí, es mi carrera
                </button>
            </div>
        </div>
    </x-modal>
</div>
