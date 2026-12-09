<?php

use App\Models\BitacoraAuditoria;
use App\Models\Region;
use App\Support\DatosEstudiante;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

/**
 * "Mi perfil": el estudiante corrige su teléfono y su domicilio. El RUT, el año de
 * ingreso y la carrera los corrige quien tenga la casilla estudiantes.editar (pantalla
 * "Estudiantes"). Cada cambio queda en la bitácora, igual que los de esa pantalla.
 */
new class extends Component
{
    public string $telefono = '';
    public string $direccion = '';
    public string $comuna_id = '';

    public function mount(): void
    {
        $estudiante = Auth::user()->estudiante;
        abort_if($estudiante === null, 403);

        $this->telefono = (string) $estudiante->telefono;
        $this->direccion = (string) $estudiante->direccion;
        $this->comuna_id = (string) $estudiante->comuna_id;
    }

    public function with(): array
    {
        return [
            'regiones' => Region::with(['comunas' => fn ($consulta) => $consulta->orderBy('nombre')])->orderBy('id')->get(),
        ];
    }

    public function guardar(): void
    {
        $estudiante = Auth::user()->estudiante;
        abort_if($estudiante === null, 403);

        $datos = $this->validate(
            Arr::only(DatosEstudiante::reglas($estudiante), DatosEstudiante::DE_CONTACTO),
            DatosEstudiante::mensajes(),
            DatosEstudiante::atributos(),
        );

        $antes = DatosEstudiante::legibles($estudiante);
        $estudiante->update($datos);
        $cambios = DatosEstudiante::cambios($antes, DatosEstudiante::legibles($estudiante->unsetRelation('comuna')));

        if ($cambios !== []) {
            BitacoraAuditoria::registrar('editar_estudiante', $estudiante, ['correo' => Auth::user()->email, ...$cambios]);
        }

        $this->dispatch('datos-de-contacto-guardados');
    }
}; ?>

<section class="sgp-mis-datos">
    <h4>Tus datos de contacto</h4>

    <p class="sgp-nota">
        Mantenlos al día: coordinación los usa para contactarte por tu práctica.
    </p>

    <form wire:submit="guardar">
        <div class="sgp-campos">
            <div class="sgp-campo">
                <label for="mis_datos_telefono">Teléfono</label>
                <input wire:model="telefono" value="{{ $telefono }}" id="mis_datos_telefono" type="tel" maxlength="20" placeholder="+56 9 1234 5678" required>
                @error('telefono')
                    <p class="sgp-ventana-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="sgp-campo sgp-campo-ancho">
                <label for="mis_datos_direccion">Dirección (domicilio)</label>
                <input wire:model="direccion" value="{{ $direccion }}" id="mis_datos_direccion" type="text" maxlength="255" placeholder="Calle, número, depto." required>
                @error('direccion')
                    <p class="sgp-ventana-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="sgp-campo">
                <label for="mis_datos_comuna">Comuna</label>
                <select wire:model="comuna_id" id="mis_datos_comuna" required>
                    @foreach ($regiones as $region)
                        <optgroup label="{{ $region->nombre }}">
                            @foreach ($region->comunas as $comuna)
                                <option value="{{ $comuna->id }}" @selected((string) $comuna->id === $comuna_id)>{{ $comuna->nombre }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                @error('comuna_id')
                    <p class="sgp-ventana-error">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="sgp-acciones-formulario">
            <button type="submit" class="sgp-primary-button">Guardar mis datos</button>

            <x-action-message on="datos-de-contacto-guardados" class="sgp-guardado">
                Datos guardados.
            </x-action-message>
        </div>
    </form>
</section>
