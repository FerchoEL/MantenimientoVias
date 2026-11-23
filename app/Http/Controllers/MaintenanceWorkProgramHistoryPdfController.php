<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceService;
use App\Reports\MaintenanceWorkProgramHistoryPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceWorkProgramHistoryPdfController extends Controller
{
    public function __invoke(Request $request, MaintenanceService $service, MaintenanceWorkProgramHistoryPdf $document): Response
    {
        Gate::authorize('view', $service);
        abort_unless($request->user()?->can('maintenance.program.view'), 403);

        return $document->download($service);
    }
}
