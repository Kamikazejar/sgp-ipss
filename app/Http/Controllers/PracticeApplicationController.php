<?php

namespace App\Http\Controllers;

use App\Models\PracticeModality;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
}
