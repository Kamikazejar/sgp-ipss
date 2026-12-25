<?php

namespace App\Http\Requests;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * La tabla de casillas de «Roles y permisos» (solo el administrador): los permisos marcados
 * para cada rol de la pantalla. Un permiso que solo sirve junto con otro (Permiso::REQUIERE)
 * no se guarda solo.
 */
class UpdatePermisosRequest extends FormRequest
{
    private const CASILLAS_NO_VALIDAS = 'Las casillas enviadas no son válidas. Recarga la página e inténtalo de nuevo.';

    /** @var Collection<int, Rol>|null */
    private ?Collection $roles = null;

    public function authorize(): bool
    {
        return true; // La ruta ya exige el gate administrar-sistema.
    }

    public function rules(): array
    {
        return [
            'roles' => ['required', 'array'],
            'roles.*' => ['integer'],
            'permisos' => ['nullable', 'array'],
            'permisos.*' => ['array'],
            'permisos.*.*' => ['string', Rule::in(array_keys(Permiso::CATALOGO))],
        ];
    }

    public function messages(): array
    {
        // Solo pasa si alguien altera el formulario: un único aviso general.
        return [
            'required' => self::CASILLAS_NO_VALIDAS,
            'array' => self::CASILLAS_NO_VALIDAS,
            'integer' => self::CASILLAS_NO_VALIDAS,
            'string' => self::CASILLAS_NO_VALIDAS,
            'in' => self::CASILLAS_NO_VALIDAS,
        ];
    }

    /** Pasadas las reglas: cada permiso marcado que necesita otro lo lleva también. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach ($this->roles() as $rol) {
                    $marcados = $this->marcados($rol);

                    foreach (Permiso::REQUIERE as $permiso => $necesario) {
                        if (in_array($permiso, $marcados, true) && ! in_array($necesario, $marcados, true)) {
                            $validator->errors()->add('permisos', "«{$rol->descripcion}»: «".Permiso::CATALOGO[$permiso]
                                .'» necesita también «'.Permiso::CATALOGO[$necesario].'».');
                        }
                    }
                }
            },
        ];
    }

    /**
     * Solo los roles que estaban en la pantalla: si otro administrador creó uno mientras
     * tanto, sus casillas no se tocan.
     *
     * @return Collection<int, Rol>
     */
    public function roles(): Collection
    {
        return $this->roles ??= Rol::conCasillas()->with('permisos')->whereIn('id', $this->validated('roles'))->orderBy('id')->get();
    }

    /**
     * Los permisos marcados para ese rol, sin repetir.
     *
     * @return list<string>
     */
    public function marcados(Rol $rol): array
    {
        return array_values(array_unique($this->validated('permisos')[$rol->id] ?? []));
    }
}
