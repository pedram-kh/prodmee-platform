<?php

use App\Domain\Identity\Http\Controllers\LoginController;
use App\Domain\Identity\Http\Controllers\LogoutController;
use App\Domain\Identity\Http\Controllers\MeController;
use App\Domain\Identity\Http\Controllers\RequestLoginCodeController;
use App\Http\Controllers\V1\HealthController;
use App\Http\Controllers\V1\LiveController;
use Illuminate\Support\Facades\Route;

// Every route here is served under /api/v1 (bootstrap/app.php, apiPrefix).
// Every route requires a token except the public allowlist in tests/Feature/PublicRoutesTest.php.

// --- Public -----------------------------------------------------------------------------------

// Status (rate limit: Staging chunk, TD-004).
Route::get('/health', HealthController::class)->name('v1.health');
Route::get('/live', LiveController::class)->name('v1.live');

// Sign in by email code (P1-01). Limits: IdentityServiceProvider.
Route::post('/auth/login-code', RequestLoginCodeController::class)
    ->middleware('throttle:login-code')
    ->name('v1.auth.login-code');
Route::post('/auth/login', LoginController::class)
    ->middleware('throttle:login')
    ->name('v1.auth.login');

// --- Signed in --------------------------------------------------------------------------------

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', LogoutController::class)->name('v1.auth.logout');
    Route::get('/me', [MeController::class, 'show'])->name('v1.me.show');
    Route::patch('/me', [MeController::class, 'update'])->name('v1.me.update');
});
