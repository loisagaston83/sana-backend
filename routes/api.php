<?php

use App\Http\Controllers\Api\Account\AccountController;
use App\Http\Controllers\Api\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));

    // Auth público (sin sesión) — E3b/E3d. forgot ya throttlea en su service;
    // login va sin throttle de ruta acá (throttle 6,1 por IP → E4 con el hardening de sesión).
    Route::post('/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('auth.reset-password');
    Route::post('/activate', [AuthController::class, 'activate'])->name('auth.activate');
    Route::post('/activate/resend', [AuthController::class, 'resendActivation'])->name('auth.activate.resend');
});

Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    // Auth user-level (sin contexto de operador) — E4-3.
    Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');

    // Account (cuenta propia) — E4-4.
    Route::patch('/me/password', [AccountController::class, 'changePassword'])->name('account.change-password');
});

Route::prefix('v1')->middleware(['auth:sanctum', 'resolve.operator'])->group(function () {
    // T04–T09: routes requiring auth + active operator membership
});
