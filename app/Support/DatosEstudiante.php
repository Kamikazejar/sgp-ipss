<?php

namespace App\Support;

use App\Models\Estudiante;
use App\Rules\RutChileno;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/**
 * Reglas, mensajes y nombres de los datos del estudiante (tabla `estudiantes`).
 * Los usan "Completar perfil" (el estudiante, la primera vez), "Mi perfil" (el
 * estudiante corrige su teléfono y su domicilio) y la pantalla "Estudiantes"
 * (quien tenga la casilla estudiantes.editar corrige sus datos o su carrera).
 */
final class DatosEstudiante
{
    /** Lo que el estudiante corrige solo, en "Mi perfil". */
    public const DE_CONTACTO = ['telefono', 'direccion', 'comuna_id'];

    /** Lo que se corrige en la pantalla "Estudiantes". */
    public const CORREGIBLES = ['rut', 'carrera_id', 'anio_ingreso', 'telefono', 'direccion', 'comuna_id'];

    /**
     * @param  Estudiante|null  $actual  Al editar: su propio RUT no cuenta como repetido,
     *                                   y su carrera actual vale aunque ya no esté activa.
     */
    public static function reglas(?Estudiante $actual = null): array
    {
        return [
            'rut' => ['required', 'string', 'max:12', new RutChileno, Rule::unique('estudiantes', 'rut')->ignore($actual)],
            'carrera_id' => ['required', 'integer', Rule::exists('carreras', 'id')->where(
                fn (Builder $carreras) => $carreras->where(fn (Builder $donde) => $donde
                    ->where('activa', true)
                    ->when($actual, fn (Builder $o) => $o->orWhere('id', $actual->carrera_id)))
            )],
            'telefono' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'],
            'direccion' => ['required', 'string', 'max:255'],
            'comuna_id' => ['required', 'integer', Rule::exists('comunas', 'id')],
            'anio_ingreso' => ['required', 'integer', 'min:1990', 'max:'.now()->year],
            'trabaja_en_area' => ['boolean'],
        ];
    }

    public static function mensajes(): array
    {
        return [
            'required' => 'Debes completar el campo :attribute.',
            'rut.unique' => 'Este RUT ya está registrado por otro estudiante.',
            'carrera_id.exists' => 'Selecciona una carrera de la lista.',
            'comuna_id.exists' => 'Selecciona una comuna de la lista.',
            'telefono.regex' => 'Ingresa solo números (puedes anteponer +56), entre 8 y 19 dígitos.',
            'anio_ingreso.integer' => 'El año de ingreso debe ser un número.',
            'anio_ingreso.min' => 'El año de ingreso no puede ser anterior a :min.',
            'anio_ingreso.max' => 'El año de ingreso no puede ser posterior a :max.',
        ];
    }

    public static function atributos(): array
    {
        return [
            'rut' => 'RUT',
            'carrera_id' => 'carrera',
            'telefono' => 'teléfono',
            'direccion' => 'dirección',
            'comuna_id' => 'comuna',
            'anio_ingreso' => 'año de ingreso',
        ];
    }

    /**
     * Los datos como se leen en la bitácora y en los avisos: el domicilio junto
     * (dirección y comuna) y la carrera por su nombre.
     *
     * @return array<string, string>
     */
    public static function legibles(Estudiante $estudiante): array
    {
        $estudiante->loadMissing(['carrera', 'comuna']);

        return [
            'rut' => $estudiante->rut,
            'carrera' => $estudiante->carrera->nombre,
            'anio_ingreso' => (string) $estudiante->anio_ingreso,
            'telefono' => $estudiante->telefono,
            'domicilio' => $estudiante->direccion.', '.$estudiante->comuna->nombre,
        ];
    }

    /**
     * Qué cambió entre dos lecturas de legibles(), para la bitácora.
     *
     * @return array<string, array{antes: string, despues: string}>
     */
    public static function cambios(array $antes, array $despues): array
    {
        $cambios = [];

        foreach ($despues as $campo => $valor) {
            if (($antes[$campo] ?? null) !== $valor) {
                $cambios[$campo] = ['antes' => $antes[$campo] ?? '', 'despues' => $valor];
            }
        }

        return $cambios;
    }

    /**
     * «Teléfono: antes «…», ahora «…».» por cada cambio, para el aviso de la pantalla.
     *
     * @return list<string>
     */
    public static function describir(array $cambios): array
    {
        $etiquetas = [
            'rut' => 'RUT',
            'carrera' => 'Carrera',
            'anio_ingreso' => 'Año de ingreso',
            'telefono' => 'Teléfono',
            'domicilio' => 'Domicilio',
        ];

        return array_values(array_map(
            fn (string $campo, array $cambio) => "{$etiquetas[$campo]}: antes «{$cambio['antes']}», ahora «{$cambio['despues']}».",
            array_keys($cambios),
            $cambios,
        ));
    }
}
