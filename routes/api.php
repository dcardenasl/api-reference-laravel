<?php

use App\Features\Health\HealthController;
use Illuminate\Support\Facades\Route;

// Feature routes are registered here.
Route::get('/health', HealthController::class);
