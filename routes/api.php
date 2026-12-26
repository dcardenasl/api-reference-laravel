<?php

use App\Features\Audit\AuditController;
use App\Features\Auth\AuthController;
use App\Features\Auth\AuthenticateToken;
use App\Features\Health\HealthController;
use Illuminate\Support\Facades\Route;

// Feature routes are registered here. Public: health, login and refresh; everything else needs a token.
Route::get('/health', HealthController::class);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/refresh', [AuthController::class, 'refresh']);

Route::middleware(AuthenticateToken::class)->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/audit-entries', [AuditController::class, 'index']);
    Route::get('/audit-entries/{id}', [AuditController::class, 'show']);
});
