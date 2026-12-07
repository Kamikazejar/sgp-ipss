<?php

namespace App\Support;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Pide una contraseña en la consola (sin mostrarla) dos veces, para que un error
 * de tipeo no deje una contraseña desconocida. La usan DemoUserSeeder y sgp:admin.
 */
final class ContrasenaConsola
{
    /**
     * Devuelve la contraseña en texto plano, o null si no sirve (y muestra por qué).
     */
    public static function pedir(Command $comando, string $pregunta = 'Contraseña (mínimo 8 caracteres)'): ?string
    {
        $contrasena = self::aUtf8((string) $comando->secret($pregunta));
        $confirmacion = self::aUtf8((string) $comando->secret('Repite la contraseña'));

        $validacion = Validator::make(
            ['password' => $contrasena, 'password_confirmation' => $confirmacion],
            ['password' => ['required', 'confirmed', Password::defaults()]],
            [
                'password.required' => 'La contraseña es obligatoria.',
                'password.confirmed' => 'Las contraseñas no coinciden.',
                'password.min' => 'La contraseña debe tener al menos :min caracteres.',
            ],
        );

        if ($validacion->fails()) {
            $comando->error($validacion->errors()->first('password'));

            return null;
        }

        return $contrasena;
    }

    /**
     * En Windows, Symfony lee la respuesta oculta con hiddeninput.exe, que la entrega
     * en la página de códigos de la consola (850 en Windows en español), no en UTF-8,
     * y no la convierte. Una "ñ" o una tilde quedaba guardada distinta de la que envía
     * el navegador, y la contraseña no servía para ingresar.
     */
    public static function aUtf8(string $valor): string
    {
        if (mb_check_encoding($valor, 'UTF-8') || ! function_exists('sapi_windows_cp_conv')) {
            return $valor;
        }

        return sapi_windows_cp_conv(sapi_windows_cp_get('oem'), 65001, $valor);
    }
}
