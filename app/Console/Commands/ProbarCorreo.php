<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Envía un correo de prueba con el servidor de MAIL_MAILER. Sirve para comprobar el correo con
 * Microsoft 365 el día del cambio, antes de abrir la plataforma: si falla, muestra el motivo
 * que da Microsoft (README, sección 18).
 */
class ProbarCorreo extends Command
{
    protected $signature = 'sgp:probar-correo {email : Correo que recibe la prueba}';

    protected $description = 'Envía un correo de prueba con el servidor de correo configurado (MAIL_MAILER)';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error("El correo «{$email}» no es válido.");

            return self::FAILURE;
        }

        $servidor = (string) config('mail.default');

        try {
            Mail::raw(
                'Este es un correo de prueba de '.config('app.name').'. Si llegó, la plataforma puede enviar sus avisos.',
                fn (Message $correo) => $correo->to($email)->subject('Correo de prueba - '.config('app.name')),
            );
        } catch (Throwable $error) {
            $this->error("No se pudo enviar con «{$servidor}»: {$error->getMessage()}");

            return self::FAILURE;
        }

        $this->info("Correo de prueba enviado a {$email} con «{$servidor}».");

        if ($servidor === 'log') {
            $this->line('Con MAIL_MAILER=log el correo no sale de la plataforma: quedó al final de storage/logs/laravel.log.');
        }

        return self::SUCCESS;
    }
}
