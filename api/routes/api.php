<?php

use App\Http\Controllers\V1\HealthController;
use App\Http\Controllers\V1\LiveController;
use Illuminate\Support\Facades\Route;

// Every route here is served under /api/v1 (bootstrap/app.php, apiPrefix).

// Public, no auth, no rate limit yet (rate limit: Staging chunk, TD-004).
Route::get('/health', HealthController::class)->name('v1.health');

// Liveness for the load balancer: no dependency checks (P0-03, S3).
Route::get('/live', LiveController::class)->name('v1.live');
