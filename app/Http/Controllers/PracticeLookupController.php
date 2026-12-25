<?php

namespace App\Http\Controllers;

use App\Models\CentroPractica;
use App\Models\Supervisor;
use App\Rules\RutChileno;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Autocompletado del formulario de inscripción: al escribir un RUT, devuelve los datos de
 * la empresa o del supervisor ya registrados, para que el estudiante los revise y corrija.
 * Las respuestas usan los nombres de los campos del formulario.
 *
 * El supervisor solo se busca dentro de una empresa (RUT de empresa + RUT de supervisor):
 * son datos personales y no se pueden consultar personas solo por su RUT.
 */
class PracticeLookupController extends Controller
{
    public function company(Request $request): JsonResponse
    {
        $rut = $this->rutValidado($request, 'rut');

        $centro = CentroPractica::where('rut_empresa', $rut)->first();

        if (! $centro) {
            return response()->json(['encontrado' => false]);
        }

        return response()->json([
            'encontrado' => true,
            'activo' => $centro->activo,
            'campos' => [
                'empresa_razon_social' => $centro->razon_social,
            ],
        ]);
    }

    public function supervisor(Request $request): JsonResponse
    {
        $rutEmpresa = $this->rutValidado($request, 'empresa_rut');
        $rut = $this->rutValidado($request, 'rut');

        $supervisor = Supervisor::where('rut', $rut)
            ->whereHas('centroPractica', fn ($centro) => $centro->where('rut_empresa', $rutEmpresa))
            ->first();

        if (! $supervisor) {
            return response()->json(['encontrado' => false]);
        }

        return response()->json([
            'encontrado' => true,
            'activo' => $supervisor->activo,
            'campos' => [
                'supervisor_nombre' => $supervisor->nombre,
                'supervisor_telefono' => $supervisor->telefono,
                'supervisor_email' => $supervisor->email,
            ],
        ]);
    }

    /**
     * Normaliza el RUT (acepta puntos y guion) y valida el dígito verificador.
     */
    private function rutValidado(Request $request, string $campo): string
    {
        $request->merge([$campo => RutChileno::normalizar((string) $request->query($campo, ''))]);

        return $request->validate(
            [$campo => ['required', 'string', 'max:12', new RutChileno]],
            ['required' => 'Ingresa el RUT.'],
        )[$campo];
    }
}
