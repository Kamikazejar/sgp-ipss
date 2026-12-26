<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión de una cuenta desactivada (usuarios.activo = false).
 *
 * El login ya no deja entrar a esas cuentas (LoginForm). Esto cubre a quien
 * tenía la sesión abierta cuando lo desactivaron: en su siguiente clic sale.
 */
class CuentaActiva
{
    public const MENSAJE = 'Esta cuenta está desactivada. Si crees que es un error, comunícate con la coordinación de tu carrera.';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && ! $usuario->activo) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('cuenta_desactivada', self::MENSAJE);
        }

        return $next($request);
    }
}
