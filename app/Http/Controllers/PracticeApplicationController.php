<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PracticeApplicationController extends Controller
{
    public function create(Request $request): View
    {
        $modalities = [
            'conventional' => [
                'name' => 'Práctica Profesional Convencional',
                'description' => 'Realiza tu práctica profesional de 360 horas en una empresa o institución.',
            ],
            'employment' => [
                'name' => 'Convalidación por Experiencia Profesional',
                'description' => 'Solicita la convalidación mediante tus antecedentes laborales.',
            ],
            'entrepreneurship' => [
                'name' => 'Convalidación por Emprendimiento',
                'description' => 'Solicita la convalidación mediante los antecedentes de tu emprendimiento.',
            ],
            'clinic' => [
                'name' => 'Clínica Tecnológica',
                'description' => 'Participa en proyectos vinculados con necesidades reales de una organización.',
            ],
        ];

        $validated = $request->validate([
            'modality' => [
                'nullable',
                'string',
                Rule::in(array_keys($modalities)),
            ],
        ]);

        $selected = $validated['modality'] ?? null;

        return view('practices.select-modality', [
            'modalities' => $modalities,
            'selected' => $selected,
        ]);
    }
}
