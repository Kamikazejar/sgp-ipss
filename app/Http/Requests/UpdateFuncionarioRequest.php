<?php

namespace App\Http\Requests;

use App\Models\Usuario;
use Illuminate\Validation\Rules\Password;

/**
 * Edición de un funcionario: roles y carreras y, mientras nunca haya ingresado, su nombre y
 * su contraseña inicial. Antes de validar: a quien no ve, 404; a quien no puede cambiar, 403.
 */
class UpdateFuncionarioRequest extends FuncionarioRequest
{
    public function funcionario(): Usuario
    {
        return $this->route('funcionario');
    }

    protected function prepareForValidation(): void
    {
        $this->alcance()->exigirEditable($this->funcionario());

        $this->funcionario()->load(['roles', 'carrerasACargo']);
    }

    /** Mientras nunca haya ingresado, el formulario trae su nombre para corregirlo. */
    public function nombreEditable(): bool
    {
        return $this->funcionario()->nuncaHaIngresado() && $this->has('nombre');
    }

    public function cambiaContrasena(): bool
    {
        return $this->funcionario()->nuncaHaIngresado() && config('sgp.ingreso_local') && filled($this->input('password'));
    }

    /** Si también está a cargo de carreras ajenas, sus roles no se tocan: también valen allí. */
    public function cambiaRoles(): bool
    {
        return $this->alcance()->puedeCambiarRoles($this->funcionario());
    }

    public function rules(): array
    {
        return [
            ...($this->nombreEditable() ? $this->reglasDelNombre(exigirApellido: filled($this->funcionario()->apellido_paterno)) : []),
            ...$this->reglasDeRolesYCarreras(exigirRoles: false, conRoles: $this->cambiaRoles()),
            'password' => $this->cambiaContrasena() ? ['string', 'confirmed', Password::defaults()] : ['exclude'],
        ];
    }
}
