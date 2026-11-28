<?php

namespace App\Http\Controllers;

use App\Models\PracticeApplication;
use App\Models\PracticeModality;
use App\Models\PracticeStatus;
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
        ]);
    }

    public function storeConventional(Request $request): RedirectResponse
    {
        $modality = PracticeModality::query()
            ->where('codigo', 'conventional')
            ->where('activa', true)
            ->firstOrFail();

        $status = PracticeStatus::where('codigo', 'received')
            ->firstOrFail();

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

        $backgroundData = $request->validate([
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
        ]);

        $request->validate([
            'ficha_inscripcion' => 'required|file|mimes:pdf|max:5120',
        ], [
            'ficha_inscripcion.required' => 'Debes adjuntar la ficha de inscripción.',
            'ficha_inscripcion.mimes' => 'La ficha debe estar en formato PDF.',
            'ficha_inscripcion.max' => 'El archivo no puede superar los 5 MB.',
        ]);

        $file = $request->file('ficha_inscripcion');

        $path = Storage::disk('local')
            ->putFile('practice-documents', $file);

        if (! $path) {
            throw ValidationException::withMessages([
                'ficha_inscripcion' => 'No fue posible guardar el documento.',
            ]);
        }

        try {
            $application = DB::transaction(function () use (
                $request,
                $modality,
                $status,
                $studentData,
                $backgroundData,
                $file,
                $path
            ) {
                $application = PracticeApplication::create([
                    ...$studentData,
                    'user_id' => $request->user()->id,
                    'modalidad_id' => $modality->id,
                    'estado_id' => $status->id,
                    'fecha_envio' => now(),
                ]);

                $application->background()->create(
                    $backgroundData
                );

                DB::table('documentos_solicitud')->insert([
                    'solicitud_id' => $application->id,
                    'tipo' => 'ficha_inscripcion',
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
                ]);

                return $application;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        return redirect()
            ->route('student.practices.create', [
                'modality' => 'conventional',
            ])
            ->with(
                'practice_success',
                'Solicitud N° '.$application->id.
                ' enviada correctamente. Estado: Recepcionado.'
            );
    }
}
