<?php

use App\Actions\EnviarRecordatoriosRtm;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Recordatorio del RTM final a las convalidaciones aprobadas cuyo trimestre ya empezó
// (ver App\Actions\EnviarRecordatoriosRtm). Cada pasada es una consulta pequeña.
Artisan::command('sgp:recordatorios-rtm', function (EnviarRecordatoriosRtm $enviar) {
    $enviados = $enviar();

    $this->info(match ($enviados) {
        0 => 'No había recordatorios del RTM final por enviar.',
        1 => 'Se envió 1 recordatorio del RTM final.',
        default => "Se enviaron {$enviados} recordatorios del RTM final.",
    });
})->purpose('Envía el recordatorio de subir el RTM final a EVA a las convalidaciones aprobadas cuyo trimestre ya empezó');

// Cada hora: en un servidor, con la tarea de cron de Laravel (`php artisan schedule:run`
// cada minuto); en la demostración local, con `php artisan schedule:work` en otra terminal.
Schedule::command('sgp:recordatorios-rtm')->hourly()->withoutOverlapping();
