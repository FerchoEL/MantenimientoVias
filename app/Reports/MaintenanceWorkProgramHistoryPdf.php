<?php

namespace App\Reports;

use App\Models\MaintenanceService;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Barryvdh\DomPDF\PDF;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceWorkProgramHistoryPdf
{
    public function download(MaintenanceService $service): Response
    {
        return $this->pdf($service)->download("historial-programa-servicio-{$service->id}-rev-{$service->workProgram->revision}.pdf");
    }

    public function view(MaintenanceService $service): View
    {
        $service->loadMissing(['plant.client', 'workProgram.activator', 'workProgram.events.creator', 'workProgram.events.item']);

        return view('documents.work-program-history', [
            'service' => $service,
            'program' => $service->workProgram,
            'events' => $service->workProgram->events,
            'generatedAt' => now(),
            'logoDataUri' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('images/institutional/logokp.png'))),
        ]);
    }

    private function pdf(MaintenanceService $service): PDF
    {
        return PdfFacade::loadView('documents.work-program-history', $this->view($service)->getData())
            ->setPaper('letter', 'landscape');
    }
}
