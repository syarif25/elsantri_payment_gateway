<?php

use App\Http\Controllers\Api\CekStatusController;
use App\Http\Controllers\Api\KontrolSinkronController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', [CekStatusController::class, 'index']);

    Route::prefix('internal')->middleware('cek.internal')->group(function (): void {
        Route::get('/sinkron/status', [KontrolSinkronController::class, 'status']);
        Route::post('/sinkron/mode', [KontrolSinkronController::class, 'ubahMode']);
    });
});
