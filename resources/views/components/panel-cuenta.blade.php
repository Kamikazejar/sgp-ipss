{{--
    Recuadro "Cuenta" de las pantallas de edición (solo el administrador): desactivar,
    con confirmación, o reactivar. Ver App\Http\Controllers\AccountStatusController.
    $conserva: lo que la persona conserva mientras está desactivada.
--}}
@props(['persona', 'conserva'])

<div class="sgp-detail-panel">
    <h3>Cuenta</h3>

    @if ($persona->activo)
        <p class="sgp-nota">
            Desactivar la cuenta impide ingresar y recibir correos. No se borra nada:
            conserva {{ $conserva }}, y si la reactivas vuelve como estaba.
        </p>

        <button type="button" class="sgp-boton-peligro" x-data
                x-on:click="$dispatch('open-modal', 'desactivar-cuenta')">
            Desactivar cuenta
        </button>

        <x-modal name="desactivar-cuenta" maxWidth="md" focusable>
            <form method="POST" action="{{ route('admin.accounts.deactivate', $persona) }}" class="sgp-ventana">
                @csrf
                @method('PATCH')

                <h3>¿Desactivar la cuenta de {{ $persona->nombre_completo }}?</h3>
                <p class="sgp-ventana-descripcion">
                    No podrá ingresar ni recibirá correos. Si tiene una sesión abierta, se cerrará.
                    Puedes reactivarla cuando quieras.
                </p>

                <div class="sgp-ventana-acciones">
                    <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                    <button type="submit" class="sgp-boton-peligro">Desactivar</button>
                </div>
            </form>
        </x-modal>
    @else
        <p class="sgp-nota">La cuenta está desactivada: la persona no puede ingresar.</p>

        <form method="POST" action="{{ route('admin.accounts.reactivate', $persona) }}">
            @csrf
            @method('PATCH')
            <button type="submit" class="sgp-primary-button">Reactivar cuenta</button>
        </form>
    @endif
</div>
