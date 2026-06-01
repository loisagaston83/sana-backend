<?php

use App\Http\Controllers\Api\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));

    // Auth público (sin sesión) — E3b. forgot ya throttlea en su service.
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('auth.reset-password');
    Route::post('/activate', [AuthController::class, 'activate'])->name('auth.activate');
    Route::post('/activate/resend', [AuthController::class, 'resendActivation'])->name('auth.activate.resend');
});

Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    // T04–T09: routes requiring auth only
});

Route::prefix('v1')->middleware(['auth:sanctum', 'resolve.operator'])->group(function () {
    // T04–T09: routes requiring auth + active operator membership
});
