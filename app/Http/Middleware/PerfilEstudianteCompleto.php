<?php

namespace App\Http\Middleware;

use App\Models\Rol;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Segundo paso del registro: un estudiante sin ficha en `estudiantes`, o con una ficha
 * básica (creada desde la lista del Taller, sin datos de contacto), no puede usar las
 * pantallas del estudiante hasta completar su perfil (rut, carrera, teléfono, año de ingreso).
 */
class PerfilEstudianteCompleto
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        // Se consulta cada vez (no la relación ya cargada): la ficha pudo completarse en esta misma sesión.
        if ($usuario && $usuario->tieneRol(Rol::ESTUDIANTE) && ! $usuario->estudiante()->first()?->perfilCompleto()) {
            return redirect()->route('student.complete-profile');
        }

        return $next($request);
    }
}
