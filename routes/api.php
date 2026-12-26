<?php

use App\Features\Audit\AuditController;
use App\Features\Auth\AuthController;
use App\Features\Auth\AuthenticateToken;
use App\Features\Category\CategoryController;
use App\Features\Export\ExportController;
use App\Features\Health\HealthController;
use App\Features\Product\ProductController;
use App\Features\User\RequireAdmin;
use App\Features\User\UserController;
use Illuminate\Support\Facades\Route;

// Feature routes are registered here. Public: health, login and refresh; everything else needs a token.
Route::get('/health', HealthController::class);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/refresh', [AuthController::class, 'refresh']);

Route::middleware(AuthenticateToken::class)->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/audit-entries', [AuditController::class, 'index']);
    Route::get('/audit-entries/{id}', [AuditController::class, 'show']);

    // Categories and products are open to every signed in user.
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::get('/categories/{id}', [CategoryController::class, 'show']);
    Route::patch('/categories/{id}', [CategoryController::class, 'update']);
    Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);
    // `exports` is declared before `{id}`, so it is not read as a product id.
    Route::post('/products/exports', [ExportController::class, 'store']);
    Route::get('/jobs/{id}', [ExportController::class, 'show']);
    Route::get('/jobs/{id}/result', [ExportController::class, 'result']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products/{id}', [ProductController::class, 'show']);
    Route::patch('/products/{id}', [ProductController::class, 'update']);
    Route::delete('/products/{id}', [ProductController::class, 'destroy']);

    // `me` is declared before `{id}` and open to every role; the rest of the users routes are admin only.
    Route::get('/users/me', [UserController::class, 'me']);
    Route::patch('/users/me', [UserController::class, 'updateMe']);
    Route::middleware(RequireAdmin::class)->group(function (): void {
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{id}', [UserController::class, 'show']);
        Route::patch('/users/{id}', [UserController::class, 'update']);
        Route::delete('/users/{id}', [UserController::class, 'destroy']);
    });
});
