<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));
});

Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    // T04–T09: routes requiring auth only
});

Route::prefix('v1')->middleware(['auth:sanctum', 'resolve.operator'])->group(function () {
    // T04–T09: routes requiring auth + active operator membership
});
