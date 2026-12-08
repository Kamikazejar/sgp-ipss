<?php

namespace App\View\Components;

use App\Models\TipoDocumento;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Tarjeta "Plantillas y formatos" del panel del estudiante: las plantillas que subió la
 * coordinación (TemplateController). No aparece si no hay ninguna.
 *
 *   <x-plantillas-disponibles />
 */
class PlantillasDisponibles extends Component
{
    /** @var Collection<int, TipoDocumento> */
    public Collection $tipos;

    public function __construct()
    {
        $this->tipos = TipoDocumento::conPlantilla()->orderBy('id')->get();
    }

    public function shouldRender(): bool
    {
        return $this->tipos->isNotEmpty();
    }

    public function render(): View
    {
        return view('components.plantillas-disponibles');
    }
}
