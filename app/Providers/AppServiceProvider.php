<?php

namespace App\Providers;

use App\Mail\Transport\MicrosoftGraphTransport;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Paneles. Ser estudiante es una identidad (tiene ficha y solicitudes propias),
        // no un permiso: por eso este acceso va por rol y el administrador no lo recibe.
        Gate::define('access-student-panel', function (Usuario $usuario): bool {
            return $usuario->tieneRol(Rol::ESTUDIANTE);
        });

        // Panel de director, coordinador y administrador. Lo que ve cada uno dentro
        // depende de sus permisos.
        Gate::define('access-staff-panel', function (Usuario $usuario): bool {
            return $usuario->esFuncionario();
        });

        // Funciones solo del administrador (soporte), fijas en el código y no como casillas:
        // así nadie puede darse a sí mismo más acceso. La pantalla de roles y permisos, y
        // desactivar o reactivar cuentas.
        Gate::define('administrar-sistema', fn (Usuario $usuario): bool => $usuario->esAdministrador());

        // Un gate por permiso, con el mismo nombre: can:solicitudes.ver, @can('solicitudes.ver').
        foreach (array_keys(Permiso::CATALOGO) as $permiso) {
            Gate::define($permiso, fn (Usuario $usuario): bool => $usuario->tienePermiso($permiso));
        }

        // Último ingreso, con contraseña o (más adelante) con Microsoft. Mientras una cuenta
        // nunca se haya usado, se puede corregir su nombre (Usuario::nuncaHaIngresado).
        // Sin tocar updated_at: entrar no es modificar la cuenta.
        Event::listen(Login::class, function (Login $ingreso): void {
            if ($ingreso->user instanceof Usuario) {
                Usuario::withoutTimestamps(
                    fn () => $ingreso->user->forceFill(['ultimo_acceso' => now()])->saveQuietly()
                );
            }
        });

        // Correo con Microsoft 365 por Microsoft Graph (README, sección 18). Apagado: el
        // transporte se crea solo si MAIL_MAILER=microsoft-graph (config/mail.php).
        Mail::extend('microsoft-graph', fn (array $config): MicrosoftGraphTransport => new MicrosoftGraphTransport(
            tenantId: (string) ($config['tenant_id'] ?? ''),
            clientId: (string) ($config['client_id'] ?? ''),
            clientSecret: (string) ($config['client_secret'] ?? ''),
        ));

        // Correo de "¿Olvidaste tu contraseña?" en español. Solo existe con INGRESO_LOCAL=true.
        ResetPassword::toMailUsing(function (Usuario $usuario, string $token): MailMessage {
            $enlace = route('password.reset', [
                'token' => $token,
                'email' => $usuario->getEmailForPasswordReset(),
            ]);

            return (new MailMessage)
                ->subject('Crea una nueva contraseña - '.config('app.name'))
                ->greeting('Hola, '.$usuario->nombre)
                ->line('Recibimos una solicitud para crear una nueva contraseña para tu cuenta.')
                ->action('Crear nueva contraseña', $enlace)
                ->line('El enlace vence en '.config('auth.passwords.users.expire').' minutos.')
                ->line('Si no pediste este cambio, ignora este correo: tu contraseña sigue igual.')
                ->salutation('Saludos, '.config('app.name'));
        });
    }
}
