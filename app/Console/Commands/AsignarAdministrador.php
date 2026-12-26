<?php

namespace App\Console\Commands;

use App\Models\BitacoraAuditoria;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\ContrasenaConsola;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Da el rol de administrador a una cuenta; si no existe, la crea.
 *
 * Así nace el primer administrador de la versión oficial, y es también la puerta
 * de emergencia si todos pierden el acceso: solo la puede usar quien tiene acceso
 * al servidor (TI). Se recomiendan cuentas personales, no una compartida, para que
 * la bitácora muestre quién hizo qué.
 *
 * Con INGRESO_LOCAL=false la cuenta nueva queda sin contraseña: se vincula con
 * Microsoft por correo la primera vez que la persona ingresa (README, sección 18).
 */
class AsignarAdministrador extends Command
{
    protected $signature = 'sgp:admin
        {email : Correo institucional de la persona}
        {--contrasena : Pide una contraseña nueva para una cuenta que ya existe (solo con INGRESO_LOCAL=true)}';

    protected $description = 'Da el rol de administrador a una cuenta de funcionario (y la crea si no existe)';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error("El correo «{$email}» no es válido.");

            return self::FAILURE;
        }

        $usuario = Usuario::where('email', $email)->first();

        if (str_ends_with($email, '@estudiante.ipss.cl') || $usuario?->tieneRol(Rol::ESTUDIANTE)) {
            $this->error('Un administrador debe usar una cuenta de funcionario, no una de estudiante.');

            return self::FAILURE;
        }

        $ingresoLocal = (bool) config('sgp.ingreso_local');

        if ($this->option('contrasena') && ! $ingresoLocal) {
            $this->error('Con INGRESO_LOCAL=false no se usan contraseñas: la persona ingresa con Microsoft.');

            return self::FAILURE;
        }

        $cambios = [];
        $datosNuevos = [];

        if ($usuario === null) {
            $datosNuevos = $this->pedirDatosPersonales();

            if ($datosNuevos === null) {
                return self::FAILURE;
            }
        }

        $pedirContrasena = $ingresoLocal && ($usuario === null || $this->option('contrasena'));
        $contrasena = $pedirContrasena ? $this->pedirContrasena() : null;

        if ($pedirContrasena && $contrasena === null) {
            return self::FAILURE;
        }

        $rol = Rol::where('nombre', Rol::ADMINISTRADOR)->first();

        if ($rol === null) {
            $this->error('No existe el rol administrador. Corre primero: php artisan db:seed --class=RoleSeeder');

            return self::FAILURE;
        }

        DB::transaction(function () use (&$usuario, &$cambios, $datosNuevos, $contrasena, $email, $rol) {
            if ($usuario === null) {
                $usuario = Usuario::create([
                    ...$datosNuevos,
                    'email' => $email,
                    'password' => $contrasena,
                    'activo' => true,
                ]);
                $cambios[] = 'cuenta creada';
            }

            if (! $usuario->activo) {
                $usuario->update(['activo' => true]);
                $cambios[] = 'cuenta reactivada';
            }

            if ($contrasena !== null && ! in_array('cuenta creada', $cambios, true)) {
                $usuario->update(['password' => $contrasena]);
                $cambios[] = 'contraseña cambiada';
            }

            if (! $usuario->tieneRol(Rol::ADMINISTRADOR)) {
                $usuario->roles()->attach($rol->id);
                $cambios[] = 'rol administrador asignado';
            }

            // Sin usuario_id: lo hizo alguien con acceso al servidor, no una persona dentro del sistema.
            if ($cambios !== []) {
                BitacoraAuditoria::registrar('asignar_administrador', $usuario, [
                    'origen' => 'consola (sgp:admin)',
                    'cambios' => $cambios,
                ]);
            }
        });

        if ($cambios === []) {
            $this->info("{$email} ya era administrador y su cuenta está activa. No se cambió nada.");

            return self::SUCCESS;
        }

        $this->info("{$email}: ".implode(', ', $cambios).'.');

        if (! $ingresoLocal && in_array('cuenta creada', $cambios, true)) {
            $this->line('La persona debe ingresar con su cuenta de Microsoft; la cuenta se vincula por el correo.');
        }

        return self::SUCCESS;
    }

    /** @return array{nombre: string, apellido_paterno: ?string, apellido_materno: ?string}|null */
    private function pedirDatosPersonales(): ?array
    {
        $this->line('La cuenta no existe. Se creará con estos datos:');

        $nombre = trim((string) $this->ask('Nombres'));

        if ($nombre === '') {
            $this->error('Los nombres son obligatorios.');

            return null;
        }

        return [
            'nombre' => $nombre,
            'apellido_paterno' => trim((string) $this->ask('Apellido paterno')) ?: null,
            'apellido_materno' => trim((string) $this->ask('Apellido materno (deja vacío si no tiene)')) ?: null,
        ];
    }

    private function pedirContrasena(): ?string
    {
        $contrasena = ContrasenaConsola::pedir($this);

        return $contrasena === null ? null : Hash::make($contrasena);
    }
}
