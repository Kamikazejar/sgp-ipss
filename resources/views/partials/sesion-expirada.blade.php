{{--
    Sesión expirada en un componente Livewire (inicio de sesión, completar perfil, Mi perfil...):
    el servidor responde 419. En vez del aviso en inglés de Livewire ("This page has expired"),
    se va al inicio de sesión con el aviso en español (ruta session.expired). Los formularios
    normales los maneja bootstrap/app.php. Debe cargarse antes que el script de Livewire.
--}}
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                if (status === 419) {
                    preventDefault();
                    window.location.href = @js(route('session.expired'));
                }
            });
        });
    });
</script>
