<?php

use App\Http\Controllers\MaintenanceWorkProgramSamplePdfController;
use App\Http\Controllers\TrackSketchController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth')->get('/vias/{track}/croquis', TrackSketchController::class)
    ->name('tracks.sketch.show');

Route::middleware('auth')->get('/servicios/{service}/programa/muestra-pdf', MaintenanceWorkProgramSamplePdfController::class)
    ->name('maintenance-services.work-program.sample-pdf');
use App\Http\Controllers\MaintenanceWorkProgramHistoryPdfController;

Route::middleware('auth')->get('/servicios/{service}/programa/historial-pdf', MaintenanceWorkProgramHistoryPdfController::class)
    ->name('maintenance-services.work-program.history-pdf');
