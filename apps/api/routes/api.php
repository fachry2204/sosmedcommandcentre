<?php

use App\\Http\\Controllers\\Api\\V1\\HealthController;
use App\\Http\\Controllers\\Api\\V1\\WorkspaceController;
use Illuminate\\Support\\Facades\\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/workspaces', [WorkspaceController::class, 'index'])
            ->name('api.v1.workspaces.index');
    });
});
