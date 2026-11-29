<?php

namespace App\Http\Controllers;

use App\Models\PracticeApplication;
use App\Models\PracticeModality;
use App\Models\PracticeStatus;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PracticeApplicationController extends Controller
{
    public function create(Request $request): View
    {
        $descriptions = [
            'conventional' => 'Realiza tu práctica profesional de :hours horas en una empresa o institución.',
            'employment' => 'Solicita la convalidación mediante tus antecedentes laborales.',
            'entrepreneurship' => 'Solicita la convalidación mediante los antecedentes de tu emprendimiento.',
            'clinic' => 'Participa en proyectos vinculados con necesidades reales de una organización.',
        ];

        $modalities = PracticeModality::query()
            ->where('activa', true)
            ->orderBy('id')
            ->get()
            ->mapWithKeys(function ($modality) use ($descriptions) {
                return [
                    $modality->codigo => [
                        'name' => $modality->nombre,
                        'description' => str_replace(
                            ':hours',
                            (string) $modality->horas_requeridas,
                            $descriptions[$modality->codigo] ?? ''
                        ),
                    ],
                ];
            })
            ->all();

        $validated = $request->validate([
            'modality' => [
                'nullable',
                'string',
                Rule::in(array_keys($modalities)),
            ],
        ]);

        return view('practices.select-modality', [
            'modalities' => $modalities,
            'selected' => $validated['modality'] ?? null,
            'hasBlockingApplication' => $this
                ->blockingApplications($request->user()->id)
                ->exists(),
        ]);

    }

    public function storeConventional(Request $request): RedirectResponse
    {
        return $this->storeApplication($request, 'conventional');
    }

    private function blockingApplications(int $userId)
    {
        return PracticeApplication::query()
            ->where('user_id', $userId)
            ->whereHas('status', function ($query) {
                $query->where('codigo', '!=', 'rejected');
            });
    }

    public function storeEmployment(Request $request): RedirectResponse
    {
        return $this->storeApplication($request, 'employment');
    }

    public function storeEntrepreneurship(Request $request): RedirectResponse
    {
        return $this->storeApplication($request, 'entrepreneurship');
    }

    public function storeClinic(Request $request): RedirectResponse
    {
        return $this->storeApplication($request, 'clinic');
    }

    private function storeApplication(
        Request $request,
        string $code
    ): RedirectResponse {
        $modality = PracticeModality::query()
            ->where('codigo', $code)
            ->where('activa', true)
            ->firstOrFail();

        $status = PracticeStatus::where('codigo', 'received')
            ->firstOrFail();
        if ($this->blockingApplications($request->user()->id)->exists()) {
            throw ValidationException::withMessages([
                'solicitud' => 'Ya tienes una solicitud vigente. No puedes enviar una nueva inscripción.',
            ]);
        }

        $request->merge([
            'nombre_estudiante' => $request->user()->name,
            'correo_estudiante' => $request->user()->email,
        ]);

        $studentData = $request->validate([
            'nombre_estudiante' => 'required|string|max:150',
            'correo_estudiante' => 'required|email|max:255',
            'rut_estudiante' => [
                'required',
                'regex:/^[0-9]{7,8}-[0-9kK]$/',
            ],
            'carrera' => 'required|string|max:150',
            'periodo_academico' => 'required|string|max:50',
            'telefono' => 'required|string|max:25',
            'direccion' => 'required|string|max:255',
            'comuna' => 'required|string|max:100',
        ]);

        $backgroundRules = [
            'empresa_nombre' => 'required|string|max:200',
            'empresa_rut' => [
                'required',
                'regex:/^[0-9]{7,8}-[0-9kK]$/',
            ],
            'empresa_giro' => 'required|string|max:200',
            'empresa_direccion' => 'required|string|max:255',
            'empresa_region' => 'required|string|max:100',
            'empresa_comuna' => 'required|string|max:100',
            'empresa_telefono' => 'required|string|max:25',
            'supervisor_nombre' => 'required|string|max:150',
            'supervisor_cargo' => 'required|string|max:150',
            'supervisor_departamento' => 'required|string|max:150',
            'supervisor_telefono' => 'required|string|max:25',
            'supervisor_celular' => 'nullable|string|max:25',
            'supervisor_correo' => 'required|email|max:255',
            'cargo_practicante' => 'required|string|max:150',
            'fecha_inicio' => 'required|date',
            'fecha_termino' => 'required|date|after_or_equal:fecha_inicio',
            'horario' => 'required|string|max:255',
            'funciones' => 'required|string|max:10000',
        ];

        if ($code === 'employment') {
            $backgroundRules['contrato_indefinido'] = 'sometimes|boolean';

            $backgroundRules['fecha_termino'] = [
                Rule::excludeIf($request->boolean('contrato_indefinido')),
                'required',
                'date',
                'after_or_equal:fecha_inicio',
            ];
        }

        if ($code === 'entrepreneurship') {
            $backgroundRules = [
                'empresa_nombre' => 'required|string|max:200',
                'empresa_rut' => [
                    'required',
                    'regex:/^[0-9]{7,8}-[0-9kK]$/',
                ],
                'empresa_giro' => 'required|string|max:200',
                'empresa_direccion' => 'required|string|max:255',
                'empresa_region' => 'required|string|max:100',
                'empresa_comuna' => 'required|string|max:100',
                'empresa_telefono' => 'required|string|max:25',
                'cargo_practicante' => 'required|string|max:150',
                'fecha_inicio' => 'required|date|before_or_equal:today',
                'funciones' => 'required|string|max:10000',
            ];
        }

        if ($code === 'clinic') {
            $backgroundRules = [];
        }

        $backgroundData = $request->validate($backgroundRules);

        $documentRules = [
            'ficha_inscripcion' => 'required|file|mimes:pdf|max:5120',
        ];

        if ($code === 'employment') {
            $documentRules['rtm_inicial'] =
                'required|file|mimes:pdf|max:5120';

            $documentRules['certificado_antiguedad'] =
                'required_without:certificado_cotizaciones|nullable|file|mimes:pdf|max:5120';

            $documentRules['certificado_cotizaciones'] =
                'required_without:certificado_antiguedad|nullable|file|mimes:pdf|max:5120';
        }

        if ($code === 'entrepreneurship') {
            $documentRules['rtm_inicial'] =
                'required|file|mimes:pdf|max:5120';

            $documentRules['carpeta_tributaria'] =
                'required|file|mimes:pdf|max:5120';

            $documentRules['antecedentes_emprendimiento'] =
                'required|file|mimes:pdf|max:5120';
        }
        if ($code === 'clinic') {
            $documentRules = [];
        }
        $request->validate($documentRules, [
            'required' => 'El campo :attribute es obligatorio.',
            'mimes' => 'El documento debe estar en formato PDF.',
            'max.file' => 'El archivo no puede superar los 5 MB.',
            'certificado_antiguedad.required_without' => 'Debes adjuntar el certificado de antigüedad o de cotizaciones.',
            'certificado_cotizaciones.required_without' => 'Debes adjuntar el certificado de cotizaciones o de antigüedad.',
        ]);

        $paths = [];
        $documents = [];

        try {
            foreach (array_keys($documentRules) as $type) {
                if (! $request->hasFile($type)) {
                    continue;
                }

                $file = $request->file($type);

                $path = Storage::disk('local')
                    ->putFile('practice-documents', $file);

                if (! $path) {
                    throw ValidationException::withMessages([
                        $type => 'No fue posible guardar el documento.',
                    ]);
                }

                $paths[] = $path;

                $documents[] = [
                    'tipo' => $type,
                    'nombre_original' => mb_substr(
                        $file->getClientOriginalName(),
                        0,
                        255
                    ),
                    'ruta' => $path,
                    'mime' => $file->getMimeType(),
                    'tamano_bytes' => $file->getSize(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $application = DB::transaction(function () use (
                $request,
                $modality,
                $status,
                $studentData,
                $backgroundData,
                $documents
            ) {
                User::query()
                    ->whereKey($request->user()->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($this->blockingApplications($request->user()->id)
                    ->lockForUpdate()
                    ->first(['id'])) {
                    throw ValidationException::withMessages([
                        'solicitud' => 'Ya tienes una solicitud vigente. No puedes enviar una nueva inscripción.',
                    ]);
                }
                $application = PracticeApplication::create([
                    ...$studentData,
                    'user_id' => $request->user()->id,
                    'modalidad_id' => $modality->id,
                    'estado_id' => $status->id,
                    'fecha_envio' => now(),
                ]);

                if ($backgroundData !== []) {
                    $application->background()->create($backgroundData);
                }

                foreach ($documents as $document) {
                    DB::table('documentos_solicitud')->insert([
                        ...$document,
                        'solicitud_id' => $application->id,
                    ]);
                }

                return $application;
            });

        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);

            throw $exception;
        }

        return redirect()
            ->route('student.practices.create', [
                'modality' => $code,
            ])
            ->with(
                'practice_success',
                'Solicitud N° '.$application->id.
                ' enviada correctamente. Estado: Recepcionado.'
            );
    }
}
