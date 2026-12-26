<?php

namespace App\Http\Requests;

use App\Models\Usuario;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Registro de un funcionario: correo institucional, nombre, roles, carreras y, solo con
 * INGRESO_LOCAL=true, la contraseña inicial (con Microsoft no se usa).
 */
class StoreFuncionarioRequest extends FuncionarioRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255', 'ends_with:'.Usuario::DOMINIO_FUNCIONARIOS, Rule::unique('usuarios', 'email')],
            ...$this->reglasDelNombre(),
            ...$this->reglasDeRolesYCarreras(exigirRoles: true),
            'password' => config('sgp.ingreso_local') ? ['required', 'string', 'confirmed', Password::defaults()] : ['exclude'],
        ];
    }
}
