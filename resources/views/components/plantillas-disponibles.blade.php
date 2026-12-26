{{-- Plantillas para descargar (ver App\View\Components\PlantillasDisponibles). --}}
<div class="sgp-card sgp-plantillas-card">

    <h3>› Plantillas y formatos</h3>

    <p>
        Formatos de la institución. Los que pide la inscripción
        se completan y se suben en PDF con tu solicitud.
    </p>

    <ul>
        @foreach ($tipos as $tipo)
            <li>
                <a href="{{ route('templates.download', $tipo) }}">
                    {{ $tipo->nombre }} ({{ $tipo->plantillaFormato() }}) ↓
                </a>

                @if ($tipo->plantilla_actualizada_en)
                    <span>Actualizada el {{ $tipo->plantilla_actualizada_en->format('d/m/Y') }}</span>
                @endif
            </li>
        @endforeach
    </ul>

</div>
