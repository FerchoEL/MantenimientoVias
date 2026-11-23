<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceService;
use App\Reports\MaintenanceWorkProgramSamplePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceWorkProgramSamplePdfController extends Controller
{
    public function __invoke(Request $request, MaintenanceService $service, MaintenanceWorkProgramSamplePdf $document): Response
    {
        Gate::authorize('view', $service);
        abort_unless($request->user()?->can('maintenance.program.view'), 403);

        return $document->download($service);
    }
}
