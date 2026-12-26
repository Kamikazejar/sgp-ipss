<?php

namespace App\Livewire\Forms;

use App\Http\Middleware\CuentaActiva;
use App\Models\Usuario;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Validate;
use Livewire\Form;

class LoginForm extends Form
{
    #[Validate('required|string|email', message: [
        'required' => 'Debes ingresar tu correo.',
        'email' => 'Ingresa un correo válido.',
    ])]
    public string $email = '';

    #[Validate('required|string', message: ['required' => 'Debes ingresar tu contraseña.'])]
    public string $password = '';

    /**
     * Ingresa con correo y contraseña. Una cuenta desactivada (usuarios.activo = false)
     * no entra aunque la contraseña sea correcta.
     *
     * No hay "Recordarme": la tabla usuarios no tiene remember_token.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $desactivada = false;

        // La condición solo se evalúa si el correo y la contraseña son correctos,
        // así que el aviso de cuenta desactivada no revela qué correos existen.
        $ingreso = Auth::attemptWhen(
            $this->only(['email', 'password']),
            function (Usuario $usuario) use (&$desactivada): bool {
                $desactivada = ! $usuario->activo;

                return $usuario->activo;
            },
        );

        if (! $ingreso) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'form.email' => $desactivada
                    ? CuentaActiva::MENSAJE
                    : 'El correo o la contraseña no son correctos.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'form.email' => 'Demasiados intentos. Vuelve a intentarlo en '.$seconds.' segundos.',
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
}
