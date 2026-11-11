<?php

use App\Http\Controllers\V1\HealthController;
use Illuminate\Support\Facades\Route;

// Every route here is served under /api/v1 (bootstrap/app.php, apiPrefix).

// Public, no auth, no rate limit yet (P0-01 plan, T4: throttle added in P0-03).
Route::get('/health', HealthController::class)->name('v1.health');
