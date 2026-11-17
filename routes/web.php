<?php

use App\Http\Controllers\TrackSketchController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth')->get('/vias/{track}/croquis', TrackSketchController::class)
    ->name('tracks.sketch.show');
