<?php

namespace App\Http\Requests;

use App\Models\Rol;
use App\Models\Usuario;
use App\Support\AlcanceFuncionarios;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formulario de «Funcionarios» (StaffMemberController): registro y edición. Los roles y las
 * carreras que se pueden marcar los decide App\Support\AlcanceFuncionarios: lo que quien edita
 * no puede asignar no se acepta.
 */
abstract class FuncionarioRequest extends FormRequest
{
    private const NO_ASIGNABLE = 'Marcaste algo que no puedes asignar. Recarga la página e inténtalo de nuevo.';

    private ?AlcanceFuncionarios $alcance = null;

    public function authorize(): bool
    {
        return true; // La ruta ya exige la casilla funcionarios.gestionar.
    }

    public function alcance(): AlcanceFuncionarios
    {
        return $this->alcance ??= new AlcanceFuncionarios($this->user());
    }

    public function messages(): array
    {
        return [
            'required' => 'Completa el campo :attribute.',
            'max' => 'El campo :attribute no puede tener más de :max caracteres.',
            'email.email' => 'Escribe un correo válido.',
            'email.ends_with' => 'Usa el correo institucional de funcionario, que termina en '.Usuario::DOMINIO_FUNCIONARIOS
                .'. Los correos @estudiante.ipss.cl son de estudiantes.',
            'email.unique' => $this->alcance()->esAdministrador()
                ? 'Ya existe una cuenta con este correo. Búscala en la lista (también entre las desactivadas) para editarla.'
                : 'Ya existe una cuenta con este correo. Si no aparece en tu lista, está a cargo de otras carreras: pídele a Administración que le asigne las tuyas.',
            'roles.required' => 'Marca al menos un rol.',
            'carreras.required' => 'Marca al menos una carrera: sin carreras no verá ninguna solicitud.',
            'roles.array' => self::NO_ASIGNABLE,
            'roles.*.integer' => self::NO_ASIGNABLE,
            'roles.*.in' => self::NO_ASIGNABLE,
            'carreras.array' => self::NO_ASIGNABLE,
            'carreras.*.integer' => self::NO_ASIGNABLE,
            'carreras.*.in' => self::NO_ASIGNABLE,
            'password.required' => 'Escribe una contraseña inicial.',
            'password.confirmed' => 'La confirmación no coincide con la contraseña.',
            'password.min' => 'La contraseña debe tener al menos :min caracteres.',
        ];
    }

    public function attributes(): array
    {
        return [
            'email' => 'correo institucional',
            'nombre' => 'nombres',
            'apellido_paterno' => 'apellido paterno',
            'apellido_materno' => 'apellido materno',
            'password' => 'contraseña inicial',
        ];
    }

    /**
     * Al registrar se exige el apellido paterno. Al editar, solo si la cuenta ya lo tenía:
     * las cuentas de demostración y las creadas con sgp:admin pueden no tenerlo.
     */
    protected function reglasDelNombre(bool $exigirApellido = true): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'apellido_paterno' => [$exigirApellido ? 'required' : 'nullable', 'string', 'max:255'],
            // Opcional: hay personas con un solo apellido.
            'apellido_materno' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Con $conRoles = false, los roles que lleguen se ignoran (la persona los conserva). */
    protected function reglasDeRolesYCarreras(bool $exigirRoles, bool $conRoles = true): array
    {
        $alcance = $this->alcance();
        $idAdministrador = $alcance->rolesAsignables()->firstWhere('nombre', Rol::ADMINISTRADOR)?->id;
        $marcaAdministrador = $idAdministrador !== null
            && in_array($idAdministrador, array_map('intval', (array) $this->input('roles', [])), true);

        return [
            'roles' => $conRoles ? [$exigirRoles ? 'required' : 'nullable', 'array'] : ['exclude'],
            'roles.*' => $conRoles ? ['integer', Rule::in($alcance->rolesAsignables()->pluck('id'))] : ['exclude'],
            // El administrador ve todas las carreras: no necesita tenerlas a cargo.
            'carreras' => [$exigirRoles && ! $marcaAdministrador ? 'required' : 'nullable', 'array'],
            'carreras.*' => ['integer', Rule::in($alcance->carrerasAsignables()->pluck('id'))],
        ];
    }
}
