<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Usuario;
use App\Support\AlcanceFuncionarios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Desactivar y reactivar cuentas: solo el administrador (gate administrar-sistema),
 * fijo en el código y no como casilla. Desactivar no borra nada: la persona no puede
 * ingresar (CuentaActiva cierra la sesión que tuviera abierta) y no recibe correos,
 * pero conserva sus roles, carreras y solicitudes. Al reactivarla vuelve como estaba.
 */
class AccountStatusController extends Controller
{
    public function deactivate(Request $request, Usuario $usuario): RedirectResponse
    {
        if ($usuario->is($request->user())) {
            throw ValidationException::withMessages(['cuenta' => 'No puedes desactivar tu propia cuenta.']);
        }

        if (! $usuario->activo) {
            return back()->with('cuenta_resultado', "La cuenta de {$usuario->nombre_completo} ya estaba desactivada.");
        }

        DB::transaction(function () use ($usuario) {
            if ($usuario->esAdministrador()) {
                AlcanceFuncionarios::exigirOtroAdministradorActivo($usuario, 'cuenta');
            }

            $usuario->update(['activo' => false]);

            BitacoraAuditoria::registrar('desactivar_cuenta', $usuario, ['correo' => $usuario->email]);
        });

        return back()->with('cuenta_resultado', "Se desactivó la cuenta de {$usuario->nombre_completo}: ya no puede ingresar. "
            .'No se borra nada: si la reactivas, vuelve como estaba.');
    }

    public function reactivate(Usuario $usuario): RedirectResponse
    {
        if ($usuario->activo) {
            return back()->with('cuenta_resultado', "La cuenta de {$usuario->nombre_completo} ya estaba activa.");
        }

        DB::transaction(function () use ($usuario) {
            $usuario->update(['activo' => true]);

            BitacoraAuditoria::registrar('reactivar_cuenta', $usuario, ['correo' => $usuario->email]);
        });

        return back()->with('cuenta_resultado', "Se reactivó la cuenta de {$usuario->nombre_completo}: ya puede ingresar de nuevo.");
    }
}
