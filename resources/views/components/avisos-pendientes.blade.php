{{-- Avisos nuevos del usuario (ver App\View\Components\AvisosPendientes). --}}
<section class="sgp-avisos" aria-labelledby="titulo-avisos">
    <h3 id="titulo-avisos">
        {{ $avisos->count() === 1 ? 'Tienes 1 aviso nuevo' : 'Tienes '.$avisos->count().' avisos nuevos' }}
    </h3>

    <ul>
        @foreach ($avisos as $aviso)
            <li>
                {{-- Con mensaje del revisor, directo a las observaciones. --}}
                <a href="{{ route('student.practices.show', $aviso->solicitud_id).($aviso->tipo === \App\Models\Notificacion::TIPO_OBSERVACION ? '#observaciones' : '') }}">
                    {{ $aviso->asunto }} →
                </a>
                <span>{{ $aviso->created_at->format('d/m/Y H:i') }}</span>
            </li>
        @endforeach
    </ul>
</section>
