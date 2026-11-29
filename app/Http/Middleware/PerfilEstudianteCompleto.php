<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Segundo paso del registro: un estudiante sin ficha en `estudiantes`
 * no puede usar las pantallas del estudiante hasta completar su perfil
 * (rut, carrera, teléfono, año de ingreso).
 */
class PerfilEstudianteCompleto
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && $usuario->tieneRol('estudiante') && ! $usuario->estudiante()->exists()) {
            return redirect()->route('student.complete-profile');
        }

        return $next($request);
    }
}
