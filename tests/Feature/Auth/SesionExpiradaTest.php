<?php

use App\Models\Rol;
use Database\Seeders\RoleSeeder;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

/*
| RNF_02: la sesión se cierra tras 30 minutos sin actividad (config/session.php), como máximo,
| diga lo que diga el .env. Mientras la persona trabaja en una página abierta, la sesión se
| mantiene viva; sin actividad, una ventana avisa 2 minutos antes (partials/sesion-activa).
| Al volver, llega al inicio de sesión con un aviso en español, en vez de la página
| "Page Expired" o del aviso en inglés de Livewire.
*/

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    config(['session.lifetime' => 30]);

    // Un formulario enviado con la sesión vencida: el token CSRF ya no vale.
    Route::middleware('web')->post('/_prueba/formulario-vencido', fn () => throw new TokenMismatchException);
});

/** Los minutos de sesión que resultan de config/session.php con ese SESSION_LIFETIME en el .env. */
function minutosDeSesionCon(?string $valor): int
{
    $antes = [$_SERVER['SESSION_LIFETIME'] ?? null, $_ENV['SESSION_LIFETIME'] ?? null, getenv('SESSION_LIFETIME')];

    try {
        if ($valor === null) {
            unset($_SERVER['SESSION_LIFETIME'], $_ENV['SESSION_LIFETIME']);
            putenv('SESSION_LIFETIME');
        } else {
            $_SERVER['SESSION_LIFETIME'] = $_ENV['SESSION_LIFETIME'] = $valor;
            putenv("SESSION_LIFETIME={$valor}");
        }

        return (require config_path('session.php'))['lifetime'];
    } finally {
        [$servidor, $entorno, $proceso] = $antes;
        unset($_SERVER['SESSION_LIFETIME'], $_ENV['SESSION_LIFETIME']);
        if ($servidor !== null) {
            $_SERVER['SESSION_LIFETIME'] = $servidor;
        }
        if ($entorno !== null) {
            $_ENV['SESSION_LIFETIME'] = $entorno;
        }
        putenv($proceso === false ? 'SESSION_LIFETIME' : "SESSION_LIFETIME={$proceso}");
    }
}

test('la sesión dura 30 minutos como máximo, aunque el .env diga otra cosa', function (?string $enElEnv, int $minutos) {
    expect(minutosDeSesionCon($enElEnv))->toBe($minutos);
})->with([
    'sin SESSION_LIFETIME' => [null, 30],
    'SESSION_LIFETIME=30' => ['30', 30],
    'un .env antiguo con 120' => ['120', 30],
    'más corta, para probar el aviso' => ['2', 2],
    'vacío' => ['', 30],
    'cero' => ['0', 30],
]);

test('el .env.example trae 30 minutos', function () {
    expect(file_get_contents(base_path('.env.example')))->toContain("SESSION_LIFETIME=30\n");
});

test('un formulario enviado con la sesión vencida lleva al inicio de sesión con un aviso', function () {
    $this->post('/_prueba/formulario-vencido')->assertRedirect(route('session.expired'));

    $this->followingRedirects()
        ->post('/_prueba/formulario-vencido')
        ->assertOk()
        ->assertSee('Tu sesión se cerró tras 30 minutos sin actividad. Ingresa de nuevo.')
        ->assertDontSee('Page Expired');
});

test('Livewire recibe el 419 y lo maneja en el navegador', function () {
    $this->post('/_prueba/formulario-vencido', [], ['X-Livewire' => 'true'])->assertStatus(419);
    $this->postJson('/_prueba/formulario-vencido')->assertStatus(419);

    // El inicio de sesión trae el script que lleva al aviso en español.
    $this->get(route('login'))
        ->assertOk()
        ->assertSee("Livewire.hook('request'", false)
        ->assertSee('sesion-expirada', false);
});

test('si la sesión sigue abierta, el aviso no aplica y vuelve al panel', function () {
    $this->actingAs(usuarioConRol(Rol::DIRECTOR))
        ->get(route('session.expired'))
        ->assertRedirect(route('dashboard'));
});

test('mantener la sesión responde sin contenido a quien tiene la sesión abierta', function () {
    $this->actingAs(usuarioConRol(Rol::DIRECTOR))
        ->get(route('session.keep-alive'))
        ->assertNoContent();

    // También al estudiante que aún completa su perfil: es justo quien llena un formulario.
    $this->actingAs(usuarioConRol(Rol::ESTUDIANTE))
        ->get(route('session.keep-alive'))
        ->assertNoContent();
});

test('mantener la sesión no abre una sesión cerrada', function () {
    $this->get(route('session.keep-alive'))->assertRedirect(route('login'));
    $this->getJson(route('session.keep-alive'))->assertUnauthorized();
});

test('con la sesión abierta, las páginas traen la ventana "¿Sigues ahí?" con los minutos configurados', function () {
    config(['session.lifetime' => 2]);

    $this->actingAs(usuarioConRol(Rol::DIRECTOR))
        ->get(route('staff.dashboard'))
        ->assertOk()
        ->assertSee("Alpine.data('sesionActiva'", false)
        ->assertSee('const duracion = 2 * 60;', false)
        ->assertSee('sesion\/mantener', false)
        ->assertSee('¿Sigues ahí?')
        ->assertSee('Seguir conectado');
});

test('sin sesión, el inicio de sesión no trae la ventana', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee("Alpine.data('sesionActiva'", false)
        ->assertDontSee('¿Sigues ahí?');
});
