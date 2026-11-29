<?php

namespace App\Http\Controllers;

use App\Models\PracticeApplication;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PracticeTrackingController extends Controller
{
    public function index(Request $request): View
    {
        $applications = PracticeApplication::query()
            ->where('user_id', $request->user()->id)
            ->with(['modality', 'status'])
            ->orderByDesc('id')
            ->paginate(15);

        return view('practices.index', [
            'applications' => $applications,
        ]);
    }

    public function show(Request $request, int $application): View
    {
        $application = $this->findOwnedApplication(
            $request,
            $application
        );

        $documents = DB::table('documentos_solicitud')
            ->where('solicitud_id', $application->id)
            ->orderBy('id')
            ->get();

        return view('practices.show', [
            'application' => $application,
            'documents' => $documents,
        ]);
    }

    public function download(
        Request $request,
        int $application,
        int $document
    ): StreamedResponse {
        $application = $this->findOwnedApplication(
            $request,
            $application
        );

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
            'documento-'.$document->id.'.pdf',
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    private function findOwnedApplication(
        Request $request,
        int $application
    ): PracticeApplication {
        return PracticeApplication::query()
            ->where('user_id', $request->user()->id)
            ->with(['modality', 'status', 'background'])
            ->findOrFail($application);
    }
}
