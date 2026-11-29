<?php

namespace Database\Seeders;

use App\Models\PracticeApplication;
use App\Models\PracticeModality;
use App\Models\PracticeStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DemoPracticeSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command->error(
                'Este seeder solo puede ejecutarse en un entorno local.'
            );

            return;
        }

        $studentRole = Role::where('name', 'student')->firstOrFail();

        $scenarios = [
            [1, 'conventional', 'received'],
            [2, 'employment', 'under_review'],
            [3, 'entrepreneurship', 'observed'],
            [4, 'clinic', 'preapproved'],
            [5, 'conventional', 'approved'],
            [6, 'employment', 'rejected'],
        ];

        foreach ($scenarios as [$number, $modalityCode, $statusCode]) {

            $number = str_pad((string) $number, 2, '0', STR_PAD_LEFT);

            $email = 'demo.ea2.'.$number.'@estudiante.ipss.cl';

            if (User::where('email', $email)->exists()) {
                $this->command->warn(
                    'Usuario existente, omitido: '.$email
                );

                continue;
            }

            $paths = [];

            try {
                DB::transaction(function () use (
                    $number,
                    $email,
                    $modalityCode,
                    $statusCode,
                    $studentRole,
                    &$paths
                ) {
                    $user = User::create([
                        'name' => 'Estudiante Demo '.$number,
                        'email' => $email,
                        'password' => Hash::make(Str::random(40)),
                    ]);

                    $user->roles()->attach($studentRole->id);

                    $modality = PracticeModality::where(
                        'codigo', $modalityCode
                    )->firstOrFail();

                    $status = PracticeStatus::where(
                        'codigo', $statusCode
                    )->firstOrFail();

                    $application = PracticeApplication::create([
                        'user_id' => $user->id,
                        'modalidad_id' => $modality->id,
                        'estado_id' => $status->id,
                        'nombre_estudiante' => $user->name,
                        'correo_estudiante' => $user->email,
                        'rut_estudiante' => '990000'.$number.'-0',
                        'carrera' => 'Ingeniería en Informática',
                        'periodo_academico' => '2026-T3',
                        'telefono' => '900000000',
                        'direccion' => 'Calle Demostración '.$number,
                        'comuna' => 'Santiago',
                        'fecha_envio' => now()->subDays((int) $number),
                    ]);

                    if ($modalityCode !== 'clinic') {

                        $background = [
                            'empresa_nombre' => 'Empresa Demo '.$number,
                            'empresa_rut' => '76123456-0',
                            'empresa_giro' => 'Servicios informáticos',
                            'empresa_direccion' => 'Avenida Demostración 100',
                            'empresa_region' => 'Metropolitana',
                            'empresa_comuna' => 'Santiago',
                            'empresa_telefono' => '220000000',
                            'cargo_practicante' => 'Desarrollador de software',
                            'funciones' => 'Desarrollo de aplicaciones, bases de datos y soporte informático.',
                        ];

                        if ($modalityCode === 'entrepreneurship') {

                            $background['fecha_inicio'] = '2024-03-01';
                            $background['cargo_practicante'] =
                                'Propietario y desarrollador';

                        } else {

                            $background = [
                                ...$background,
                                'supervisor_nombre' => 'Supervisor Demo',
                                'supervisor_cargo' => 'Jefe de Informática',
                                'supervisor_departamento' => 'Tecnología',
                                'supervisor_telefono' => '900000001',
                                'supervisor_correo' => 'supervisor@example.com',
                                'horario' => 'Lunes a viernes de 09:00 a 18:00',
                            ];

                            if ($modalityCode === 'employment') {

                                $background['fecha_inicio'] = '2024-01-01';
                                $background['contrato_indefinido'] = true;

                            } else {

                                $background['fecha_inicio'] = '2026-12-01';
                                $background['fecha_termino'] = '2027-02-28';
                                $background['contrato_indefinido'] = false;
                            }
                        }

                        $application->background()->create($background);
                    }

                    $documentTypes = match ($modalityCode) {
                        'conventional' => [
                            'ficha_inscripcion',
                        ],

                        'employment' => [
                            'ficha_inscripcion',
                            'rtm_inicial',
                            'certificado_antiguedad',
                        ],

                        'entrepreneurship' => [
                            'ficha_inscripcion',
                            'rtm_inicial',
                            'carpeta_tributaria',
                            'antecedentes_emprendimiento',
                        ],

                        default => [],
                    };

                    foreach ($documentTypes as $type) {

                        $filename = 'demo-'.$number.'-'.$type.'.pdf';

                        $path = 'practice-documents/demo/'
                            .Str::uuid().'.pdf';

                        $content = $this->makePdf();

                        $paths[] = $path;

                        if (! Storage::disk('local')->put($path, $content)) {
                            throw new RuntimeException(
                                'No fue posible almacenar el PDF de demostración.'
                            );
                        }

                        DB::table('documentos_solicitud')->insert([
                            'solicitud_id' => $application->id,
                            'tipo' => $type,
                            'nombre_original' => $filename,
                            'ruta' => $path,
                            'mime' => 'application/pdf',
                            'tamano_bytes' => strlen($content),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                });

                $this->command->info(
                    'Creado: '.$email.' | '.$statusCode
                );

            } catch (Throwable $exception) {

                Storage::disk('local')->delete($paths);

                throw $exception;
            }
        }

        $this->command->info(
            'Datos de demostración generados correctamente.'
        );
    }

    private function makePdf(): string
    {
        $stream = "BT\n"
            ."/F1 22 Tf\n"
            ."55 760 Td\n"
            ."(SGP-IPSS - Documento de demostracion) Tj\n"
            ."/F1 12 Tf\n"
            ."0 -45 Td\n"
            ."(Archivo ficticio para pruebas academicas EA2.) Tj\n"
            ."0 -25 Td\n"
            ."(No tiene validez institucional ni legal.) Tj\n"
            ."ET\n";

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',

            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',

            '<< /Type /Page /Parent 2 0 R '
                .'/MediaBox [0 0 595 842] '
                .'/Resources << /Font << /F1 4 0 R >> >> '
                .'/Contents 5 0 R >>',

            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',

            '<< /Length '.strlen($stream)." >>\n"
                ."stream\n".$stream.'endstream',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $object) {

            $offsets[] = strlen($pdf);

            $pdf .= ($index + 1)." 0 obj\n"
                .$object."\nendobj\n";
        }

        $xref = strlen($pdf);

        $pdf .= "xref\n0 6\n";
        $pdf .= "0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n";
        $pdf .= "<< /Size 6 /Root 1 0 R >>\n";
        $pdf .= "startxref\n".$xref."\n%%EOF\n";

        return $pdf;
    }
}
