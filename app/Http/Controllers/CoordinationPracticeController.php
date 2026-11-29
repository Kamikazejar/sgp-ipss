<?php

namespace App\Http\Controllers;

use App\Models\PracticeApplication;
use App\Models\PracticeModality;
use App\Models\PracticeStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CoordinationPracticeController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureDemoEnvironment();

        $filters = $request->validate([
            'modality' => 'nullable|string|exists:modalidades_practica,codigo',
            'status' => 'nullable|string|exists:estados_solicitud,codigo',
        ]);

        $query = PracticeApplication::query()
            ->with(['modality', 'status']);

        if (! empty($filters['modality'])) {
            $query->whereHas('modality', function ($query) use ($filters) {
                $query->where('codigo', $filters['modality']);
            });
        }

        if (! empty($filters['status'])) {
            $query->whereHas('status', function ($query) use ($filters) {
                $query->where('codigo', $filters['status']);
            });
        }

        return view('coordination.applications.index', [
            'applications' => $query
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString(),

            'modalities' => PracticeModality::orderBy('id')->get(),

            'statuses' => PracticeStatus::orderBy('orden')->get(),

            'filters' => $filters,
        ]);
    }

    public function show(int $application): View
    {
        $this->ensureDemoEnvironment();

        $application = PracticeApplication::query()
            ->with(['modality', 'status', 'background'])
            ->findOrFail($application);

        $documents = DB::table('documentos_solicitud')
            ->where('solicitud_id', $application->id)
            ->orderBy('id')
            ->get();

        return view('practices.show', [
            'application' => $application,
            'documents' => $documents,
            'reviewMode' => true,
        ]);
    }

    public function download(
        int $application,
        int $document
    ): StreamedResponse {
        $this->ensureDemoEnvironment();

        $application = PracticeApplication::findOrFail($application);

        $document = DB::table('documentos_solicitud')
            ->where('solicitud_id', $application->id)
            ->where('id', $document)
            ->first();

        abort_if(! $document, 404);

        abort_unless(
            Storage::disk('local')->exists($document->ruta),
            404
        );

        return Storage::disk('local')->download(
            $document->ruta,
            $document->nombre_original,
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    private function ensureDemoEnvironment(): void
    {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );
    }
}
