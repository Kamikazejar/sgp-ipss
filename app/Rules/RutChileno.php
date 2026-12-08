<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida un RUT chileno con el dígito verificador (módulo 11).
 * Espera el RUT ya normalizado: sin puntos, con guion y K mayúscula (12345678-5).
 */
class RutChileno implements ValidationRule
{
    /**
     * "12.345.678-k" o "123456785" → "12345678-K".
     * Así se guarda en la BD, para que el UNIQUE no dependa de cómo se escribió.
     */
    public static function normalizar(string $rut): string
    {
        $limpio = strtoupper(preg_replace('/[^0-9kK]/', '', $rut));

        if (strlen($limpio) < 2) {
            return $limpio;
        }

        return substr($limpio, 0, -1).'-'.substr($limpio, -1);
    }

    /** "12345678-5" → "12.345.678-5", como se escribe en una carta. */
    public static function conPuntos(string $rut): string
    {
        $normalizado = self::normalizar($rut);

        if (! preg_match('/^(\d+)-([\dK])$/', $normalizado, $partes)) {
            return $rut;
        }

        return number_format((int) $partes[1], 0, '', '.').'-'.$partes[2];
    }

    public static function digitoVerificador(string $cuerpo): string
    {
        $suma = 0;
        $multiplicador = 2;

        for ($i = strlen($cuerpo) - 1; $i >= 0; $i--) {
            $suma += (int) $cuerpo[$i] * $multiplicador;
            $multiplicador = $multiplicador === 7 ? 2 : $multiplicador + 1;
        }

        return match ($resto = 11 - ($suma % 11)) {
            11 => '0',
            10 => 'K',
            default => (string) $resto,
        };
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^(\d{7,8})-([0-9K])$/', $value, $partes)) {
            $fail('El :attribute no tiene un formato válido (ej. 12.345.678-5).');

            return;
        }

        if (self::digitoVerificador($partes[1]) !== $partes[2]) {
            // No se indica el dígito correcto: si el error está en otro número, el estudiante
            // lo copiaría y el sistema aceptaría un RUT equivocado.
            $fail('El :attribute no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.');
        }
    }
}
