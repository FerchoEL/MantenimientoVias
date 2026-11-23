<?php

namespace App\Reports;

use App\Models\MaintenanceService;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Barryvdh\DomPDF\PDF;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceWorkProgramSamplePdf
{
    public function download(MaintenanceService $service): Response
    {
        return $this->pdf($service)->download($this->fileName($service));
    }

    public function output(MaintenanceService $service): string
    {
        return $this->pdf($service)->output();
    }

    public function view(MaintenanceService $service): View
    {
        $service->loadMissing([
            'plant.client',
            'workProgram.activator',
            'workProgramItems.track',
            'workProgramItems.section.track',
            'workProgramItems.trackSwitch',
        ]);

        return view('documents.work-program-sample', [
            'service' => $service,
            'program' => $service->workProgram,
            'items' => $service->workProgramItems->sortBy(fn ($item): array => [$item->sort_order, $item->id]),
            'logoDataUri' => $this->logoDataUri(),
            'generatedAt' => now(),
        ]);
    }

    private function pdf(MaintenanceService $service): PDF
    {
        return PdfFacade::loadView('documents.work-program-sample', $this->view($service)->getData())
            ->setPaper('letter', 'landscape');
    }

    private function fileName(MaintenanceService $service): string
    {
        $revision = $service->workProgram->revision;

        return "programa-trabajo-servicio-{$service->id}-rev-{$revision}.pdf";
    }

    private function logoDataUri(): string
    {
        $path = resource_path('images/institutional/logokp.png');

        return 'data:image/png;base64,'.base64_encode((string) file_get_contents($path));
    }
}
