<?php

namespace App\Notifications;

use App\Actions\InscribirDeOficio;
use App\Models\Notificacion;
use App\Models\Solicitud;

/**
 * Aviso al estudiante que Coordinación inscribió de oficio en el Taller de Integración
 * (HU-05, App\Actions\InscribirDeOficio). Si se le creó la cuenta, le dice cómo entrar
 * por primera vez; si su perfil está incompleto, que lo complete al entrar.
 */
class InscripcionDeOficio extends AvisoDeSolicitud
{
    public function __construct(Solicitud $solicitud, public readonly string $cuenta)
    {
        parent::__construct($solicitud);
    }

    public function asunto(): string
    {
        return "Coordinación te inscribió en el Taller de Integración (solicitud N.º {$this->solicitud->folio})";
    }

    /** Cuenta nueva con ingreso local: a crear la contraseña. Si no, a «Mi equipo» (antes pide completar el perfil). */
    public function enlace(): string
    {
        return $this->cuenta === InscribirDeOficio::CUENTA_NUEVA && config('sgp.ingreso_local')
            ? route('password.request')
            : route('student.team.show');
    }

    public function tipoNotificacion(): string
    {
        return Notificacion::TIPO_CAMBIO_ESTADO;
    }

    protected function textoBoton(): string
    {
        return match (true) {
            $this->cuenta !== InscribirDeOficio::CUENTA_NUEVA => 'Ver mi equipo',
            (bool) config('sgp.ingreso_local') => 'Crear mi contraseña',
            default => 'Ingresar a la plataforma',
        };
    }

    protected function lineas(): array
    {
        $solicitud = $this->solicitud;
        $carrera = $solicitud->estudiante->carrera->nombre;

        return [
            "Coordinación de {$carrera} te inscribió de oficio en el Taller de Integración del periodo {$solicitud->periodo->nombre}, "
                ."en la modalidad Clínica Tecnológica (solicitud N.º {$solicitud->folio}), porque no tenías una solicitud de práctica inscrita.",
            'Coordinación te ubicará en un equipo y te asignará la sección: los verás en «Mi equipo», en la plataforma.',
            $this->notaCuenta(),
            'Si crees que es un error, contacta a coordinación académica.',
        ];
    }

    private function notaCuenta(): string
    {
        return match (true) {
            $this->cuenta === InscribirDeOficio::CUENTA_NUEVA && config('sgp.ingreso_local') => 'Creamos tu cuenta con este correo institucional. '
                .'Para entrar por primera vez, abre el enlace, escribe este correo y crea tu contraseña con el enlace que te llegará. '
                .'Al entrar, completa tus datos de contacto.',
            $this->cuenta === InscribirDeOficio::CUENTA_NUEVA => 'Creamos tu cuenta con este correo institucional: ingresa con tu cuenta de Microsoft 365 '
                .'y completa tus datos de contacto.',
            $this->cuenta === InscribirDeOficio::FICHA_BASICA => 'Al entrar, completa tus datos de contacto.',
            default => '',
        };
    }
}
