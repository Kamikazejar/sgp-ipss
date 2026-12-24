<?php

/*
|--------------------------------------------------------------------------
| Configuración propia de SGP-IPSS
|--------------------------------------------------------------------------
*/

return [

    /*
    | Interruptor del ingreso con correo y contraseña (INGRESO_LOCAL en .env).
    |
    | true:  versión de demostración. Funcionan el registro de estudiantes, el
    |        ingreso con contraseña, "¿Olvidaste tu contraseña?" y "Cambiar contraseña".
    | false: versión oficial. Todo lo anterior se apaga (sus rutas dejan de existir)
    |        y se ingresa con la cuenta institucional de Microsoft (README, sección 18).
    |
    | Si la variable no está en .env vale true, porque el ingreso con Microsoft todavía
    | no está programado. Después de cambiarla: php artisan optimize:clear
    */
    'ingreso_local' => (bool) env('INGRESO_LOCAL', true),

    /*
    | Inscripción siempre abierta para la demostración (INSCRIPCION_ABIERTA_DEMO en .env).
    |
    | true:  si ningún periodo tiene la inscripción abierta hoy, el periodo activo recibe
    |        inscripciones igual, para probar en cualquier fecha, mientras su trimestre no
    |        termine (nunca se inscribe en un periodo terminado). Solo funciona con
    |        APP_ENV=local: en la versión oficial no tiene efecto aunque quede en true.
    | false: se respetan las fechas de inscripción de cada periodo.
    |
    | Si la variable no está en .env vale false. Después de cambiarla: php artisan optimize:clear
    */
    'inscripcion_abierta_demo' => (bool) env('INSCRIPCION_ABIERTA_DEMO', false),

];
