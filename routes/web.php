<?php

use App\Http\Controllers\MaintenanceActivityEvidenceController;
use App\Http\Controllers\MaintenanceFindingEvidenceController;
use App\Http\Controllers\MaintenanceWorkProgramHistoryPdfController;
use App\Http\Controllers\MaintenanceWorkProgramSamplePdfController;
use App\Http\Controllers\TrackSketchController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth')->get('/vias/{track}/croquis', TrackSketchController::class)
    ->name('tracks.sketch.show');

Route::middleware('auth')->get('/actividades/evidencias/{evidence}', MaintenanceActivityEvidenceController::class)
    ->name('maintenance-activity-evidences.show');

Route::middleware('auth')->get('/actividades/evidencias/{evidence}/miniatura', [MaintenanceActivityEvidenceController::class, 'thumbnail'])
    ->name('maintenance-activity-evidences.thumbnail');

Route::middleware('auth')->get('/hallazgos/evidencias/{evidence}', MaintenanceFindingEvidenceController::class)
    ->name('maintenance-finding-evidences.show');

Route::middleware('auth')->get('/hallazgos/evidencias/{evidence}/miniatura', [MaintenanceFindingEvidenceController::class, 'thumbnail'])
    ->name('maintenance-finding-evidences.thumbnail');

Route::middleware('auth')->get('/servicios/{service}/programa/muestra-pdf', MaintenanceWorkProgramSamplePdfController::class)
    ->name('maintenance-services.work-program.sample-pdf');

Route::middleware('auth')->get('/servicios/{service}/programa/historial-pdf', MaintenanceWorkProgramHistoryPdfController::class)
    ->name('maintenance-services.work-program.history-pdf');
