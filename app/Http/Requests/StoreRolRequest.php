<?php

namespace App\Http\Requests;

use App\Models\Rol;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/** Rol nuevo en «Roles y permisos» (secretaría, tutoría...): solo su nombre, sin casillas. */
class StoreRolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // La ruta ya exige el gate administrar-sistema.
    }

    public function rules(): array
    {
        return ['nombre' => ['required', 'string', 'max:60']];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Escribe el nombre del rol.',
            'nombre.string' => 'Escribe el nombre del rol.',
            'nombre.max' => 'El nombre del rol no puede superar 60 caracteres.',
        ];
    }

    /** Pasadas las reglas: el nombre tiene letras o números y no es el de otro rol. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->codigo() === '') {
                    $validator->errors()->add('nombre', 'El nombre del rol debe tener letras o números.');
                } elseif (Rol::where('nombre', $this->codigo())->orWhere('descripcion', $this->nombre())->exists()) {
                    $validator->errors()->add('nombre', "Ya existe un rol llamado «{$this->nombre()}».");
                }
            },
        ];
    }

    /** El nombre que se muestra, sin espacios de más. */
    public function nombre(): string
    {
        return Str::squish($this->input('nombre'));
    }

    /** Código interno: «Secretaría académica» → secretaria_academica. */
    public function codigo(): string
    {
        return Str::slug($this->nombre(), '_');
    }
}
